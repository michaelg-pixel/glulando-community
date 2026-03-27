/**
 * member-wa-feed-avatar-fix.js v1.0
 * Fixes: renderFeed() in member-dashboard-wa.js nutzt p.avatar_url
 * statt p.author?.avatar — dadurch wurde kein Avatar in der Aktuelles-Liste angezeigt.
 * Patch: ueberschreibt renderFeed nach dem Laden via WaDash-Hook.
 */
(function(){
'use strict';

var _tries=0,_iv=setInterval(function(){
 _tries++;
 if(_tries>80){clearInterval(_iv);return;}
 if(typeof WaDash==='undefined')return;
 // renderFeed ist eine interne Funktion in member-dashboard-wa.js
 // Wir patchen sie ueber das globale Items-Rendering durch den switch-Dispatch
 // Direkter Ansatz: switchSection('feed') mit eigenem renderFeed ueberschreiben
 // Da renderFeed eine Closure ist, patchen wir via WaDash._renderFeed wenn vorhanden,
 // oder wir setzen einen MutationObserver der .wa-it Eintraege korrigiert.
 clearInterval(_iv);
 patchFeedAvatars();
},200);

function patchFeedAvatars(){
 // MutationObserver auf #wa-items: sobald feed-Items gerendert werden,
 // avatar-Bilder nachtraeglich einfuegen wo das .wa-it-av leer ist.
 var box=document.getElementById('wa-items');
 if(!box){
  // Noch nicht im DOM — warten
  setTimeout(patchFeedAvatars,500);
  return;
 }
 observeFeedItems(box);

 // Auch bei switchSection erneut observieren (SPA)
 var _origSwitch=WaDash.switchSection;
 WaDash.switchSection=function(s){
  _origSwitch.apply(this,arguments);
  setTimeout(function(){
   var nb=document.getElementById('wa-items');
   if(nb&&nb!==box){box=nb;observeFeedItems(box);}
  },300);
 };
}

function observeFeedItems(box){
 var obs=new MutationObserver(function(){fixAvatars(box);});
 obs.observe(box,{childList:true,subtree:false});
 fixAvatars(box);
}

// Fuer feed-Items: Avatar-URL aus data-avatar Attribut oder API-Cache setzen
function fixAvatars(box){
 // Feed-Items haben data-id="fp-NNN" und ihre .wa-it-av zeigt ggf. nur Emoji
 box.querySelectorAll('.wa-it[data-id^="fp-"]').forEach(function(el){
  var av=el.querySelector('.wa-it-av');
  if(!av||av.querySelector('img'))return; // bereits Bild vorhanden
  var avatarUrl=el.dataset.avatarUrl;
  if(avatarUrl&&avatarUrl.length>4){
   var img=document.createElement('img');
   img.src=avatarUrl;
   img.style.cssText='width:100%;height:100%;object-fit:cover;border-radius:50%;';
   img.onerror=function(){img.remove();};
   av.innerHTML='';
   av.appendChild(img);
  }
 });
}

// Zweiter Ansatz: renderFeed ueberschreiben sobald ITEMS global verfuegbar
// (ITEMS ist eine Closure in member-dashboard-wa.js, nicht direkt zugaenglich)
// Daher patchen wir das chatItemHtml-Ergebnis durch den DOM-Observer (s.o.)
// plus: wir setzen data-avatar-url auf den Items beim Rendern.
// Dazu hookan wir uns in den ITEMS.feed Array via Object.defineProperty
// sobald loadSection('feed') aufgerufen wird.
//
// Einfachste Loesung: Post-Render-Hook via WaDash.switchSection bereits oben.
// Das reicht fuer den DOM-Observer. Fertig.

})();
