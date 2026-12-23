const fs=require("node:fs");
const path=require("node:path");
const os=require("node:os");
const assert=require("node:assert/strict");
const {spawn}=require("node:child_process");

/** Prüft öffentliche Icons und private Endpunkte mit isoliertem PHP-Server. Keine Parameter, Rückgabe Promise. */
async function run() {
  const temp=fs.mkdtempSync(path.join(os.tmpdir(),"dungeon-icons-"));
  const base="http://127.0.0.1:18474";
  const env={...process.env,LAB_CONFIG:path.resolve("tests/local.php"),LAB_TEST_DIR:temp,LAB_TEST_URL:base};
  const serverProcess=spawn("php",["-S","127.0.0.1:18474",path.resolve("server/index.php")],{env,stdio:["ignore","ignore","pipe"],windowsHide:true});
  let errors="";
  serverProcess.stderr.on("data",chunk=>{errors+=chunk.toString()});
  try {
    let ready=false;
    for(let i=0;i<30;i++) {
      try {await fetch(base+"/favicon.svg");ready=true;break;}
      catch {await new Promise(resolve=>setTimeout(resolve,100));}
    }
    assert.ok(ready,errors);
    for(const [file,type]of [["favicon.svg","image/svg+xml"],["favicon-32.png","image/png"],["favicon.ico","image/x-icon"],["apple-touch-icon.png","image/png"],["og-dungeon.jpg","image/jpeg"]]) {
      const response=await fetch(base+"/"+file+"?v=2",{redirect:"manual"});
      assert.equal(response.status,200);
      assert.equal(response.headers.get("location"),null);
      assert.equal(response.headers.get("content-type"),type);
      assert.match(response.headers.get("cache-control"),/public/);
      assert.deepEqual(Buffer.from(await response.arrayBuffer()),fs.readFileSync(file));
      const head=await fetch(base+"/"+file,{method:"HEAD"});
      assert.equal(head.status,200);
      assert.equal(Number(head.headers.get("content-length")),fs.statSync(file).size);
      assert.equal((await head.arrayBuffer()).byteLength,0);
    }
    assert.equal((await fetch(base+"/favicon.svg",{method:"POST"})).status,405);
    const login=await fetch(base+"/login");
    assert.equal(login.status,200);
    assert.match(login.headers.get("content-security-policy"),/img-src 'self'/);
    const text=await login.text();
    assert.match(text,/rel="icon" href="\/favicon.svg\?v=2"/);
    assert.match(text,/apple-touch-icon.png\?v=2/);
    assert.equal((await fetch(base+"/api")).status,401);
    assert.equal((await fetch(base+"/mcp")).status,401);
    assert.equal((await fetch(base+"/",{redirect:"manual"})).status,303);
    console.log("OK: SVG, PNG, ICO und Touch-Icon ohne Anmeldung, HEAD, Cache, Login-Verweise, CSP und geschützte API");
  } finally {serverProcess.kill();}
}
run().catch(error=>{console.error(error);process.exitCode=1});
