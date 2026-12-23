const assert=require("node:assert/strict");
const ProjectSession=require("../project-session");
/** Testet Schreibreihenfolge, Konflikte und Wiederholung ohne Browser. Keine Parameter, Rückgabe Promise. */
async function run() {
  let value={text:"eins"};
  let release;
  const writes=[];
  const backups=[];
  const first=new Promise(resolve=>{release=resolve});
  const session=new ProjectSession({
    delay:100000,
    capture(){return value},
    async write(binding,snapshot){
      writes.push({binding,snapshot});
      if(writes.length===1)await first;
      return {id:binding.id,revision:binding.revision+1};
    },
    async backup(snapshot,binding){backups.push({snapshot,binding})},
    changed(){}
  });
  session.attach({id:"test",revision:1});
  session.touch();
  const flush=session.flush();
  assert.throws(()=>session.attach(null),/läuft/);
  value={text:"zwei"};
  session.touch();
  release();
  await flush;
  assert.equal(writes.length,2);
  assert.equal(writes[0].snapshot.text,"eins");
  assert.equal(writes[1].snapshot.text,"zwei");
  assert.equal(writes[1].binding.revision,2);
  assert.equal(session.binding.revision,3);
  assert.equal(session.pending,false);
  assert.equal(backups.at(-1).binding.pending,false);
  const conflict=new Error("Versionskonflikt");conflict.status=409;
  session.options.write=async function rejectStaleWrite(){throw conflict};
  session.touch();
  await assert.rejects(session.flush(),/Versionskonflikt/);
  assert.equal(session.pending,true);
  await assert.rejects(session.retry(),/Versionskonflikt/);
  session.attach({id:"test",revision:9});
  let offline=true;
  session.options.write=async function saveAfterConnection(binding){
    if(offline)throw new Error("offline");
    return {id:binding.id,revision:binding.revision+1};
  };
  session.touch();
  await assert.rejects(session.flush(),/offline/);
  assert.equal(session.pending,true);
  offline=false;
  await session.retry();
  assert.equal(session.pending,false);
  session.attach(null);
  console.log("OK: Schreibreihenfolge, Revisionen, Wiederherstellungskopie, Konfliktstopp und Netzwerkwiederholung");
}
run();
