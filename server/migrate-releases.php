<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/projects.php';
require __DIR__.'/publish.php';
require __DIR__.'/catalog.php';
$config = require $argv[1];
migrateReleases($config);
echo "Öffentliche Übersicht und lesbare Spieladressen erstellt.".PHP_EOL;
