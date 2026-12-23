<?php
declare(strict_types=1);
require __DIR__.'/../server/projects.php';
$dir=sys_get_temp_dir().'/restore-test-'.bin2hex(random_bytes(6));
directoryFor($dir);
$db=new PDO('sqlite:'.$dir.'/db',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec(file_get_contents(__DIR__.'/../server/schema.sql'));
$config=['dsn'=>'sqlite:'.$dir.'/db'];
file_put_contents($dir.'/config.php','<?php return '.var_export($config,true).';');
$batch=json_decode(file_get_contents(__DIR__.'/../bluesky-history-reimport.json'),true,512,JSON_THROW_ON_ERROR);
foreach ($batch['ready'] as $entry) {
    $story=$entry['reference']+['version'=>1];
    foreach ($story['rooms'] as &$room) { $room['x']=0;$room['y']=0; }
    unset($room);
    putProject($db,$story);
}
/** Führt den CLI-Testimport durch. Eingabe Konfigurationsdatei, Rückgabe Ausgabetext. */
function runRecovery(string $file): string {
    $process=proc_open([PHP_BINARY,__DIR__.'/../server/restore-history.php',$file,__DIR__.'/../bluesky-history-reimport.json','--apply'],
        [1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $output=stream_get_contents($pipes[1]);
    $error=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);
    if (proc_close($process)!==0) throw new RuntimeException($error);
    return $output;
}
echo runRecovery($dir.'/config.php');
foreach (projects($db) as $entry) {
    $story=readProject($db,$entry['id']);
    check($story['revision']===2 && count(storyHistories($story['project']))===1,'Historie nicht importiert');
    if ($entry['title']==='Das leere Liederbuch') {
        $source=json_decode(file_get_contents(__DIR__.'/../Spielgeschichten/Das-leere-Liederbuch.json'),true);
        $ending='';
        $original='';
        foreach ($story['project']['rooms'] as $room) {
            if ($room['id']==='ende') $ending=$room['text'];
        }
        foreach ($source['rooms'] as $room) {
            if ($room['id']==='ende') $original=$room['text'];
        }
        check($ending===$original,'Liederbuch-Schlusstext verändert');
        $history=storyHistories($story['project'])[0]['publications'][0];
        check(count($history['posts'])===9 && !$history['complete'],'Abweichende Fassung muss als geprüfte unvollständige Übereinstimmung erhalten bleiben');
    }
}
echo runRecovery($dir.'/config.php');
foreach (projects($db) as $entry) check((int)$entry['revision']===2,'Wiederholung ändert Revision');
echo "OK: ".count($batch['ready'])." echte Historien übernommen, Entwürfe erhalten und erneuter Import unverändert".PHP_EOL;
