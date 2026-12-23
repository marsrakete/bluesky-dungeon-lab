<?php
declare(strict_types=1);
require __DIR__.'/../server/projects.php';

/** Prüft eine Importbedingung. Eingabe bool und Fehlermeldung, keine Rückgabe. */
function verifyImport(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$dir = sys_get_temp_dir().'/import-test-'.bin2hex(random_bytes(6));
$config=['private'=>$dir];
$db = new PDO('sqlite::memory:',null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec(file_get_contents(__DIR__.'/../server/schema.sql'));
$files=glob(__DIR__.'/../Spielgeschichten/*.json');
foreach ($files as $file) {
    $story=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    $first=importProject($db,$config,$story);
    $again=importProject($db,$config,$story);
    verifyImport($first['id']===$again['id'] && $again['revision']===1,'Doppelimport');
    if ($story['title']==='Unter dem alten Observatorium') {
        $stored=readProject($db,$first['id'])['project'];
        $plans=storyHistories($stored)[0]['publications'];
        verifyImport(count($plans)===3,'Drei vorhandene Observatorium-Historien erwartet');
        $removed=0;
        foreach ($plans as $plan) {
            if (!empty($plan['removalComplete'])) $removed++;
        }
        verifyImport($removed===2,'Zwei historische Löschmarkierungen müssen erhalten bleiben');
    }
    echo basename($file).' · '.count($story['rooms']).' Szenen · '.$again['status'].PHP_EOL;
}
verifyImport(count(projects($db))===count($files),'Jede unterschiedliche Projektdatei muss genau einmal vorhanden sein');
$story=json_decode(file_get_contents(__DIR__.'/../Spielgeschichten/0713-Kurzfassung.json'),true);
$id=importProject($db,$config,$story)['id'];
$account='did:plc:testaccount';
$key='2222222222222';
$plan=['title'=>$story['title'],'posts'=>[['key'=>$key,'room'=>['title'=>'Start'],
    'record'=>['$type'=>'app.bsky.feed.post','text'=>'Hallo','createdAt'=>'2026-12-22T00:00:00Z'],
    'receipt'=>['uri'=>"at://$account/app.bsky.feed.post/$key",'account'=>$account,'cid'=>'test-cid']]]];
$story['publicationHistory']=['version'=>1,'account'=>$account,'publications'=>[$plan]];
$with=importProject($db,$config,$story);
verifyImport($with['id']===$id && $with['revision']===2,'Historie am vorhandenen Projekt ergänzen');
$again=importProject($db,$config,$story);
verifyImport($again['revision']===2,'Historie doppelt importiert');
$stored=readProject($db,$id);
verifyImport($stored['project']['publicationHistories'][0]['publications'][0]['posts'][0]['receipt']['cid']==='test-cid','Beleg fehlt');
patchScene($db,['id'=>$id,'revision'=>2,'sceneId'=>'start','changes'=>['text'=>'MCP Änderung']]);
verifyImport(readProject($db,$id)['project']['publicationHistories']===$stored['project']['publicationHistories'],'MCP verliert Historie');
$conflict=false;
try { importProject($db,$config,$story); } catch (DomainException $e) { $conflict=true; }
verifyImport($conflict,'Abweichenden Entwurf nicht überschreiben');
$bad=$story;
$bad['publicationHistory']['publications'][0]['posts'][0]['receipt']['account']='did:plc:other';
$rejected=false;
try { importProject($db,$config,$bad); } catch (DomainException $e) { $rejected=true; }
verifyImport($rejected,'Falsches Konto muss abgewiesen werden');
echo "OK: Historie, Belege, Wiederholung, Konflikte, MCP und Kontoprüfung".PHP_EOL;
