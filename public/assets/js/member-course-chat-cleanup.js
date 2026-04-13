/**
 * member-course-chat-cleanup.js v1.0
 * FIX: Entfernt stuck "Lade..." Elemente im Kurs-Chat.
 * Root-Cause: member-video-player.js + member-video-feedback.js
 * sind IIFEs ohne Poll und laufen bei SPA-Navigation nicht erneut.
 * Dadurch bleiben Action-Buttons und Nachrichten im Loading-State.
 */
(function(){
'use strict';

var _lastPath = '';
var _cleanupTimer = null;

function cleanup(){
 var root = document.getElementById('gl-course-player');
 if(!root) return;
 var box = document.getElementById('glMessages');
 if(!box) return;

 // 1) Entferne alle gl-msg mit nur "Lade..." Text
 box.querySelectorAll('.gl-msg').forEach(function(msg){
  var txt = (msg.textContent || '').trim();
  if(txt === 'Lade...' || txt === 'Lade\u2026'){
   msg.remove();
  }
 });

 // 2) Entferne stuck gl-action-btn mit "Lade..." Text
 box.querySelectorAll('.gl-action-btn').forEach(function(btn){
  var txt = (btn.textContent || '').trim();
  if(txt.indexOf('Lade') === 0){
   var row = btn.closest('.gl-action-row');
   if(row) row.remove();
   else btn.remove();
  }
 });

 // 3) Entferne leere gl-action-row Container
 box.querySelectorAll('.gl-action-row').forEach(function(row){
  if(!row.children.length) row.remove();
 });

 // 4) Wenn Box leer ist, Default-Nachricht einsetzen
 if(!box.querySelector('.gl-msg')){
  var def = document.createElement('div');
  def.className = 'gl-msg gl-msg-agent';
  def.textContent = 'Starte das Video \u2014 ich kenne den gesamten Kursinhalt und beantworte deine Fragen! \uD83C\uDFAF';
  box.appendChild(def);
 }
}

// Re-Init member-video-player Features bei SPA-Navigation
function reInitVideoPlayer(){
 var root = document.getElementById('gl-course-player');
 if(!root || root.dataset.chatCleanup) return;
 root.dataset.chatCleanup = '1';

 // Kurz warten bis DOM stabil, dann cleanup
 setTimeout(cleanup, 300);
 setTimeout(cleanup, 1000);
 setTimeout(cleanup, 2500);
}

// Poll fuer SPA-Navigation
setInterval(function(){
 var p = location.pathname;
 if(p !== _lastPath){
  _lastPath = p;
  if(/\/courses\/\d+/.test(p)){
   // Warte bis Player gerendert
   var tries = 0;
   var wait = setInterval(function(){
    if(document.getElementById('gl-course-player') || ++tries > 20){
     clearInterval(wait);
     reInitVideoPlayer();
    }
   }, 200);
  }
 }
}, 300);

// Auch bei direktem Page-Load
setTimeout(function(){
 if(/\/courses\/\d+/.test(location.pathname)){
  reInitVideoPlayer();
 }
}, 500);

})();
