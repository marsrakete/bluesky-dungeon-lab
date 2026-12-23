<?php
$headings = ['/login'=>'Anmelden','/account'=>'Mein Konto','/users'=>'Benutzerverwaltung'];
$roles = ['reader'=>'Lesen','editor'=>'Bearbeiten','admin'=>'Administration'];
?>
<!doctype html>
<html lang="de">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=$headings[$path]?> · Bluesky Dungeon Lab</title>
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
<link rel="icon" href="/favicon-32.png?v=2" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2" sizes="180x180">
<style>
*{box-sizing:border-box}body{margin:0;color:#f5f4ff;background:#101222;font:1rem/1.5 system-ui}
main{width:min(94%,32rem);margin:7vh auto 3rem}main.wide{width:min(94%,66rem);margin-top:3rem}
header,nav,.actions{display:flex;align-items:center;gap:1rem;flex-wrap:wrap}header{justify-content:space-between}
.brand{font-weight:750;letter-spacing:.025em}.mark,a{color:#ffd185}.mark{font-size:1.55rem;vertical-align:middle}
h1{font-size:1.75rem;line-height:1.2}h2{font-size:1.15rem;margin:0}p{color:#c6cae4}
section,details{margin:1rem 0;padding:clamp(1rem,4vw,1.6rem);border:1px solid #383d5b;background:#1a1e33;border-radius:1rem}
label{display:block;color:#ced1e6;margin:1rem 0}input,select,button{font:inherit;border:1px solid #525b7a;border-radius:.55rem;padding:.65rem .85rem;color:inherit;background:#111426}
input:not([type=checkbox]),select{display:block;margin-top:.35rem;width:100%}button,summary{cursor:pointer;font-weight:650}
button.primary{color:#131626;background:#ffcf80;border-color:#ffcf80}button:hover{filter:brightness(1.15)}
:focus-visible{outline:3px solid #8cc8ff;outline-offset:3px}.fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,13rem),1fr));gap:0 1rem}
[role=alert]{color:#ffb1b1}output{display:block;background:#111426;color:#ffdfaa;padding:1rem;overflow-wrap:anywhere;user-select:all;font:1.15rem monospace}
summary{overflow-wrap:anywhere}small{color:#b4bbd9}.login{width:100%}
</style></head>
<body><main class="<?php if ($path==='/users') echo 'wide'; ?>">
<header><span class="brand"><span class="mark" aria-hidden="true">⌘</span> Bluesky Dungeon Lab</span>
<?php if ($actor): ?><nav>
<?php if (!$actor['temporary']): ?><a href="/">Zum Editor</a>
<?php if ($path==='/account' && $actor['role_code']==='admin'): ?><a href="/users">Benutzerverwaltung</a><?php endif ?>
<?php if ($path==='/users'): ?><a href="/account">Mein Konto</a><?php endif ?>
<?php endif ?>
<form method="post" action="/logout"><input type="hidden" name="csrf" value="<?=$actor['csrf']?>"><button>Abmelden</button></form>
</nav><?php endif ?></header>
<?php if ($message): ?><p role="status"><?=escapeHtml($message)?></p><?php endif ?>
<?php if ($error): ?><p role="alert"><?=escapeHtml($error)?></p><?php endif ?>
<?php if ($temp): ?><section><output id="temporary"><?=escapeHtml($temp)?></output>
<p>Nur jetzt sichtbar. Sicher weitergeben. Bei der ersten Anmeldung ist ein eigenes Passwort erforderlich.</p>
<a href="/users">Passwort ausblenden</a></section><?php endif ?>
<?php if ($path==='/login'): ?>
<section><h1>In der Werkstatt anmelden</h1>
<form method="post"><label>Benutzername<input name="username" autocomplete="username" required autofocus maxlength="80"></label>
<label>Passwort<input type="password" name="password" autocomplete="current-password" required></label>
<button class="primary login">Anmelden</button></form></section>
<?php elseif ($path==='/account'): ?>
<section><h1><?=escapeHtml($actor['display_name'])?></h1>
<p><?=escapeHtml($actor['username'])?> · <?=$roles[$actor['role_code']]?></p>
<h2>Passwort ändern</h2>
<?php if ($actor['temporary']): ?><p>Lege vor dem ersten Zugriff dein eigenes Passwort fest.</p><?php endif ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=$actor['csrf']?>">
<label>Bisheriges Passwort<input name="currentPassword" type="password" autocomplete="current-password" required></label>
<label>Neues Passwort<input name="newPassword" type="password" minlength="14" autocomplete="new-password" required></label>
<label>Neues Passwort wiederholen<input name="confirmPassword" type="password" minlength="14" autocomplete="new-password" required></label>
<p>Mindestens 14 Zeichen. Nach dem Wechsel musst du dich auf allen Geräten und in ChatGPT neu anmelden.</p>
<button class="primary">Passwort speichern</button></form></section>
<?php else: ?>
<h1>Benutzerverwaltung</h1>
<p>Alle aktiven Konten können alle zentralen Entwürfe lesen. Bearbeiter dürfen auch speichern, veröffentlichen und ChatGPT verbinden. Administratoren verwalten zusätzlich die Konten.</p>
<?php foreach (array_merge([null],$users) as $entry):
$self = $entry && $actor['id']===$entry['id'];
?>
<details <?php if (!$entry) echo 'open'; ?>>
<summary><?php if (!$entry): ?>Konto anlegen<?php else: ?>
<?=escapeHtml($entry['username'])?> · <?=$roles[$entry['role_code']]?>
<?php if (!$entry['active']) echo ' · gesperrt'; elseif ($entry['temporary']) echo ' · vorläufiges Passwort'; ?>
<?php endif ?></summary>
<form method="post">
<input type="hidden" name="csrf" value="<?=$actor['csrf']?>">
<input type="hidden" name="id" value="<?=$entry['id'] ?? ''?>">
<div class="fields">
<label>Benutzername<input required name="username" minlength="3" maxlength="80" autocomplete="off" value="<?=escapeHtml($entry['username'] ?? '')?>" <?php if ($entry) echo 'readonly'; ?>></label>
<label>Anzeigename<input required name="displayName" maxlength="160" value="<?=escapeHtml($entry['display_name'] ?? '')?>"></label>
<label>E-Mail (optional)<input type="email" name="email" maxlength="254" value="<?=escapeHtml($entry['email'] ?? '')?>"></label>
<label>Rolle<select name="role"><?php foreach ($roles as $code=>$label): ?>
<option value="<?=$code?>" <?php if (($entry['role_code'] ?? 'reader')===$code) echo 'selected'; if ($self && $code!=='admin') echo ' disabled'; ?>><?=$label?></option>
<?php endforeach ?></select></label>
</div>
<?php if ($entry && !$self): ?><label><input type="checkbox" name="active" <?php if ($entry['active']) echo 'checked'; ?>> Konto aktiv</label>
<?php else: ?><input type="hidden" name="active" value="1"><?php endif ?>
<div class="actions">
<?php if ($entry): ?><button class="primary" name="action" value="edit">Speichern</button>
<?php else: ?><button class="primary" name="action" value="create">Konto anlegen</button><?php endif ?>
</div></form>
<?php if ($entry && !$self): ?>
<details><summary>Passwort zurücksetzen</summary>
<p>Das bisherige Passwort, laufende Sitzungen und ChatGPT-Freigaben verlieren ihre Gültigkeit.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=$actor['csrf']?>">
<input type="hidden" name="id" value="<?=$entry['id']?>"><input type="hidden" name="username" value="<?=escapeHtml($entry['username'])?>">
<button name="action" value="reset">Neues Startpasswort erzeugen</button></form></details>
<?php endif ?>
</details>
<?php endforeach; endif ?>
</main></body></html>
