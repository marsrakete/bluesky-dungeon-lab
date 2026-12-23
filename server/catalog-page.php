<!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Geschichten spielen · Dungeon Lab</title>
<?=socialMetadata($config,'Geschichten spielen · Dungeon Lab',$config['origin'].'/spielen/')?>
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
<link rel="icon" href="/favicon-32.png?v=2" type="image/png" sizes="32x32">
<style>
*{box-sizing:border-box}body{margin:0;background:#111322;color:#faf8ef;font:1.1rem/1.6 system-ui}
main{width:min(92%,65rem);margin:7vh auto}small{color:#b4b9da;letter-spacing:.08em}h1{font-size:clamp(2rem,6vw,3.8rem);line-height:1.1;max-width:14ch}p{color:#c6cae4}
ul{list-style:none;padding:0;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,19rem),1fr));gap:1.2rem;margin-top:3rem}
a{display:flex;flex-direction:column;justify-content:space-between;gap:2rem;height:100%;border:1px solid #444963;border-radius:1rem;padding:1.6rem;color:#faf8ef;text-decoration:none;background:#1a1e33}
a:hover{border-color:#ffcd78}a:focus-visible{outline:3px solid #ffcd78;outline-offset:4px}h2{font-size:1.35rem;line-height:1.3;margin:0;overflow-wrap:anywhere}span{color:#ffcd78}
</style></head>
<body><main><small>BLUESKY DUNGEON LAB</small><h1>Deine Entscheidung. Deine Geschichte.</h1>
<p>Entdecke interaktive Geschichten. Wähle deinen Weg und finde heraus, wohin er dich führt.</p>
<?php if (!$entries): ?><p>Hier erscheinen bald die ersten Geschichten.</p><?php endif ?>
<ul><?php foreach ($entries as $entry): ?>
<li><a href="/spielen/<?=escapeHtml($entry['slug'])?>/"><h2><?=escapeHtml($entry['title'])?></h2><span>Geschichte starten →</span></a></li>
<?php endforeach ?></ul></main></body></html>
