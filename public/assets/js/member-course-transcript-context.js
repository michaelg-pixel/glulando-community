/**
 * member-course-transcript-context.js v1.0
 * Laedt Transkript der aktuellen Lektion und injiziert es
 * in den Chat-Context, damit die KI den Kursinhalt kennt.
 *
 * Patcht den globalen fetch() um /chat/message Requests
 * automatisch mit lesson_transcript_snippet anzureichern.
 */
(function(){
'use strict';

var _transcript = '';
var _videoId = 0;
var _courseTitle = '';

// Transkript fuer aktuelle Lektion laden
async function loadTranscript(vid){
 if(!vid || vid === _videoId) return;
 _videoId = vid;
 _transcript = '';
 try {
  var tk = localStorage.getItem('gl_token');
  var r = await fetch('/api/v1/member/video/' + vid + '/subtitle', {
   headers: { 'Authorization': 'Bearer ' + tk }
  });
  var d = await r.json();
  _transcript = (d?.data?.transcript || '').substring(0, 3000);
 } catch(e){ _transcript = ''; }
}

// Kurs-Titel aus Sidebar lesen
function getCourseTitle(){
 var logo = document.querySelector('.gl-player-sidebar .sidebar-logo');
 if(!logo) return '';
 // Letzter Text-Node ist der Titel (nach dem Link)
 var nodes = logo.childNodes;
 for(var i = nodes.length - 1; i >= 0; i--){
  if(nodes[i].nodeType === 3){
   var t = nodes[i].textContent.trim();
   if(t) return t;
  }
 }
 return '';
}

// Patch: fetch() interceptor fuer /chat/message
var _origFetch = window.fetch;
window.fetch = function(url, opts){
 if(typeof url === 'string' && url.indexOf('/chat/message') !== -1 && opts?.body){
  try {
   var body = JSON.parse(opts.body);
   if(body.context && body.context.type === 'course'){
    // Transkript einfuegen
    if(_transcript){
     body.context.lesson_transcript_snippet = _transcript;
    }
    // Kurs-Titel hinzufuegen
    var ct = getCourseTitle();
    if(ct) body.context.course_title = ct;
    // Alle Lektions-Titel als Kontext
    var items = document.querySelectorAll('.gl-sidebar-item');
    if(items.length){
     var titles = [];
     items.forEach(function(el){ titles.push(el.dataset.title || ''); });
     body.context.all_lesson_titles = titles.filter(Boolean).join(', ');
    }
    opts.body = JSON.stringify(body);
   }
  } catch(e){}
 }
 return _origFetch.apply(this, arguments);
};

// Watch: Bei Lektionswechsel neues Transkript laden
var _lastVid = 0;
setInterval(function(){
 var root = document.getElementById('gl-course-player');
 if(!root) return;
 var vid = parseInt(root.dataset.videoId || 0);
 if(vid && vid !== _lastVid){
  _lastVid = vid;
  loadTranscript(vid);
 }
}, 500);

})();
