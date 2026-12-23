/** Stellt die reine Zuordnungslogik für Browser und Node bereit. Parameter globale Umgebung, keine Rückgabe. */
(function exposeRecovery(root) {
"use strict";
/** Normalisiert Text für Vergleiche. Eingabe Text, Rückgabe String. */
function normalize(text) { return String(text ?? "").normalize("NFC").replace(/\s+/gu," ").trim(); }
/** Liest den Posttext vor den ersten Link und entfernt den Startkopf. Eingabe Record, Rückgabe Szenentext. */
function body(record) {
  const links=(record.facets ?? []).filter(f=>f.features?.some(x=>x.$type==="app.bsky.richtext.facet#link"));
  let text=record.text;
  if (links.length) {
    const end=Math.min(...links.map(f=>f.index.byteStart));
    text=new TextDecoder().decode(new TextEncoder().encode(text).slice(0,end));
  }
  text=text.replace(/^🏰[^\n]*#DungeonStart[^\n]*\n+/u,"");
  return normalize(text);
}
/** Ermittelt projektinterne Links eines Posts. Eingabe Record und Kontoprofil, Rückgabe Postschlüssel. */
function targets(record,account) {
  const result=[];
  for (const f of record.facets ?? []) for (const link of f.features ?? []) {
    if (link.$type!=="app.bsky.richtext.facet#link") continue;
    try {
      const url=new URL(link.uri);
      const parts=url.pathname.split("/").filter(Boolean).map(decodeURIComponent);
      if (url.protocol==="https:" && url.hostname==="bsky.app" && parts.length===4 && parts[0]==="profile" && parts[2]==="post"
          && [account.did,account.handle].includes(parts[1]) && /^[234567abcdefghij][234567abcdefghijklmnopqrstuvwxyz]{12}$/.test(parts[3])) result.push(parts[3]);
    } catch { /* Andere Links gehören nicht zur Geschichte. */ }
  }
  return [...new Set(result)];
}
/** Vergleicht einen gefundenen Graph mit einem Projekt. Eingabe Projektmetadaten, Posts und Startschlüssel. Rückgabe Bewertungsdetails. */
function matchProject(entry,posts,startKey,account) {
  const story=entry.project;
  const rooms=new Map();
  const ambiguous=[];
  const mismatched=[];
  const mapping={};
  const roomTitles={};
  for (const post of posts) {
    const key=post.uri.split("/").at(-1);
    const text=body(post.value);
    const exact=story.rooms.filter(room=>{
      let expected=room.title.trim();
      if (room.text.trim()) expected+="\n\n"+room.text.trim();
      if (room.ending) expected+="\n\nGeschichte beendet";
      return normalize(expected)===text;
    });
    if (exact.length===1 && !rooms.has(exact[0].id)) {
      rooms.set(exact[0].id,key);
      mapping[key]=exact[0].id;
      roomTitles[exact[0].id]=exact[0].title;
    } else if (exact.length>1 || (exact.length===1 && rooms.has(exact[0].id))) ambiguous.push(key);
    else mismatched.push(key);
  }
  const missing=story.rooms.filter(r=>!rooms.has(r.id)).map(r=>r.title);
  const auxiliary=[];
  for (const key of mismatched) {
    const post=posts.find(p=>p.uri.endsWith("/"+key));
    const heading=post.value.text.split("\n")[0].trim();
    const knownHeading=heading==="Dungeonkarte" || story.rooms.some(room=>heading==="Werkverzeichnis · "+room.title.trim());
    if (!knownHeading) continue;
    const queue=[key];
    const seen=new Set(queue);
    let linked=false;
    for (let i=0;i<queue.length;i++) {
      const current=posts.find(p=>p.uri.endsWith("/"+queue[i]));
      if (!current) continue;
      for (const target of targets(current.value,account)) {
        if (mapping[target]) linked=true;
        if (!seen.has(target)) {seen.add(target);queue.push(target);}
      }
    }
    if (linked) auxiliary.push(key);
  }
  const unknown=mismatched.filter(key=>!auxiliary.includes(key));
  const exits=[];
  for (const room of story.rooms) {
    if (!rooms.has(room.id)) continue;
    const post=posts.find(p=>p.uri.endsWith("/"+rooms.get(room.id)));
    const links=targets(post.value,account);
    for (const exit of room.exits) {
      if (!rooms.has(exit.to) || !links.includes(rooms.get(exit.to))) exits.push(room.title+" → "+exit.to);
    }
    const sceneLinks=links.filter(key=>mapping[key]);
    const allowed=new Set(room.exits.map(e=>rooms.get(e.to)));
    allowed.add(rooms.get(story.start)); // Optionale Top-Navigation.
    if (sceneLinks.some(key=>!allowed.has(key))) exits.push(room.title+" · zusätzliche Szenenverknüpfung");
  }
  return {id:entry.id,revision:entry.revision,title:story.title,total:story.rooms.length,matched:rooms.size,
    missing,ambiguous,mismatched:unknown,auxiliary,exits,mapping,roomTitles,
    exact:missing.length===0 && ambiguous.length===0 && unknown.length===0 && exits.length===0 && rooms.get(story.start)===startKey};
}
/** Gruppiert Kontoposts über Startmarkierungen und Links. Eingabe Map, Konto, Projektliste und optionale weitere Startschlüssel. Rückgabe Prüfgruppen. */
function analyze(posts,account,projects,extraRoots=[]) {
  const roots=new Set(extraRoots);
  for (const [key,post] of posts) {
    if (post.value.tags?.includes("DungeonStart") || /^🏰[^\n]*#DungeonStart/u.test(post.value.text)) roots.add(key);
  }
  const groups=[];
  for (const key of roots) {
    if (!posts.has(key)) continue;
    const visited=new Set([key]);
    const queue=[key];
    const found=[];
    const missing=[];
    const cross=[];
    for (let i=0;i<queue.length;i++) {
      const current=queue[i];
      const post=posts.get(current);
      if (!post) {missing.push(current);continue;}
      found.push(post);
      for (const target of targets(post.value,account)) {
        if (target!==key && roots.has(target)) {cross.push(target);continue;}
        if (!visited.has(target)) {visited.add(target);queue.push(target);}
      }
    }
    const title=posts.get(key).value.text.split("\n")[0].replace(/^🏰\s*/u,"").replace(/\s*#DungeonStart.*$/u,"").trim();
    const matches=projects.map(p=>matchProject(p,found,key,account)).sort((a,b)=>b.matched-a.matched);
    const exact=matches.filter(m=>m.exact);
    let automatic=null;
    if (exact.length===1 && !missing.length && !cross.length) automatic=exact[0].id;
    groups.push({key,title,posts:found,missing,cross,matches,automatic});
  }
  return groups;
}
/** Baut die Historie mit echten URI/CID-Belegen für ein geprüftes Projekt. Eingabe Gruppe, Zuordnung und Konto. Rückgabe Historienobjekt. */
function history(group,match,account) {
  const ordered=[...group.posts.filter(p=>!p.uri.endsWith("/"+group.key)),group.posts.find(p=>p.uri.endsWith("/"+group.key))];
  const posts=ordered.map(post=>{
    const key=post.uri.split("/").at(-1);
    let title=post.value.text.split("\n")[0].trim();
    if (match.mapping[key]) title=match.roomTitles[match.mapping[key]];
    return {key,room:{title},record:post.value,receipt:{uri:post.uri,cid:post.cid,account:account.did},removed:false};
  });
  return {version:1,account:account.did,publications:[{
    title:match.title,complete:!!group.automatic && match.exact && !group.missing.length && !group.cross.length,
    removalStarted:false,removalComplete:false,posts
  }]};
}
const api={normalize,body,targets,matchProject,analyze,history};
if (typeof module!=="undefined" && module.exports) module.exports=api;
else root.DungeonHistoryRecovery=api;
})(globalThis);
