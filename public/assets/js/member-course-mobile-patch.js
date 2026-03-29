/**
 * member-course-mobile-patch.js v1.0
 * Mobil-optimierte Kursansicht:
 * - Lektion-Navigation als Horizontal-Scroller statt Sidebar
 * - Video volle Breite, abgerundet
 * - Kompakterer Agent-Chat
 * - Lesson-Counter + Fortschrittsbalken im Header
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

// Nur auf Mobile
function isMobile(){ return window.innerWidth < 768; }

var sty=document.createElement('style');
sty.id='course-mob-css';
sty.textContent=
/* Header: Back + Titel + Weiter */
'@media(max-width:767px){'+
'.gl-player-layout{display:flex!important;flex-direction:column!important;height:100vh!important;height:100dvh!important;overflow:hidden!important}'+
'.gl-player-sidebar{display:none!important}'+
'.gl-player-main{width:100%!important;display:flex!important;flex-direction:column!important;flex:1!important;overflow:hidden!important}'+

/* Mobile Header */
'.glm-course-head{display:flex;align-items:center;gap:8px;padding:10px 12px;background:#1a1a2e;flex-shrink:0}'+
'.glm-course-head .glm-back{background:none;border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:20px;padding:6px 14px;font-size:13px;cursor:pointer;white-space:nowrap}'+
'.glm-course-head .glm-title{flex:1;color:#fff;font-size:14px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'+
'.glm-course-head .glm-next{background:#25d366;color:#fff;border:none;border-radius:20px;padding:6px 14px;font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap}'+

/* Lektion-Scroller */
'.glm-lessons{display:flex;gap:6px;padding:8px 12px;background:#12122a;overflow-x:auto;-webkit-overflow-scrolling:touch;flex-shrink:0;scrollbar-width:none}'+
'.glm-lessons::-webkit-scrollbar{display:none}'+
'.glm-lesson-pill{flex-shrink:0;padding:6px 14px;border-radius:16px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid rgba(255,255,255,.15);color:rgba(255,255,255,.6);background:transparent;white-space:nowrap;transition:all .15s}'+
'.glm-lesson-pill.active{background:#25d366;color:#fff;border-color:#25d366}'+
'.glm-lesson-pill.done{color:#22c55e;border-color:rgba(34,197,94,.3)}'+

/* Fortschritt */
'.glm-progress{padding:4px 12px 8px;background:#12122a;flex-shrink:0}'+
'.glm-progress-bar{height:3px;background:rgba(255,255,255,.1);border-radius:2px;overflow:hidden}'+
'.glm-progress-fill{height:100%;background:#25d366;border-radius:2px;transition:width .3s}'+
'.glm-progress-label{font-size:10px;color:rgba(255,255,255,.35);margin-top:2px;text-align:right}'+

/* Video */
'.gl-video-wrap{flex-shrink:0!important;border-radius:0!important;position:relative!important}'+
'.gl-video-wrap video,.gl-video-wrap iframe{width:100%!important;height:auto!important;aspect-ratio:16/9!important;max-height:45vh!important;display:block!important}'+
'.gl-video-topbar{display:none!important}'+

/* Agent-Box: scrollbar, füllt Rest */
'.gl-agent-box{flex:1!important;display:flex!important;flex-direction:column!important;overflow:hidden!important;border-radius:0!important;margin:0!important;border:none!important;background:#f8f9fa!important}'+
'.gl-messages{flex:1!important;overflow-y:auto!important;padding:10px 12px!important;font-size:13px!important}'+
'.gl-msg{margin-bottom:8px!important;padding:8px 12px!important;border-radius:12px!important;font-size:13px!important;line-height:1.45!important;max-width:88%!important}'+
'.gl-msg-agent{background:#e8f5e9!important;border-radius:0 12px 12px 12px!important}'+
'.gl-msg-user{background:#e3f2fd!important;margin-left:auto!important;border-radius:12px 0 12px 12px!important}'+
'.gl-input-row{padding:8px 10px!important;gap:6px!important;background:#fff!important;border-top:1px solid #e5e7eb!important;flex-shrink:0!important}'+
'.gl-input-row input{font-size:14px!important;padding:10px 14px!important;border-radius:20px!important}'+
'.gl-send-btn,.gl-mic-btn{width:38px!important;height:38px!important;border-radius:50%!important;font-size:16px!important}'+

/* Subtitle bar */
'.gl-subtitle-bar{padding:4px 12px!important;font-size:12px!important}'+
'}';
document.head.appendChild(sty);

// Warte bis Kurs-Page gerendert ist
var _obs=null;
function init(){
 var root=document.getElementById('gl-course-player');
 if(!root||!isMobile()||root.dataset.mobPatched)return;
 root.dataset.mobPatched='1';
 patchMobileLayout(root);
}

function patchMobileLayout(root){
 var main=root.querySelector('.gl-player-main');
 if(!main)return;

 // Daten aus Sidebar lesen
 var sidebarItems=root.querySelectorAll('.gl-sidebar-item');
 var videos=[];
 sidebarItems.forEach(function(el,i){
  videos.push({
   idx:i,
   url:el.dataset.url||'',
   id:el.dataset.id||'',
   title:el.dataset.title||('Lektion '+(i+1)),
   active:el.classList.contains('active'),
   done:!!el.querySelector('[style*="22c55e"]')
  });
 });
 if(!videos.length)return;

 var activeIdx=videos.findIndex(function(v){return v.active;})||0;
 var totalDone=videos.filter(function(v){return v.done;}).length;
 var pct=Math.round(totalDone/videos.length*100);

 // Header einfuegen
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

 // Fortschrittsbalken
 var prog=document.createElement('div');
 prog.className='glm-progress';
 prog.innerHTML=
  '<div class="glm-progress-bar"><div class="glm-progress-fill" id="glm-pct" style="width:'+pct+'%"></div></div>'+
  '<div class="glm-progress-label" id="glm-plabel">'+totalDone+'/'+videos.length+' abgeschlossen</div>';
 scroll.after(prog);

 // Events
 document.getElementById('glm-back')?.addEventListener('click',function(){
  document.body.classList.remove('gl-immersive');
  Router.navigate('/dashboard');
 });

 document.getElementById('glm-next')?.addEventListener('click',function(){
  var next=activeIdx+1;
  if(next<videos.length) switchLesson(next);
 });

 scroll.querySelectorAll('.glm-lesson-pill').forEach(function(btn){
  btn.addEventListener('click',function(){
   switchLesson(parseInt(btn.dataset.i));
  });
 });

 // Scroll zur aktiven Lektion
 var activePill=scroll.querySelector('.active');
 if(activePill) activePill.scrollIntoView({inline:'center',block:'nearest'});

 function switchLesson(idx){
  activeIdx=idx;
  var v=videos[idx];

  // Sidebar-Item klicken (triggert Video-Wechsel)
  var sItems=root.querySelectorAll('.gl-sidebar-item');
  if(sItems[idx]) sItems[idx].click();

  // Pills updaten
  scroll.querySelectorAll('.glm-lesson-pill').forEach(function(p,i){
   p.classList.toggle('active',i===idx);
  });

  // Titel updaten
  var t=document.getElementById('glm-title');
  if(t) t.textContent=v.title;

  // Scroll zur Pill
  var pill=scroll.querySelectorAll('.glm-lesson-pill')[idx];
  if(pill) pill.scrollIntoView({inline:'center',behavior:'smooth'});
 }
}

function esc(s){return (s||'').replace(/</g,'&lt;').replace(/>/g,'&gt;');}

// Poll fuer SPA
setInterval(init,500);
})();
