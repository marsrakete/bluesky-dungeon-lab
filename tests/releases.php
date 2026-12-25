<?php
declare(strict_types=1);
require __DIR__.'/../server/projects.php';
require __DIR__.'/../server/publish.php';
require __DIR__.'/../server/catalog.php';
require __DIR__.'/../server/releases.php';
require __DIR__.'/../server/project-lifecycle.php';

/** Prüft eine Testbedingung. Eingabe bool und Beschreibung; keine Rückgabe. */
function verifyRelease(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
/** Entfernt den selbst angelegten Testordner rekursiv. Eingabe Ordner; keine Rückgabe. */
function removeReleaseFixture(string $directory): void {
    foreach (new FilesystemIterator($directory) as $entry) {
        if ($entry->isDir()) removeReleaseFixture($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($directory);
}
$root=sys_get_temp_dir().'/dungeon-releases-'.bin2hex(random_bytes(8));
$config=['private'=>$root.'/private','public'=>$root.'/public','origin'=>'https://example.test'];
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec(file_get_contents(__DIR__.'/../server/schema.sql'));
try {
    $story=['version'=>1,'title'=>'Testgeschichte','start'=>'start','rooms'=>[
        ['id'=>'start','title'=>'Anfang','text'=>'Ursprüngliche Fassung','x'=>100,'y'=>100,'exits'=>[],'ending'=>true,
         'image'=>['data'=>'data:image/jpeg;base64,'.base64_encode("\xff\xd8\xfftest"),'alt'=>'Gemeinsames Bild']]
    ]];
    convertStory($story,$config['private'],false);
    $first=putProject($db,$story);
    $second=putProject($db,$story);
    $url=publish($db,$config,$first['id'],1)['url'];
    publish($db,$config,$second['id'],1);
    $initial=publishedReleases($config)[0];
    $id=$first['id'];
    // Nach ID suchen, da die gleichnamigen Einträge dieselbe Sortierung haben dürfen.
    foreach (publishedReleases($config) as $entry) if ($entry['id']===$id) $initial=$entry;
    $story['rooms'][0]['text']='Neu veröffentlicht';
    putProject($db,$story,$id,1);
    publish($db,$config,$id,2);
    $conflict=false;
    try {withdrawRelease($config,$id,$initial['version']);}
    catch (DomainException $error) {$conflict=str_starts_with($error->getMessage(),'Versionskonflikt');}
    verifyRelease($conflict,'Veraltete Fassung zurückgezogen');
    foreach (publishedReleases($config) as $entry) if ($entry['id']===$id) $current=$entry;
    $draft=readProject($db,$id);
    $other=file_get_contents($config['public'].'/named/testgeschichte-2/index.html');
    // Ohne erfolgreiche Sicherung darf nichts öffentlich entfernt werden.
    file_put_contents($config['private'].'/release-backups','blockiert');
    $failed=false;
    try {@withdrawRelease($config,$id,$current['version']);}
    catch (RuntimeException $error) {$failed=true;}
    verifyRelease($failed && is_file($config['public'].'/named/testgeschichte/index.html'),'Sicherungsfehler entfernt Spiel');
    unlink($config['private'].'/release-backups');
    withdrawRelease($config,$id,$current['version']);
    verifyRelease(!is_file($config['public'].'/named/testgeschichte/index.html'),'Lesbare URL bleibt erreichbar');
    verifyRelease(!is_file($config['public'].'/'.$id.'/index.html'),'Alte Snapshot-Datei bleibt erhalten');
    verifyRelease(!str_contains(file_get_contents($config['public'].'/catalog.html'),'href="/spielen/testgeschichte/"'),'Übersicht enthält Spiel');
    verifyRelease(readProject($db,$id)===$draft,'Entwurf verändert');
    verifyRelease(file_get_contents($config['public'].'/named/testgeschichte-2/index.html')===$other,'Andere Spielversion verändert');
    verifyRelease(is_file($config['public'].'/media/'.$story['rooms'][0]['image']['data']),'Gemeinsames Medium gelöscht');
    $backups=glob($config['private'].'/release-backups/*/snapshot-0.html');
    verifyRelease(count($backups)===1 && str_contains(file_get_contents($backups[0]),'Neu veröffentlicht'),'HTML-Sicherung fehlt');
    migrateReleases($config);
    verifyRelease(count(publishedReleases($config))===1,'Migration reaktiviert zurückgezogenes Spiel');
    $third=putProject($db,$story);
    verifyRelease(str_ends_with(publish($db,$config,$third['id'],1)['url'],'/testgeschichte-3/'),'Reservierte URL erneut vergeben');
    verifyRelease(publish($db,$config,$id,2)['url']===$url,'Wiederveröffentlichung ändert URL');
    verifyRelease(count(publishedReleases($config))===3,'Wiederveröffentlichung nicht aktiv');
    changeProject($db,$config,$id,2);
    foreach (publishedReleases($config) as $entry) if ($entry['id']===$id) $orphan=$entry;
    withdrawRelease($config,$id,$orphan['version']);
    verifyRelease(count(publishedReleases($config))===2,'Veröffentlichung ohne Entwurf nicht zurückziehbar');
    echo "OK: Zurückziehen, Versionskonflikt, Sicherung, gemeinsame Medien, unveränderte Entwürfe, URL-Reservierung, Migration und gelöschter Entwurf".PHP_EOL;
} finally {
    if (is_dir($root)) removeReleaseFixture($root);
}
