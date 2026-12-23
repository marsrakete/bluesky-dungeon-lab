<!doctype html>
<html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=escapeHtml($story['title'])?></title>
<?=socialMetadata($config,$story['title'],$socialUrl)?>
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
<link rel="icon" href="/favicon-32.png?v=2" type="image/png" sizes="32x32">
<style>
*{box-sizing:border-box}body{margin:0;background:#111322;color:#faf8ef;font:1.12rem/1.55 system-ui}
main,header{width:min(94%,64rem);margin:5vh auto}article:not([hidden]){display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,21rem),1fr));gap:2rem;align-items:center;outline:none}
h1{line-height:1.15}p{white-space:pre-wrap}section{overflow-wrap:anywhere}small,figcaption{color:#b4b9da}
a,button{display:block;color:#121326;background:#ffcd78;font:inherit;font-weight:bold;padding:.7rem 1rem;margin:.6rem 0;border-radius:.65rem;border:none;cursor:pointer;text-decoration:none}
a:hover,button:hover{background:#ffdfaa}figure{margin:0}img,video{width:100%;max-height:80vh;object-fit:contain;border-radius:1rem}
</style>
<header><h1><?=escapeHtml($story['title'])?></h1><button>▶ Geschichte starten</button></header>
<main data-start="<?=$ids[$story['start']]?>">
<?php foreach ($story['rooms'] as $room):
$mode = $room['imageMode'] ?? 'single';
$media = [];
if ($mode === 'video') $media = [$room['video']];
elseif ($mode === 'gallery') $media = $room['galleryImages'] ?? [];
elseif (isset($room['image'])) $media = [$room['image']];
?>
<article hidden tabindex="-1" id="<?=$ids[$room['id']]?>">
<?php if ($media): ?><aside>
<?php foreach ($media as $asset): $url = releaseAsset($config, $asset['data']); ?>
<?php if ($mode === 'video'): ?>
<video controls muted playsinline preload="metadata" aria-label="<?=escapeHtml($asset['alt'])?>" src="<?=$url?>"></video>
<?php else: ?>
<figure><img alt="<?=escapeHtml($asset['alt'])?>" src="<?=$url?>">
<?php if ($mode === 'gallery'): ?><figcaption><?=escapeHtml(implode(' — ',array_filter([$asset['title'] ?? '',$asset['artist'] ?? ''])))?></figcaption>
<details><summary>Bildbeschreibung</summary><?=escapeHtml($asset['alt'])?></details><?php endif ?>
</figure>
<?php endif; endforeach ?>
</aside><?php endif ?>
<section><small><?=escapeHtml($story['title'])?></small><h1><?=escapeHtml($names[$room['id']])?></h1><p><?=escapeHtml($room['text'])?></p>
<?php foreach ($room['exits'] as $exit):
$label = trim($exit['label']);
if ($label === '') $label = $names[$exit['to']];
?><a href="#<?=$ids[$exit['to']]?>"><?=escapeHtml($label)?></a>
<?php endforeach; if (!empty($room['ending']) || !$room['exits']): ?>
<a href="#<?=$ids[$story['start']]?>">Neu beginnen</a>
<?php endif ?>
</section></article>
<?php endforeach ?>
</main>
<footer style="width:min(94%,64rem);margin:2rem auto"><a href="/spielen/">Alle Geschichten</a></footer>
<script>
const start = document.querySelector("button");
let current;
/** Zeigt die Szene aus dem URL-Fragment an. Keine Parameter oder Rückgabe. */
function show() {
  if (!start.hidden) return;
  let next = document.getElementById(location.hash.slice(1));
  if (!next) next = document.getElementById(document.querySelector("main").dataset.start);
  if (current) {
    current.querySelector("video")?.pause();
    current.hidden = true;
  }
  current = next;
  current.hidden = false;
  current.focus();
  scrollTo(0,0);
  const clip = current.querySelector("video");
  if (clip) {
    clip.currentTime = 0;
    clip.play().catch(showControls);
  }
}
/** Belässt bei blockiertem Autoplay die Steuerung sichtbar. Keine Parameter oder Rückgabe. */
function showControls() {
  const video = current.querySelector("video");
  if (video) video.controls = true;
}
/** Startet das Spiel. Keine Parameter oder Rückgabe. */
function begin() {
  start.hidden = true;
  start.parentElement.hidden = true;
  show();
}
start.onclick = begin;
addEventListener("hashchange", show);
</script></html>
