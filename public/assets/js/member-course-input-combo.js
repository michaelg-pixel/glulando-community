/**
 * member-course-input-combo.js v1.0
 * Kombiniert Mikrofon + Senden zu einem Combo-Button rechts neben der
 * Chat-Eingabe auf Kurs-Lektionsseiten (Desktop).
 * Mobile wird von member-course-mobile-patch.js behandelt.
 */
(function(){
'use strict';

var sty=document.createElement('style');
sty.id='course-combo-css';
sty.textContent=
'#gl-course-player .gl-input-row .gl-hidden-combo{display:none!important}'+
'.glc-combo-btn{width:44px;height:44px;min-width:44px;border-radius:50%;border:none;'+
 'cursor:pointer;font-size:18px;display:flex;align-items:center;justify-content:center;'+
 'transition:all .2s;flex-shrink:0;line-height:1}'+
'.glc-combo-btn.mic-mode{background:#f0f0f0;color:#555}'+
'.glc-combo-btn.mic-mode:hover{background:#e0e0e0}'+
'.glc-combo-btn.send-mode{background:#25d366;color:#fff}'+
'.glc-combo-btn.send-mode:hover{background:#1fba59}'+
'.glc-combo-btn.recording{background:#ef4444;color:#fff;animation:glc-pulse 1s infinite}'+
'@keyframes glc-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.08)}}'+
'#gl-course-player .gl-input-row{display:flex!important;align-items:center!important;gap:8px!important}'+
'#gl-course-player .gl-input-row input{flex:1!important;min-width:0!important}';
document.head.appendChild(sty);

function isMobile(){ return window.innerWidth<768; }

function init(){
 if(isMobile()) return;
 var root=document.getElementById('gl-course-player');
 if(!root||root.dataset.comboPatched) return;

 var inputRow=root.querySelector('.gl-input-row');
 var input=root.querySelector('#glAgentInput');
 var origMic=root.querySelector('.gl-mic-btn');
 var origSend=root.querySelector('.gl-send-btn');
 if(!inputRow||!input) return;

 root.dataset.comboPatched='1';

 // Originale ausblenden
 if(origMic) origMic.classList.add('gl-hidden-combo');
 if(origSend) origSend.classList.add('gl-hidden-combo');

 // Combo-Button erstellen
 var combo=document.createElement('button');
 combo.className='glc-combo-btn mic-mode';
 combo.innerHTML='\uD83C\uDFA4';
 combo.type='button';
 combo.title='Spracheingabe';
 inputRow.appendChild(combo);

 var isRec=false, recog=null;
 var hasSpeech=!!(window.SpeechRecognition||window.webkitSpeechRecognition);

 function updateMode(){
  if(input.value.trim()){
   combo.className='glc-combo-btn send-mode';
   combo.innerHTML='\u27A4';
   combo.title='Nachricht senden';
  } else if(!isRec){
   combo.className='glc-combo-btn mic-mode';
   combo.innerHTML='\uD83C\uDFA4';
   combo.title='Spracheingabe';
  }
 }

 input.addEventListener('input',updateMode);

 combo.addEventListener('click',function(){
  if(input.value.trim()){
   if(origSend) origSend.click();
   setTimeout(function(){
    combo.className='glc-combo-btn mic-mode';
    combo.innerHTML='\uD83C\uDFA4';
   },100);
  } else if(isRec){
   try{ recog?.stop(); }catch(e){}
   stopRec();
  } else if(hasSpeech){
   startRec();
  }
 });

 input.addEventListener('keydown',function(e){
  if(e.key==='Enter'&&!e.shiftKey){
   e.preventDefault();
   if(origSend) origSend.click();
   setTimeout(updateMode,100);
  }
 });

 function startRec(){
  var SR=window.SpeechRecognition||window.webkitSpeechRecognition;
  recog=new SR();
  recog.lang='de-DE';
  recog.continuous=false;
  recog.interimResults=false;
  recog.onstart=function(){
   isRec=true;
   combo.className='glc-combo-btn recording';
   combo.innerHTML='\u23F9';
   combo.title='Aufnahme stoppen';
  };
  recog.onresult=function(e){
   var t=e.results[0][0].transcript.trim();
   if(t){
    input.value=t;
    input.dispatchEvent(new Event('input'));
    setTimeout(function(){
     if(origSend) origSend.click();
     stopRec();
    },200);
   }
  };
  recog.onerror=function(){ stopRec(); };
  recog.onend=function(){ stopRec(); };
  try{ recog.start(); }catch(e){ stopRec(); }
 }

 function stopRec(){
  isRec=false;
  recog=null;
  updateMode();
 }
}

// Navigations-Reset + Poll
var _lp='';
setInterval(function(){
 var p=location.pathname;
 if(p!==_lp){
  _lp=p;
  var root=document.getElementById('gl-course-player');
  if(root) delete root.dataset.comboPatched;
 }
 init();
},500);
})();
