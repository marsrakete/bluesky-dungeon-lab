/** Stellt die Sitzung für automatische Projektspeicherung bereit. Eingabe globale Umgebung, keine Rückgabe. */
(function exposeProjectSession(root) {
"use strict";
class ProjectSession {
  /** Erstellt eine Speichersitzung. Eingabe callbacks capture, write, backup, changed und optionale delay. Rückgabe Instanz. */
  constructor(options) {
    this.options=options;
    this.binding=null;
    this.pending=false;
    this.blocked=null;
    this.sequence=0;
    this.timer=null;
    this.running=null;
    this.paused=false;
    this.localQueue=Promise.resolve();
  }
  /** Ordnet einen geladenen Serverstand zu. Eingabe ID und Revision oder null, keine Rückgabe. */
  attach(binding) {
    if (this.running) throw new Error("Speicherung läuft noch.");
    clearTimeout(this.timer);
    this.binding=binding;
    this.pending=false;
    this.blocked=null;
    this.sequence++;
    this.notify();
  }
  /** Meldet den Zustand an die Oberfläche. Keine Parameter oder Rückgabe. */
  notify() { this.options.changed(this); }
  /** Reiht eine lokale Wiederherstellungskopie ein. Eingabe Snapshot und Bindung, Rückgabe Promise. */
  backup(snapshot,binding) {
    this.localQueue=this.localQueue.catch(ignoreBackupError).then(()=>this.options.backup(snapshot,binding));
    this.localQueue.catch(ignoreBackupError);
    return this.localQueue;
  }
  /** Merkt eine Bearbeitung vor und startet die verzögerte Speicherung. Keine Parameter oder Rückgabe. */
  touch() {
    this.pending=true;
    this.sequence++;
    this.backup(structuredClone(this.options.capture()),{...this.binding,pending:true});
    clearTimeout(this.timer);
    this.timer=setTimeout(()=>this.flush().catch(ignoreSaveError),this.options.delay ?? 700);
    this.notify();
  }
  /** Speichert alle bis dahin vorgemerkten Bearbeitungen nacheinander. Keine Parameter, Rückgabe Promise. */
  async flush() {
    clearTimeout(this.timer);
    if (this.paused) return;
    if (this.running) {
      await this.running;
      if (this.pending) return this.flush();
      return;
    }
    if (this.blocked) throw this.blocked;
    if (!this.pending) return;
    if (!this.binding) throw new Error("Bitte zuerst ein Projekt öffnen oder anlegen.");
    this.running=this.drain();
    this.notify();
    try { await this.running; }
    finally { this.running=null;this.notify(); }
  }
  /** Führt die Schreibwarteschlange aus. Keine Parameter, Rückgabe Promise. */
  async drain() {
    try {
      while (this.pending && !this.paused) {
        const sequence=this.sequence;
        const snapshot=structuredClone(this.options.capture());
        const saved=await this.options.write({...this.binding},snapshot);
        this.binding={id:saved.id,revision:saved.revision};
        if (sequence===this.sequence) this.pending=false;
        try {
          await this.backup(structuredClone(this.options.capture()),{...this.binding,pending:this.pending});
        } catch { /* Der Serverstand wurde gespeichert. Lokale Ablage kann separat fehlen. */ }
      }
    } catch (error) {
      this.blocked=error;
      this.notify();
      throw error;
    }
  }
  /** Versucht einen fehlgeschlagenen Netzwerkschreibzugriff erneut. Keine Parameter, Rückgabe Promise. */
  async retry() {
    if (this.paused) return;
    if (this.blocked?.status===409) throw this.blocked;
    this.blocked=null;
    return this.flush();
  }
  /** Hält neue Schreibversuche für einen sicheren Projektwechsel an und wartet laufende Aktionen ab. Keine Parameter; Rückgabe Promise ohne Ergebnis. */
  async pause() {
    this.paused=true;
    clearTimeout(this.timer);
    if (this.running) await this.running.catch(ignoreSaveError);
    await this.localQueue.catch(ignoreBackupError);
  }
  /** Setzt nach beendetem oder abgebrochenem Projektwechsel die normale Speicherung fort. Keine Parameter oder Rückgabe. */
  resume() {
    clearTimeout(this.timer);
    this.paused=false;
    if (this.pending && !this.blocked) this.timer=setTimeout(()=>this.flush().catch(ignoreSaveError),this.options.delay ?? 700);
  }
}
/** Behandelt einen bereits in der Oberfläche angezeigten Schreibfehler. Eingabe Fehler, keine Rückgabe. */
function ignoreSaveError(error) {}
/** Verhindert unbehandelte lokale Speicherfehler. Eingabe Fehler, keine Rückgabe. */
function ignoreBackupError(error) {}
if (typeof module!=="undefined" && module.exports) module.exports=ProjectSession;
else root.DungeonProjectSession=ProjectSession;
})(globalThis);
