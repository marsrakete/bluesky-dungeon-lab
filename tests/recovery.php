<?php
declare(strict_types=1);
require __DIR__.'/../server/projects.php';
require __DIR__.'/../server/recovery.php';

/** Prüft eine Wiederherstellungsbedingung. Eingabe bool und Meldung; keine Rückgabe. */
function verifyRecovery(bool $valid, string $message): void {
    if (!$valid) throw new RuntimeException($message);
}
/** Entfernt nur die eigenen temporären Testdaten. Eingabe Ordner; keine Rückgabe. */
function removeRecoveryFixture(string $directory): void {
    foreach (new FilesystemIterator($directory) as $entry) {
        if ($entry->isDir()) removeRecoveryFixture($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($directory);
}
$root=sys_get_temp_dir().'/dungeon-recovery-'.bin2hex(random_bytes(8));
$config=['private'=>$root];
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec(file_get_contents(__DIR__.'/../server/schema.sql'));
$browser=['version'=>1,'title'=>'Ursprüngliches Projekt','start'=>'start','rooms'=>[
    ['id'=>'start','title'=>'Anfang','text'=>'Gleich','x'=>100,'y'=>100,'exits'=>[['label'=>'Weiter','to'=>'ende']],
     'image'=>['data'=>'data:image/jpeg;base64,'.base64_encode("\xff\xd8\xfftest"),'alt'=>'Originalbild']],
    ['id'=>'ende','title'=>'Ende','text'=>'Fertig','x'=>300,'y'=>100,'exits'=>[],'ending'=>true]
]];
try {
    $stored=$browser;
    convertStory($stored,$root,false);
    $source=putProject($db,$stored);
    $sourceId=$source['id'];
    $actor=str_repeat('a',32);
    $same=$browser;
    $same['rooms'][0]['image']['assetId']='browser-cache-only';
    $same['localBinding']=['id'=>$sourceId,'revision'=>1,'pending'=>true];
    verifyRecovery(preserveBrowserProject($db,$config,$same,$sourceId,$actor)['recovery']===null,'Identischer Stand erzeugt Kopie');
    $browser['rooms'][0]['text']='Lokale Änderung';
    patchScene($db,['id'=>$sourceId,'revision'=>1,'sceneId'=>'start','changes'=>['text'=>'Serveränderung']]);
    $server=readProject($db,$sourceId);
    $saved=preserveBrowserProject($db,$config,$browser,$sourceId,$actor)['recovery'];
    verifyRecovery($saved['id']!==$sourceId && $saved['revision']===1,'Keine eigenständige Wiederherstellung');
    verifyRecovery(str_contains($saved['title'],'Wiederherstellung vom'),'Name fehlt');
    $copy=readProject($db,$saved['id'])['project'];
    verifyRecovery($copy['rooms'][0]['text']==='Lokale Änderung' && $copy['rooms'][0]['exits']===$browser['rooms'][0]['exits'],'Inhalt oder Ausgänge verloren');
    verifyRecovery(readProject($db,$sourceId)===$server,'Serverstand überschrieben');
    $export=$copy;
    convertStory($export,$root,true);
    verifyRecovery($export['rooms'][0]['image']['data']===$browser['rooms'][0]['image']['data'],'Medien fehlen');
    $retry=preserveBrowserProject($db,$config,$browser,$sourceId,$actor);
    verifyRecovery($retry['recovery']['id']===$saved['id'] && count(projects($db))===2,'Wiederholung erzeugt Duplikat');
    patchScene($db,['id'=>$saved['id'],'revision'=>1,'sceneId'=>'start','changes'=>['text'=>'Sicherung weiterbearbeitet']]);
    $fresh=preserveBrowserProject($db,$config,$browser,$sourceId,$actor)['recovery'];
    verifyRecovery($fresh['id']!==$saved['id'],'Geänderte Sicherung fälschlich wiederverwendet');
    $renamed=readProject($db,$fresh['id'])['project'];
    $renamed['title']='Manuell umbenannte Sicherung';
    putProject($db,$renamed,$fresh['id'],1);
    $afterRename=preserveBrowserProject($db,$config,$browser,$sourceId,$actor)['recovery'];
    verifyRecovery($afterRename['id']!==$fresh['id'],'Umbenannte Sicherung fälschlich wiederverwendet');
    $db->prepare('DELETE FROM projects WHERE id=?')->execute([$sourceId]);
    $browser['rooms'][0]['text']='Stand eines gelöschten Projekts';
    $deleted=preserveBrowserProject($db,$config,$browser,$sourceId,$actor)['recovery'];
    verifyRecovery(readProject($db,$deleted['id'])['project']['rooms'][0]['text']===$browser['rooms'][0]['text'],'Gelöschte Quelle blockiert Sicherung');
    $unbound=preserveBrowserProject($db,$config,$browser,null,$actor)['recovery'];
    verifyRecovery($unbound['id']!==$deleted['id'],'Ungebundener Entwurf nicht gesichert');
    echo "OK: Inhaltsvergleich, Cache-IDs, Konflikt, eigenständige Sicherung, Medien/Ausgänge, Wiederholung, bearbeitete Sicherung und gelöschte Quelle".PHP_EOL;
} finally {if (is_dir($root)) removeRecoveryFixture($root);}
