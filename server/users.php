<?php
declare(strict_types=1);

/** Übernimmt bei leerer Kontentabelle den bisherigen Zugang. Eingabe PDO und Konfiguration, keine Rückgabe. */
function seedAdmin(PDO $db, array $config): void {
    if ($db->query('SELECT COUNT(*) FROM lab_users')->fetchColumn() > 0) return;
    check(!empty($config['user']) && !empty($config['passwordHash']), 'Startkonto fehlt');
    $db->prepare("INSERT INTO lab_users (id,username,display_name,email,role_code,password_hash,temporary)
        VALUES (?,?,?,'','admin',?,0)")->execute([bin2hex(random_bytes(16)),strtolower($config['user']),$config['user'],$config['passwordHash']]);
}

/** Ermittelt Cookie-Namen und Attribute aus der Serverkonfiguration. Rückgabe Paar aus Name und Optionen. */
function sessionCookie(array $config): array {
    $secure = true;
    $name = '__Host-dungeon';
    if (PHP_SAPI === 'cli-server' && str_starts_with($config['origin'],'http://127.0.0.1:')) {
        $secure = false;
        $name = 'dungeon-test';
    }
    return [$name,['path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']];
}

/** Liest eine aktive Sitzung und verlängert ihre Leerlauffrist. Eingabe PDO und Konfiguration, Rückgabe Konto mit CSRF-Token oder null. */
function currentUser(PDO $db, array $config): ?array {
    [$name] = sessionCookie($config);
    $token = $_COOKIE[$name] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
    $digest = hash('sha256',$token);
    $q = $db->prepare("SELECT u.*,s.last_seen FROM lab_users u JOIN lab_sessions s ON u.id=s.user_id
        WHERE s.digest=? AND u.active=1 AND s.generation=u.generation AND s.expires>? AND s.last_seen>?");
    $q->execute([$digest,time(),time()-3600]);
    $user = $q->fetch();
    if (!$user) return null;
    if ((int)$user['last_seen'] < time()-60) {
        $db->prepare('UPDATE lab_sessions SET last_seen=? WHERE digest=?')->execute([time(),$digest]);
    }
    $user['csrf'] = hash_hmac('sha256','dungeon-csrf',$token);
    return $user;
}

/** Entfernt die aktuelle Sitzung. Eingabe PDO und Konfiguration, keine Rückgabe. */
function logout(PDO $db, array $config): void {
    [$name,$options] = sessionCookie($config);
    $db->prepare('DELETE FROM lab_sessions WHERE digest=?')->execute([hash('sha256',$_COOKIE[$name] ?? '')]);
    setcookie($name,'',$options+['expires'=>1]);
}

/** Prüft Zugang und begrenzt Fehlversuche je IP. Eingabe PDO, Konfiguration und Formular. Rückgabe angemeldetes Konto. */
function signIn(PDO $db, array $config, array $form): array {
    $ip = hash('sha256',$_SERVER['REMOTE_ADDR']);
    $db->prepare('DELETE FROM lab_failures WHERE expires<=?')->execute([time()]);
    $q = $db->prepare('SELECT COUNT(*) FROM lab_failures WHERE address_hash=?');
    $q->execute([$ip]);
    check($q->fetchColumn() < 10,'Zu viele Anmeldeversuche. Bitte in 15 Minuten erneut versuchen.');
    $q = $db->prepare('SELECT * FROM lab_users WHERE username=?');
    $q->execute([strtolower(trim($form['username'] ?? ''))]);
    $user = $q->fetch();
    $hash = $user['password_hash'] ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    if (!password_verify($form['password'] ?? '',$hash) || !$user || !$user['active']) {
        $db->prepare('INSERT INTO lab_failures(address_hash,expires) VALUES (?,?)')->execute([$ip,time()+900]);
        throw new DomainException('Benutzername oder Passwort stimmt nicht oder das Konto ist gesperrt.');
    }
    [$name,$options] = sessionCookie($config);
    if (isset($_COOKIE[$name])) logout($db,$config);
    $db->prepare('DELETE FROM lab_sessions WHERE expires<=? OR last_seen<=?')->execute([time(),time()-3600]);
    $token = bin2hex(random_bytes(32));
    $db->prepare('INSERT INTO lab_sessions(digest,user_id,generation,last_seen,expires) VALUES (?,?,?,?,?)')
        ->execute([hash('sha256',$token),$user['id'],$user['generation'],time(),time()+43200]);
    setcookie($name,$token,$options);
    return $user;
}

/** Verlangt den Sitzungsschutz für Schreibzugriffe. Eingabe Konto und übermitteltes Token, keine Rückgabe. */
function verifyCsrf(array $user, mixed $token): void {
    if (!is_string($token) || !hash_equals($user['csrf'],$token)) respond(['error'=>'Sitzung geändert. Bitte neu laden.'],403);
}

/** Prüft das bisherige Passwort und ersetzt es. Eingabe PDO, Konto und Formular. Keine Rückgabe. */
function changePassword(PDO $db, array $user, array $form): void {
    $password = $form['newPassword'] ?? '';
    check(password_verify($form['currentPassword'] ?? '',$user['password_hash']),'Bisheriges Passwort stimmt nicht.');
    check($password === ($form['confirmPassword'] ?? null),'Neue Passwörter stimmen nicht überein.');
    check(preg_match('/^.{14,}$/usD',$password) && strlen($password)<=72,'Bitte mindestens 14 Zeichen und höchstens 72 UTF-8-Bytes verwenden.');
    check(!password_verify($password,$user['password_hash']),'Bitte ein anderes Passwort wählen.');
    $q = $db->prepare('UPDATE lab_users SET password_hash=?, temporary=0,generation=generation+1 WHERE id=? AND generation=? AND active=1');
    $q->execute([password_hash($password,PASSWORD_DEFAULT),$user['id'],$user['generation']]);
    check($q->rowCount()===1,'Konto wurde geändert. Bitte neu anmelden.');
}

/** Verwaltet Konten als Admin. Eingabe PDO, handelndes Konto und Formular. Rückgabe einmaliges Startpasswort oder leerer Text. */
function manageUser(PDO $db, array $actor, array $form): string {
    if ($actor['role_code'] !== 'admin' || $actor['temporary']) respond(['error'=>'Administrator erforderlich'],403);
    $action = $form['action'] ?? '';
    $id = $form['id'] ?? '';
    $temp = '';
    if ($action === 'create' || $action === 'reset') {
        $temp = bin2hex(random_bytes(12));
        $hash = password_hash($temp,PASSWORD_DEFAULT);
    }
    if ($action === 'reset') {
        check($id !== $actor['id'],'Eigenes Passwort über Mein Konto ändern.');
        $q = $db->prepare('UPDATE lab_users SET password_hash=?,temporary=1,generation=generation+1 WHERE id=?');
        $q->execute([$hash,$id]);
        check($q->rowCount()===1,'Konto fehlt.');
        return $temp;
    }
    $display = trim($form['displayName'] ?? '');
    $email = trim($form['email'] ?? '');
    $role = $form['role'] ?? '';
    check($display !== '' && strlen($display)<=160,'Anzeigenamen prüfen.');
    check($email === '' || (strlen($email)<=254 && filter_var($email,FILTER_VALIDATE_EMAIL)),'E-Mail-Adresse prüfen.');
    check(in_array($role,['admin','editor','reader'],true),'Rolle ungültig.');
    if ($action === 'create') {
        $name = strtolower(trim($form['username'] ?? ''));
        check(preg_match('/^[a-z0-9._-]{3,80}$/D',$name)===1,'Benutzername braucht 3 bis 80 Zeichen aus a–z, 0–9, Punkt, Unterstrich oder Bindestrich.');
        try {
            $db->prepare('INSERT INTO lab_users(id,username,display_name,email,role_code,password_hash,temporary) VALUES (?,?,?,?,?,?,1)')
                ->execute([bin2hex(random_bytes(16)),$name,$display,$email,$role,$hash]);
        } catch (PDOException $e) {
            if ($e->getCode()==='23000') throw new DomainException('Benutzername bereits vergeben.');
            throw $e;
        }
        return $temp;
    }
    check($action === 'edit','Aktion unbekannt.');
    $active = (int)isset($form['active']);
    check($id !== $actor['id'] || ($active && $role === 'admin'),'Eigene Adminrechte dürfen nicht entfernt werden.');
    $q = $db->prepare('UPDATE lab_users SET display_name=?,email=?,generation=generation+CASE WHEN role_code<>? OR active<>? THEN 1 ELSE 0 END,role_code=?,active=? WHERE id=?');
    $q->execute([$display,$email,$role,$active,$role,$active,$id]);
    return '';
}
