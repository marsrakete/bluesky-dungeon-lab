<?php
declare(strict_types=1);

/** Leitet auf einen internen Pfad um. Eingabe Zielpfad, beendet die Anfrage. */
function goToPage(string $path): never {
    header('Location: '.$path,true,303);
    exit;
}

/** Schützt Editor und API. Eingabe Pfad, Konfiguration und PDO. Liefert das angemeldete Konto oder fordert Login an. */
function requireSession(string $path, array $config, PDO $db): array {
    $actor = currentUser($db,$config);
    if (!$actor || $actor['temporary']) {
        if ($path === '/api') respond(['error'=>'Bitte erneut anmelden und den Editor neu laden.'],401);
        $target = '/login';
        if ($actor) $target = '/account';
        if ($path === '/oauth/authorize') $target .= '?oauth='.rawurlencode(http_build_query($_GET));
        goToPage($target);
    }
    return $actor;
}

/** Rendert Formular für Login, Passwort oder Administration. Eingabe Pfad, Konfiguration und PDO. Beendet die Anfrage. */
function accountPage(string $path, array $config, PDO $db): never {
    $actor = currentUser($db,$config);
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    $suffix = '';
    $next = '/';
    if (isset($_GET['oauth']) && is_string($_GET['oauth'])) {
        $suffix = '?oauth='.rawurlencode($_GET['oauth']);
        $next = '/oauth/authorize?'.str_replace(["\r","\n"],'',$_GET['oauth']);
    }
    if ($path === '/login' && $actor) {
        if ($actor['temporary']) goToPage('/account'.$suffix);
        goToPage($next);
    }
    if ($path !== '/login' && !$actor) goToPage('/login'.$suffix);
    if ($path === '/users' && ($actor['role_code'] !== 'admin' || $actor['temporary'])) {
        respond(['error'=>'Administrator erforderlich'],403);
    }
    if ($path === '/logout' && !$post) respond([],405);
    $message = '';
    $temp = '';
    $error = '';
    $users = [];
    if ($post) {
        if (($_SERVER['HTTP_ORIGIN'] ?? '') !== $config['origin']) respond(['error'=>'Origin'],403);
        if ($actor) verifyCsrf($actor,$_POST['csrf'] ?? '');
        try {
            if ($path === '/login') {
                $signed = signIn($db,$config,$_POST);
                if ($signed['temporary']) goToPage('/account'.$suffix);
                goToPage($next);
            }
            if ($path === '/logout') {
                logout($db,$config);
                goToPage('/login');
            }
            if ($path === '/account') {
                changePassword($db,$actor,$_POST);
                logout($db,$config);
                $join = '?';
                if ($suffix !== '') $join = '&';
                goToPage('/login'.$suffix.$join.'changed=1');
            }
            if ($path === '/users') {
                $temp = manageUser($db,$actor,$_POST);
                $message = 'Konto gespeichert.';
                if ($temp !== '') $message = 'Vorläufiges Passwort für '.($_POST['username'] ?? 'das Konto');
            }
        } catch (DomainException $e) {
            $error = $e->getMessage();
        }
    }
    if ($path === '/login' && isset($_GET['changed'])) $message = 'Passwort geändert. Bitte erneut anmelden.';
    if ($path === '/users') {
        $users = $db->query('SELECT id,username,display_name,email,role_code,active,temporary FROM lab_users ORDER BY username')->fetchAll();
    }
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    header('Content-Type: text/html; charset=utf-8');
    require __DIR__.'/account-page.php';
    exit;
}
