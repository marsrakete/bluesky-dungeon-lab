<?php
declare(strict_types=1);

/** Vergleicht tatsächlichen Inhalt einschließlich Historie ohne Browserbindung und Medien-Cache-IDs. Eingabe Projekt mit Dateinamen; Rückgabe Fingerprint. */
function browserRecoveryFingerprint(array $story): string {
    return hash('sha256',storyFingerprint($story).encode(canonicalValue(storyHistories($story))));
}

/** Sichert einen abweichenden Browserstand als eigenständiges Projekt. Eingabe PDO, Konfiguration, Projekt mit Medien, optionale Quell-ID und Konto-ID; Rückgabe Sicherung oder identisch-Status. Wiederholungen verwenden eine unveränderte Sicherung erneut. */
function preserveBrowserProject(PDO $db, array $config, array $story, ?string $sourceId, string $actorId): array {
    if ($sourceId!==null) check(preg_match('/^[a-f0-9]{24}$/D',$sourceId)===1);
    validateStory($story);
    storyHistories($story);
    convertStory($story,$config['private'],false);
    $fingerprint=browserRecoveryFingerprint($story);
    directoryFor($config['private']);
    $lock=fopen($config['private'].'/import.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Wiederherstellungssperre fehlt');
    try {
        $db->beginTransaction();
        if ($sourceId!==null) {
            $query=$db->prepare('SELECT story FROM projects WHERE id=?');
            $query->execute([$sourceId]);
            $current=$query->fetchColumn();
            if ($current!==false && browserRecoveryFingerprint(json_decode($current,true,512,JSON_THROW_ON_ERROR))===$fingerprint) {
                $db->commit();
                return ['status'=>'identisch','recovery'=>null];
            }
        }
        foreach (projects($db) as $entry) {
            $candidate=readProject($db,$entry['id']);
            if ($candidate['revision']!==1) continue;
            $origin=$candidate['project']['recoveryOf'] ?? [];
            if (!is_array($origin) || !is_string($origin['originalTitle'] ?? null)) continue;
            if (($origin['sourceId'] ?? null)!==$sourceId || ($origin['actorId'] ?? '')!==$actorId || ($origin['fingerprint'] ?? '')!==$fingerprint) continue;
            // Eine inzwischen bearbeitete Wiederherstellung darf nicht als unveränderte Sicherung gelten.
            $restored=$candidate['project'];
            unset($restored['recoveryOf']);
            $restored['title']=$origin['originalTitle'];
            if (isset($origin['previousRecovery'])) $restored['recoveryOf']=$origin['previousRecovery'];
            if (browserRecoveryFingerprint($restored)!==$fingerprint) continue;
            $db->commit();
            return ['status'=>'bereits gesichert','recovery'=>['id'=>$entry['id'],'revision'=>$entry['revision'],'title'=>$candidate['project']['title']]];
        }
        $originalTitle=$story['title'];
        $origin=['sourceId'=>$sourceId,'actorId'=>$actorId,'originalTitle'=>$originalTitle,'fingerprint'=>$fingerprint,'createdAt'=>gmdate(DATE_ATOM)];
        if (isset($story['recoveryOf'])) $origin['previousRecovery']=$story['recoveryOf'];
        $story['recoveryOf']=$origin;
        $title=trim($originalTitle);
        if ($title==='') $title='Unbenannte Geschichte';
        $story['title']=$title.' – Wiederherstellung vom '.gmdate('d.m.Y H:i:s').' UTC';
        $saved=putProject($db,$story);
        $db->commit();
        return ['status'=>'gesichert','recovery'=>$saved+['title'=>$story['title']]];
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    } finally {fclose($lock);}
}
