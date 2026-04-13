/**
 * member-course-chat-cleanup.js v3.0
 * FIX: Entfernt stuck "Lade..." Elemente im Kurs-Chat.
 * v3.0: Debug-Modus + ultra-aggressiver Cleanup via textContent scan
 */
(function(){
'use strict';

function cleanup(){
 var box = document.getElementById('glMessages');
 if(!box) return;

 // Finde ALLE Kinder + verschachtelte Elemente
 var all = box.querySelectorAll('*');
 var removed = 0;

 all.forEach(function(el){
  // Skip die Container selbst
  if(el.id === 'glMessages') return;
  if(el.classList.contains('gl-input-row')) return;

  // Nur Elemente mit eigenem kurzem Text pruefen
  var ownText = '';
  el.childNodes.forEach(function(n){
   if(n.nodeType === 3) ownText += n.textContent;
  });
  ownText = ownText.trim();

  // Auch volles textContent pruefen fuer Buttons
  var fullText = (el.textContent || '').trim();

  var isLade = /^Lade[.\u2026]{0,3}$/i.test(fullText) || /^Lade[.\u2026]{0,3}$/i.test(ownText);

  if(isLade){
   // Debug: Was genau wird entfernt?
   console.log('[ChatCleanup] Entferne:', el.tagName, el.className, JSON.stringify(fullText), 'parent:', el.parentElement?.className);

   // Eltern-Row auch entfernen
   var row = el.closest('.gl-action-row');
   if(row && row !== box){
    row.remove();
   } else if(el.parentElement && el.parentElement !== box && el.parentElement.children.length === 1){
    // Wenn Eltern nur dieses Kind hat, Eltern entfernen
    el.parentElement.remove();
   } else {
    el.remove();
   }
   removed++;
  }
 });

 // Debug: Zeige was im Chat ist
 if(removed === 0 && box.querySelectorAll('*').length > 5){
  var children = box.children;
  for(var i = 0; i < children.length; i++){
   var c = children[i];
   if(!c.classList.contains('gl-msg') && !c.classList.contains('glm-clear-chat') && !c.classList.contains('mccl-badge')){
    console.log('[ChatCleanup] Unbekanntes Element:', c.tagName, c.className, JSON.stringify((c.textContent||'').substring(0,50)), c.outerHTML.substring(0,200));
   }
  }
 }

 // Default-Nachricht wenn leer
 if(!box.querySelector('.gl-msg')){
  var def = document.createElement('div');
  def.className = 'gl-msg gl-msg-agent';
  def.textContent = 'Starte das Video \u2014 ich kenne den gesamten Kursinhalt und beantworte deine Fragen! \uD83C\uDFAF';
  box.insertBefore(def, box.firstChild);
 }
}

// Polling auf Kurs-Seiten
var _interval = null;
var _lastPath = '';

setInterval(function(){
 var p = location.pathname;
 if(p !== _lastPath){
  _lastPath = p;
  if(/\/courses\/\d+/.test(p)){
   if(!_interval){
    _interval = setInterval(cleanup, 600);
    setTimeout(cleanup, 300);
    console.log('[ChatCleanup] v3.0 aktiv auf', p);
   }
  } else if(_interval){
   clearInterval(_interval);
   _interval = null;
  }
 }
}, 300);

// Direkt bei Page-Load
if(/\/courses\/\d+/.test(location.pathname)){
 setTimeout(function(){
  _interval = setInterval(cleanup, 600);
  cleanup();
  console.log('[ChatCleanup] v3.0 aktiv (direct load)');
 }, 500);
}

})();
