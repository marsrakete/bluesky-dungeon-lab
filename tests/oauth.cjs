const {chromium} = require("playwright");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const crypto = require("node:crypto");
const {spawn, execFileSync} = require("node:child_process");
const assert = require("node:assert/strict");

/** Prüft Login, echte Formularnavigation und OAuth mit isolierter SQLite-Datenbank. Keine Parameter; liefert ein Promise ohne Ergebnis. */
async function run() {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "dungeon-oauth-"));
  const base = "http://127.0.0.1:18475";
  const redirect = "https://chatgpt.com/connector_platform_oauth_redirect";
  const secret = crypto.randomBytes(24).toString("hex");
  const env = {...process.env, LAB_CONFIG:path.resolve("tests/local.php"), LAB_TEST_DIR:dir, LAB_TEST_URL:base, LAB_SECRET:secret};
  env.LAB_HASH = execFileSync("php", ["-r", "echo password_hash(getenv('LAB_SECRET'),PASSWORD_DEFAULT);"], {env}).toString();
  fs.mkdirSync(dir + "/www", {recursive:true});
  execFileSync("php", ["server/setup.php", env.LAB_CONFIG], {env});
  const server = spawn("php", ["-S", "127.0.0.1:18475", path.resolve("server/index.php")], {env, stdio:"ignore", windowsHide:true});
  let browser;
  try {
    for (let attempt = 0; attempt < 40; attempt++) {
      try { await fetch(base + "/login"); break; }
      catch { await new Promise(resolve => setTimeout(resolve, 100)); }
    }
    browser = await chromium.launch({channel:"msedge", headless:true});
    const context = await browser.newContext();
    const page = await context.newPage();
    const state = "unchanged + / ? & = ä %25";
    const verifier = crypto.randomBytes(32).toString("hex");
    const parameters = {client_id:"dungeon-chatgpt", redirect_uri:redirect, resource:base + "/mcp", scope:"dungeon", response_type:"code", state, code_challenge_method:"S256", code_challenge:crypto.createHash("sha256").update(verifier).digest("base64url")};
    const authorize = base + "/oauth/authorize?" + new URLSearchParams(parameters);
    // Der Callback wird lokal abgefangen; es gehen weder Codes noch Testdaten an ChatGPT.
    await context.route("https://chatgpt.com/**", route => route.fulfill({status:200, contentType:"text/html", body:"<!doctype html><title>Lokaler Callback</title>Callback angekommen"}));
    const violations = [];
    page.on("console", message => { if (message.text().includes("form-action")) violations.push(message.text()); });
    await page.goto(authorize);
    assert.equal(new URL(page.url()).pathname, "/login");
    await page.locator('[name="username"]').fill("tester");
    await page.locator('[name="password"]').fill(secret);
    await Promise.all([page.waitForURL(url => url.pathname === "/oauth/authorize"), page.getByRole("button", {name:"Anmelden", exact:true}).click()]);
    const csrf = await page.locator('[name="csrf"]').inputValue();
    for (const badRedirect of [redirect + "/", redirect + "?extra=1", "https://chatgpt.com.evil.example/connector_platform_oauth_redirect", "https://example.com/callback"]) {
      const bad = await context.request.get(base + "/oauth/authorize?" + new URLSearchParams({...parameters, redirect_uri:badRedirect}), {maxRedirects:0});
      assert.equal(bad.status(), 422);
      assert.equal(bad.headers().location, undefined);
    }
    const badCsrf = await context.request.post(authorize, {headers:{Origin:base}, form:{allow:"yes", csrf:"wrong"}, maxRedirects:0});
    assert.equal(badCsrf.status(), 403);
    const approved = await context.request.post(authorize, {headers:{Origin:base}, form:{allow:"yes", csrf}, maxRedirects:0});
    assert.equal(approved.status(), 303);
    let callback = new URL(approved.headers().location);
    assert.equal(callback.origin + callback.pathname, redirect);
    assert.equal(callback.searchParams.get("state"), state);
    assert.equal(callback.searchParams.get("iss"), base);
    assert.match(callback.searchParams.get("code"), /^[a-f0-9]{64}$/);
    await page.getByRole("button", {name:"Zugriff erlauben"}).click();
    if (process.argv.includes("--expect-blocked")) {
      await page.waitForTimeout(500);
      assert.ok(violations.length, "Die alte CSP muss den Browser-Redirect reproduzierbar blockieren.");
      assert.notEqual(new URL(page.url()).origin, "https://chatgpt.com");
      console.log("REPRODUZIERT: HTTP 303 korrekt, Browser blockiert den Callback wegen form-action 'self'.");
    } else {
      await page.waitForURL(redirect + "?**");
      assert.equal(violations.length, 0);
      callback = new URL(page.url());
      assert.equal(callback.searchParams.get("state"), state);
      assert.equal(callback.searchParams.get("iss"), base);
      assert.match(callback.searchParams.get("code"), /^[a-f0-9]{64}$/);
      console.log("OK: Browser erreicht exakt den registrierten Callback mit unverändertem state, Code und iss.");
    }
    const form = {...parameters, grant_type:"authorization_code", code:callback.searchParams.get("code"), code_verifier:verifier, client_secret:secret};
    const wrongVerifier = await context.request.post(base + "/oauth/token", {form:{...form, code_verifier:"x".repeat(64)}});
    assert.equal(wrongVerifier.status(), 400);
    const result = await context.request.post(base + "/oauth/token", {form});
    assert.equal(result.status(), 200);
    const pair = await result.json();
    assert.ok(pair.access_token && pair.refresh_token);
    assert.equal((await context.request.post(base + "/oauth/token", {form})).status(), 400);
    const mcp = await context.request.post(base + "/mcp", {headers:{Authorization:"Bearer " + pair.access_token}, data:{jsonrpc:"2.0", id:1, method:"tools/list"}});
    assert.equal(mcp.status(), 200);
    assert.ok((await mcp.json()).result.tools.some(tool => tool.name === "list_projects"));
    const discovery = await (await context.request.get(base + "/.well-known/oauth-authorization-server")).json();
    assert.equal(discovery.issuer, callback.searchParams.get("iss"));
    assert.equal(discovery.authorization_response_iss_parameter_supported, true);
    console.log("OK: Exakte Redirect-Prüfung, CSRF, PKCE, einmaliger Code, Tokenwechsel und authentifiziertes MCP.");
  } finally {
    if (browser) await browser.close();
    const stopped = new Promise(resolve => server.once("exit", resolve));
    server.kill();
    await stopped;
    fs.rmSync(dir, {recursive:true, force:true});
  }
}
run().catch(error => {console.error(error); process.exitCode = 1;});
