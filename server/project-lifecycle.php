<?php
declare(strict_types=1);

/** Ersetzt oder löscht einen Entwurf unter Veröffentlichungssperre mit Sicherung. Eingabe PDO, Konfiguration, ID, erwartete Revision und optional Ersatzprojekt mit Data-URLs. Rückgabe ID, Revision und Sicherungsname. */
function changeProject(PDO $db, array $config, string $id, int $revision, ?array $replacement = null): array {
    check(preg_match('/^[a-f0-9]{24}$/D', $id) === 1 && $revision > 0);
    if ($replacement !== null) {
        validateStory($replacement);
        storyHistories($replacement);
        convertStory($replacement, $config['private'], false);
    }
    directoryFor($config['private']);
    $lock = fopen($config['private'].'/publish.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Projektsperre fehlt');
    $backupPath = null;
    try {
        $db->beginTransaction();
        $snapshot = readProject($db, $id);
        check($snapshot['revision'] === $revision, 'Versionskonflikt. Projekt neu laden.');
        $operation = 'delete';
        if ($replacement !== null) {
            $operation = 'replace';
            $result = putProject($db, $replacement, $id, $revision);
        } else {
            $statement = $db->prepare('DELETE FROM projects WHERE id=? AND revision=?');
            $statement->execute([$id, $revision]);
            check($statement->rowCount() === 1, 'Versionskonflikt. Projekt neu laden.');
            $result = ['id'=>$id, 'revision'=>$revision, 'deleted'=>true];
        }
        $backup = $id.'-r'.$revision.'-'.$operation.'-'.bin2hex(random_bytes(12)).'.json';
        $backupPath = $config['private'].'/project-backups/'.$backup;
        writeFileAtomic($backupPath, encode($snapshot + ['operation'=>$operation, 'savedAt'=>gmdate('c')]));
        $db->commit();
        return $result + ['backup'=>$backup];
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        if ($backupPath !== null && is_file($backupPath)) unlink($backupPath);
        throw $error;
    } finally {
        fclose($lock);
    }
}
