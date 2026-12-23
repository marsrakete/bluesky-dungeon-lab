const {chromium} = require("playwright");
const fs = require("node:fs");
const path = require("node:path");
const crypto = require("node:crypto");
const {spawn,execFileSync} = require("node:child_process");
const assert = require("node:assert/strict");
const dir = fs.mkdtempSync(path.join(require("node:os").tmpdir(),"lab-"));
const base = "http://127.0.0.1:18473";
const source = "Spielgeschichten/0713-Kurzfassung.json";
const story = JSON.parse(fs.readFileSync(source));
const redirect = "https://chatgpt.com/connector_platform_oauth_redirect";
const secret = crypto.randomBytes(24).toString("hex");
const credentials = {username:"tester",password:secret};
const env = {...process.env,LAB_CONFIG:path.resolve("tests/local.php"),LAB_TEST_DIR:dir,LAB_TEST_URL:base,LAB_SECRET:secret};
env.LAB_HASH = execFileSync("php",["-r","echo password_hash(getenv('LAB_SECRET'),PASSWORD_DEFAULT);"],{env}).toString();
fs.mkdirSync(dir+"/www/play",{recursive:true});
execFileSync("php",["server/setup.php",env.LAB_CONFIG,source],{env});
assert.equal(fs.readdirSync(dir+"/assets").filter(isMp4).length,5);
const server = spawn("php",["-d","memory_limit=512M","-d","post_max_size=128M","-S","127.0.0.1:18473","-t",dir+"/www",path.resolve("server/index.php")],{env,stdio:["ignore","ignore",fs.openSync(dir+"/log","w")],windowsHide:true});
let token, browser;
console.log(dir);

/** Erkennt MP4-Dateinamen. Eingabe Name, Rückgabe bool. */
function isMp4(name) {return name.endsWith(".mp4")}

/** Prüft OAuth samt PKCE und Code-Wiederverwendung. Keine Parameter, Promise ohne Ergebnis. */
async function authenticate() {
  assert.equal((await fetch(base+"/mcp")).status,401);
  assert.equal((await fetch(base+"/api")).status,401);
  const verifier = crypto.randomBytes(40).toString("hex");
  const common = {client_id:"dungeon-chatgpt",redirect_uri:redirect,resource:base+"/mcp"};
  const query = new URLSearchParams({...common,state:"test",scope:"dungeon",response_type:"code",code_challenge_method:"S256",code_challenge:crypto.createHash("sha256").update(verifier).digest("base64url")});
  const consentURL = base+"/oauth/authorize?"+query;
  const initial = await fetch(consentURL,{redirect:"manual"});
  assert.equal(initial.status,303);
  const login = await fetch(base+initial.headers.get("location"),{method:"POST",headers:{Origin:base},body:new URLSearchParams(credentials),redirect:"manual"});
  assert.equal(login.status,303);
  const cookie = login.headers.get("set-cookie").split(";")[0];
  const consent = await fetch(base+login.headers.get("location"),{headers:{Cookie:cookie}});
  const csrf = (await consent.text()).match(/name="csrf" value="([a-f0-9]+)"/)[1];
  const auth = await fetch(consentURL,{method:"POST",headers:{Cookie:cookie,Origin:base},body:new URLSearchParams({allow:"yes",csrf}),redirect:"manual"});
  assert.equal(auth.status,303);
  const code = new URL(auth.headers.get("location")).searchParams.get("code");
  const body = new URLSearchParams({...common,code,code_verifier:verifier,client_secret:secret,grant_type:"authorization_code"});
  const result = await fetch(base+"/oauth/token",{method:"POST",body});
  const pair=await result.json();
  token = pair.access_token;
  assert.ok(token);
  assert.equal((await fetch(base+"/oauth/token",{method:"POST",body})).status,400);
  const refresh = new URLSearchParams({...common,client_secret:secret,grant_type:"refresh_token",refresh_token:pair.refresh_token});
  const rotated=await fetch(base+"/oauth/token",{method:"POST",body:refresh});
  assert.equal(rotated.status,200);
  token=(await rotated.json()).access_token;
  assert.equal((await fetch(base+"/oauth/token",{method:"POST",body:refresh})).status,400);
}

