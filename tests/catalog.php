<?php
declare(strict_types=1);
require __DIR__.'/../server/projects.php';
require __DIR__.'/../server/publish.php';
require __DIR__.'/../server/catalog.php';

/** Prüft eine Testbedingung. Eingabe bool, keine Rückgabe. */
function expect(bool $condition): void {
    if (!$condition) throw new RuntimeException('Katalogtest fehlgeschlagen');
}
$base = sys_get_temp_dir().'/catalog-'.bin2hex(random_bytes(6));
$config = ['private'=>$base.'/private','public'=>$base.'/play','origin'=>'https://example.test'];
directoryFor($config['private']);
$id = str_repeat('a',24);
$old = '<title>07:13 – Noch einmal.</title><p>Veröffentlichter Text</p>';
writeFileAtomic($config['public']."/$id/index.html",$old);
migrateReleases($config);
$catalog = readCatalog($config);
expect($catalog[$id]['slug']==='0713-noch-einmal');
expect(file_get_contents($config['public'].'/named/0713-noch-einmal/index.html')===$old);
expect(file_get_contents($config['public']."/$id/index.html")===$old);
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$db->exec(file_get_contents(__DIR__.'/../server/schema.sql'));
$story = ['version'=>1,'title'=>'Geänderter Titel','start'=>'start','rooms'=>[
    ['id'=>'start','title'=>'Anfang','text'=>'Neuer Entwurf','exits'=>[],'x'=>0,'y'=>0,'ending'=>true]
]];
$db->prepare('INSERT INTO projects(id,title,revision,story) VALUES (?,?,1,?)')->execute([$id,$story['title'],encode($story)]);
expect(!str_contains(file_get_contents($config['public'].'/catalog.html'),'Geänderter'));
$url = publish($db,$config,$id,1)['url'];
expect($url==='https://example.test/spielen/0713-noch-einmal/');
expect(str_contains(file_get_contents($config['public']."/$id/index.html"),'Neuer Entwurf'));
expect(file_get_contents($config['public']."/$id/index.html")===file_get_contents($config['public'].'/named/0713-noch-einmal/index.html'));
$story['title']='07:13 – Noch einmal.';
$second = putProject($db,$story);
publish($db,$config,$second['id'],1);
$third = putProject($db,$story);
publish($db,$config,$third['id'],1);
$entries=readCatalog($config);
expect($entries[$second['id']]['slug']==='0713-noch-einmal-2');
expect($entries[$third['id']]['slug']==='0713-noch-einmal-3');
migrateReleases($config);
expect(readCatalog($config)===$entries);
echo "OK: Bestandsmigration, Snapshot, stabile URLs, gleiche Titel, alte Links, Wiederholung".PHP_EOL;
