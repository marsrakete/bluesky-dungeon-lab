<?php
declare(strict_types=1);

/** Rendert öffentliche Vorschau-Metadaten. Eingabe Konfiguration, Titel und kanonische URL. Rückgabe HTML. */
function socialMetadata(array $config, string $title, string $url): string {
    $version=substr(hash_file('sha256',dirname(__DIR__).'/og-dungeon.jpg'),0,12);
    $image=$config['origin'].'/og-dungeon.jpg?v='.$version;
    $description='Interaktive Spielgeschichten entdecken und den eigenen Weg wählen.';
    if ($url!==$config['origin'].'/spielen/') $description='„'.$title.'“ – eine interaktive Spielgeschichte. Wähle deinen Weg.';
    ob_start();
    try {
        require __DIR__.'/social-meta.php';
        return ob_get_contents();
    } finally {ob_end_clean();}
}

/** Ergänzt oder ersetzt den eigenen Metadatenblock in veröffentlichtem HTML. Eingabe HTML, Konfiguration und URL. Rückgabe HTML. */
function addSocialMetadata(string $html, array $config, string $url): string {
    check(preg_match('~<title>(.*?)</title>~s',$html,$match)===1,'Veröffentlichter Titel fehlt');
    $title=html_entity_decode($match[1],ENT_QUOTES|ENT_HTML5,'UTF-8');
    $html=preg_replace('~<!-- dungeon-social -->.*?<!-- /dungeon-social -->\s*~s','',$html);
    $position=strpos($html,'<title>');
    return substr($html,0,$position).socialMetadata($config,$title,$url).substr($html,$position);
}

/** Ergänzt bestehende öffentliche Fassungen ohne Zugriff auf Entwürfe. Eingabe Konfiguration, Rückgabe Anzahl und Sicherungspfad. */
function refreshSocialMetadata(array $config): array {
    $lock=fopen($config['private'].'/publish.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Sperre fehlt');
    try {
        $targets=['catalog.html'=>$config['origin'].'/spielen/'];
        foreach (readCatalog($config) as $id=>$entry) {
            check(preg_match('/^[a-f0-9]{24}$/D',$id)===1 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$entry['slug'])===1);
            $url=$config['origin'].'/spielen/'.$entry['slug'].'/';
            $targets['named/'.$entry['slug'].'/index.html']=$url;
            $targets[$id.'/index.html']=$url;
        }
        $backup=$config['private'].'/social-backup-'.bin2hex(random_bytes(6));
        $count=0;
        foreach ($targets as $relative=>$url) {
            $file=$config['public'].'/'.$relative;
            if (!is_file($file)) continue;
            $html=file_get_contents($file);
            $updated=addSocialMetadata($html,$config,$url);
            if ($updated===$html) continue;
            writeFileAtomic($backup.'/'.$relative,$html);
            writeFileAtomic($file,$updated);
            $count++;
        }
        return ['updated'=>$count,'backup'=>$backup];
    } finally {fclose($lock);}
}
