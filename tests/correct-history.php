<?php
declare(strict_types=1);
require __DIR__.'/../server/projects.php';
$patch=json_decode(file_get_contents(__DIR__.'/../himmelskarten-korrektur.json'),true);
$story=json_decode(file_get_contents(__DIR__.'/../Spielgeschichten/Himmelskarten-Quiz.json'),true);
foreach ($patch['changes'] as $change) {
    foreach ($story['rooms'] as &$room) {
        if ($room['id']===$change['id']) $room['text']=$change['before'];
    }
    unset($room);
}
$dir=sys_get_temp_dir().'/quiz-test-'.bin2hex(random_bytes(6));
directoryFor($dir);
$config=['dsn'=>'sqlite:'.$dir.'/db','private'=>$dir.'/assets'];
$db=database($config);
$db->exec(file_get_contents(__DIR__.'/../server/schema.sql'));
convertStory($story,$config['private'],false);
$original=$story;
$entry=putProject($db,$story);
file_put_contents($dir.'/config.php','<?php return '.var_export($config,true).';');

/** Führt die Korrektur im Unterprozess aus. Eingabe Konfigurationsdatei und Schreibmodus, Rückgabe Exitcode. */
function runQuizCorrection(string $config, bool $apply): int {
    $cmd=[PHP_BINARY,__DIR__.'/../server/correct-history.php',$config,__DIR__.'/../himmelskarten-korrektur.json'];
    if ($apply) $cmd[]='--apply';
    $process=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    echo stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);
    return proc_close($process);
}
check(runQuizCorrection($dir.'/config.php',false)===0);
check(readProject($db,$entry['id'])['revision']===1,'Analyse verändert Projekt');
check(runQuizCorrection($dir.'/config.php',true)===0);
$after=readProject($db,$entry['id']);
check($after['revision']===2);
check(count($after['project']['publicationHistories'][0]['publications'][0]['posts'])===13);
$clean=$after['project'];
unset($clean['publicationHistories']);
foreach ($patch['changes'] as $change) {
    foreach ($clean['rooms'] as &$room) {
        if ($room['id']===$change['id']) $room['text']=$change['before'];
    }
    unset($room);
}
check($clean===$original,'Andere Felder verändert');
check(runQuizCorrection($dir.'/config.php',true)===0);
check(readProject($db,$entry['id'])['revision']===2,'Wiederholung erhöht Revision');
$conflict=$after['project'];
$conflict['rooms'][0]['text']='Unabhängige Änderung';
putProject($db,$conflict,$entry['id'],2);
check(runQuizCorrection($dir.'/config.php',true)!==0,'Unabhängige Änderung wurde nicht erkannt');
check(readProject($db,$entry['id'])['project']===$conflict,'Konflikt verändert Entwurf');
echo "OK: Analyse, gezielte Textänderung, 13 Belege, unveränderte Medien/Ausgänge, Wiederholung, Konfliktschutz".PHP_EOL;