/** Sendet Methode und Parameter. Rückgabe Promise mit MCP-Ergebnis. */
async function rpc(method,params={}) {
  const response = await fetch(base+"/mcp",{method:"POST",headers:{Authorization:"Bearer "+token,"Content-Type":"application/json"},body:JSON.stringify({jsonrpc:"2.0",id:1,method,params})});
  assert.equal(response.status,200);
  return (await response.json()).result;
}

/** Akzeptiert lokale Testdialoge. Eingabe Dialog, Promise ohne Ergebnis. */
async function accept(dialog) {await dialog.accept()}

/** Sperrt externe Browseranfragen. Eingabe Route, Promise ohne Ergebnis. */
async function localOnly(route) {
  if (route.request().url().startsWith(base+"/")) await route.continue();
  else await route.abort();
}

/** Erstellt ein isoliertes Profil mit optionalen Zugangsdaten. Liefert Promise mit Seite. */
async function profile(options={}) {
  const ctx=await browser.newContext(options);
  await ctx.route("**/*",localOnly);
  const p=await ctx.newPage();
  p.setDefaultTimeout(25000);
  p.on("dialog",accept);
  p.on("pageerror",console.error);
  return p;
}

/** Öffnet den zentralen Entwurf auf der übergebenen Seite. Promise ohne Ergebnis. */
async function load(p) {
  await p.click("#project-menu summary");
  await p.click("#central-open");
  await p.click("#central-load");
  await p.waitForSelector("#central-dialog",{state:"hidden"});
  await p.waitForSelector('#project-save-state[data-state="saved"]');
}

/** Prüft laufende Wiedergabe im sichtbaren Artikel. Keine Parameter, Rückgabe bool. */
function playing() {
  const v=document.querySelector("article:not([hidden]) video");
  return v && v.currentTime>0 && v.videoWidth>0;
}

/** Spielt alle Ausgänge im veröffentlichten HTML. Eingabe Spielseite, Promise ohne Ergebnis. */
async function play(p) {
  await p.click("header button");
  const ids=new Map();
  for (const [i,r] of story.rooms.entries()) ids.set(r.id,"#r"+i);
  let count=0;
  for (const r of story.rooms) {
    const selector=ids.get(r.id);
    await p.goto(p.url().split("#")[0]+selector);
    await p.waitForSelector(selector+":visible");
    assert.equal(await p.textContent(selector+" .scene-content > p"),r.text);
    if (r.imageMode==="video") await p.waitForFunction(playing);
    const links=p.locator(selector+" a");
    const exits=[...r.exits];
    if (r.ending) exits.push({to:story.start});
    assert.equal(await links.count(),exits.length);
    for (const [i,e] of exits.entries()) {
      if(i) await p.goto(p.url().split("#")[0]+selector);
      await links.nth(i).click();
      await p.waitForSelector(ids.get(e.to)+":visible");
      count++;
    }
  }
  console.log("Spiel OK",ids.size,count);
}

/** Meldet eine Seite mit Benutzername und Passwort an. Promise ohne Ergebnis. */
async function signIn(p,username,password) {
  await p.goto(base);
  await p.fill('[name="username"]',username);
  await p.fill('[name="password"]',password);
  await p.click('button:text("Anmelden")');
}

