<?php
declare(strict_types=1);

/** Erstellt ein OAuth-Geheimnis für ein Konto. Eingabe PDO, Konto, Typ, Sekunden und optionale Challenge. Rückgabe Klartext für den Client. */
function grantToken(PDO $db, array $user, string $kind, int $ttl, string $challenge = ''): string {
    $value = bin2hex(random_bytes(32));
    $db->prepare('DELETE FROM lab_grants WHERE expires<=?')->execute([time()]);
    $db->prepare('INSERT INTO lab_grants(digest,user_id,generation,kind,expires,challenge) VALUES (?,?,?,?,?,?)')
        ->execute([hash('sha256',$value),$user['id'],$user['generation'],$kind,time()+$ttl,$challenge]);
    return $value;
}

/** Prüft Konto, Token und optionale Challenge in PDO. Verbraucht Codes und Refresh-Tokens. Liefert Kontodaten oder null. */
function validGrant(PDO $db, string $kind, string $token, string $challenge = ''): ?array {
    $digest = hash('sha256',$token);
    $q = $db->prepare("SELECT u.id,u.generation FROM lab_grants g JOIN lab_users u ON u.id=g.user_id
        WHERE g.digest=? AND g.kind=? AND g.expires>? AND g.challenge=? AND u.generation=g.generation
        AND u.active=1 AND u.temporary=0 AND u.role_code IN ('admin','editor')");
    $q->execute([$digest,$kind,time(),$challenge]);
    $actor = $q->fetch();
    if (!$actor) return null;
    if ($kind !== 'access') {
        $delete = $db->prepare('DELETE FROM lab_grants WHERE digest=?');
        $delete->execute([$digest]);
        if ($delete->rowCount() !== 1) return null;
    }
    return $actor;
}

/** Bedient Discovery, Freigabe und Tokenwechsel für einen festen Client. Eingabe Pfad, Konfiguration und PDO. Beendet die HTTP-Anfrage. */
function oauth(string $path, array $config, PDO $db): never {
    $base = $config['origin'];
    $resource = $base.'/mcp';
    $scopes = ['dungeon'];
    if (in_array($path, ['/.well-known/oauth-protected-resource/mcp','/.well-known/oauth-protected-resource'],true)) {
        respond(['resource'=>$resource,'authorization_servers'=>[$base],'scopes_supported'=>$scopes]);
    }
    if ($path === '/.well-known/oauth-authorization-server') {
        respond(['issuer'=>$base,'authorization_endpoint'=>$base.'/oauth/authorize','token_endpoint'=>$base.'/oauth/token',
            'response_types_supported'=>['code'],'grant_types_supported'=>['authorization_code','refresh_token'],
            'authorization_response_iss_parameter_supported'=>true,'code_challenge_methods_supported'=>['S256'],
            'token_endpoint_auth_methods_supported'=>['client_secret_post','client_secret_basic'],'scopes_supported'=>$scopes]);
    }
    if ($path === '/oauth/authorize') {
        $user = requireSession($path,$config,$db);
        if ($user['role_code']==='reader') respond(['error'=>'Für MCP sind Bearbeitungsrechte erforderlich.'],403);
        $a = $_GET;
        check(($a['client_id'] ?? '') === 'dungeon-chatgpt' && ($a['response_type'] ?? '') === 'code'
            && ($a['redirect_uri'] ?? '') === $config['redirect'] && ($a['resource'] ?? $resource) === $resource
            && ($a['scope'] ?? 'dungeon') === 'dungeon' && ($a['code_challenge_method'] ?? '') === 'S256'
            && preg_match('/^[a-zA-Z0-9_-]{43}$/D',$a['code_challenge'] ?? '') && is_string($a['state'] ?? null));
        // Chromium prüft form-action auch beim Redirect nach dem Freigabe-POST.
        // Die exakte registrierte Callback-URL bleibt zusätzlich oben verpflichtend.
        header("Content-Security-Policy: frame-ancestors 'none'; default-src 'none'; img-src 'self'; form-action 'self' ".$config['redirect']."; base-uri 'none'");
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            header('Content-Type: text/html; charset=utf-8');
            require __DIR__.'/consent.html';
            exit;
        }
        check(($_SERVER['HTTP_ORIGIN'] ?? '') === $base && ($_POST['allow'] ?? '') === 'yes');
        verifyCsrf($user,$_POST['csrf'] ?? '');
        $code = grantToken($db,$user,'code',120,$a['code_challenge']);
        header('Location: '.$config['redirect'].'?'.http_build_query(['code'=>$code,'state'=>$a['state'],'iss'=>$base], '', '&', PHP_QUERY_RFC3986),true,303);
        exit;
    }
    if ($path !== '/oauth/token') respond(['error'=>'not_found'],404);
    $a = $_POST;
    if (($_SERVER['PHP_AUTH_USER'] ?? $a['client_id'] ?? '') !== 'dungeon-chatgpt'
        || !hash_equals($config['secret'], $_SERVER['PHP_AUTH_PW'] ?? $a['client_secret'] ?? '')) {
        respond(['error'=>'invalid_client'],401);
    }
    if (($a['resource'] ?? $resource) !== $resource) respond(['error'=>'invalid_target'],400);
    $ok = false;
    if (($a['grant_type'] ?? '') === 'authorization_code' && ($a['redirect_uri'] ?? '') === $config['redirect']
        && preg_match('/^[a-zA-Z0-9._~-]{43,128}$/D',$a['code_verifier'] ?? '')) {
        $challenge = rtrim(strtr(base64_encode(hash('sha256',$a['code_verifier'] ?? '',true)), '+/', '-_'),'=');
        $ok = validGrant($db,'code',$a['code'] ?? '',$challenge);
    } elseif (($a['grant_type'] ?? '') === 'refresh_token') {
        $ok = validGrant($db,'refresh',$a['refresh_token'] ?? '');
    }
    if (!$ok) respond(['error'=>'invalid_grant'],400);
    respond(['token_type'=>'Bearer','scope'=>'dungeon','expires_in'=>3600,'access_token'=>grantToken($db,$ok,'access',3600),
        'refresh_token'=>grantToken($db,$ok,'refresh',2592000)]);
}
