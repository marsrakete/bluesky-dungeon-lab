<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/projects.php';

/** Ermittelt den Szenengraphen ohne Layout, Medien und Historie. Eingabe Projekt, Rückgabe normalisierte Struktur. */
function correctionGraph(array $story): array {
    $rooms=[];
    foreach ($story['rooms'] as $room) {
        $room['ending']=$room['ending'] ?? false;
        $rooms[]=array_intersect_key($room,array_flip(['id','title','text','exits','ending']));
    }
    return canonicalValue(['title'=>$story['title'],'start'=>$story['start'],'rooms'=>$rooms]);
}

/** Wendet explizite Textkorrekturen mit Vorbedingung auf ein Projekt an. Eingabe gespeichertes Projekt und Korrekturdatei. Rückgabe Projekt mit Historie. */
function correctProjectHistory(array $story, array $patch): array {
    $ids=[];
    foreach ($patch['changes'] as $change) {
        check(!isset($ids[$change['id']]),'Doppelte Szenenkorrektur');
        $found=false;
        foreach ($story['rooms'] as &$room) {
            if ($room['id']!==$change['id']) continue;
            $found=true;
            check($room['text']===$change['before'] || $room['text']===$change['after'],'Szene wurde anderweitig bearbeitet: '.$change['id']);
            $room['text']=$change['after'];
        }
        unset($room);
        check($found,'Szene fehlt: '.$change['id']);
        $ids[$change['id']]=true;
    }
    check(correctionGraph($story)===correctionGraph($patch['reference']),'Szenengraph weicht ab. Bitte aktuellen Entwurf prüfen.');
    $story['publicationHistories']=mergeStoryHistories(['publicationHistory'=>$patch['history']],$story);
    return $story;
}

check(isset($argv[1],$argv[2]),'Konfiguration und Korrekturdatei erforderlich');
$config=require $argv[1];
$db=database($config);
$patch=json_decode(file_get_contents($argv[2]),true,512,JSON_THROW_ON_ERROR);
$apply=in_array('--apply',$argv,true);
$db->beginTransaction();
try {
    $matches=[];
    foreach (projects($db) as $entry) {
        $stored=readProject($db,$entry['id']);
        if (storyFingerprint($stored['project'],true)===storyFingerprint($patch['reference'],true)) $matches[]=$stored;
    }
    check(count($matches)===1,'Genau ein passendes zentrales Projekt erforderlich. Gefunden: '.count($matches));
    $stored=$matches[0];
    $updated=correctProjectHistory($stored['project'],$patch);
    if (canonicalValue($updated)===canonicalValue($stored['project'])) echo "Himmelskarten: Texte und Historie bereits aktuell.".PHP_EOL;
    elseif (!$apply) echo "Himmelskarten: Textkorrekturen und Historienübernahme geprüft, bereit zur Übernahme.".PHP_EOL;
    else {
        $result=putProject($db,$updated,$stored['id'],$stored['revision']);
        echo "Himmelskarten: Texte korrigiert und Historie zentral gespeichert. Revision ".$result['revision'].PHP_EOL;
    }
    if ($apply) $db->commit();
    else $db->rollBack();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR,$e->getMessage().PHP_EOL);
    exit(1);
}