/** Testet Kontoanlage, Passwortpflicht, Rollen, Sperrung und Logout. Eingabe Adminseite, Promise ohne Ergebnis. */
async function accounts(admin) {
  await admin.click("#account-menu summary");
  await admin.click("#lab-users");
  const form=admin.locator("details").first();
  await form.locator('[name="username"]').fill("reader");
  await form.locator('[name="displayName"]').fill("Test Lesekonto");
  await form.locator('[value="create"]').click();
  const temporary=await admin.textContent("#temporary");
  const reader=await profile();
  await signIn(reader,"reader",temporary);
  await reader.waitForURL(base+"/account");
  assert.equal((await reader.request.post(base+"/api")).status(),401);
  await reader.fill('[name="currentPassword"]',temporary);
  await reader.fill('[name="newPassword"]',secret);
  await reader.fill('[name="confirmPassword"]',secret);
  await reader.click('button:text("Passwort speichern")');
  await reader.waitForURL(/login.*changed/);
  await signIn(reader,"reader",secret);
  await reader.waitForSelector("#project-menu");
  assert.equal(await reader.locator("#lab-users").count(),0);
  const csrf=await reader.getAttribute('meta[name="lab-host"]',"data-csrf");
  const options={headers:{"X-Dungeon":"editor","X-CSRF-Token":csrf},data:{action:"save"}};
  assert.equal((await reader.request.post(base+"/api",options)).status(),403);
  for (const action of ["replace","delete","withdraw"]) {
    options.data.action=action;
    assert.equal((await reader.request.post(base+"/api",options)).status(),403);
  }
  assert.equal(await reader.locator("#central-delete").isHidden(),true);
  assert.equal((await reader.request.get(base+"/users")).status(),403);
  assert.equal((await reader.request.post(base+"/api",{headers:{"X-Dungeon":"editor"},data:{action:"list"}})).status(),403);
  options.data.action="list";
  assert.equal((await reader.request.post(base+"/api",options)).status(),200);
  const row=admin.locator("main > details").filter({hasText:"reader ·"});
  await row.locator("summary").first().click();
  await row.locator('[name="active"]').uncheck();
  await row.locator('[value="edit"]').click();
  await admin.getByText("Konto gespeichert.").waitFor();
  assert.equal((await reader.request.post(base+"/api",options)).status(),401);
  await admin.goto(base+"/users");
  await row.locator("summary").first().click();
  await row.locator('[name="active"]').check();
  await row.locator('[name="role"]').selectOption("editor");
  await row.locator('[value="edit"]').click();
  await admin.getByText("Konto gespeichert.").waitFor();
  await signIn(reader,"reader",secret);
  await reader.waitForSelector("#central-publish",{state:"attached"});
  assert.equal(await reader.locator("#central-publish").getAttribute("hidden"),null);
  await row.locator("summary").first().click();
  await row.locator("details summary").click();
  await row.locator('[value="reset"]').click();
  await admin.waitForSelector("#temporary");
  assert.equal((await reader.request.post(base+"/api",options)).status(),401);
  await admin.click('button:text("Abmelden")');
  await admin.waitForURL(base+"/login");
  assert.equal((await admin.request.post(base+"/api")).status(),401);
  console.log("Konten, Passwortpflicht, Rollen, CSRF, Sperre und Logout OK");
}

