<?php
declare(strict_types=1);

/** Liest die beiden HTML-Fassungen einer Veröffentlichung. Eingabe Konfiguration, ID und Katalogeintrag; Rückgabe Dateipfade mit Inhalt oder null bei fehlender Datei. */
function releaseFiles(array $config, string $id, array $entry): array {
    check(preg_match('/^[a-f0-9]{24}$/D',$id) === 1);
    check(preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$entry['slug']) === 1);
    $files=[];
    foreach ([$config['public'].'/named/'.$entry['slug'].'/index.html',$config['public'].'/'.$id.'/index.html'] as $path) {
        $files[$path]=null;
        if (is_file($path)) {
            $bytes=file_get_contents($path);
            if ($bytes===false) throw new RuntimeException('Spielversion nicht lesbar');
            $files[$path]=$bytes;
        }
    }
    return $files;
}

/** Ermittelt den Versionsstand einer veröffentlichten Fassung. Eingabe Katalogeintrag und HTML-Dateien; Rückgabe SHA-256 als String. */
function releaseVersion(array $entry, array $files): string {
    return hash('sha256',encode($entry).encode(array_values($files)));
}

/** Listet aktive Spielversionen unabhängig von vorhandenen Entwürfen. Eingabe Konfiguration; Rückgabe Metadaten mit URL und Versionsstand. */
function publishedReleases(array $config): array {
    directoryFor($config['private']);
    $lock=fopen($config['private'].'/publish.lock','c');
    if (!$lock || !flock($lock,LOCK_SH)) throw new RuntimeException('Veröffentlichungssperre fehlt');
    try {
        $result=[];
        foreach (readCatalog($config) as $id=>$entry) {
            if (!activeRelease($entry)) continue;
            $files=releaseFiles($config,$id,$entry);
            $publishedAt=null;
            foreach (array_keys($files) as $path) {
                if (is_file($path)) {$publishedAt=gmdate(DATE_ATOM,filemtime($path));break;}
            }
            $result[]=['id'=>$id,'title'=>$entry['title'],'url'=>$config['origin'].'/spielen/'.$entry['slug'].'/',
                'publishedAt'=>$publishedAt,'version'=>releaseVersion($entry,$files)];
        }
        usort($result,'compareReleaseTitles');
        return $result;
    } finally {fclose($lock);}
}

/** Zieht exakt die bestätigte HTML-Fassung unter Sperre zurück. Eingabe Konfiguration, Projekt-ID und angezeigte Veröffentlichungsversion; Rückgabe ID und bisherige URL. Entwürfe und Medien bleiben erhalten. */
function withdrawRelease(array $config, string $id, string $version): array {
    check(preg_match('/^[a-f0-9]{24}$/D',$id) === 1 && preg_match('/^[a-f0-9]{64}$/D',$version) === 1);
    directoryFor($config['private']);
    $lock=fopen($config['private'].'/publish.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Veröffentlichungssperre fehlt');
    try {
        $catalog=readCatalog($config);
        check(isset($catalog[$id]) && activeRelease($catalog[$id]),'Versionskonflikt. Veröffentlichung neu laden.');
        $entry=$catalog[$id];
        $files=releaseFiles($config,$id,$entry);
        check(hash_equals(releaseVersion($entry,$files),$version),'Versionskonflikt. Veröffentlichung wurde inzwischen geändert. Bitte neu laden.');
        $backup=$config['private'].'/release-backups/'.$id.'-'.bin2hex(random_bytes(12));
        writeFileAtomic($backup.'/release.json',encode(['id'=>$id,'entry'=>$entry,'savedAt'=>gmdate('c')]));
        $number=0;
        foreach ($files as $bytes) {
            if ($bytes!==null) writeFileAtomic($backup.'/snapshot-'.$number.'.html',$bytes);
            $number++;
        }
        $catalog[$id]['withdrawn']=true;
        try {
            foreach ($files as $path=>$bytes) {
                if ($bytes!==null && !unlink($path)) throw new RuntimeException('Spielversion konnte nicht entfernt werden');
            }
            saveCatalog($config,$catalog);
        } catch (Throwable $error) {
            foreach ($files as $path=>$bytes) {
                if ($bytes!==null) writeFileAtomic($path,$bytes);
            }
            unset($catalog[$id]['withdrawn']);
            saveCatalog($config,$catalog);
            throw $error;
        }
        return ['id'=>$id,'url'=>$config['origin'].'/spielen/'.$entry['slug'].'/','withdrawn'=>true];
    } finally {fclose($lock);}
}
