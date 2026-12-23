const assert=require("node:assert/strict");
const h=require("../history-recovery");
const account={did:"did:plc:testaccount",handle:"test.bsky.social"};
const root="2222222222222",end="2222222222223";
const story={version:1,title:"Test",start:"start",rooms:[
  {id:"start",title:"Start",text:"Hallo",exits:[{to:"end",label:"Weiter"}]},
  {id:"end",title:"Ende",text:"Fertig",exits:[],ending:true}
]};
/** Erstellt einen öffentlichen Testrecord mit optionalem Ziel. Parameter Schlüssel, Text, Ziel, Rückgabe Record. */
function post(key,text,target) {
  const record={$type:"app.bsky.feed.post",text,createdAt:"2026-12-22T00:00:00Z"};
  if(target) {
    const start=new TextEncoder().encode(text+"\n").length;
    record.text+="\nWeiter";
    record.facets=[{index:{byteStart:start,byteEnd:start+6},features:[{$type:"app.bsky.richtext.facet#link",uri:"https://bsky.app/profile/"+account.did+"/post/"+target}]}];
  }
  return {uri:"at://"+account.did+"/app.bsky.feed.post/"+key,cid:"testcid-"+key,value:record};
}
const records=new Map([[root,post(root,"🏰 Test #DungeonStart\n\nStart\n\nHallo",end)],[end,post(end,"Ende\n\nFertig\n\nGeschichte beendet")]]);
const entry={id:"test",revision:1,project:story};
let group=h.analyze(records,account,[entry])[0];
assert.equal(group.automatic,"test");
const history=h.history(group,group.matches[0],account);
assert.equal(history.publications[0].posts.at(-1).key,root);
assert.equal(history.publications[0].posts[0].receipt.cid,"testcid-"+end);
assert.equal(history.publications[0].posts[0].room.title,"Ende");
assert.equal(h.analyze(records,account,[entry,{...entry,id:"duplicate"}])[0].automatic,null);
const missing=new Map(records);missing.delete(end);
assert.deepEqual(h.analyze(missing,account,[entry])[0].missing,[end]);
const edited=new Map(records);edited.set(end,post(end,"Ende\n\nAnders"));
assert.equal(h.analyze(edited,account,[entry])[0].automatic,null);
assert.equal(h.history(h.analyze(edited,account,[entry])[0],group.matches[0],account).publications[0].complete,false);
const cyclic=new Map(records);cyclic.set(end,post(end,"Ende\n\nFertig\n\nGeschichte beendet",root));
assert.equal(h.analyze(cyclic,account,[entry])[0].posts.length,2);
assert.deepEqual(h.targets({facets:[{features:[{$type:"app.bsky.richtext.facet#link",uri:"https://bsky.app/profile/other.bsky.social/post/"+root}]}]},account),[]);
console.log("OK: Zuordnung, CID/URI, Startpost, Duplikate, Lücken, Textänderungen, Zyklen, Kontotrennung");