/** Prüft die Wiederherstellung mit isolierten Bluesky-Antworten. Parameter Seite und Projekt-ID, Promise ohne Ergebnis. */
async function recovery(p,id) {
  const account="did:plc:zsy7l5koz27jhj6oftwcljx4";
  const keys=new Map();
  // Schlüssel unabhängig von dezimalen Ziffern bilden.
  const alphabet="234567abcdefghijklmnopqrstuvwxyz";
  for (const [i,room] of story.rooms.entries()) keys.set(room.id,"222222222222"+alphabet[i]);
  const records=story.rooms.map(room=>{
    const key=keys.get(room.id);
    let text=room.title;
    if(room.id===story.start) text="🏰 "+story.title+" #DungeonStart\n\n"+text;
    if(room.text.trim()) text+="\n\n"+room.text.trim();
    if(room.ending) text+="\n\nGeschichte beendet";
    const record={$type:"app.bsky.feed.post",text,createdAt:"2026-12-22T00:00:00Z",facets:[]};
    for (const exit of room.exits) {
      record.text+="\n";
      const byteStart=new TextEncoder().encode(record.text).length;
      record.text+=exit.label;
      record.facets.push({index:{byteStart,byteEnd:new TextEncoder().encode(record.text).length},
        features:[{$type:"app.bsky.richtext.facet#link",uri:"https://bsky.app/profile/"+account+"/post/"+keys.get(exit.to)}]});
    }
    return {uri:"at://"+account+"/app.bsky.feed.post/"+key,cid:"testcid-"+key,value:record};
  });
  /** Liefert ausschließlich die lokale Testantwort. Eingabe Route, Promise ohne Ergebnis. */
  async function fakePosts(route) {await route.fulfill({json:{records}})}
  await p.route(/\/xrpc\/com.atproto.repo.listRecords/,fakePosts);
  const before=await rpc("tools/call",{name:"read_project",arguments:{id}});
  await p.goto(base);
  await p.click("#publish-menu summary");
  await p.click("#recover-history");
  await p.click("#recovery-scan");
  await p.getByText(/1 eindeutig zugeordnet/).waitFor();
  const row=p.locator("#recovery-results section").first();
  assert.equal(await row.locator("select").inputValue(),id);
  assert.equal(await row.locator("button").isDisabled(),true);
  await row.locator('[type="checkbox"]').check();
  await row.locator("button").click();
  await row.getByText(/Historie ergänzt/).waitFor();
  const after=(await rpc("tools/call",{name:"read_project",arguments:{id}})).structuredContent;
  assert.equal(after.project.publicationHistories[0].publications[0].posts.length,25);
  const clean={...after.project};delete clean.publicationHistories;
  assert.deepEqual(clean,before.structuredContent.project);
  const metadata=await p.getAttribute('meta[name="lab-host"]',"data-csrf");
  const wrong=await p.request.post(base+"/api",{headers:{"X-Dungeon":"editor","X-CSRF-Token":metadata},
    data:{action:"history-restore",id,revision:before.structuredContent.revision,history:after.project.publicationHistories[0]}});
  assert.equal(wrong.status(),409);
  await p.click("#recovery-scan");
  await p.getByText(/1 eindeutig zugeordnet/).waitFor();
  await row.locator('[type="checkbox"]').check();
  await row.locator("button").click();
  await row.getByText(/bereits vorhanden/).waitFor();
  assert.equal((await rpc("tools/call",{name:"read_project",arguments:{id}})).structuredContent.revision,after.revision);
  console.log("Historienvorschau, Prüfung, zentraler Import, Konflikt und Wiederholung OK");
}

/** Prüft Autospeicherung, Übernahme von MCP-Änderungen und Wiederherstellung nach Netzfehlern. Parameter zwei Seiten, Projekt-ID und öffentliche URL. Rückgabe Promise. */
async function autosave(p,other,id,url) {
  await p.click("#history-recovery-dialog form button");
  await load(p);
  await p.fill("#room-text","Automatisch gespeichert");
  await p.waitForSelector('#project-save-state[data-state="saved"]');
  let latest=(await rpc("tools/call",{name:"read_project",arguments:{id}})).structuredContent;
  assert.equal(latest.project.rooms[0].text,"Automatisch gespeichert");
  await p.reload();
  await p.waitForSelector('#project-save-state[data-state="saved"]');
  assert.equal(await p.inputValue("#room-text"),"Automatisch gespeichert");
  await other.evaluate(()=>window.dispatchEvent(new Event("focus")));
  await other.waitForFunction(()=>document.querySelector("#room-text").value==="Automatisch gespeichert");
  let offline=true;
  /** Simuliert einen Netzfehler nur beim Projektspeichern. Parameter Route, Rückgabe Promise. */
  async function simulateOffline(route) {
    const data=route.request().postDataJSON();
    if(offline && data.action==="save")await route.abort();
    else await route.continue();
  }
  await p.route(base+"/api",simulateOffline);
  await p.fill("#room-text","Offline Entwurf");
  await p.waitForSelector('#project-save-state[data-state="error"]');
  await p.reload();
  await p.waitForSelector("#project-recovery:visible");
  assert.equal(await p.inputValue("#room-text"),"Offline Entwurf");
  offline=false;
  await p.click("#project-retry");
  await p.waitForSelector('#project-save-state[data-state="saved"]');
  latest=(await rpc("tools/call",{name:"read_project",arguments:{id}})).structuredContent;
  assert.equal(latest.project.rooms[0].text,"Offline Entwurf");
  assert.ok(!(await (await fetch(url)).text()).includes("Offline Entwurf"));
  await p.unroute(base+"/api",simulateOffline);
  console.log("Automatische Speicherung, Serverstand nach Reload, Geräteabgleich und Offline-Wiederherstellung OK");
}

