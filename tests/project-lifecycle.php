<?php
declare(strict_types=1);
require __DIR__.'/../server/projects.php';
require __DIR__.'/../server/project-lifecycle.php';
require __DIR__.'/../server/catalog.php';
require __DIR__.'/../server/publish.php';

/** Prüft eine fachliche Bedingung. Eingabe bool und Meldung; keine Rückgabe, wirft bei Fehler. */
function verifyLifecycle(bool $valid, string $message): void {
    if (!$valid) throw new RuntimeException($message);
}
/** Prüft eine abgewiesene Operation. Eingabe Callback; keine Rückgabe, verlangt einen Versionskonflikt. */
function expectLifecycleConflict(callable $operation): void {
    try { $operation(); }
    catch (DomainException $error) {
        verifyLifecycle(str_starts_with($error->getMessage(),'Versionskonflikt'),'Versionskonflikt erwartet');
        return;
    }
    throw new RuntimeException('Veraltete Operation akzeptiert');
}
/** Entfernt ausschließlich die selbst angelegten Testdateien. Eingabe temporärer Ordner; keine Rückgabe. */
function removeLifecycleFixture(string $directory): void {
    foreach (new FilesystemIterator($directory) as $entry) {
        if ($entry->isDir()) removeLifecycleFixture($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($directory);
}
$root=sys_get_temp_dir().'/dungeon-lifecycle-'.bin2hex(random_bytes(8));
$config=['private'=>$root.'/private','public'=>$root.'/public','origin'=>'https://dungeon.example'];
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec(file_get_contents(__DIR__.'/../server/schema.sql'));
try {
    $story=['version'=>1,'title'=>'Original','start'=>'start','rooms'=>[
        ['id'=>'start','title'=>'Anfang','text'=>'Vorher','x'=>100,'y'=>100,'exits'=>[],'ending'=>true,
         'image'=>['data'=>'data:image/jpeg;base64,'.base64_encode("\xff\xd8\xfftest"),'alt'=>'Originalbild']]
    ]];
    $account='did:plc:lifecycle';
    $key='2222222222222';
    $story['publicationHistory']=['version'=>1,'account'=>$account,'publications'=>[['title'=>'Original','posts'=>[
        ['key'=>$key,'room'=>['title'=>'Anfang'],'record'=>['$type'=>'app.bsky.feed.post','text'=>'Vorher','createdAt'=>'2026-12-23T00:00:00Z']]
    ]]]];
    $stored=$story;
    convertStory($stored,$config['private'],false);
    $saved=putProject($db,$stored);
    $id=$saved['id'];
    $original=readProject($db,$id);
    $release=publish($db,$config,$id,1);
    $slug=basename(rtrim($release['url'],'/'));
    $html=file_get_contents($config['public'].'/named/'.$slug.'/index.html');
    $catalog=file_get_contents($config['private'].'/releases.json');
    $replacement=['version'=>1,'title'=>'Ersetzt','start'=>'neu','rooms'=>[
        ['id'=>'neu','title'=>'Neu','text'=>'Nachher','x'=>300,'y'=>200,'exits'=>[['label'=>'Weiter','to'=>'ende']]],
        ['id'=>'ende','title'=>'Ende','text'=>'Fertig','x'=>500,'y'=>200,'exits'=>[],'ending'=>true]
    ]];
    $updated=changeProject($db,$config,$id,1,$replacement);
    verifyLifecycle($updated['id']===$id && $updated['revision']===2,'ID oder Revision falsch');
    $loaded=readProject($db,$id);
    verifyLifecycle($loaded['project']['rooms']===$replacement['rooms'] && $loaded['project']['start']==='neu','Szenen nicht vollständig ersetzt');
    verifyLifecycle(storyHistories($loaded['project'])===storyHistories($original['project']),'Historie verloren');
    $backup=json_decode(file_get_contents($config['private'].'/project-backups/'.$updated['backup']),true);
    verifyLifecycle($backup['project']===$original['project'] && $backup['revision']===1,'Sicherung unvollständig');
    $export=$backup['project'];
    convertStory($export,$config['private'],true);
    verifyLifecycle($export['rooms'][0]['image']['data']===$story['rooms'][0]['image']['data'],'Gesicherte Medien fehlen');
    expectLifecycleConflict(fn()=>changeProject($db,$config,$id,1,$replacement));
    expectLifecycleConflict(fn()=>changeProject($db,$config,$id,1));
    verifyLifecycle(count(glob($config['private'].'/project-backups/*.json'))===1,'Konflikt erzeugt Sicherung');
    // Ein fehlgeschlagenes Backup muss auch die Datenbankänderung zurücknehmen.
    $blocked=['private'=>$root.'/blocked'];
    directoryFor($blocked['private']);
    file_put_contents($blocked['private'].'/project-backups','Keine Ordneranlage möglich');
    $failed=false;
    try { @changeProject($db,$blocked,$id,2,$replacement); }
    catch (RuntimeException $error) { $failed=true; }
    verifyLifecycle($failed && readProject($db,$id)['revision']===2,'Backupfehler lässt Ersetzung stehen');
    $failed=false;
    try { @changeProject($db,$blocked,$id,2); }
    catch (RuntimeException $error) { $failed=true; }
    verifyLifecycle($failed && readProject($db,$id)['revision']===2,'Backupfehler lässt Löschung stehen');
    $removed=changeProject($db,$config,$id,2);
    verifyLifecycle($removed['deleted'] && projects($db)===[],'Entwurf nicht gelöscht');
    $backup=json_decode(file_get_contents($config['private'].'/project-backups/'.$removed['backup']),true);
    verifyLifecycle($backup['project']===$loaded['project'],'Gelöschter Entwurf nicht gesichert');
    expectLifecycleConflict(fn()=>putProject($db,$replacement,$id,2));
    expectLifecycleConflict(fn()=>changeProject($db,$config,$id,2));
    verifyLifecycle(file_get_contents($config['public'].'/named/'.$slug.'/index.html')===$html,'Spiel verändert');
    verifyLifecycle(file_get_contents($config['private'].'/releases.json')===$catalog,'Katalog verändert');
    verifyLifecycle(is_file($config['public'].'/media/'.$original['project']['rooms'][0]['image']['data']),'Öffentliches Medium gelöscht');
    echo "OK: Ersetzen, vollständige Sicherung, Historien, Konflikte, Backupfehler-Rollback, Löschen, alte Saves und unabhängige Veröffentlichung".PHP_EOL;
} finally {
    if (is_dir($root)) removeLifecycleFixture($root);
}
