<?php
declare(strict_types=1);
require_once __DIR__.'/social.php';

/** Übernimmt ein sichtbares Medium aus dem privaten Ordner ins Spiel. Parameter Konfiguration, Dateiname. Rückgabe relative URL. */
function releaseAsset(array $config, string $name): string {
    check(preg_match('/^[a-f0-9]{64}\.(jpg|mp4)$/D', $name) === 1);
    $target = $config['public'] . '/media/' . $name;
    if (!is_file($target)) {
        $data = file_get_contents($config['private'] . '/' . $name);
        if ($data === false) throw new RuntimeException('Medium fehlt');
        writeFileAtomic($target, $data);
    }
    return '../media/' . $name;
}

/** Schützt einen String für HTML. Rückgabe maskierter Text. */
function escapeHtml(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Veröffentlicht unter exklusiver Projektsperre. Eingabe PDO, Konfiguration, ID und Revision. Rückgabe öffentliche URL. */
function publish(PDO $db, array $config, string $id, int $revision): array {
    check(preg_match('/^[a-f0-9]{24}$/D', $id) === 1);
    directoryFor($config['private']);
    $lock = fopen($config['private'].'/publish.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Sperre fehlt');
    try {
        $snapshot = readProject($db, $id);
        check($snapshot['revision'] === $revision, 'Versionskonflikt. Projekt neu laden.');
        $story = $snapshot['project'];
        $catalog = readCatalog($config);
        $socialUrl=$config['origin'].'/spielen/'.releaseSlug($catalog,$id,$story['title']).'/';
        $ids = [];
        $names = [];
        foreach ($story['rooms'] as $i=>$room) {
            $ids[$room['id']] = 'r'.$i;
            $names[$room['id']] = trim($room['title']);
            if ($names[$room['id']] === '') $names[$room['id']] = 'Unbenannter Raum';
        }
        ob_start();
        try {
            require __DIR__.'/player.php';
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        writeFileAtomic($config['public']."/$id/index.html", $html);
        $catalog = registerRelease($config,$catalog,$id,$story['title'],$html);
        saveCatalog($config,$catalog);
        return ['url'=>$config['origin']."/spielen/".$catalog[$id]['slug']."/"];
    } finally {
        fclose($lock);
    }
}