/** Sendet eine Projektaktion mit der echten Browsersitzung. Eingabe Seite, Aktion und optionale Nutzdaten; Rückgabe Promise mit Status und JSON. */
async function projectApi(page,action,data={}) {
  const csrf=await page.getAttribute('meta[name="lab-host"]',"data-csrf");
  const response=await page.request.post(base+"/api",{headers:{"X-Dungeon":"editor","X-CSRF-Token":csrf,Origin:base},data:{action,...data}});
  return {status:response.status(),data:await response.json()};
}
/** Öffnet ein bestimmtes Projekt über den sichtbaren Projektdialog. Eingabe Seite und Projekt-ID; Rückgabe Promise ohne Ergebnis. */
async function chooseProject(page,id) {
  if (await page.locator("#central-dialog").isVisible()) await page.locator('#central-dialog > form[method="dialog"] button').click();
  if (await page.getAttribute("#project-menu","open")===null) await page.click("#project-menu summary");
  await page.click("#central-open");
  await page.selectOption("#central-list",id);
  await page.click("#central-load");
  await page.waitForSelector("#central-dialog",{state:"hidden"});
}
/** Prüft Ersetzen und Löschen über Oberfläche und API mit konkurrierenden Geräten. Eingabe zwei Seiten; Rückgabe Promise ohne Ergebnis. */
async function lifecycle(a,b) {
  const original={version:1,title:"Lebenszyklus Original",start:"start",rooms:[{id:"start",title:"Anfang",text:"Vorher",x:100,y:100,exits:[],ending:true}]};
  const created=await projectApi(a,"save",{project:original});
  assert.equal(created.status,200);
  const id=created.data.id;
  await chooseProject(a,id);
  await chooseProject(b,id);
  const published=await projectApi(a,"publish",{id,revision:1});
  assert.equal(published.status,200);
  const publicHTML=await (await fetch(published.data.url)).text();
  const replacement={version:1,title:"Lebenszyklus Ersetzt",start:"neu",rooms:[
    {id:"neu",title:"Neuer Anfang",text:"Nachher",x:100,y:100,exits:[{label:"Weiter",to:"ende"}]},
    {id:"ende",title:"Ende",text:"Fertig",x:300,y:100,exits:[],ending:true}
  ]};
  const upload={name:"ersatz.json",mimeType:"application/json",buffer:Buffer.from(JSON.stringify(replacement))};
  await a.setInputFiles("#file",upload);
  assert.equal(await a.inputValue("#project-import-mode"),"import");
  await a.selectOption("#project-import-mode","replace");
  assert.match(await a.textContent("#project-import-target"),/Lebenszyklus Original.*1 Szenen.*2 Szenen/);
  const other=structuredClone(original);
  other.rooms[0].text="Anderes Gerät";
  assert.equal((await projectApi(b,"save",{id,revision:1,project:other})).status,200);
  await a.click("#confirm-import");
  await a.locator("#import-status").filter({hasText:/Versionskonflikt/}).waitFor();
  assert.equal((await projectApi(a,"read",{id})).data.project.rooms[0].text,"Anderes Gerät");
  await a.locator('#import-dialog form[method="dialog"] button').click();
  await chooseProject(a,id);
  await a.locator("#room-text").waitFor();
  await a.waitForFunction(()=>document.querySelector("#room-text").value==="Anderes Gerät");
  await a.setInputFiles("#file",upload);
  await a.selectOption("#project-import-mode","replace");
  await a.click("#confirm-import");
  await a.waitForSelector("#import-dialog",{state:"hidden"});
  assert.equal(await a.inputValue("#story"),replacement.title);
  assert.equal(await a.inputValue("#room-text"),"Nachher");
  if (await a.getAttribute("#project-menu","open")===null) await a.click("#project-menu summary");
  const recoveryDownload=a.waitForEvent("download");
  await a.click("#project-recovery-download");
  const recovered=JSON.parse(fs.readFileSync(await (await recoveryDownload).path()));
  assert.equal(recovered.title,original.title);
  assert.equal(recovered.rooms[0].text,"Anderes Gerät");
  const replaced=await projectApi(a,"read",{id});
  assert.equal(replaced.data.revision,3);
  assert.equal(replaced.data.project.rooms.length,2);
  assert.equal((await projectApi(a,"replace",{id,revision:3,project:null})).status,422);
  assert.equal((await projectApi(a,"delete",{id,revision:2})).status,409);
  assert.equal((await projectApi(a,"save",{id,revision:2,project:other})).status,409);
  assert.equal(await (await fetch(published.data.url)).text(),publicHTML);
  assert.ok(fs.readdirSync(dir+"/assets/project-backups").some(name=>name.startsWith(id+"-r2-replace-")));
  // Eine Bestätigung darf einen nach Öffnen des Dialogs neu gespeicherten Stand nicht löschen.
  if (await a.getAttribute("#project-menu","open")===null) await a.click("#project-menu summary");
  await a.click("#central-delete");
  assert.equal(await a.locator("#project-delete-confirm").isDisabled(),true);
  const changed=structuredClone(replacement);
  changed.rooms[0].text="Vor Löschen geändert";
  assert.equal((await projectApi(b,"save",{id,revision:3,project:changed})).status,200);
  await a.check("#project-delete-ack");
  await a.click("#project-delete-confirm");
  await a.locator("#project-delete-status").filter({hasText:/Versionskonflikt/}).waitFor();
  assert.equal((await projectApi(a,"read",{id})).status,200);
  await a.locator('#project-delete-dialog form[method="dialog"] button').click();
  await chooseProject(a,id);
  await a.waitForFunction(()=>document.querySelector("#room-text").value==="Vor Löschen geändert");
  await chooseProject(b,id);
  let offline=false;
  /** Hält ausschließlich den Schreibzugriff des zweiten Testgeräts offline. Eingabe Route; Rückgabe Promise ohne Ergebnis. */
  async function holdSave(route) {
    if (offline && route.request().postDataJSON().action==="save") await route.abort();
    else await route.continue();
  }
  await b.route(base+"/api",holdSave);
  offline=true;
  await b.fill("#room-text","Nicht gespeicherte Browseränderung");
  await b.waitForSelector('#project-save-state[data-state="error"]');
  if (await a.getAttribute("#project-menu","open")===null) await a.click("#project-menu summary");
  await a.click("#central-delete");
  await a.check("#project-delete-ack");
  await a.click("#project-delete-confirm");
  await a.waitForSelector("#project-delete-dialog",{state:"hidden"});
  assert.equal((await projectApi(a,"read",{id})).status,409);
  assert.equal((await projectApi(a,"save",{id,revision:4,project:changed})).status,409);
  assert.equal(await (await fetch(published.data.url)).text(),publicHTML);
  const backup=JSON.parse(fs.readFileSync(dir+"/assets/project-backups/"+fs.readdirSync(dir+"/assets/project-backups").find(name=>name.startsWith(id+"-r4-delete-"))));
  assert.equal(backup.project.rooms[0].text,"Vor Löschen geändert");
  const recovery=JSON.parse(await a.evaluate(()=>localStorage.getItem("bluesky-dungeon-lab-v1-recovery")));
  assert.equal(recovery.title,replacement.title);
  offline=false;
  await b.unroute(base+"/api",holdSave);
  await b.reload();
  await b.locator("#project-recovery-note").filter({hasText:/wurde gelöscht/}).waitFor();
  assert.equal(await b.inputValue("#room-text"),"Nicht gespeicherte Browseränderung");
  // Auch eine leere Projektliste darf keinen gelöschten Entwurf automatisch wieder anlegen.
  const remaining=(await projectApi(a,"list")).data.projects;
  for (const entry of remaining.slice(1)) assert.equal((await projectApi(a,"delete",{id:entry.id,revision:entry.revision})).status,200);
  await chooseProject(a,remaining[0].id);
  if (await a.getAttribute("#project-menu","open")===null) await a.click("#project-menu summary");
  await a.click("#central-delete");
  await a.check("#project-delete-ack");
  await a.click("#project-delete-confirm");
  await a.waitForSelector("#project-empty-new:visible");
  await a.reload();
  await a.waitForSelector("#project-empty-new:visible");
  assert.equal((await projectApi(a,"list")).data.projects.length,0);
  assert.equal(await a.inputValue("#story"),"Kein Projekt geöffnet");
  assert.equal(await (await fetch(published.data.url)).text(),publicHTML);
  // Öffentliche Versionen bleiben auch ohne Entwurf über die Verwaltung zurückziehbar.
  await a.locator('#central-dialog > form[method="dialog"] button').click();
  if (await a.getAttribute("#publish-menu","open")===null) await a.click("#publish-menu summary");
  await a.click("#manage-releases");
  await a.locator('#release-list option[value="'+id+'"]').waitFor({state:"attached"});
  await a.selectOption("#release-list",id);
  assert.equal(await a.locator("#release-withdraw").isDisabled(),true);
  assert.equal(await a.getAttribute("#release-url","href"),published.data.url);
  await a.check("#release-ack");
  await a.click("#release-withdraw");
  await a.locator("#release-status").filter({hasText:/wurde zurückgezogen/}).waitFor();
  assert.equal((await fetch(published.data.url)).status,404);
  assert.equal((await fetch(published.data.url+"index.html")).status,404);
  assert.ok(!(await (await fetch(base+"/spielen/")).text()).includes('href="'+new URL(published.data.url).pathname+'"'));
  assert.equal((await projectApi(a,"list")).data.projects.length,0);
  assert.ok(!(await projectApi(a,"releases")).data.releases.some(entry=>entry.id===id));
  assert.ok(fs.readdirSync(dir+"/assets/release-backups").some(name=>name.startsWith(id+"-")));
  console.log("Öffentliche Spielversion ohne Entwurf über Oberfläche zurückgezogen: Bestätigung, Übersicht, URL-404 und Sicherung OK");
  console.log("JSON-Ersetzen und Projektlöschen: Oberfläche, Vorschau, Konflikte, Backups, Geräte-Wiederherstellung, leere Liste und unabhängiges Spiel OK");
}

