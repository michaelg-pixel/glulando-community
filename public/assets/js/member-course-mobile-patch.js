/**
 * member-course-mobile-patch.js v1.6
 * v1.6: Fix Header-Overlap, Zurueck zu Kursen, Quiz-Button
 * v1.5: Mobile Tab-Bar immer sichtbar (bottom:56px statt inset:0)
 * v1.4: Browser-Zurueck-Button Cleanup via popstate
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

function isMobile(){ return window.innerWidth < 768 || window.innerHeight < 500; }

var sty=document.createElement('style');
sty.id='course-mob-css';
sty.textContent=
'@media(max-width:767px),(max-height:500px){'+

'body.gl-immersive .bubble-agent-wrap,body.gl-immersive .ba-bubble,body.gl-immersive .ba-wrap,body.gl-immersive #ba-bubble,body.gl-immersive [class*="bubble-agent"],body.gl-immersive [id*="ba-bubble"]{display:none!important}'+
'body.gl-immersive .topbar,body.gl-immersive .sidebar,body.gl-immersive #ba-feature-wrap,.gl-player-layout .gl-video-topbar,.gl-player-layout a[href="/courses"]{display:none!important}'+

'body.gl-immersive #wa-mob-tabs{display:flex!important;position:fixed!important;bottom:0!important;left:0!important;right:0!important;z-index:200!important;background:#fff!important;border-top:1px solid #e5e7eb!important}'+

'.gl-player-layout{display:flex!important;flex-direction:column!important;position:fixed!important;top:0!important;left:0!important;right:0!important;bottom:56px!important;z-index:100!important;background:#1a1a2e!important;overflow:hidden!important}'+
'.gl-player-sidebar{display:none!important}'+
'.gl-player-main{width:100%!important;display:flex!important;flex-direction:column!important;flex:1!important;overflow:hidden!important;min-height:0!important}'+

'.glm-course-head{display:flex;align-items:center;gap:4px;padding:8px 10px 4px;background:#1a1a2e;flex-shrink:0;min-height:36px}'+
'.glm-course-head .glm-back{background:none;border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:20px;padding:5px 10px;font-size:12px;cursor:pointer;white-space:nowrap;flex-shrink:0}'+
'.glm-course-head .glm-title{flex:1;color:#fff;font-size:13px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;text-align:center}'+
'.glm-course-head .glm-next{background:#25d366;color:#fff;border:none;border-radius:20px;padding:5px 10px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap;flex-shrink:0}'+

'.glm-lessons{display:flex;gap:5px;padding:4px 10px;background:#12122a;overflow-x:auto;-webkit-overflow-scrolling:touch;flex-shrink:0;scrollbar-width:none}'+
'.glm-lessons::-webkit-scrollbar{display:none}'+
'.glm-lesson-pill{flex-shrink:0;padding:4px 10px;border-radius:12px;font-size:11px;font-weight:600;cursor:pointer;border:1px solid rgba(255,255,255,.15);color:rgba(255,255,255,.6);background:transparent;white-space:nowrap}'+
'.glm-lesson-pill.active{background:#25d366;color:#fff;border-color:#25d366}'+
'.glm-lesson-pill.done{color:#22c55e;border-color:rgba(34,197,94,.3)}'+

'.glm-progress{padding:2px 10px 4px;background:#12122a;flex-shrink:0}'+
'.glm-progress-bar{height:2px;background:rgba(255,255,255,.1);border-radius:1px;overflow:hidden}'+
'.glm-progress-fill{height:100%;background:#25d366;border-radius:1px;transition:width .3s}'+
'.glm-progress-label{font-size:9px;color:rgba(255,255,255,.25);margin-top:1px;text-align:right}'+

'.gl-video-wrap{flex-shrink:0!important;border-radius:0!important;position:relative!important}'+
'.gl-video-wrap video,.gl-video-wrap iframe{width:100%!important;height:auto!important;aspect-ratio:16/9!important;max-height:35vh!important;display:block!important;background:#000!important}'+

'.gl-agent-box{flex:1!important;display:flex!important;flex-direction:column!important;overflow:hidden!important;border-radius:0!important;margin:0!important;border:none!important;background:#f8f9fa!important;min-height:0!important}'+
'.gl-messages{flex:1!important;overflow-y:auto!important;padding:8px 10px!important;font-size:13px!important;min-height:0!important}'+
'.gl-msg{margin-bottom:5px!important;padding:6px 10px!important;border-radius:10px!important;font-size:13px!important;line-height:1.4!important;max-width:88%!important}'+
'.gl-msg-agent{background:#e8f5e9!important;color:#1a1a1a!important;border-radius:0 10px 10px 10px!important}'+
'.gl-msg-user{background:#005c4b!important;color:#fff!important;margin-left:auto!important;border-radius:10px 0 10px 10px!important}'+

'.gl-input-row .gl-mic-btn{display:none!important}'+
'.gl-input-row .gl-send-btn{display:none!important}'+
'.gl-input-row{padding:6px 10px!important;gap:6px!important;background:#fff!important;border-top:1px solid #e5e7eb!important;flex-shrink:0!important;display:flex!important;align-items:center!important}'+
'.gl-input-row input{font-size:14px!important;padding:9px 14px!important;border-radius:20px!important;border:1px solid #ddd!important;flex:1!important;min-width:0!important;color:#333!important;background:#fff!important}'+

'.glm-combo-btn{width:42px!important;height:42px!important;min-width:42px!important;border-radius:50%!important;border:none!important;cursor:pointer!important;font-size:18px!important;display:flex!important;align-items:center!important;justify-content:center!important;transition:background .15s!important;flex-shrink:0!important}'+
'.glm-combo-btn.mic-mode{background:#f0f0f0!important;color:#555!important}'+
'.glm-combo-btn.send-mode{background:#25d366!important;color:#fff!important}'+
'.glm-combo-btn.recording{background:#ef4444!important;color:#fff!important;animation:glm-pulse 1s infinite!important}'+
'@keyframes glm-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.1)}}'+

'.glm-quiz-bar{display:flex;gap:6px;padding:6px 10px;background:#fff;border-top:1px solid #e5e7eb;flex-shrink:0}'+
'.glm-quiz-btn{flex:1;padding:8px;border-radius:10px;border:1px solid #25d366;background:#f0fdf4;color:#166534;font-size:13px;font-weight:600;cursor:pointer;text-align:center}'+
'.glm-quiz-btn:active{background:#dcfce7}'+

'.gl-subtitle-bar{padding:2px 10px!important;font-size:11px!important;flex-shrink:0!important}'+
'}'+

'@media(max-height:500px) and (orientation:landscape){'+
'body.gl-immersive #wa-mob-tabs{display:none!important}'+
'.gl-player-layout{bottom:0!important}'+
'.gl-player-layout{flex-direction:row!important}'+
'.gl-player-main{flex-direction:row!important}'+
'.glm-land-left{display:flex!important;flex-direction:column!important;width:60%!important;flex-shrink:0!important;overflow:hidden!important}'+
'.glm-land-left .gl-video-wrap video,.glm-land-left .gl-video-wrap iframe{max-height:100vh!important;max-height:100dvh!important;height:100%!important}'+
'.glm-land-right{display:flex!important;flex-direction:column!important;width:40%!important;overflow:hidden!important}'+
'.glm-course-head{padding:4px 8px!important}'+
'.glm-lessons{padding:3px 8px!important}'+
'.glm-progress{padding:1px 8px 3px!important}'+
'.gl-video-wrap{flex:1!important}'+
'.gl-video-wrap video,.gl-video-wrap iframe{max-height:none!important;height:100%!important;aspect-ratio:auto!important;object-fit:contain!important}'+
'.gl-messages{padding:6px 8px!important;font-size:12px!important}'+
'.gl-msg{padding:5px 8px!important;font-size:12px!important}'+
'.gl-input-row{padding:4px 8px!important}'+
'.gl-input-row input{padding:7px 10px!important;font-size:13px!important}'+
'.glm-combo-btn{width:36px!important;height:36px!important;min-width:36px!important;font-size:16px!important}'+
'.glm-quiz-bar{display:none!important}'+
'}';
document.head.appendChild(sty);

var _wasOnCourse=false;
function cleanup(){
 if(!_wasOnCourse)return;
 _wasOnCourse=false;
 document.body.classList.remove('gl-immersive');
 var sb=document.querySelector('.sidebar'); if(sb) sb.style.display='';
 var tb=document.querySelector('.topbar'); if(tb) tb.style.display='';
 var fw=document.getElementById('ba-feature-wrap'); if(fw) fw.style.display='';
 showBubble();
 var vid=document.querySelector('#gl-course-player video');
 if(vid) try{ vid.pause(); }catch(e){}
}

window.addEventListener('popstate',function(){
 if(!location.pathname.startsWith('/courses/')) cleanup();
});

var _lp='';
setInterval(function(){
 var p=location.pathname;
 if(_lp.startsWith('/courses/')&&!p.startsWith('/courses/')) cleanup();
 if(p.startsWith('/courses/')) _wasOnCourse=true;
 _lp=p;
},300);

function init(){
 var root=document.getElementById('gl-course-player');
 if(!root||!isMobile()||root.dataset.mobPatched)return;
 root.dataset.mobPatched='1';
 _wasOnCourse=true;
 hideBubble();
 patchMobileLayout(root);
}

function hideBubble(){
 ['ba-bubble','bubble-agent-wrap','ba-wrap'].forEach(function(id){
  var el=document.getElementById(id); if(el) el.style.display='none';
 });
 document.querySelectorAll('[class*="bubble-agent"],[class*="ba-bubble"]').forEach(function(el){ el.style.display='none'; });
}

function patchMobileLayout(root){
 var main=root.querySelector('.gl-player-main');
 if(!main)return;
 var courseId=root.dataset.courseId||'';
 var sidebarItems=root.querySelectorAll('.gl-sidebar-item');
 var videos=[];
 sidebarItems.forEach(function(el,i){
  videos.push({ idx:i, url:el.dataset.url||'', id:el.dataset.id||'',
   title:el.dataset.title||('Lektion '+(i+1)),
   active:el.classList.contains('active'),
   done:!!el.querySelector('[style*="22c55e"]')
  });
 });
 if(!videos.length)return;
 var activeIdx=videos.findIndex(function(v){return v.active;})||0;
 var totalDone=videos.filter(function(v){return v.done;}).length;
 var pct=Math.round(totalDone/videos.length*100);

 var head=document.createElement('div');
 head.className='glm-course-head';
 head.innerHTML='<button class="glm-back" id="glm-back">\u2190 Kurse</button>'+
  '<span class="glm-title" id="glm-title">'+esc(videos[activeIdx].title)+'</span>'+
  '<button class="glm-next" id="glm-next">Weiter \u203a</button>';
 main.insertBefore(head,main.firstChild);

 var scroll=document.createElement('div');
 scroll.className='glm-lessons';
 scroll.innerHTML=videos.map(function(v,i){
  return '<button class="glm-lesson-pill'+(v.active?' active':'')+(v.done?' done':'')+'" data-i="'+i+'">'+(v.done?'\u2713 ':'')+esc(v.title)+'</button>';
 }).join('');
 head.after(scroll);

 var prog=document.createElement('div');
 prog.className='glm-progress';
 prog.innerHTML='<div class="glm-progress-bar"><div class="glm-progress-fill" style="width:'+pct+'%"></div></div>'+
  '<div class="glm-progress-label">'+totalDone+'/'+videos.length+'</div>';
 scroll.after(prog);

 // Quiz-Button laden
 if(courseId) loadQuizButton(courseId, root);

 setupComboButton(root);
 setupLandscape(root, main);

 document.getElementById('glm-back')?.addEventListener('click',function(){
  cleanup();
  if(typeof WaDash!=='undefined'){ Router.navigate('/dashboard'); setTimeout(function(){ WaDash.switchSection('courses'); },300); }
  else Router.navigate('/dashboard');
 });
 document.getElementById('glm-next')?.addEventListener('click',function(){
  if(activeIdx+1<videos.length) switchLesson(activeIdx+1);
 });
 scroll.querySelectorAll('.glm-lesson-pill').forEach(function(btn){
  btn.addEventListener('click',function(){ switchLesson(parseInt(btn.dataset.i)); });
 });
 var ap=scroll.querySelector('.active');
 if(ap) ap.scrollIntoView({inline:'center',block:'nearest'});

 function switchLesson(idx){
  activeIdx=idx;
  var sItems=root.querySelectorAll('.gl-sidebar-item');
  if(sItems[idx]) sItems[idx].click();
  scroll.querySelectorAll('.glm-lesson-pill').forEach(function(p,i){ p.classList.toggle('active',i===idx); });
  var t=document.getElementById('glm-title'); if(t) t.textContent=videos[idx].title;
  var pill=scroll.querySelectorAll('.glm-lesson-pill')[idx];
  if(pill) pill.scrollIntoView({inline:'center',behavior:'smooth'});
 }
}

function loadQuizButton(courseId, root){
 API.get('/quizzes/course/'+courseId).then(function(r){
  var quizzes=r?.quizzes||r||[];
  if(!quizzes.length)return;
  var agentBox=root.querySelector('.gl-agent-box');
  if(!agentBox)return;
  var bar=document.createElement('div');
  bar.className='glm-quiz-bar';
  bar.innerHTML=quizzes.map(function(q){
   return '<button class="glm-quiz-btn" data-qid="'+q.id+'">\uD83C\uDFAF '+esc(q.title||'Quiz starten')+'</button>';
  }).join('');
  agentBox.parentNode.insertBefore(bar,agentBox);
  bar.querySelectorAll('.glm-quiz-btn').forEach(function(btn){
   btn.addEventListener('click',function(){
    cleanup();
    Router.navigate('/quiz/'+btn.dataset.qid);
   });
  });
 }).catch(function(){});
}

function setupComboButton(root){
 var inputRow=root.querySelector('.gl-input-row');
 var input=root.querySelector('#glAgentInput');
 var origSend=root.querySelector('#glSendBtn')||root.querySelector('.gl-send-btn');
 if(!inputRow||!input)return;
 var combo=document.createElement('button');
 combo.className='glm-combo-btn mic-mode';
 combo.innerHTML='\uD83C\uDFA4';
 combo.type='button';
 inputRow.appendChild(combo);
 var isRecording=false, recog=null;
 var hasSpeech=!!(window.SpeechRecognition||window.webkitSpeechRecognition);
 input.addEventListener('input',function(){
  if(input.value.trim()){ combo.className='glm-combo-btn send-mode'; combo.innerHTML='\u27A4'; }
  else { combo.className='glm-combo-btn mic-mode'; combo.innerHTML='\uD83C\uDFA4'; }
 });
 combo.addEventListener('click',function(){
  if(input.value.trim()){ if(origSend) origSend.click(); setTimeout(function(){ combo.className='glm-combo-btn mic-mode'; combo.innerHTML='\uD83C\uDFA4'; },100); }
  else if(isRecording){ try{ recog?.stop(); }catch(e){} stopRec(); }
  else if(hasSpeech){ startRec(); }
 });
 input.addEventListener('keydown',function(e){
  if(e.key==='Enter'&&!e.shiftKey){ e.preventDefault(); if(origSend) origSend.click(); setTimeout(function(){ combo.className='glm-combo-btn mic-mode'; combo.innerHTML='\uD83C\uDFA4'; },100); }
 });
 function startRec(){
  var SR=window.SpeechRecognition||window.webkitSpeechRecognition;
  recog=new SR(); recog.lang='de-DE'; recog.continuous=false; recog.interimResults=false;
  recog.onstart=function(){ isRecording=true; combo.className='glm-combo-btn recording'; combo.innerHTML='\u23F9'; };
  recog.onresult=function(e){ var t=e.results[0][0].transcript.trim(); if(t){ input.value=t; input.dispatchEvent(new Event('input')); setTimeout(function(){ if(origSend) origSend.click(); stopRec(); },200); } };
  recog.onerror=function(){ stopRec(); };
  recog.onend=function(){ stopRec(); };
  try{ recog.start(); }catch(e){ stopRec(); }
 }
 function stopRec(){
  isRecording=false; recog=null;
  if(!input.value.trim()){ combo.className='glm-combo-btn mic-mode'; combo.innerHTML='\uD83C\uDFA4'; }
  else { combo.className='glm-combo-btn send-mode'; combo.innerHTML='\u27A4'; }
 }
}

function setupLandscape(root, main){
 function reflow(){
  var isLand=window.innerHeight<500 && window.innerWidth>window.innerHeight;
  var existLeft=main.querySelector('.glm-land-left');
  if(isLand && !existLeft){
   var videoWrap=main.querySelector('.gl-video-wrap');
   var subtitle=main.querySelector('.gl-subtitle-bar');
   var agentBox=main.querySelector('.gl-agent-box');
   if(!videoWrap||!agentBox)return;
   var left=document.createElement('div'); left.className='glm-land-left';
   var right=document.createElement('div'); right.className='glm-land-right';
   left.appendChild(videoWrap); if(subtitle) left.appendChild(subtitle);
   right.appendChild(agentBox);
   main.appendChild(left); main.appendChild(right);
  } else if(!isLand && existLeft){
   var left=main.querySelector('.glm-land-left');
   var right=main.querySelector('.glm-land-right');
   if(!left||!right)return;
   while(left.firstChild) main.appendChild(left.firstChild);
   while(right.firstChild) main.appendChild(right.firstChild);
   left.remove(); right.remove();
  }
 }
 window.addEventListener('resize',reflow);
 window.addEventListener('orientationchange',function(){ setTimeout(reflow,300); });
 reflow();
}

function showBubble(){ document.querySelectorAll('[class*="bubble-agent"],[class*="ba-bubble"],[id="ba-bubble"]').forEach(function(el){ el.style.display=''; }); }
function esc(s){return (s||'').replace(/</g,'&lt;').replace(/>/g,'&gt;');}
setInterval(init,500);
})();
