<?php
declare(strict_types=1);
require_once __DIR__.'/history.php';

/** Öffnet die konfigurierte Datenbank. Parameter Konfiguration, Rückgabe PDO. */
function database(array $config): PDO {
    return new PDO($config['dsn'], $config['dbUser'] ?? null, $config['dbPassword'] ?? null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}

/** Prüft eine Bedingung, wirft bei Fehler eine fachliche Ausnahme. Eingabe bool und Meldung, keine Rückgabe. */
function check(bool $valid, string $message = 'Ungültige Eingabe'): void {
    if (!$valid) throw new DomainException($message);
}

/** Kodiert beliebige JSON-Daten als UTF-8-String. */
function encode(mixed $value): string {
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Prüft, ob die optionale Projektzeitmigration vorhanden ist. Eingabe PDO; Rückgabe bool. */
function projectDatesAvailable(PDO $db): bool {
    try {$db->query('SELECT created_at,updated_at FROM projects LIMIT 0');return true;}
    catch (PDOException) {return false;}
}

/** Prüft Titel, Szenen und Verweise eines Projekts. Keine Rückgabe. */
function validateStory(array $p): void {
    check(($p['version'] ?? null) === 1 && is_string($p['title'] ?? null)
        && is_array($p['rooms'] ?? null) && array_is_list($p['rooms']) && $p['rooms'] !== []);
    $ids = [];
    foreach ($p['rooms'] as $r) {
        check(is_string($r['id'] ?? null) && $r['id'] !== '' && !isset($ids[$r['id']])
            && is_string($r['title'] ?? null) && is_string($r['text'] ?? null)
            && is_array($r['exits'] ?? null) && array_is_list($r['exits'])
            && (!array_key_exists('ending',$r) || is_bool($r['ending'])), 'Szene ungültig');
        foreach (['x','y'] as $key) {
            $n = $r[$key] ?? null;
            check((is_int($n) || is_float($n)) && $n >= 0 && $n <= 5000);
        }
        $ids[$r['id']] = true;
        $mode = $r['imageMode'] ?? 'single';
        check(in_array($mode, ['single','gallery','video'], true));
        if ($mode === 'video') check(isset($r['video']), 'Video fehlt');
        if (isset($r['galleryImages'])) check(is_array($r['galleryImages']) && array_is_list($r['galleryImages']) && count($r['galleryImages']) <= 10);
    }
    check(is_string($p['start'] ?? null) && isset($ids[$p['start']]), 'Start fehlt');
    foreach ($p['rooms'] as $r) {
        foreach ($r['exits'] as $e) {
            check(is_string($e['label'] ?? null) && is_string($e['to'] ?? null)
                && isset($ids[$e['to']]), 'Ausgang ungültig');
        }
    }
}

/** Legt ein Verzeichnis unter dem angegebenen Pfad an. Keine Rückgabe. */
function directoryFor(string $path): void {
    if (!is_dir($path) && !mkdir($path, 0750, true) && !is_dir($path)) throw new RuntimeException('Verzeichnis fehlt');
}

/** Tauscht eine Datei atomar aus. Eingabe Pfad und Inhalt, keine Rückgabe. */
function writeFileAtomic(string $path, string $bytes): void {
    directoryFor(dirname($path));
    $temp = $path . '.' . bin2hex(random_bytes(12)) . '.tmp';
    if (file_put_contents($temp, $bytes) !== strlen($bytes) || !rename($temp, $path)) {
        if (is_file($temp)) unlink($temp);
        throw new RuntimeException('Datei nicht gespeichert');
    }
}

/** Lagert Data-URLs aus oder lädt sie zurück. Eingabe Medium, Typ, Ordner und Richtung. Ändert Medium per Referenz, keine Rückgabe. */
function convertAsset(array &$asset, bool $video, string $dir, bool $load): void {
    $prefix = 'data:image/jpeg;base64,';
    $suffix = '.jpg';
    if ($video) {
        $prefix = 'data:video/mp4;base64,';
        $suffix = '.mp4';
    }
    $data = $asset['data'] ?? null;
    check(is_string($data) && is_string($asset['alt'] ?? null), 'Medium unvollständig');
    if ($load) {
        check(preg_match('/^[a-f0-9]{64}\.(jpg|mp4)$/D', $data) === 1);
        $bytes = file_get_contents("$dir/$data");
        if ($bytes === false) throw new RuntimeException('Medium fehlt');
        $asset['data'] = $prefix . base64_encode($bytes);
        return;
    }
    check(str_starts_with($data, $prefix), 'Medientyp ungültig');
    $bytes = base64_decode(substr($data, strlen($prefix)), true);
    check($bytes !== false && strlen($bytes) <= 50000000);
    if ($video) check(substr($bytes, 4, 4) === 'ftyp', 'MP4 ungültig');
    else check(str_starts_with($bytes, "\xff\xd8\xff"), 'JPEG ungültig');
    $name = hash('sha256', $bytes) . $suffix;
    if (!is_file("$dir/$name")) writeFileAtomic("$dir/$name", $bytes);
    $asset['data'] = $name;
}

/** Wandelt alle Medien eines Projekts im Speicher um. Parameter Projekt, Ordner, Laderichtung. Keine Rückgabe. */
function convertStory(array &$story, string $dir, bool $load): void {
    foreach ($story['rooms'] as &$room) {
        foreach (['image','video'] as $key) {
            if (isset($room[$key])) convertAsset($room[$key], $key === 'video', $dir, $load);
        }
        foreach (array_keys($room['galleryImages'] ?? []) as $i) {
            convertAsset($room['galleryImages'][$i], false, $dir, $load);
        }
    }
}

/** Liest Projektmetadaten aus PDO. Rückgabe Liste ohne Medienbytes. */
function projects(PDO $db): array {
    $hasProjectDates=projectDatesAvailable($db);
    if ($hasProjectDates) $entries=$db->query('SELECT id,title,revision,story,created_at,updated_at FROM projects ORDER BY title,id')->fetchAll();
    else $entries=$db->query('SELECT id,title,revision,story FROM projects ORDER BY title,id')->fetchAll();
    foreach ($entries as &$entry) {
        $story=json_decode($entry['story'],true,512,JSON_THROW_ON_ERROR);
        $entry['scenes']=count($story['rooms']);
        $entry['createdAt']=null;
        $entry['updatedAt']=null;
        if ($hasProjectDates) {
            $entry['createdAt']=$entry['created_at'];
            $entry['updatedAt']=$entry['updated_at'];
        }
        $entry['recoveryOf']=$story['recoveryOf'] ?? null;
        $published=[];
        $planned=0;
        foreach (storyHistories($story) as $history) {
            foreach ($history['publications'] as $plan) {
                foreach ($plan['posts'] as $post) {
                    if (isset($post['receipt'])) {
                        $published[]=['account'=>$history['account'],'key'=>$post['key'],'createdAt'=>$post['record']['createdAt']];
                    } else $planned++;
                }
            }
        }
        usort($published,'compareProjectPostDates');
        $entry['bluesky']=['count'=>count($published),'planned'=>$planned,'latest'=>$published[0] ?? null];
        unset($entry['story']);
        unset($entry['created_at'],$entry['updated_at']);
    }
    return $entries;
}

/** Sortiert Bluesky-Posts vom neuesten zum ältesten Zeitpunkt. Eingabe zwei Posts; Rückgabe Vergleichszahl. */
function compareProjectPostDates(array $first,array $second): int {
    return strcmp($second['createdAt'],$first['createdAt']);
}

/** Listet Medien-IDs der zugänglichen Projekte ohne Mediendaten. Eingabe PDO; Rückgabe Zuordnungen mit Projekt, Raum und Beschriftung. */
function projectMediaReferences(PDO $db): array {
    $result=[];
    foreach (projects($db) as $entry) {
        $story=readProject($db,$entry['id'])['project'];
        foreach ($story['rooms'] as $room) {
            $media=$room['galleryImages'] ?? [];
            foreach (['image','video'] as $field) if (isset($room[$field])) $media[]=$room[$field];
            foreach ($media as $asset) {
                if (!is_string($asset['assetId'] ?? null) || $asset['assetId']==='') continue;
                $name=implode(' — ',array_filter([$asset['title'] ?? '',$asset['artist'] ?? '']));
                $result[]=['assetId'=>$asset['assetId'],'projectId'=>$entry['id'],'project'=>$story['title'],'room'=>$room['title'],'name'=>$name];
            }
        }
    }
    return $result;
}

/** Lädt ein Projekt anhand seiner ID aus PDO. Rückgabe ID, Revision und Projekt mit Dateinamen. */
function readProject(PDO $db, string $id): array {
    $q = $db->prepare('SELECT revision,story FROM projects WHERE id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    check((bool)$row, 'Versionskonflikt. Projekt fehlt oder wurde gelöscht.');
    return ['id'=>$id, 'revision'=>(int)$row['revision'], 'project'=>json_decode($row['story'], true, 512, JSON_THROW_ON_ERROR)];
}

/** Speichert eine validierte Fassung in PDO. Eingabe Projekt mit Dateinamen, optional ID und erwartete Revision. Rückgabe ID und neue Revision. */
function putProject(PDO $db, array $story, ?string $id = null, ?int $revision = null): array {
    validateStory($story);
    $histories = storyHistories($story);
    if ($id !== null) $histories = mergeStoryHistories($story,readProject($db,$id)['project']);
    unset($story['publicationHistory'], $story['localBinding']);
    if ($histories) $story['publicationHistories'] = $histories;
    else unset($story['publicationHistories']);
    if ($id === null) {
        check($revision === null);
        $id = bin2hex(random_bytes(12));
        if (projectDatesAvailable($db)) $insert=$db->prepare('INSERT INTO projects(id,title,revision,story,created_at,updated_at) VALUES (?,?,1,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
        else $insert=$db->prepare('INSERT INTO projects(id,title,revision,story) VALUES (?,?,1,?)');
        $insert->execute([$id,$story['title'],encode($story)]);
        return ['id'=>$id,'revision'=>1];
    }
    if (projectDatesAvailable($db)) $q=$db->prepare('UPDATE projects SET title=?,story=?,revision=revision+1,updated_at=CURRENT_TIMESTAMP WHERE id=? AND revision=?');
    else $q=$db->prepare('UPDATE projects SET title=?,story=?,revision=revision+1 WHERE id=? AND revision=?');
    $q->execute([$story['title'],encode($story),$id,$revision]);
    check($q->rowCount() === 1, 'Versionskonflikt. Projekt neu laden.');
    return ['id'=>$id,'revision'=>$revision+1];
}

/** Ändert in PDO nur benannte Felder einer Szene. Eingabe Toolargumente, Rückgabe ID und Revision. */
function patchScene(PDO $db, array $args): array {
    check(!array_diff(array_keys($args), ['id','revision','sceneId','changes']), 'Unbekannter Parameter');
    $changes = $args['changes'] ?? null;
    check(is_array($changes) && $changes && !array_diff(array_keys($changes), ['title','text','exits','ending']), 'Unzulässige Szenenfelder');
    $id = $args['id'];
    $story = readProject($db, $id)['project'];
    foreach ($story['rooms'] as &$room) {
        if ($room['id'] === $args['sceneId']) {
            $room = array_replace($room, $changes);
            return putProject($db, $story, $id, $args['revision']);
        }
    }
    throw new DomainException('Szene fehlt');
}
