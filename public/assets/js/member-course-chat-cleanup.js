/**
 * member-course-chat-cleanup.js v2.0
 * FIX: Entfernt stuck "Lade..." Elemente im Kurs-Chat.
 * v2.0: Aggressiver Selektor — sucht in gesamter gl-agent-box
 *       und entfernt ALLE Elemente mit "Lade" Text (egal welche Klasse).
 */
(function(){
'use strict';

function cleanup(){
 var agentBox = document.querySelector('.gl-agent-box');
 if(!agentBox) return;

 var dominated = false;

 // Alle Elemente durchgehen die "Lade..." enthalten
 var allEls = agentBox.querySelectorAll('button, .gl-msg, .gl-action-btn, .gl-enh-btn, div');
 allEls.forEach(function(el){
  // Nur direkte textContent pruefen (nicht verschachtelte)
  var txt = '';
  // Fuer Buttons und einfache Elemente: eigenen Text pruefen
  if(el.tagName === 'BUTTON' || el.classList.contains('gl-action-btn') || el.classList.contains('gl-enh-btn')){
   txt = (el.textContent || '').trim();
  } else if(el.classList.contains('gl-msg')){
   // Fuer Messages: nur wenn NUR "Lade..." drin ist
   txt = (el.textContent || '').trim();
  } else {
   return; // Andere divs ignorieren
  }

  if(!txt) return;
  // "Lade..." oder "Lade…" (mit Ellipsis) matchen
  if(/^(Lade\.{2,3}|Lade\u2026)$/i.test(txt)){
   // Ist es Teil einer .gl-action-row? Dann ganze Row entfernen
   var row = el.closest('.gl-action-row');
   if(row){ row.remove(); dominated = true; return; }
   // Sonst einzelnes Element entfernen
   el.remove();
   dominated = true;
  }
 });

 if(dominated){
  // Wenn Messages leer, Default-Nachricht einsetzen
  var box = document.getElementById('glMessages');
  if(box && !box.querySelector('.gl-msg')){
   var def = document.createElement('div');
   def.className = 'gl-msg gl-msg-agent';
   def.textContent = 'Starte das Video \u2014 ich kenne den gesamten Kursinhalt und beantworte deine Fragen! \uD83C\uDFAF';
   box.appendChild(def);
  }
 }
}

// Kontinuierlicher Cleanup waehrend Kurs-Seite aktiv
var _interval = null;

function startWatch(){
 if(_interval) return;
 _interval = setInterval(cleanup, 800);
 // Sofort ausfuehren
 cleanup();
}

function stopWatch(){
 if(_interval){ clearInterval(_interval); _interval = null; }
}

// Route-Watcher
var _lastPath = '';
setInterval(function(){
 var p = location.pathname;
 if(p === _lastPath) return;
 _lastPath = p;
 if(/\/courses\/\d+/.test(p)){
  // Warte bis Player gerendert
  var tries = 0;
  var wait = setInterval(function(){
   if(document.querySelector('.gl-agent-box') || ++tries > 30){
    clearInterval(wait);
    if(document.querySelector('.gl-agent-box')) startWatch();
   }
  }, 200);
 } else {
  stopWatch();
 }
}, 300);

// Direkt bei Page-Load pruefen
if(/\/courses\/\d+/.test(location.pathname)){
 setTimeout(function(){
  if(document.querySelector('.gl-agent-box')) startWatch();
 }, 500);
}

})();
