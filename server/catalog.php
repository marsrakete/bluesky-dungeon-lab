<?php
declare(strict_types=1);

/** Liest den Veröffentlichungskatalog aus der privaten Ablage. Eingabe Konfiguration, Rückgabe Zuordnung nach Projekt-ID. */
function readCatalog(array $config): array {
    $file = $config['private'].'/releases.json';
    if (!is_file($file)) return [];
    return json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
}

/** Bildet einen lesbaren URL-Namen aus einem Titel. Eingabe Titel, Rückgabe ASCII-Name. */
function gameSlug(string $title): string {
    $title = strtr($title,['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue','ß'=>'ss']);
    $title = preg_replace('/(?<=\d):(?=\d)/u','',$title);
    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','-',$title),'-'));
    $slug = trim(substr($slug,0,80),'-');
    if ($slug === '' || in_array($slug,['media','index','catalog'],true)) $slug = 'geschichte';
    return $slug;
}

/** Ermittelt den stabilen Namen einer Veröffentlichung. Eingabe Katalog, ID und Titel. Rückgabe URL-Name. */
function releaseSlug(array $catalog, string $id, string $title): string {
    $slug = $catalog[$id]['slug'] ?? '';
    if ($slug === '') {
        $base = gameSlug($title);
        $slug = $base;
        $used = array_column($catalog,'slug');
        $number = 2;
        while (in_array($slug,$used,true)) {
            $slug = $base.'-'.$number;
            $number++;
        }
    }
    return $slug;
}

/** Registriert eine HTML-Fassung unter einem stabilen, eindeutigen Namen. Eingabe Konfiguration, Katalog, ID, Titel und HTML. Rückgabe ergänzter Katalog. */
function registerRelease(array $config, array $catalog, string $id, string $title, string $html): array {
    $slug=releaseSlug($catalog,$id,$title);
    writeFileAtomic($config['public'].'/named/'.$slug.'/index.html',$html);
    $catalog[$id] = ['title'=>$title,'slug'=>$slug];
    return $catalog;
}

/** Speichert Katalog und öffentliche Übersicht. Eingabe Konfiguration und Katalog, keine Rückgabe. */
function saveCatalog(array $config, array $catalog): void {
    writeFileAtomic($config['private'].'/releases.json',encode($catalog));
    $entries = array_values(array_filter($catalog,'activeRelease'));
    usort($entries,'compareReleaseTitles');
    ob_start();
    try {
        require __DIR__.'/catalog-page.php';
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    writeFileAtomic($config['public'].'/catalog.html',$html);
}

/** Erkennt öffentlich freigegebene Katalogeinträge. Eingabe Eintrag; Rückgabe bool. */
function activeRelease(array $entry): bool {
    return empty($entry['withdrawn']);
}

/** Vergleicht zwei Katalogeinträge nach Titel. Rückgabe Vergleichszahl. */
function compareReleaseTitles(array $first, array $second): int {
    return strnatcasecmp($first['title'],$second['title']);
}

/** Übernimmt vorhandene veröffentlichte HTML-Dateien ohne Zugriff auf Entwürfe. Eingabe Konfiguration, keine Rückgabe. */
function migrateReleases(array $config): void {
    $lock = fopen($config['private'].'/publish.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Sperre fehlt');
    try {
        $catalog = readCatalog($config);
        foreach (glob($config['public'].'/*/index.html') as $file) {
            $id = basename(dirname($file));
            if (!preg_match('/^[a-f0-9]{24}$/D',$id)) continue;
            $html = file_get_contents($file);
            check(preg_match('~<title>(.*?)</title>~s',$html,$match) === 1,'Titel fehlt');
            $title = html_entity_decode($match[1],ENT_QUOTES|ENT_HTML5,'UTF-8');
            $catalog = registerRelease($config,$catalog,$id,$title,$html);
        }
        saveCatalog($config,$catalog);
    } finally {
        fclose($lock);
    }
}
