<?php
declare(strict_types=1);

/** Validiert Bluesky-Historien aus einem Projekt und vereinigt Konto und Pläne. Eingabe Projekt, Rückgabe Historienliste. */
function storyHistories(array $story): array {
    $items = $story['publicationHistories'] ?? [];
    check(is_array($items) && array_is_list($items),'Historienliste ungültig');
    if (isset($story['publicationHistory'])) $items[] = $story['publicationHistory'];
    $accounts = [];
    foreach ($items as $history) {
        if (($history['version'] ?? null)===1 && ($history['account'] ?? null)==='' && ($history['publications'] ?? null)===[]) continue;
        check(($history['version'] ?? null) === 1 && is_string($history['account'] ?? null)
            && preg_match('/^did:[a-z0-9]+:[A-Za-z0-9._:%-]+$/D',$history['account'])
            && is_array($history['publications'] ?? null) && array_is_list($history['publications']),'Historie ungültig');
        $account = $history['account'];
        foreach ($history['publications'] as $plan) {
            check(is_string($plan['title'] ?? null) && is_array($plan['posts'] ?? null) && array_is_list($plan['posts']) && count($plan['posts'])>0,'Veröffentlichungsplan unvollständig');
            $keys = [];
            foreach ($plan['posts'] as $post) {
                $key = $post['key'] ?? '';
                check(is_string($key) && preg_match('/^[234567abcdefghij][234567abcdefghijklmnopqrstuvwxyz]{12}$/D',$key)
                    && !isset($keys[$key]) && is_string($post['room']['title'] ?? null)
                    && ($post['record']['$type'] ?? '')==='app.bsky.feed.post'
                    && is_string($post['record']['text'] ?? null) && is_string($post['record']['createdAt'] ?? null),'Post ungültig');
                $keys[$key] = true;
                if (isset($post['receipt'])) {
                    check(($post['receipt']['account'] ?? '')===$account
                        && ($post['receipt']['uri'] ?? '')==="at://$account/app.bsky.feed.post/$key"
                        && is_string($post['receipt']['cid'] ?? null) && $post['receipt']['cid']!=='','Post-Beleg passt nicht zum Konto');
                }
            }
            $root = $plan['posts'][count($plan['posts'])-1]['key'];
            $prior = $accounts[$account][$root] ?? null;
            // Bekannte Belege und Löschmarkierungen beim erneuten Import erhalten.
            if ($prior) {
                $known = [];
                foreach ($prior['posts'] as $post) $known[$post['key']] = $post;
                $currentKeys = array_column($plan['posts'],'key');
                $missing = [];
                foreach ($prior['posts'] as $post) {
                    if (!in_array($post['key'],$currentKeys,true)) $missing[] = $post;
                }
                $plan['posts'] = array_merge($missing,$plan['posts']);
                foreach ($plan['posts'] as &$post) {
                    $old = $known[$post['key']] ?? [];
                    if (isset($old['receipt'])) $post['receipt'] = $old['receipt'];
                    if (!empty($old['removed'])) $post['removed'] = true;
                }
                unset($post);
                foreach (['complete','removalStarted','removalComplete'] as $flag) {
                    if (!empty($prior[$flag])) $plan[$flag] = true;
                }
            }
            $accounts[$account][$root] = $plan;
        }
    }
    $result = [];
    foreach ($accounts as $account=>$plans) $result[] = ['version'=>1,'account'=>$account,'publications'=>array_values($plans)];
    return $result;
}

/** Vereinigt alte und neue Historien ohne Rücknahme bekannter Löschmarkierungen. Eingabe zwei Projekte, Rückgabe Historienliste. */
function mergeStoryHistories(array $incoming, array $existing): array {
    return storyHistories(['publicationHistories'=>array_merge(storyHistories($incoming),storyHistories($existing))]);
}

/** Sortiert Objektschlüssel rekursiv für stabile Vergleiche. Eingabe JSON-Wert, Rückgabe normalisierter Wert. */
function canonicalValue(mixed $value): mixed {
    if (!is_array($value)) return $value;
    if (!array_is_list($value)) ksort($value);
    foreach ($value as &$item) $item = canonicalValue($item);
    return $value;
}

/** Ermittelt Inhalts- oder Szenenidentität ohne Browser- und Historienfelder. Eingabe Projekt und Modus, Rückgabe SHA-256. */
function storyFingerprint(array $story, bool $identity = false): string {
    unset($story['publicationHistory'],$story['publicationHistories'],$story['localBinding']);
    if ($identity) {
        $ids = array_column($story['rooms'],'id');
        sort($ids);
        $story = ['title'=>$story['title'],'start'=>$story['start'],'rooms'=>$ids];
    } else {
        foreach ($story['rooms'] as &$room) {
            foreach (['image','video'] as $key) unset($room[$key]['assetId']);
            foreach ($room['galleryImages'] ?? [] as $i=>$image) unset($room['galleryImages'][$i]['assetId']);
        }
    }
    return hash('sha256',encode(canonicalValue($story)));
}

/** Importiert ein JSON-Projekt samt Medien unter Dateisperre. Eingabe PDO, Konfiguration, Projekt und optional Analysemodus. Rückgabe Importstatus und Projekt-ID. */
function importProject(PDO $db, array $config, array $story, bool $dryRun = false): array {
    validateStory($story);
    $history = storyHistories($story);
    // Im Analysemodus Medien nur in einem temporären Verzeichnis prüfen.
    $dir = $config['private'];
    if ($dryRun) $dir = sys_get_temp_dir().'/dungeon-import-'.bin2hex(random_bytes(8));
    try {
        convertStory($story,$dir,false);
        unset($story['publicationHistory'],$story['localBinding']);
        $story['publicationHistories'] = $history;
        directoryFor($config['private']);
        $lock = fopen($config['private'].'/import.lock','c');
        if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Importsperre fehlt');
        try {
            $db->beginTransaction();
            $exact = [];
            $related = [];
            foreach (projects($db) as $entry) {
                $stored = readProject($db,$entry['id']);
                if (storyFingerprint($stored['project'])===storyFingerprint($story)) $exact[] = $stored;
                elseif (storyFingerprint($stored['project'],true)===storyFingerprint($story,true)) $related[] = $stored;
            }
            if (count($exact)>1) throw new DomainException('Mehrere identische Projekte vorhanden. Keine automatische Zuordnung.');
            if (!$exact && $related) throw new DomainException('Projekt mit denselben Szenen vorhanden, Inhalt abweichend. Vorhandenes Projekt laden und Änderungen vergleichen.');
            if ($exact) {
                $found = $exact[0];
                $merged = mergeStoryHistories($story,$found['project']);
                $result = ['id'=>$found['id'],'revision'=>$found['revision'],'status'=>'bereits vorhanden'];
                if (encode(canonicalValue($merged))!==encode(canonicalValue(storyHistories($found['project'])))) {
                    $result['status'] = 'Historie ergänzt';
                    if (!$dryRun) {
                        $found['project']['publicationHistories'] = $merged;
                        $result = putProject($db,$found['project'],$found['id'],$found['revision'])+['status'=>'Historie ergänzt'];
                    }
                }
            } else {
                $result = ['status'=>'neues Projekt'];
                if (!$dryRun) $result = putProject($db,$story)+$result;
            }
            if ($dryRun) $db->rollBack();
            else $db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        } finally {
            fclose($lock);
        }
    } finally {
        if ($dryRun && is_dir($dir)) {
            foreach (glob($dir.'/*') as $file) unlink($file);
            rmdir($dir);
        }
    }
}
