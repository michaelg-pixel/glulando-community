/**
 * member-course-chat-persist.js v1.0
 * Speichert Kurs-Chat-Verlauf pro Lektion in der DB.
 * Laedt beim Oeffnen, speichert nach jeder Nachricht,
 * "Verlauf loeschen" Button im Chat.
 */
(function(){
'use strict';
if(typeof Router==='undefined'||typeof API==='undefined')return;

var _videoId=0, _courseId=0, _loaded=false, _saving=false;

// CSS fuer Loeschen-Button
var sty=document.createElement('style');
sty.textContent=
'.glm-clear-chat{position:absolute;top:4px;right:8px;background:none;border:none;color:#999;font-size:11px;cursor:pointer;padding:2px 6px;border-radius:8px;z-index:5}'+
'.glm-clear-chat:hover{background:#fee;color:#e53e3e}'+
'.gl-messages{position:relative!important}';
document.head.appendChild(sty);

function init(){
 var root=document.getElementById('gl-course-player');
 if(!root||root.dataset.chatPersist)return;

 var vId=parseInt(root.dataset.videoId||0);
 var cId=parseInt(root.dataset.courseId||0);
 if(!vId)return;

 root.dataset.chatPersist='1';
 _videoId=vId; _courseId=cId; _loaded=false;

 // Verlauf laden
 loadHistory();

 // Loeschen-Button einfuegen
 addClearButton();

 // Nachrichten mitspeichern via MutationObserver
 observeMessages();

 // Lektion-Wechsel erkennen
 watchLessonSwitch(root);
}

async function loadHistory(){
 if(!_videoId||_loaded)return;
 _loaded=true;
 try{
  var r=await API.get('/lesson-chat/'+_videoId);
  var msgs=r?.messages||[];
  if(!msgs.length)return;
  var box=document.getElementById('glMessages');
  if(!box)return;

  // Default-Willkommensnachricht entfernen
  var first=box.querySelector('.gl-msg-agent');
  if(first&&box.children.length===1) first.remove();

  // Gespeicherte Nachrichten einsetzen
  msgs.forEach(function(m){
   var div=document.createElement('div');
   div.className='gl-msg gl-msg-'+m.role;
   div.dataset.persisted='1';
   div.textContent=m.content;
   box.appendChild(div);
  });
  box.scrollTop=box.scrollHeight;
 }catch(e){}
}

function saveMsg(role, content){
 if(_saving||!_videoId||!content)return;
 _saving=true;
 API.post('/lesson-chat',{
  course_id:_courseId, video_id:_videoId,
  role:role, content:content.substring(0,5000)
 }).catch(function(){}).finally(function(){ _saving=false; });
}

function observeMessages(){
 var box=document.getElementById('glMessages');
 if(!box)return;
 var obs=new MutationObserver(function(muts){
  muts.forEach(function(m){
   m.addedNodes.forEach(function(node){
    if(node.nodeType!==1||!node.classList)return;
    // Schon gespeichert? Skip
    if(node.dataset.persisted)return;
    // Typing-Indikator ignorieren
    if(node.id==='gl-typing'||node.classList.contains('gl-typing'))return;
    if(node.textContent.trim()==='\u25CF\u25CF\u25CF schreibt...')return;

    var role=null;
    if(node.classList.contains('gl-msg-user')) role='user';
    else if(node.classList.contains('gl-msg-agent')) role='agent';
    if(!role)return;

    // Kurz warten bis Agent-Antwort fertig ist
    if(role==='agent'){
     setTimeout(function(){
      var txt=(node.textContent||'').trim();
      if(txt&&txt!=='\u25CF\u25CF\u25CF schreibt...'){
       node.dataset.persisted='1';
       saveMsg('agent',txt);
      }
     },500);
    } else {
     var txt=(node.textContent||'').trim();
     if(txt){
      node.dataset.persisted='1';
      saveMsg('user',txt);
     }
    }
   });
  });
 });
 obs.observe(box,{childList:true});
}

function addClearButton(){
 var box=document.getElementById('glMessages');
 if(!box||box.querySelector('.glm-clear-chat'))return;
 var btn=document.createElement('button');
 btn.className='glm-clear-chat';
 btn.innerHTML='\uD83D\uDDD1 L\u00f6schen';
 btn.title='Chat-Verlauf l\u00f6schen';
 btn.addEventListener('click',async function(){
  if(!confirm('Chat-Verlauf f\u00fcr diese Lektion l\u00f6schen?'))return;
  try{
   await API.delete('/lesson-chat/'+_videoId);
   // Chat leeren, Default-Nachricht zurueck
   box.innerHTML='<div class="gl-msg gl-msg-agent">Starte das Video \u2014 ich kenne den gesamten Kursinhalt und beantworte deine Fragen! \uD83C\uDFAF</div>';
   addClearButton();
  }catch(e){}
 });
 box.appendChild(btn);
}

function watchLessonSwitch(root){
 // Wenn videoId sich aendert → neuen Verlauf laden
 var lastVid=_videoId;
 setInterval(function(){
  var cur=parseInt(root.dataset.videoId||0);
  if(cur&&cur!==lastVid){
   lastVid=cur; _videoId=cur; _loaded=false;
   var box=document.getElementById('glMessages');
   if(box){
    box.innerHTML='<div class="gl-msg gl-msg-agent">Lade...</div>';
   }
   loadHistory().then(function(){
    if(box&&box.children.length<=1){
     box.innerHTML='<div class="gl-msg gl-msg-agent">Starte das Video \u2014 ich kenne den gesamten Kursinhalt und beantworte deine Fragen! \uD83C\uDFAF</div>';
    }
    addClearButton();
    observeMessages();
   });
  }
 },500);
}

// Poll fuer SPA
setInterval(init,500);
})();
