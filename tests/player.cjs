const {chromium}=require("playwright");
const fs=require("node:fs");
const path=require("node:path");
const os=require("node:os");
const crypto=require("node:crypto");
const {pathToFileURL}=require("node:url");
const {spawn,execFileSync}=require("node:child_process");
const assert=require("node:assert/strict");
const base="http://127.0.0.1:18476";
const dir=fs.mkdtempSync(path.join(os.tmpdir(),"dungeon-player-"));
const source="Spielgeschichten/Schloss-der-Kuenste.json";
const museum=JSON.parse(fs.readFileSync(source));
let browser;
const errors=[];
const secret=crypto.randomBytes(24).toString("hex");
const env={...process.env,LAB_CONFIG:path.resolve("tests/local.php"),LAB_TEST_DIR:dir,LAB_TEST_URL:base,LAB_SECRET:secret};
env.LAB_HASH=execFileSync("php",["-r","echo password_hash(getenv('LAB_SECRET'),PASSWORD_DEFAULT);"],{env}).toString();
fs.mkdirSync(dir+"/www",{recursive:true});
execFileSync("php",["-d","memory_limit=512M","server/setup.php",env.LAB_CONFIG,source],{env});
const server=spawn("php",["-d","memory_limit=512M","-S","127.0.0.1:18476",path.resolve("server/index.php")],{env,stdio:"ignore",windowsHide:true});

