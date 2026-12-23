<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/projects.php';
check(isset($argv[1],$argv[2]),'Konfiguration und JSON-Datei oder Verzeichnis erforderlich');
$config = require $argv[1];
$db = database($config);
$apply = in_array('--apply',$argv,true);
$files = [$argv[2]];
if (is_dir($argv[2])) $files = glob(rtrim($argv[2],'/').'/*.json');
sort($files);
$failed = false;
foreach ($files as $file) {
    try {
        $story = json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        $result = importProject($db,$config,$story,!$apply);
        echo encode(['file'=>basename($file),'title'=>$story['title'],'scenes'=>count($story['rooms']),
            'histories'=>count(storyHistories($story))]+$result).PHP_EOL;
    } catch (Throwable $e) {
        $failed = true;
        echo encode(['file'=>basename($file),'error'=>$e->getMessage()]).PHP_EOL;
    }
}
if ($failed) exit(1);
