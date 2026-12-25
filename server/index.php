<?php
declare(strict_types=1);
require __DIR__.'/projects.php';
require __DIR__.'/publish.php';
require __DIR__.'/catalog.php';
require __DIR__.'/auth.php';
require __DIR__.'/users.php';
require __DIR__.'/accounts.php';
require __DIR__.'/project-lifecycle.php';
require __DIR__.'/releases.php';
require __DIR__.'/recovery.php';
require __DIR__.'/mcp.php';

/** Sendet JSON mit optionalem HTTP-Status und beendet die Anfrage. */
function respond(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo encode($data);
    exit;
}

/** Liest den JSON-Body ohne Parameter und liefert ein Array. */
function requestBody(): array {
    $data = json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
    check(is_array($data));
    return $data;
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
try {
    $file = getenv('LAB_CONFIG');
    if (!$file) $file = '/etc/dungeon/config.php';
    $config = require $file;
    $path = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
    $root = dirname(__DIR__);
    $publicAssets=['/favicon.svg'=>'image/svg+xml','/favicon-32.png'=>'image/png','/favicon.ico'=>'image/x-icon','/apple-touch-icon.png'=>'image/png','/og-dungeon.jpg'=>'image/jpeg'];
    if (isset($publicAssets[$path])) {
        if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) respond([],405);
        $icon=$root.$path;
        if (!is_file($icon)) respond([],404);
        header('Content-Type: '.$publicAssets[$path]);
        header('Cache-Control: public, max-age=86400');
        header('Content-Length: '.filesize($icon));
        if ($_SERVER['REQUEST_METHOD']==='GET') readfile($icon);
        exit;
    }
    if (PHP_SAPI === 'cli-server' && str_starts_with($path,'/spielen/')) {
        $publicFile = '';
        if ($path === '/spielen/') $publicFile = $config['public'].'/catalog.html';
        elseif (preg_match('~^/spielen/([a-z0-9]+(?:-[a-z0-9]+)*)/(?:index\\.html)?$~D',$path,$match)) {
            $publicFile = $config['public'].'/named/'.$match[1].'/index.html';
        } elseif (preg_match('~^/spielen/media/([a-f0-9]{64}\\.(?:jpg|mp4))$~D',$path,$match)) {
            $media = $config['public'].'/media/'.$match[1];
            if (!is_file($media)) respond([],404);
            $type = 'image/jpeg';
            if (str_ends_with($media,'.mp4')) $type = 'video/mp4';
            header('Content-Type: '.$type);
            readfile($media);
            exit;
        }
        if (!$publicFile || !is_file($publicFile)) respond([],404);
        header('Content-Type: text/html; charset=utf-8');
        readfile($publicFile);
        exit;
    }
    if ($path === '/play' || str_starts_with($path,'/play/')) respond([],404);
    if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== $config['origin']) respond(['error'=>'Origin'],403);
    $db = database($config);
    if ($path === '/mcp') mcp($config,$db);
    if (str_starts_with($path,'/.well-known/') || str_starts_with($path,'/oauth/')) oauth($path,$config,$db);
    if (in_array($path,['/login','/account','/users','/logout'],true)) accountPage($path,$config,$db);
    $actor = requireSession($path,$config,$db);
    if ($path === '/' || $path === '/index.html') {
        header('Content-Type: text/html; charset=utf-8');
        $storageId = $actor['id'];
        if ($actor['username'] === strtolower($config['user'])) $storageId = '';
        $meta = '<meta name="lab-host" content="central" data-id="'.escapeHtml($storageId).'" data-role="'.escapeHtml($actor['role_code'])
            .'" data-name="'.escapeHtml($actor['display_name']).'" data-csrf="'.$actor['csrf'].'">';
        $html=str_replace('<!--lab-host-->',$meta,file_get_contents($root.'/index.html'));
        echo str_replace('https://marsrakete.github.io/bluesky-dungeon-lab/',$config['origin'].'/',$html);
        exit;
    }
    $types = ['/project-session.js'=>'text/javascript','/history-recovery.js'=>'text/javascript','/player-runtime.js'=>'text/javascript','/browser-storage.js'=>'text/javascript','/bluesky-dungeon-lab.schema.json'=>'application/json'];
    if (isset($types[$path])) {
        header('Content-Type: '.$types[$path]);
        readfile($root.$path);
        exit;
    }
    if ($path !== '/api') respond(['error'=>'Nicht gefunden'],404);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_DUNGEON'] ?? '') !== 'editor') respond([],403);
    verifyCsrf($actor,$_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $a = requestBody();
    $action = $a['action'] ?? '';
    if ($action === 'list') respond(['projects'=>projects($db)]);
    if ($action === 'media-index') respond(['media'=>projectMediaReferences($db)]);
    if ($action === 'version') {
        $loaded=readProject($db,$a['id']);
        respond(['id'=>$loaded['id'],'revision'=>$loaded['revision']]);
    }
    if ($action === 'read') {
        $result = readProject($db,$a['id']);
        convertStory($result['project'],$config['private'],true);
        respond($result);
    }
    if ($action === 'releases') respond(['releases'=>publishedReleases($config)]);
    if ($actor['role_code'] === 'reader') respond(['error'=>'Nur Lesezugriff'],403);
    if ($action === 'recover-browser') respond(preserveBrowserProject($db,$config,$a['project'],$a['sourceId'] ?? null,$actor['id']));
    if ($action === 'withdraw') respond(withdrawRelease($config,$a['id'],$a['version']));
    if ($action === 'history-projects') {
        $entries = [];
        foreach (projects($db) as $entry) {
            $loaded = readProject($db,$entry['id']);
            foreach ($loaded['project']['rooms'] as &$room) {
                $room = array_intersect_key($room,array_flip(['id','title','text','ending','exits']));
            }
            unset($room);
            $entries[] = $loaded;
        }
        respond(['projects'=>$entries]);
    }
    if ($action === 'history-restore') {
        $loaded = readProject($db,$a['id']);
        check($loaded['revision'] === $a['revision'],'Versionskonflikt. Projekt neu laden.');
        $incoming = storyHistories(['publicationHistory'=>$a['history']]);
        $merged = mergeStoryHistories(['publicationHistories'=>$incoming],$loaded['project']);
        if (encode(canonicalValue($merged))===encode(canonicalValue(storyHistories($loaded['project'])))) {
            respond(['id'=>$loaded['id'],'revision'=>$loaded['revision'],'status'=>'bereits vorhanden']);
        }
        $loaded['project']['publicationHistories'] = $merged;
        respond(putProject($db,$loaded['project'],$loaded['id'],$a['revision'])+['status'=>'Historie ergänzt']);
    }
    if ($action === 'import') respond(importProject($db,$config,$a['project']));
    if ($action === 'replace') {
        check(is_array($a['project'] ?? null),'Ersatzprojekt fehlt');
        respond(changeProject($db,$config,$a['id'],$a['revision'],$a['project']));
    }
    if ($action === 'delete') respond(changeProject($db,$config,$a['id'],$a['revision']));
    if ($action === 'save' || $action === 'import-new') {
        validateStory($a['project']);
        convertStory($a['project'],$config['private'],false);
        if ($action === 'import-new') respond(putProject($db,$a['project']));
        respond(putProject($db,$a['project'],$a['id'] ?? null,$a['revision'] ?? null));
    }
    if ($action === 'publish') respond(publish($db,$config,$a['id'],$a['revision']));
    respond([],400);
} catch (DomainException $error) {
    $code = 422;
    if (str_starts_with($error->getMessage(),'Versionskonflikt')) $code = 409;
    respond(['error'=>$error->getMessage()],$code);
} catch (JsonException|TypeError $error) {
    respond(['error'=>'Anfragedaten ungültig'],400);
} catch (Throwable $error) {
    error_log('Dungeon: '.$error->getMessage());
    respond(['error'=>'Serverfehler'],500);
}