/** Führt die lokale Abnahme aus. Keine Parameter, Promise ohne Ergebnis. */
async function run() {
  await new Promise(waitForServer);
  assert.equal(server.exitCode,null);
  await authenticate();
  assert.ok((await rpc("initialize")).serverInfo);
  assert.equal((await rpc("tools/list")).tools.length,3);
  const {id}=(await rpc("tools/call",{name:"list_projects"})).structuredContent.projects[0];
  const read={name:"read_project",arguments:{id}};
  const before=(await rpc("tools/call",read)).structuredContent;
  browser=await chromium.launch({channel:"msedge",headless:true});
  const a=await profile();
  const b=await profile();
  if (process.argv.includes("--lifecycle-only")) {
    await signIn(a,"tester",secret);
    await signIn(b,"tester",secret);
    await a.waitForSelector('#project-save-state[data-state="saved"]');
    await b.waitForSelector('#project-save-state[data-state="saved"]');
    await lifecycle(a,b);
    return;
  }
  await signIn(a,"tester",secret);
  await accounts(a);
  await signIn(a,"tester",secret);
  await signIn(b,"tester",secret);
  await a.setInputFiles("#file",source);
  await a.click("#confirm-import");
  await a.waitForSelector("#import-dialog",{state:"hidden"});
  assert.equal(await a.inputValue("#room-text"),story.rooms[0].text);
  await a.click("#publish-menu summary");
  const download=a.waitForEvent("download");
  await a.click("#html-export");
  const file=await download;
  assert.ok(fs.readFileSync(await file.path(),"utf8").includes("data:video/mp4;base64,"));
  console.log("JSON-Import und HTML-Download OK");
  await load(a);
  await load(b);
  await b.reload();
  await b.waitForSelector('#project-save-state[data-state="saved"]');
  assert.equal(await b.inputValue("#room-text"),story.rooms[0].text);
  await a.click("#publish-menu summary");
  await a.click("#central-publish");
  await a.waitForSelector("#central-link:visible");
  const url=await a.getAttribute("#central-link","href");
  const html=await (await fetch(url)).text();
  const revision=(await rpc("tools/call",read)).structuredContent.revision;
  const update={name:"update_scene",arguments:{id,revision,sceneId:"start",changes:{text:"MCP Test"}}};
  assert.equal((await rpc("tools/call",update)).structuredContent.revision,revision+1);
  assert.match((await rpc("tools/call",update)).content[0].text,/Versionskonflikt/);
  before.project.rooms[0].text="MCP Test";
  assert.deepEqual((await rpc("tools/call",read)).structuredContent.project,before.project);
  await b.fill("#room-text","Eigene Browseränderung");
  await b.click("#project-menu summary");
  await b.click("#central-save");
  await b.locator("#project-recovery-note").filter({hasText:/Versionskonflikt/}).waitFor();
  await b.click("#project-use-server");
  await b.waitForSelector("#central-dialog",{state:"hidden"});
  assert.equal(await b.inputValue("#room-text"),"MCP Test");
  assert.equal(await (await fetch(url)).text(),html);
  console.log("OAuth, Editor, MCP, Konflikte, Snapshot OK");
  const guest=await profile();
  await guest.goto(url);
  await play(guest);
  await b.click("#publish-menu summary");
  await b.click("#central-publish");
  await b.waitForSelector("#central-link:visible");
  assert.match(await (await fetch(url)).text(),/MCP Test/);
  console.log("Erneute Veröffentlichung OK");
  // Die Vorlage stimmt nach der MCP-Teständerung erst nach Wiederherstellung überein.
  const latest=(await rpc("tools/call",read)).structuredContent;
  await rpc("tools/call",{name:"update_scene",arguments:{id,revision:latest.revision,sceneId:"start",changes:{text:story.rooms[0].text}}});
  await recovery(b,id);
  await autosave(b,a,id,url);
  await lifecycle(a,b);
  await b.goto(base+"/account");
  const replacement=crypto.randomBytes(20).toString("hex");
  await b.fill('[name="currentPassword"]',secret);
  await b.fill('[name="newPassword"]',replacement);
  await b.fill('[name="confirmPassword"]',replacement);
  await b.click('button:text("Passwort speichern")');
  await b.waitForURL(/login.*changed/);
  assert.equal((await a.request.post(base+"/api")).status(),401);
  assert.equal((await fetch(base+"/mcp",{headers:{Authorization:"Bearer "+token}})).status,401);
  console.log("Passwortwechsel entzieht Sitzungen und MCP-Zugriff OK");
}

/** Wartet kurz auf PHP. Eingabe Promise-Resolver, keine Rückgabe. */
function waitForServer(resolve) {setTimeout(resolve,700)}
/** Schließt lokale Prozesse. Keine Parameter, Promise ohne Ergebnis. */
async function finish() {server.kill();await browser?.close()}
run().finally(finish);
