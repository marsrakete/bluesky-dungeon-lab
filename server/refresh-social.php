<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' && ($_SERVER['DUNGEON_MAINTENANCE'] ?? '')!=='social-meta') {
    http_response_code(404);
    exit;
}
require __DIR__.'/projects.php';
require __DIR__.'/publish.php';
require __DIR__.'/catalog.php';
$file='/etc/dungeon/config.php';
if (PHP_SAPI==='cli' && isset($argv[1])) $file=$argv[1];
$config=require $file;
header('Content-Type: application/json; charset=utf-8');
echo encode(refreshSocialMetadata($config)).PHP_EOL;
