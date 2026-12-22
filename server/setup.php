<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/projects.php';
require __DIR__.'/users.php';
$config = require $argv[1];
$db = database($config);
if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    $db->exec(file_get_contents(__DIR__.'/schema.sql'));
}
seedAdmin($db,$config);
if (isset($argv[2])) {
    $story = json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
    validateStory($story);
    foreach (projects($db) as $p) {
        check($p['title'] !== $story['title'], 'Titel bereits importiert');
    }
    convertStory($story,$config['private'],false);
    echo encode(putProject($db,$story)).PHP_EOL;
}
echo encode(projects($db)).PHP_EOL;
