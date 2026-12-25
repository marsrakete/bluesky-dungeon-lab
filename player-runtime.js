/** Initialisiert das eigenständige Spiel mit Karussells, Bildbeschreibungen und Vergrößerung. Keine Parameter; keine Rückgabe. Alle Vorlagen und Stile sind für den HTML-Download eingebettet. */
function dungeonPlayerRuntime() {
  const main=document.querySelector("main[data-player]");
  if (!main) return;
  const templates=document.createElement("template");
  templates.innerHTML=`
    <style>
      [hidden]{display:none!important}*{box-sizing:border-box}body{margin:0;background:#111322;color:#faf8ef;font:1.12rem/1.6 system-ui}
      .player-intro,main[data-player]{width:min(92%,70rem);margin:clamp(1.5rem,5vh,4rem) auto}.player-intro{min-height:75svh;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center}
      main[data-player]>article:not([hidden]){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:clamp(1.25rem,4vw,3rem);align-items:start;outline:none}
      main[data-player]>article:not(:has(aside)){grid-template-columns:minmax(0,42rem);justify-content:center}
      h1{line-height:1.2;overflow-wrap:anywhere}.scene-content{min-width:0}.scene-content>p,.image-description p{white-space:pre-wrap;overflow-wrap:anywhere}
      .player-media{min-width:0}figure{margin:0}.player-slide figcaption{font-weight:650;margin:.75rem 0 .4rem;overflow-wrap:anywhere}
      .player-zoom{padding:0!important;margin:0!important;background:#080b16!important;border:1px solid #444963!important;width:100%;border-radius:.8rem;cursor:zoom-in;touch-action:pan-y}
      .player-zoom img{display:block;width:100%;height:min(52svh,32rem);object-fit:contain;border-radius:.8rem}
      video{display:block;width:100%;max-height:52svh;object-fit:contain;border-radius:.8rem;background:#080b16}
      .image-description{margin:.5rem 0 1rem;font-size:1rem;color:#c6cae4}.image-description summary{cursor:pointer;font-weight:600}.image-description p{margin:.45rem 0 0}
      button,.scene-choices a,.player-footer a{display:block;color:#121326;background:#ffcd78;font:inherit;font-weight:650;padding:.7rem 1rem;margin:.6rem 0;border-radius:.65rem;border:none;cursor:pointer;text-decoration:none}
      button:hover,.scene-choices a:hover,.player-footer a:hover{filter:brightness(1.12)}button:disabled{opacity:.4;cursor:default}button:focus-visible,a:focus-visible,summary:focus-visible,.player-media:focus-visible{outline:3px solid #8cc8ff;outline-offset:4px}
      .carousel-controls{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin:.65rem 0}.carousel-controls button{margin:0;font-size:1rem}.carousel-count{white-space:nowrap;font-size:.95rem;color:#c6cae4}
      .player-footer{width:min(92%,70rem);margin:2rem auto}.player-footer a{display:inline-block}
      .player-lightbox{width:min(96vw,80rem);max-height:96svh;padding:clamp(.8rem,3vw,2rem);background:#111322;color:#faf8ef;border:1px solid #565d7c;border-radius:1rem;overflow:auto}.player-lightbox::backdrop{background:#050714ed}
      .player-lightbox-header{display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-bottom:1rem}.player-lightbox-header h2{margin:0;font-size:1.2rem}.player-lightbox-header button{margin:0}.player-lightbox img{display:block;width:100%;height:auto;max-height:70svh;object-fit:contain}.player-lightbox figcaption{margin-top:1rem;font-weight:650}
      @media(max-width:760px){main[data-player]>article:not([hidden]){grid-template-columns:minmax(0,1fr)}.player-zoom img{height:min(42svh,24rem)}video{max-height:42svh}.scene-content h1{margin-top:.25rem}.carousel-controls button{padding:.65rem .7rem}}
    </style>
    <template id="player-carousel-template"><nav class="carousel-controls" aria-label="Bilder dieses Raums"><button type="button" class="carousel-previous" aria-label="Vorheriges Bild">← Zurück</button><span class="carousel-count" aria-live="polite" aria-atomic="true"></span><button type="button" class="carousel-next" aria-label="Nächstes Bild">Weiter →</button></nav></template>
    <template id="player-lightbox-template"><dialog class="player-lightbox" aria-label="Bild vergrößert"><div class="player-lightbox-header"><h2>Bildansicht</h2><form method="dialog"><button autofocus>Schließen</button></form></div><div class="player-lightbox-content"></div></dialog></template>`;
  document.head.append(templates.content);
  const viewer=document.querySelector("#player-lightbox-template").content.firstElementChild.cloneNode(true);
  document.body.append(viewer);
  const start=document.getElementById("player-start");
  let current=null;

  /** Vergrößert das Bild der ausgewählten Figur samt Titel und Beschreibung. Eingabe Figur; keine Rückgabe. */
  function enlarge(figure) {
    const copy=figure.cloneNode(true);
    copy.hidden=false;
    copy.removeAttribute("aria-label");
    const image=copy.querySelector("img");
    copy.querySelector(".player-zoom").replaceWith(image);
    const description=copy.querySelector("details");
    if (description) description.open=true;
    viewer.querySelector(".player-lightbox-content").replaceChildren(copy);
    viewer.showModal();
  }
  /** Initialisiert Bildwechsel, Tastatur und Wischgesten für einen Medienbereich. Eingabe Aside; keine Rückgabe. */
  function configureGallery(aside) {
    const slides=Array.from(aside.querySelectorAll(".player-slide"));
    if (!slides.length) return;
    let index=0;
    let controls=null;
    let pointer=null;
    let suppressClickUntil=0;
    if (slides.length>1) {
      controls=document.getElementById("player-carousel-template").content.firstElementChild.cloneNode(true);
      aside.prepend(controls);
      aside.tabIndex=0;
      aside.setAttribute("role","group");
      aside.setAttribute("aria-roledescription","Karussell");
      aside.setAttribute("aria-label","Kunstwerke und Bildbeschreibungen");
      controls.querySelector(".carousel-previous").addEventListener("click",previous);
      controls.querySelector(".carousel-next").addEventListener("click",next);
      aside.addEventListener("keydown",keyChanged);
    }
    /** Zeigt ausschließlich die gewählte Figur samt Beschreibung. Eingabe neuer Index; keine Rückgabe. */
    function display(nextIndex) {
      index=Math.max(0,Math.min(slides.length-1,nextIndex));
      slides.forEach(markSlide);
      if (controls) {
        controls.querySelector(".carousel-count").textContent="Bild "+(index+1)+" von "+slides.length;
        controls.querySelector(".carousel-previous").disabled=index===0;
        controls.querySelector(".carousel-next").disabled=index===slides.length-1;
      }
    }
    /** Markiert Sichtbarkeit und Position einer Figur. Eingabe Figur und Index; keine Rückgabe. */
    function markSlide(slide,position) {
      slide.hidden=position!==index;
      slide.setAttribute("role","group");
      slide.setAttribute("aria-label","Bild "+(position+1)+" von "+slides.length);
    }
    /** Zeigt das vorherige Bild. Keine Parameter oder Rückgabe. */
    function previous() {display(index-1);}
    /** Zeigt das nächste Bild. Keine Parameter oder Rückgabe. */
    function next() {display(index+1);}
    /** Bedient Bildwechsel mit Pfeiltasten sowie Pos1 und Ende. Eingabe Tastaturereignis; keine Rückgabe. */
    function keyChanged(event) {
      if (event.altKey || event.ctrlKey || event.metaKey) return;
      if (event.key==="ArrowLeft") previous();
      else if (event.key==="ArrowRight") next();
      else if (event.key==="Home") display(0);
      else if (event.key==="End") display(slides.length-1);
      else return;
      event.preventDefault();
    }
    /** Merkt den Beginn einer Berührung auf dem Bild. Eingabe Pointerereignis; keine Rückgabe. */
    function beginSwipe(event) {
      if (event.pointerType!=="touch") return;
      pointer={id:event.pointerId,x:event.clientX,y:event.clientY};
    }
    /** Erkennt horizontales Wischen und verhindert anschließendes versehentliches Vergrößern. Eingabe Pointerereignis; keine Rückgabe. */
    function finishSwipe(event) {
      if (!pointer || pointer.id!==event.pointerId) return;
      const dx=event.clientX-pointer.x;
      const dy=event.clientY-pointer.y;
      pointer=null;
      if (slides.length<2 || Math.abs(dx)<45 || Math.abs(dx)<Math.abs(dy)*1.3) return;
      suppressClickUntil=performance.now()+500;
      if (dx<0) next();
      else previous();
      event.preventDefault();
    }
    /** Verwirft eine abgebrochene Berührung. Keine Parameter oder Rückgabe. */
    function cancelSwipe() {pointer=null;}
    /** Öffnet eine Figur nach einem normalen Klick. Eingabe Klickereignis; keine Rückgabe. */
    function zoomClicked(event) {
      if (performance.now()<suppressClickUntil) return;
      enlarge(event.currentTarget.closest("figure"));
    }
    for (const slide of slides) {
      const button=slide.querySelector(".player-zoom");
      button.addEventListener("click",zoomClicked);
      button.addEventListener("pointerdown",beginSwipe);
      button.addEventListener("pointerup",finishSwipe);
      button.addEventListener("pointercancel",cancelSwipe);
      slide.querySelector("img").draggable=false;
    }
    display(0);
  }
  /** Belässt bei blockiertem Autoplay die Videosteuerung sichtbar. Keine Parameter oder Rückgabe. */
  function showControls() {
    const video=current.querySelector("video");
    if (video) video.controls=true;
  }
  /** Zeigt die Startszene oder die verlinkte Szene und pausiert vorherige Videos. Keine Parameter oder Rückgabe. */
  function show() {
    if (!start.hidden) return;
    let room=document.getElementById(location.hash.slice(1));
    if (!room || room.parentElement!==main || room.tagName!=="ARTICLE") room=document.getElementById(main.dataset.start);
    if (current===room) return;
    if (viewer.open) viewer.close();
    if (current) {current.querySelector("video")?.pause();current.hidden=true;}
    current=room;
    room.hidden=false;
    room.focus();
    scrollTo(0,0);
    const video=room.querySelector("video");
    if (video) {
      video.defaultMuted=video.muted=video.playsInline=true;
      video.currentTime=0;
      video.play().catch(showControls);
    }
  }
  /** Startet das Spiel über die Titelseite. Keine Parameter oder Rückgabe. */
  function begin() {
    start.hidden=true;
    start.parentElement.hidden=true;
    show();
  }
  for (const aside of main.querySelectorAll(".player-media")) configureGallery(aside);
  start.addEventListener("click",begin);
  addEventListener("hashchange",show);
}
globalThis.DungeonPlayerRuntime=dungeonPlayerRuntime;
if (document.querySelector("main[data-player]")) dungeonPlayerRuntime();
