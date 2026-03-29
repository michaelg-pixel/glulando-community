/**
 * member-course-mobile-patch.js v1.1
 * v1.1: Bubble ausblenden + Chat-Input sichtbar + altes Home-Link verstecken
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

function isMobile(){ return window.innerWidth < 768; }

var sty=document.createElement('style');
sty.id='course-mob-css';
sty.textContent=
'@media(max-width:767px){'+

/* Bubble Agent auf Kursseiten ausblenden */
'body.gl-immersive .bubble-agent-wrap,'+
'body.gl-immersive .ba-bubble,'+
'body.gl-immersive .ba-wrap,'+
'body.gl-immersive #ba-bubble,'+
'body.gl-immersive [class*="bubble-agent"],'+
'body.gl-immersive [id*="ba-bubble"]{display:none!important}'+

/* Altes Home-Link + originalen Topbar verstecken */
'body.gl-immersive .topbar,'+
'body.gl-immersive .sidebar,'+
'body.gl-immersive #ba-feature-wrap,'+
'.gl-player-layout .gl-video-topbar,'+
'.gl-player-layout a[href="/courses"]{display:none!important}'+

/* Layout: volle Hoehe, kein Overflow */
'.gl-player-layout{display:flex!important;flex-direction:column!important;height:100vh!important;height:100dvh!important;overflow:hidden!important;position:fixed!important;inset:0!important;z-index:100!important;background:#1a1a2e!important}'+
'.gl-player-sidebar{display:none!important}'+
'.gl-player-main{width:100%!important;display:flex!important;flex-direction:column!important;flex:1!important;overflow:hidden!important;min-height:0!important}'+

/* Header */
'.glm-course-head{display:flex;align-items:center;gap:8px;padding:8px 12px;background:#1a1a2e;flex-shrink:0}'+
'.glm-course-head .glm-back{background:none;border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:20px;padding:5px 12px;font-size:12px;cursor:pointer;white-space:nowrap}'+
'.glm-course-head .glm-title{flex:1;color:#fff;font-size:13px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'+
'.glm-course-head .glm-next{background:#25d366;color:#fff;border:none;border-radius:20px;padding:5px 12px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap}'+

/* Lektion-Scroller */
'.glm-lessons{display:flex;gap:5px;padding:6px 12px;background:#12122a;overflow-x:auto;-webkit-overflow-scrolling:touch;flex-shrink:0;scrollbar-width:none}'+
'.glm-lessons::-webkit-scrollbar{display:none}'+
'.glm-lesson-pill{flex-shrink:0;padding:5px 12px;border-radius:14px;font-size:11px;font-weight:600;cursor:pointer;border:1px solid rgba(255,255,255,.15);color:rgba(255,255,255,.6);background:transparent;white-space:nowrap}'+
'.glm-lesson-pill.active{background:#25d366;color:#fff;border-color:#25d366}'+
'.glm-lesson-pill.done{color:#22c55e;border-color:rgba(34,197,94,.3)}'+

/* Fortschritt */
'.glm-progress{padding:3px 12px 6px;background:#12122a;flex-shrink:0}'+
'.glm-progress-bar{height:3px;background:rgba(255,255,255,.1);border-radius:2px;overflow:hidden}'+
'.glm-progress-fill{height:100%;background:#25d366;border-radius:2px;transition:width .3s}'+
'.glm-progress-label{font-size:9px;color:rgba(255,255,255,.3);margin-top:1px;text-align:right}'+

/* Video: kompakter, max 35vh */
'.gl-video-wrap{flex-shrink:0!important;border-radius:0!important;position:relative!important}'+
'.gl-video-wrap video,.gl-video-wrap iframe{width:100%!important;height:auto!important;aspect-ratio:16/9!important;max-height:35vh!important;display:block!important;background:#000!important}'+

/* Agent-Chat: fuellt den Rest */
'.gl-agent-box{flex:1!important;display:flex!important;flex-direction:column!important;overflow:hidden!important;border-radius:0!important;margin:0!important;border:none!important;background:#f8f9fa!important;min-height:0!important}'+
'.gl-messages{flex:1!important;overflow-y:auto!important;padding:8px 12px!important;font-size:13px!important;min-height:0!important}'+
'.gl-msg{margin-bottom:6px!important;padding:7px 10px!important;border-radius:10px!important;font-size:13px!important;line-height:1.4!important;max-width:88%!important}'+
'.gl-msg-agent{background:#e8f5e9!important;border-radius:0 10px 10px 10px!important}'+
'.gl-msg-user{background:#e3f2fd!important;margin-left:auto!important;border-radius:10px 0 10px 10px!important}'+

/* Input-Row: immer sichtbar am unteren Rand */
'.gl-input-row{padding:8px 10px!important;gap:6px!important;background:#fff!important;border-top:1px solid #e5e7eb!important;flex-shrink:0!important;padding-bottom:max(8px,env(safe-area-inset-bottom))!important}'+
'.gl-input-row input{font-size:14px!important;padding:10px 14px!important;border-radius:20px!important;border:1px solid #ddd!important;flex:1!important}'+
'.gl-send-btn,.gl-mic-btn{width:38px!important;height:38px!important;min-width:38px!important;border-radius:50%!important;font-size:16px!important;flex-shrink:0!important}'+

