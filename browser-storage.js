/** Stellt eine kontobezogene Speicherprüfung bereit. Eingabe globale Umgebung; keine Rückgabe. */
(function exposeBrowserStorage(root) {
"use strict";
/** Verwaltet ausschließlich Medien des aktuellen Lab-Kontos. */
class BrowserStorage {
  /** Übernimmt Speicher, Präfix, Projekt-Key, Datenbankfunktion und Speicherreferenzen. Eingabe Optionen; Rückgabe Instanz. */
  constructor(options) {this.options=options;}
  /** Prüft die Zugehörigkeit eines rohen localStorage-Schlüssels. Eingabe Name; Rückgabe bool. */
  owns(name) {
    if (this.options.prefix) return name.startsWith(this.options.prefix+"bluesky-dungeon-lab-");
    return name.startsWith("bluesky-dungeon-lab-");
  }
  /** Sammelt Medienreferenzen mit Projekt, Raum und Schutzgrund. Eingabe JSON-Wert, ID-Menge, Referenzkarte und Herkunft; keine Rückgabe. */
  collect(value,ids,references,context) {
    if (!value || typeof value!=="object") return;
    const location={...context};
    if (typeof value.title==="string" && (Array.isArray(value.rooms) || Array.isArray(value.posts))) location.project=value.title;
    if (typeof value.title==="string" && Array.isArray(value.exits)) location.room=value.title;
    if (typeof value.room?.title==="string") location.room=value.room.title;
    if (typeof value.assetId==="string") {
      ids.add(value.assetId);
      let name="";
      if (typeof value.title==="string") name=value.title;
      if (typeof value.artist==="string" && value.artist) {
        if (name) name+=" — ";
        name+=value.artist;
      }
      const reference={...location,name};
      if (!references.has(value.assetId)) references.set(value.assetId,[]);
      const entries=references.get(value.assetId);
      if (!entries.some(entry=>JSON.stringify(entry)===JSON.stringify(reference))) entries.push(reference);
    }
    for (const child of Object.values(value)) this.collect(child,ids,references,location);
  }
  /** Benennt die schützende lokale Ablage ohne geheime Werte anzuzeigen. Eingabe roher Schlüssel und JSON-Daten; Rückgabe Herkunftstext. */
  sourceFor(key,value) {
    const local=key.slice(this.options.prefix.length);
    if (local===this.options.key+"-recovery") return "Vorherige Wiederherstellungskopie";
    if (local===this.options.key) {
      if (value.localBinding?.pending===true) return "Nicht gespeicherte Browseränderungen";
      if (value.localBinding?.pending===false) return "Gespeicherte Browser-Projektkopie";
      return "Browser-Projektkopie mit unbekanntem Speicherstatus";
    }
    if (local.includes("publication-archive")) return "Bluesky-Veröffentlichungshistorie";
    if (local.includes("publication-v1")) return "Bluesky-Veröffentlichungsplan";
    return "Weiterer lokaler Lab-Datensatz";
  }
  /** Liest lokale Schlüssel und schützt jede referenzierte Datei. Keine Parameter; Rückgabe Bericht und Referenzmenge. */
  roots() {
    const storage=this.options.storage;
    const ids=new Set();
    const references=new Map();
    const rows=[];
    let safe=true;
    let ownBytes=0;
    let otherBytes=0;
    for (let index=0;index<storage.length;index++) {
      const key=storage.key(index);
      const value=storage.getItem(key);
      if (value===null) continue;
      const bytes=(key.length+value.length)*2;
      if (!this.owns(key)) {otherBytes+=bytes;continue;}
      ownBytes+=bytes;
      rows.push({key,bytes});
      // Einstellungen und Zugangsdaten sind Strings; nur JSON-Objekte können Medien referenzieren.
      const trimmed=value.trimStart();
      if (trimmed.startsWith("{") || trimmed.startsWith("[")) {
        try {
          const parsed=JSON.parse(value);
          this.collect(parsed,ids,references,{source:this.sourceFor(key,parsed),project:"",room:""});
        }
        catch {safe=false;}
      }
    }
    for (const entry of this.options.current()) {
      let value=entry;
      let source="Aktuell geöffnete Browserdaten";
      if (entry && typeof entry.source==="string" && Object.hasOwn(entry,"value")) {value=entry.value;source=entry.source;}
      this.collect(value,ids,references,{source,project:"",room:""});
    }
    return {ids,references,rows,safe,ownBytes,otherBytes};
  }
  /** Führt eine Aktion unter kontobezogener Browsersperre aus, soweit unterstützt. Eingabe Callback; Rückgabe Promise mit Ergebnis. */
  async locked(operation) {
    if (root.navigator?.locks) return root.navigator.locks.request("dungeon-cache:"+this.options.prefix,operation);
    return operation();
  }
  /** Prüft Größe und verwaiste Medien oder entfernt nur diese. Eingabe Löschmodus und optional bestätigter sauberer Projektwert; Rückgabe Promise mit Bericht. */
  async scan(remove=false,confirmedCopy=null) {
    const db=await this.options.database();
    const roots=this.roots();
    const copyKey=this.options.prefix+this.options.key;
    let removedCopy=false;
    if (remove && confirmedCopy!==null && this.options.storage.getItem(copyKey)===confirmedCopy) {
      const copy=JSON.parse(confirmedCopy);
      if (copy.localBinding?.pending===false) {
        this.options.storage.removeItem(copyKey);
        removedCopy=true;
      }
    }
    const fresh=this.roots();
    // Ein kürzlich hochgeladenes Bild kann noch auf die Übernahme in die Szene warten.
    const cutoff=Date.now()-5*60*1000;
    const result={ownBytes:fresh.ownBytes,otherBytes:fresh.otherBytes,rows:fresh.rows,mediaBytes:0,mediaCount:0,orphanBytes:0,orphanCount:0,referencedCount:0,recentCount:0,blockedCount:0,media:[],removedCount:0,removedCopy,safe:roots.safe && fresh.safe};
    let mode="readonly";
    if (remove && result.safe) mode="readwrite";
    await new Promise((resolve,reject)=>{
      const transaction=db.transaction("assets",mode);
      const request=transaction.objectStore("assets").openCursor();
      request.onsuccess=()=>{
        const cursor=request.result;
        if (!cursor) return;
        const item=cursor.value;
        let bytes=0;
        if (typeof item.data==="string") bytes=item.data.length*2;
        result.mediaCount++;
        result.mediaBytes+=bytes;
        const references=fresh.references.get(item.assetId) || [];
        const reasons=[];
        let removable=false;
        if (references.length) {
          result.referencedCount++;
          for (const reference of references) reasons.push(reference.source);
        } else if (!result.safe) {
          result.blockedCount++;
          reasons.push("Geschützt: Lokale Referenzen sind nicht vollständig lesbar");
        } else if (item.cachedAt && item.cachedAt>=cutoff) {
          result.recentCount++;
          reasons.push("Vorübergehend geschützt: vor weniger als fünf Minuten gespeichert, ohne gefundene Referenz");
        } else {
          removable=true;
          result.orphanCount++;
          result.orphanBytes+=bytes;
          reasons.push("Nicht mehr referenziert; kann bereinigt werden");
          if (remove) {cursor.delete();result.removedCount++;}
        }
        let kind="Medium";
        if (typeof item.data==="string" && item.data.startsWith("data:image/")) kind="Bild";
        else if (typeof item.data==="string" && item.data.startsWith("data:video/")) kind="Video";
        result.media.push({id:item.assetId,bytes,kind,references,reasons:[...new Set(reasons)],removable,lastProject:item.projectTitle || "",lastRoom:item.roomTitle || "",name:item.title || "",artist:item.artist || ""});
        cursor.continue();
      };
      transaction.oncomplete=resolve;
      transaction.onerror=()=>reject(transaction.error);
      transaction.onabort=()=>reject(transaction.error || new Error("Browser-Speicher konnte nicht geprüft werden."));
    });
    return result;
  }
  /** Erstellt eine Speicherübersicht ohne Löschungen. Keine Parameter; Rückgabe Promise mit Bericht. */
  async inspect() {return this.locked(()=>this.scan());}
  /** Bereinigt verwaiste Medien und optional eine serverbestätigte saubere Kopie. Eingabe Originalwert oder null; Rückgabe Promise mit Bericht. */
  async cleanup(confirmedCopy=null) {return this.locked(()=>this.scan(true,confirmedCopy));}
  /** Entfernt die aktuelle Projektkopie und nur Medien, die keine andere lokale Ablage referenziert. Eingabe aktuelles Projekt; Rückgabe Promise mit Löschbericht. */
  async closeProject(project,binding=null) {
    const targetId=binding?.id || null;
    return this.locked(async function removeCurrentProject() {
      const activeIds=new Set();
      const references=new Map();
      this.collect(project,activeIds,references,{source:"Aktuell geschlossenes Projekt",project:"",room:""});
      const protectedIds=new Set();
      let safe=true;
      for (let index=0;index<this.options.storage.length;index++) {
        const key=this.options.storage.key(index);
        const raw=this.options.storage.getItem(key);
        if (raw===null || !this.owns(key)) continue;
        const trimmed=raw.trimStart();
        if (!trimmed.startsWith("{") && !trimmed.startsWith("[")) continue;
        try {
          const value=JSON.parse(raw);
          if (key===this.options.prefix+this.options.key) {
            this.collect(value,activeIds,new Map(),{source:"Aktuell geschlossene Projektkopie",project:"",room:""});
            continue;
          }
          this.collect(value,protectedIds,new Map(),{source:this.sourceFor(key,value),project:"",room:""});
        }
        catch {safe=false;}
      }
      let removedCount=0;
      if (safe && activeIds.size) {
        const db=await this.options.database();
        await new Promise((resolve,reject)=>{
          const transaction=db.transaction("assets","readwrite");
          const cursor=transaction.objectStore("assets").openCursor();
          cursor.onsuccess=()=>{
            const item=cursor.result;
            if (!item) return;
            if (activeIds.has(item.value.assetId) && !protectedIds.has(item.value.assetId)) {
              item.delete();
              removedCount++;
            }
            item.continue();
          };
          transaction.oncomplete=resolve;
          transaction.onerror=()=>reject(transaction.error);
          transaction.onabort=()=>reject(transaction.error || new Error("Projektmedien konnten nicht entfernt werden."));
        });
      }
      const selectionKey=this.options.prefix+this.options.key+"-selection";
      let removedSelection=false;
      const selected=this.options.storage.getItem(selectionKey);
      if (selected!==null) {
        let matches=!targetId;
        try {
          const selection=JSON.parse(selected);
          if (targetId && selection.id===targetId) matches=true;
        } catch {matches=false;}
        if (matches) {this.options.storage.removeItem(selectionKey);removedSelection=true;}
      }
      this.options.storage.removeItem(this.options.prefix+this.options.key);
      return {removedCount,safe,removedSelection};
    }.bind(this));
  }
}
root.DungeonBrowserStorage=BrowserStorage;
})(globalThis);
