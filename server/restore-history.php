<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/projects.php';

/** Ermittelt den Vergleichswert des Szenengraphen ohne Layout oder Medien. Eingabe Projekt, Rückgabe SHA-256. */
function recoveryStoryFingerprint(array $story): string {
    $rooms=[];
    foreach ($story['rooms'] as $room) {
        $room['ending']=$room['ending'] ?? false;
        $rooms[]=array_intersect_key($room,array_flip(['id','title','text','exits','ending']));
    }
    return hash('sha256',encode(canonicalValue(['title'=>$story['title'],'start'=>$story['start'],'rooms'=>$rooms])));
}
check(isset($argv[1],$argv[2]),'Konfiguration und Wiederherstellungsdatei erforderlich');
$config=require $argv[1];
$db=database($config);
$batch=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
$apply=in_array('--apply',$argv,true);
foreach ($batch['ready'] as $entry) {
    if (isset($entry['confirmedDifference'])) echo $entry['title']." · ".$entry['confirmedDifference'].PHP_EOL;
    $matches=[];
    foreach (projects($db) as $project) {
        $stored=readProject($db,$project['id']);
        if (recoveryStoryFingerprint($stored['project'])===recoveryStoryFingerprint($entry['reference'])) $matches[]=$stored;
    }
    if (count($matches)!==1) {
        echo $entry['title']." · Prüfung erforderlich, ".count($matches)." passende Projekte".PHP_EOL;
        continue;
    }
    $stored=$matches[0];
    $merged=mergeStoryHistories(['publicationHistory'=>$entry['history']],$stored['project']);
    if (encode(canonicalValue($merged))===encode(canonicalValue(storyHistories($stored['project'])))) {
        echo $entry['title']." · Historie bereits vorhanden".PHP_EOL;
        continue;
    }
    if ($apply) {
        $stored['project']['publicationHistories']=$merged;
        putProject($db,$stored['project'],$stored['id'],$stored['revision']);
        echo $entry['title']." · Historie zentral gespeichert".PHP_EOL;
    } else echo $entry['title']." · eindeutige Zuordnung, Import möglich".PHP_EOL;
}
foreach ($batch['review'] as $entry) echo $entry['title']." · manuelle Prüfung · ".$entry['reason'].PHP_EOL;