/* Subtitle */
'.gl-subtitle-bar{padding:3px 12px!important;font-size:11px!important;flex-shrink:0!important}'+
'}';
document.head.appendChild(sty);

function init(){
 var root=document.getElementById('gl-course-player');
 if(!root||!isMobile()||root.dataset.mobPatched)return;
 root.dataset.mobPatched='1';

 // Bubble ausblenden
 hideBubble();

 patchMobileLayout(root);
}

function hideBubble(){
 // Alle moeglichen Bubble-Elemente verstecken
 ['ba-bubble','bubble-agent-wrap','ba-wrap'].forEach(function(id){
  var el=document.getElementById(id);
  if(el) el.style.display='none';
 });
 document.querySelectorAll('[class*="bubble-agent"],[class*="ba-bubble"]').forEach(function(el){
  el.style.display='none';
 });
}

function patchMobileLayout(root){
 var main=root.querySelector('.gl-player-main');
 if(!main)return;

 var sidebarItems=root.querySelectorAll('.gl-sidebar-item');
 var videos=[];
 sidebarItems.forEach(function(el,i){
  videos.push({
   idx:i, url:el.dataset.url||'', id:el.dataset.id||'',
   title:el.dataset.title||('Lektion '+(i+1)),
   active:el.classList.contains('active'),
   done:!!el.querySelector('[style*="22c55e"]')
  });
 });
 if(!videos.length)return;

 var activeIdx=videos.findIndex(function(v){return v.active;})||0;
 var totalDone=videos.filter(function(v){return v.done;}).length;
 var pct=Math.round(totalDone/videos.length*100);

 // Header
 var head=document.createElement('div');
 head.className='glm-course-head';
 head.innerHTML=
  '<button class="glm-back" id="glm-back">\u2190 Home</button>'+
  '<span class="glm-title" id="glm-title">'+esc(videos[activeIdx].title)+'</span>'+
  '<button class="glm-next" id="glm-next">Weiter \u203a</button>';
 main.insertBefore(head,main.firstChild);

 // Lektion-Scroller
 var scroll=document.createElement('div');
 scroll.className='glm-lessons';
 scroll.innerHTML=videos.map(function(v,i){
  var cls='glm-lesson-pill'+(v.active?' active':'')+(v.done?' done':'');
  return '<button class="'+cls+'" data-i="'+i+'">'+(v.done?'\u2713 ':'')+esc(v.title)+'</button>';
 }).join('');
 head.after(scroll);

 // Fortschritt
 var prog=document.createElement('div');
 prog.className='glm-progress';
 prog.innerHTML=
  '<div class="glm-progress-bar"><div class="glm-progress-fill" id="glm-pct" style="width:'+pct+'%"></div></div>'+
  '<div class="glm-progress-label">'+totalDone+'/'+videos.length+' abgeschlossen</div>';
 scroll.after(prog);

 // Events
 document.getElementById('glm-back')?.addEventListener('click',function(){
  document.body.classList.remove('gl-immersive');
  showBubble();
  Router.navigate('/dashboard');
 });

 document.getElementById('glm-next')?.addEventListener('click',function(){
  var next=activeIdx+1;
  if(next<videos.length) switchLesson(next);
 });

 scroll.querySelectorAll('.glm-lesson-pill').forEach(function(btn){
  btn.addEventListener('click',function(){ switchLesson(parseInt(btn.dataset.i)); });
 });

 var activePill=scroll.querySelector('.active');
 if(activePill) activePill.scrollIntoView({inline:'center',block:'nearest'});

 function switchLesson(idx){
  activeIdx=idx;
  var v=videos[idx];
  var sItems=root.querySelectorAll('.gl-sidebar-item');
  if(sItems[idx]) sItems[idx].click();
  scroll.querySelectorAll('.glm-lesson-pill').forEach(function(p,i){ p.classList.toggle('active',i===idx); });
  var t=document.getElementById('glm-title');
  if(t) t.textContent=v.title;
  var pill=scroll.querySelectorAll('.glm-lesson-pill')[idx];
  if(pill) pill.scrollIntoView({inline:'center',behavior:'smooth'});
 }
}

function showBubble(){
 document.querySelectorAll('[class*="bubble-agent"],[class*="ba-bubble"],[id="ba-bubble"]').forEach(function(el){
  el.style.display='';
 });
}

function esc(s){return (s||'').replace(/</g,'&lt;').replace(/>/g,'&gt;');}

setInterval(init,500);

// Beim Verlassen der Kurs-Seite Bubble wiederherstellen
var _lastPath='';
setInterval(function(){
 var p=location.pathname;
 if(_lastPath.startsWith('/courses/')&&!p.startsWith('/courses/')){
  showBubble();
  document.body.classList.remove('gl-immersive');
 }
 _lastPath=p;
},500);
})();
