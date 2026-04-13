/**
 * member-course-chat-format.js v1.0
 * 
 * FIX 1: renderMarkdown erweitert — * Bullet Points + bessere Listen
 * FIX 2: Persist-Modul laedt Nachrichten mit Markdown statt textContent
 * FIX 3: Lektionswechsel leert Chat sofort + zeigt Lektions-Welcome
 * 
 * Laedt NACH chat-v2.js + member-course-chat-persist.js + member-course-detail-fix.js
 */
(function(){
'use strict';

// ============================================
// FIX 1: renderMarkdown erweitern
// ============================================
if(typeof renderMarkdown === 'function'){
 var _origRender = renderMarkdown;
 window.renderMarkdown = function(text){
  if(!text) return '';
  var html = H.esc(text);
  // Code-Bloecke zuerst (vor anderen Regeln)
  html = html.replace(/```(\w*)\n?([\s\S]*?)```/g,
   '<pre style="background:var(--bg-secondary,#f1f5f9);padding:10px;border-radius:8px;overflow-x:auto;font-size:13px;margin:8px 0;"><code>$2</code></pre>');
  html = html.replace(/`([^`]+)`/g,
   '<code style="background:var(--bg-secondary,#f1f5f9);padding:2px 5px;border-radius:4px;font-size:13px;">$1</code>');
  // Bold + Italic
  html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
  html = html.replace(/\*([^\s*][^*]*?)\*/g, '<em>$1</em>');
  // Headers
  html = html.replace(/^### (.+)$/gm, '<h4 style="margin:10px 0 4px;font-size:14px;">$1</h4>');
  html = html.replace(/^## (.+)$/gm, '<h3 style="margin:10px 0 4px;font-size:15px;">$1</h3>');
  // Bullet Points: - oder * am Zeilenanfang
  html = html.replace(/^[\-\*] (.+)$/gm,
   '<div style="padding-left:16px;position:relative;margin:2px 0;">' +
   '<span style="position:absolute;left:4px;">\u2022</span>$1</div>');
  // Nummerierte Listen
  html = html.replace(/^(\d+)\. (.+)$/gm,
   '<div style="padding-left:20px;position:relative;margin:2px 0;">' +
   '<span style="position:absolute;left:0;font-weight:600;color:var(--primary,#3b82f6);">$1.</span>$2</div>');
  // Zeilenumbrueche (aber nicht nach Block-Elementen)
  html = html.replace(/\n/g, '<br>');
  // Doppelte <br> nach Bloecken entfernen
  html = html.replace(/(<\/div>)<br>/g, '$1');
  html = html.replace(/(<\/pre>)<br>/g, '$1');
  html = html.replace(/(<\/h[34]>)<br>/g, '$1');
  return html;
 };
}

// ============================================
// FIX 2: CSS fuer formatierten Chat-Text
// ============================================
var sty = document.createElement('style');
sty.id = 'gl-course-chat-fmt';
sty.textContent = [
 '.gl-msg.gl-msg-agent{line-height:1.6;font-size:14px}',
 '.gl-msg.gl-msg-agent strong{color:var(--primary,#e8a838)}',
 '.gl-msg.gl-msg-agent h3,.gl-msg.gl-msg-agent h4{margin:8px 0 4px;font-weight:700}',
 '.gl-msg.gl-msg-agent pre{margin:8px 0;white-space:pre-wrap;word-break:break-word}',
 '.gl-msg.gl-msg-agent code{font-family:monospace}',
 '.gl-msg.gl-msg-user{line-height:1.5;font-size:14px}'
].join('\n');
document.head.appendChild(sty);

// ============================================
// FIX 3: Lektionswechsel — Chat sofort leeren
// ============================================
var _lastLessonId = 0;
var _checkInterval = null;

function getLessonTitle(){
 var el = document.getElementById('glLessonTitle');
 return el ? el.textContent.trim() : '';
}

function resetChatForLesson(videoId){
 var box = document.getElementById('glMessages');
 if(!box) return;
 var title = getLessonTitle();
 var welcomeText = title
  ? 'Frag mich zur Lektion: <strong>' + H.esc(title) + '</strong> \uD83C\uDFAF'
  : 'Starte das Video \u2014 ich beantworte deine Fragen! \uD83C\uDFAF';
 box.innerHTML = '<div class="gl-msg gl-msg-agent">' + welcomeText + '</div>';
}

function startWatch(){
 if(_checkInterval) return;
 _checkInterval = setInterval(function(){
  var root = document.getElementById('gl-course-player');
  if(!root){
   if(_checkInterval){ clearInterval(_checkInterval); _checkInterval = null; }
   _lastLessonId = 0;
   return;
  }
  var vid = parseInt(root.dataset.videoId || 0);
  if(vid && vid !== _lastLessonId){
   var wasFirst = (_lastLessonId === 0);
   _lastLessonId = vid;
   // Nur bei Lektionswechsel (nicht beim ersten Laden)
   if(!wasFirst){
    resetChatForLesson(vid);
   }
  }
 }, 300);
}

// ============================================
// FIX 4: Persist-Load mit Markdown patchen
// ============================================
// Ueberwache glMessages — wenn Kinder ohne Markdown hinzugefuegt werden,
// re-render sie mit renderMarkdown
function patchPersistedMessages(){
 var box = document.getElementById('glMessages');
 if(!box) return;
 var msgs = box.querySelectorAll('.gl-msg-agent[data-persisted="1"]:not([data-formatted])');
 msgs.forEach(function(el){
  el.dataset.formatted = '1';
  var raw = el.textContent || '';
  if(raw && typeof renderMarkdown === 'function'){
   el.innerHTML = renderMarkdown(raw);
  }
 });
}

// Polling fuer persist-patch (laeuft nur auf Kurs-Seiten)
var _fmtInterval = null;
var _lastPath = '';

setInterval(function(){
 var p = location.pathname;
 if(p !== _lastPath){
  _lastPath = p;
  _lastLessonId = 0;
  if(/\/courses\/\d+/.test(p)){
   startWatch();
   if(!_fmtInterval){
    _fmtInterval = setInterval(patchPersistedMessages, 400);
   }
  } else {
   if(_checkInterval){ clearInterval(_checkInterval); _checkInterval = null; }
   if(_fmtInterval){ clearInterval(_fmtInterval); _fmtInterval = null; }
  }
 }
}, 300);

// Direkt bei Load
if(/\/courses\/\d+/.test(location.pathname)){
 startWatch();
 _fmtInterval = setInterval(patchPersistedMessages, 400);
 // Einmalig nach kurzer Verzoegerung
 setTimeout(patchPersistedMessages, 800);
}

})();
