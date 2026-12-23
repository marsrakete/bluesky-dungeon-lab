const fs=require("node:fs");
const path=require("node:path");
const crypto=require("node:crypto");
const {Resvg}=require("@resvg/resvg-js");
const sharp=require("sharp");

/** Rendert die gemeinsame SVG-Vorlage als JPEG und aktualisiert Bildversion und ALT-Texte im statischen Editor. Keine Parameter; Rückgabe Promise ohne Ergebnis. */
async function build() {
  const root=path.resolve(__dirname,"..");
  const source=fs.readFileSync(path.join(root,"assets/og-dungeon.svg"),"utf8");
  const alt=source.match(/<desc id="desc">([^<]+)<\/desc>/)[1];
  const renderer=new Resvg(source,{fitTo:{mode:"width",value:1200},font:{loadSystemFonts:true,defaultFontFamily:"Segoe UI"}});
  const output=await sharp(renderer.render().asPng()).jpeg({quality:92,mozjpeg:true,chromaSubsampling:"4:4:4"}).toBuffer();
  const metadata=await sharp(output).metadata();
  if (metadata.width!==1200 || metadata.height!==630) throw new Error("OG-Bild muss 1200 × 630 Pixel groß sein.");
  fs.writeFileSync(path.join(root,"og-dungeon.jpg"),output);
  const version=crypto.createHash("sha256").update(output).digest("hex").slice(0,12);
  const editor=path.join(root,"index.html");
  let html=fs.readFileSync(editor,"utf8");
  html=html.replace(/https:\/\/marsrakete\.github\.io\/bluesky-dungeon-lab\/og-dungeon\.jpg(?:\?v=[a-f0-9]+)?/g,"https://marsrakete.github.io/bluesky-dungeon-lab/og-dungeon.jpg?v="+version);
  html=html.replace(/(<meta (?:property="og:image:alt"|name="twitter:image:alt") content=")[^"]*(">)/g,"$1"+alt+"$2");
  fs.writeFileSync(editor,html);
  console.log("og-dungeon.jpg · 1200 × 630 · "+output.length+" Bytes · v="+version);
}
build().catch(error=>{console.error(error);process.exitCode=1;});