/** Sperrt externe Netzwerkzugriffe der isolierten Testprofile. Eingabe Route; Rückgabe Promise ohne Ergebnis. */
async function localOnly(route) {
  const url=route.request().url();
  if (url.startsWith(base+"/") || url.startsWith("file:") || url.startsWith("data:")) await route.continue();
  else await route.abort();
}
/** Erstellt eine isolierte Browserseite. Eingabe optionale Kontextoptionen; Rückgabe Promise mit Seite. */
async function page(options={}) {
  const context=await browser.newContext(options);
  await context.route("**/*",localOnly);
  const result=await context.newPage();
  result.on("pageerror",error=>errors.push(error.message));
  result.on("dialog",acceptDialog);
  return result;
}
/** Bestätigt ausschließlich Dialoge der lokalen Testinstanz. Eingabe Dialog; Rückgabe Promise ohne Ergebnis. */
async function acceptDialog(dialog) {await dialog.accept();}
/** Sendet eine authentifizierte Projektaktion. Eingabe Editorseite, Aktion und Nutzdaten; Rückgabe Promise mit Ergebnis. */
async function api(editor,action,data={}) {
  const csrf=await editor.getAttribute('meta[name="lab-host"]',"data-csrf");
  const response=await editor.request.post(base+"/api",{headers:{"X-Dungeon":"editor","X-CSRF-Token":csrf},data:{action,...data}});
  assert.equal(response.status(),200);
  return response.json();
}
/** Speichert den eigenständigen HTML-Download über den echten Editorablauf. Eingabe Editorseite und Dateiname; Rückgabe Promise mit file-URL. */
async function download(editor,name) {
  if (await editor.getAttribute("#publish-menu","open")===null) await editor.click("#publish-menu summary");
  const pending=editor.waitForEvent("download");
  await editor.click("#html-export");
  const item=await pending;
  const destination=path.join(dir,name+".html");
  await item.saveAs(destination);
  assert.ok(fs.readFileSync(destination,"utf8").includes("data:image/jpeg;base64,"));
  return pathToFileURL(destination).href;
}
/** Prüft alle Kunstwerke, Metadaten und sichtbaren Beschreibungen einer Museumsfassung. Eingabe Spielseite und URL; Rückgabe Promise ohne Ergebnis. */
async function galleries(guest,url) {
  await guest.goto(url);
  await guest.click("#player-start");
  for (const [index,room] of museum.rooms.entries()) {
    await guest.goto(url+"#r"+index);
    const article=guest.locator("#r"+index);
    await article.waitFor({state:"visible"});
    assert.equal(await article.locator(".scene-content > p").textContent(),room.text);
    const figures=article.locator(".player-slide");
    for (const [number,asset] of room.galleryImages.entries()) {
      assert.equal(await article.locator(".player-slide:visible").count(),1);
      const current=figures.nth(number);
      assert.equal(await current.isVisible(),true);
      assert.equal(await current.locator("figcaption").textContent(),[asset.title,asset.artist].filter(Boolean).join(" — "));
      assert.equal(await current.locator(".image-description p").textContent(),asset.alt);
      assert.equal(await current.locator("details").getAttribute("open"),"");
      assert.equal(await current.locator("img").getAttribute("alt"),asset.alt);
      assert.equal(await article.locator(".carousel-count").textContent(),"Bild "+(number+1)+" von "+room.galleryImages.length);
      if (number<room.galleryImages.length-1) await article.getByRole("button",{name:"Nächstes Bild",exact:true}).click();
    }
    assert.equal(await article.getByRole("button",{name:"Nächstes Bild",exact:true}).isDisabled(),true);
    await article.locator("aside").focus();
    await guest.keyboard.press("Home");
    await guest.keyboard.press("ArrowRight");
    assert.equal(await article.locator(".carousel-count").textContent(),"Bild 2 von "+room.galleryImages.length);
  }
  await guest.goto(url+"#r0");
  await guest.locator("#r0 aside").focus();
  await guest.keyboard.press("Home");
  await guest.keyboard.press("ArrowRight");
  const portrait=guest.locator("#r0 .player-slide:visible");
  const box=await portrait.locator("img").boundingBox();
  assert.ok(box.height<=guest.viewportSize().height*.52+1);
  assert.equal(await portrait.locator("img").evaluate(image=>getComputedStyle(image).objectFit),"contain");
  await portrait.getByRole("button",{name:"Bild vergrößern",exact:true}).click();
  const viewer=guest.locator(".player-lightbox");
  await viewer.waitFor({state:"visible"});
  assert.equal(await viewer.locator(".image-description p").textContent(),museum.rooms[0].galleryImages[1].alt);
  assert.equal(await viewer.locator("img").getAttribute("alt"),museum.rooms[0].galleryImages[1].alt);
  await guest.keyboard.press("Escape");
  assert.equal(await viewer.isVisible(),false);
  assert.equal(await portrait.locator("button").evaluate(button=>document.activeElement===button),true);
  assert.ok(await guest.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth));
  await guest.screenshot({path:path.join(dir,"desktop-"+new URL(url).protocol.replace(":","")+".png"),fullPage:true});
}
/** Prüft mobile Darstellung und eine echte horizontale Berührungsgeste. Eingabe URL; Rückgabe Promise ohne Ergebnis. */
async function mobile(url) {
  const guest=await page({viewport:{width:390,height:844},isMobile:true,hasTouch:true});
  await guest.goto(url);
  await guest.click("#player-start");
  await guest.goto(url+"#r0");
  const image=guest.locator("#r0 .player-slide:visible img");
  await image.scrollIntoViewIfNeeded();
  const rectangle=await image.boundingBox();
  assert.ok(rectangle.height<=844*.42+1);
  const session=await guest.context().newCDPSession(guest);
  const x=rectangle.x+rectangle.width*.75;
  const y=rectangle.y+rectangle.height*.5;
  await session.send("Input.dispatchTouchEvent",{type:"touchStart",touchPoints:[{x,y}]});
  for (let step=1;step<=5;step++) await session.send("Input.dispatchTouchEvent",{type:"touchMove",touchPoints:[{x:x-step*20,y}]});
  await session.send("Input.dispatchTouchEvent",{type:"touchEnd",touchPoints:[]});
  await guest.waitForFunction(()=>document.querySelector("#r0 .carousel-count").textContent.startsWith("Bild 2 "));
  assert.equal(await guest.locator(".player-lightbox").isVisible(),false);
  assert.equal(await guest.locator("#r0 .player-slide:visible .image-description p").textContent(),museum.rooms[0].galleryImages[1].alt);
  assert.ok(await guest.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth));
  const aside=await guest.locator("#r0 aside").boundingBox();
  const content=await guest.locator("#r0 .scene-content").boundingBox();
  assert.ok(content.y>=aside.y+aside.height);
  await guest.screenshot({path:path.join(dir,"mobile-"+new URL(url).protocol.replace(":","")+".png"),fullPage:true});
}
/** Führt die lokale Galerieabnahme mit realen Museumsbildern aus. Keine Parameter; Rückgabe Promise ohne Ergebnis. */
async function run() {
  for (let attempt=0;attempt<30;attempt++) {
    try {await fetch(base+"/login");break;} catch {await new Promise(resolve=>setTimeout(resolve,100));}
  }
  browser=await chromium.launch({channel:"msedge",headless:true});
  const editor=await page({viewport:{width:1280,height:900}});
  await editor.goto(base);
  await editor.fill('[name="username"]',"tester");
  await editor.fill('[name="password"]',secret);
  await editor.getByRole("button",{name:"Anmelden",exact:true}).click();
  await editor.waitForSelector('#project-save-state[data-state="saved"]');
  const entry=(await api(editor,"list")).projects[0];
  const published=await api(editor,"publish",{id:entry.id,revision:entry.revision});
  const exported=await download(editor,"museum");
  const hosted=await page({viewport:{width:1280,height:900}});
  await galleries(hosted,published.url);
  const offline=await page({viewport:{width:1280,height:900}});
  const external=[];
  offline.on("request",request=>{if(request.url().startsWith("http")) external.push(request.url());});
  await galleries(offline,exported);
  assert.deepEqual(external,[]);
  await mobile(published.url);
  await mobile(exported);
  // Einzelbilder erhalten ebenfalls sichtbaren ALT-Text und eine Vergrößerung.
  const first=JSON.parse(fs.readFileSync("Spielgeschichten/0713-Kurzfassung.json")).rooms.find(room=>room.image).image;
  const single={version:1,title:"Einzelbild",start:"start",rooms:[{id:"start",title:"Bildraum",text:"Einzelbildtext",x:100,y:100,exits:[],image:{data:first.data,alt:first.alt,width:first.width,height:first.height}}]};
  const created=await api(editor,"save",{project:single});
  const singleUrl=(await api(editor,"publish",created)).url;
  await hosted.goto(singleUrl);
  await hosted.click("#player-start");
  assert.equal(await hosted.locator(".player-slide:visible .image-description p").textContent(),first.alt);
  assert.equal(await hosted.locator(".carousel-controls").count(),0);
  await hosted.getByRole("button",{name:"Bild vergrößern",exact:true}).click();
  await hosted.locator(".player-lightbox").waitFor({state:"visible"});
  // Das Museum ist nicht mehr geöffnet: seine 60 Cache-Dateien müssen als letzte Zuordnung erkennbar sein.
  if (await editor.getAttribute("#project-menu","open")===null) await editor.click("#project-menu summary");
  await editor.click("#central-open");
  await editor.selectOption("#central-list",created.id);
  await editor.click("#central-load");
  await editor.waitForSelector("#central-dialog",{state:"hidden"});
  assert.equal(await editor.inputValue("#story"),"Einzelbild");
  const mediaIndex=await api(editor,"media-index");
  assert.equal(mediaIndex.media.filter(entry=>entry.project===museum.title).length,60);
  assert.ok(!JSON.stringify(mediaIndex).includes("data:image"));
  assert.ok(mediaIndex.media.every(entry=>!Object.hasOwn(entry,"data")));
  // Ältere Browserdateien besitzen noch keine lokalen Zuordnungsmetadaten.
  await editor.evaluate(async title=>{
    const db=await new Promise(resolve=>{const r=indexedDB.open("bluesky-dungeon-lab-gallery-v1",1);r.onsuccess=()=>resolve(r.result);});
    await new Promise((resolve,reject)=>{
      const tx=db.transaction("assets","readwrite");
      const request=tx.objectStore("assets").openCursor();
      request.onsuccess=()=>{
        const cursor=request.result;
        if (!cursor) return;
        const value=cursor.value;
        if (value.projectTitle===title) {
          for (const key of ["projectTitle","roomTitle","title","artist"]) delete value[key];
          cursor.update(value);
        }
        cursor.continue();
      };
      tx.oncomplete=resolve;tx.onerror=()=>reject(tx.error);
    });
    db.close();
  },museum.title);
  if (await editor.getAttribute("#account-menu","open")===null) await editor.click("#account-menu summary");
  await editor.click("#account-menu [data-cache-open]");
  await editor.locator("#browser-storage-result").filter({hasText:/nichts gelöscht/}).waitFor();
  const cachedMuseum=editor.locator("#browser-storage-media details").filter({has:editor.locator("summary",{hasText:"Zentrales Projekt: Schloss der Künste"})});
  assert.match(await cachedMuseum.locator("summary").textContent(),/60 Dateien/);
  assert.match(await cachedMuseum.locator(".storage-group-reasons").textContent(),/ohne gefundene Referenz/);
  await cachedMuseum.locator("summary").click();
  assert.equal(await cachedMuseum.locator(".storage-media-list > li").count(),60);
  assert.match(await cachedMuseum.textContent(),/Mona Lisa/);
  assert.deepEqual(errors,[]);
  console.log("OK: 60 Museumsbilder in gehostetem Spiel und Offline-HTML, Titel/Künstler/ALT, Tastatur, Zoom, echtes Wischen, Hochformat und Einzelbilder");
  console.log("Screenshots:",dir);
}
/** Schließt ausschließlich die lokalen Testprozesse. Keine Parameter; Rückgabe Promise ohne Ergebnis. */
async function finish() {if(browser) await browser.close();server.kill();}
run().catch(error=>{console.error(error);process.exitCode=1;}).finally(finish);
