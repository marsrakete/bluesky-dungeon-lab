<!doctype html>
<html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=escapeHtml($story['title'])?></title>
<?=socialMetadata($config,$story['title'],$socialUrl)?>
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
<link rel="icon" href="/favicon-32.png?v=2" type="image/png" sizes="32x32">
<body>
<header class="player-intro"><h1><?=escapeHtml($story['title'])?></h1><button id="player-start">▶ Geschichte starten</button></header>
<main data-player data-start="<?=$ids[$story['start']]?>">
<?php foreach ($story['rooms'] as $room):
$mode = $room['imageMode'] ?? 'single';
$media = [];
if ($mode === 'video') $media = [$room['video']];
elseif ($mode === 'gallery') $media = $room['galleryImages'] ?? [];
elseif (isset($room['image'])) $media = [$room['image']];
?>
<article hidden tabindex="-1" id="<?=$ids[$room['id']]?>">
<?php if ($media): ?><aside class="player-media">
<?php foreach ($media as $asset):
$url = releaseAsset($config, $asset['data']);
$description=trim($asset['alt']);
if ($description==='') $description='Für dieses Medium ist keine Beschreibung hinterlegt.';
?>
<?php if ($mode === 'video'): ?>
<video controls muted playsinline preload="metadata" aria-label="<?=escapeHtml($asset['alt'])?>" src="<?=$url?>"></video>
<details class="image-description" open><summary>Videobeschreibung</summary><p><?=escapeHtml($description)?></p></details>
<?php else:
$caption=implode(' — ',array_filter([$asset['title'] ?? '',$asset['artist'] ?? '']));
?>
<figure class="player-slide">
<button type="button" class="player-zoom" aria-label="Bild vergrößern"><img alt="<?=escapeHtml($asset['alt'])?>" src="<?=$url?>" decoding="async"></button>
<?php if ($caption!==''): ?><figcaption><?=escapeHtml($caption)?></figcaption><?php endif ?>
<details class="image-description" open><summary>Bildbeschreibung</summary><p><?=escapeHtml($description)?></p></details>
</figure>
<?php endif; endforeach ?>
</aside><?php endif ?>
<section class="scene-content"><small><?=escapeHtml($story['title'])?></small><h1><?=escapeHtml($names[$room['id']])?></h1><p><?=escapeHtml($room['text'])?></p>
<nav class="scene-choices" aria-label="Entscheidungen">
<?php foreach ($room['exits'] as $exit):
$label = trim($exit['label']);
if ($label === '') $label = $names[$exit['to']];
?><a href="#<?=$ids[$exit['to']]?>"><?=escapeHtml($label)?></a>
<?php endforeach; if (!empty($room['ending']) || !$room['exits']): ?>
<a href="#<?=$ids[$story['start']]?>">Neu beginnen</a>
<?php endif ?>
</nav></section></article>
<?php endforeach ?>
</main>
<footer class="player-footer"><a href="/spielen/">Alle Geschichten</a></footer>
<script><?php readfile(dirname(__DIR__).'/player-runtime.js'); ?></script>
</body></html>
