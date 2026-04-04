/**
 * member-dashboard-engage.js v1.2 — Engagement Widgets
 * FIX: Nur bei Section "community" injizieren, nicht bei Coach/Rewards/etc.
 * 1. Dein n\u00e4chster Schritt (Kursfortschritt)
 * 2. Login-Streak + Wochentags-Dots
 * 3. Community-Highlights (Feed)
 * 4. Kurs-Teaser Cards
 * Null API-Kosten — nur bestehende DB-Endpoints.
 */
(function(){
if(typeof Router==='undefined')return;
var _injected=false,_data=null,_blocked=false;

function ensureCSS(){
 if(document.getElementById('engage-css'))return;
 var l=document.createElement('link');l.id='engage-css';l.rel='stylesheet';
 l.href='/assets/css/member-engage.css?v=20260404-v002';document.head.appendChild(l);
}

/* --- Aktive Section ermitteln --- */
function getActiveSection(){
 var btn=document.querySelector('.wa-rb.active[data-s]');
 return btn?btn.dataset.s:'';
}

/* --- Streak via localStorage --- */
function updateStreak(){
 var key='gl_streak',today=new Date().toISOString().slice(0,10);
 var raw;try{raw=JSON.parse(localStorage.getItem(key));}catch(e){}
 if(!raw)raw={days:[],count:0};
 if(raw.days[raw.days.length-1]===today)return raw;
 var y=new Date();y.setDate(y.getDate()-1);
 var ys=y.toISOString().slice(0,10);
 if(raw.days[raw.days.length-1]===ys){raw.days.push(today);raw.count++;}
 else{raw.days=[today];raw.count=1;}
 if(raw.days.length>7)raw.days=raw.days.slice(-7);
 try{localStorage.setItem(key,JSON.stringify(raw));}catch(e){}
 return raw;
}
function weekDots(streak){
 var d=['Mo','Di','Mi','Do','Fr','Sa','So'],ti=new Date().getDay();
 ti=ti===0?6:ti-1;var h='';
 for(var i=0;i<7;i++){
  var a=i<=ti&&streak.count>ti-i,t=i===ti;
  h+='<div class="engage-streak-dot'+(a?' active':'')+(t?' today':'')+'" title="'+d[i]+'">'+d[i][0]+'</div>';
 }return h;
}

/* --- Daten laden (bestehende Endpoints) --- */
async function loadAll(){
 var r={courses:[],progress:[],achievements:[],feed:[]};
 try{
  var p=await Promise.allSettled([
   API.get('/courses'),API.get('/courses/my/progress'),
   API.get('/engagement/achievements'),API.get('/feed?limit=5')
  ]);
  r.courses=p[0].status==='fulfilled'?(p[0].value?.courses||[]):[];
  r.progress=p[1].status==='fulfilled'?(p[1].value?.progress||p[1].value||[]):[];
  r.achievements=p[2].status==='fulfilled'?(p[2].value?.achievements||[]):[];
  r.feed=p[3].status==='fulfilled'?(p[3].value?.posts||[]):[];
 }catch(e){}
 return r;
}

/* --- N\u00e4chsten Schritt finden --- */
function findNext(courses,progress){
 if(!courses.length)return null;
 var pm={};
 if(Array.isArray(progress))progress.forEach(function(p){
  var c=p.course_id||p.courseId;if(!pm[c])pm[c]={done:0,total:0};
  pm[c].total++;if(p.completed)pm[c].done++;
 });
 var best=null,bestPct=0;
 courses.forEach(function(c){
  var m=pm[c.id],pct=c.progress_pct||(m?Math.round(m.done/Math.max(m.total,1)*100):0);
  if(pct>0&&pct<100&&pct>bestPct){best=c;bestPct=pct;}
 });
 if(best)return{course:best,pct:bestPct};
 var un=courses.find(function(c){var m=pm[c.id];return!(c.progress_pct||(m?Math.round(m.done/Math.max(m.total,1)*100):0));});
 return un?{course:un,pct:0}:null;
}

/* --- HTML rendern --- */
function buildHTML(data,full){
 var u=State.user,name=u?(u.first_name||u.name||''):'';
 var h=new Date().getHours(),g=h<12?'Guten Morgen':h>=17?'Guten Abend':'Guten Tag';
 var streak=updateStreak(),next=findNext(data.courses,data.progress);
 var html='<div class="engage-wrap'+(full?'':' engage-compact')+'">';

 html+='<div class="engage-greeting">'+g+(name?', '+H.esc(name):'')+'!</div>';
 html+='<div class="engage-sub">Dein \u00dcberblick f\u00fcr heute</div>';

 // Streak
 html+='<div class="engage-streak"><div class="engage-streak-fire">\uD83D\uDD25</div>';
 html+='<div style="flex:1"><div style="display:flex;align-items:baseline;gap:6px">';
 html+='<span class="engage-streak-num">'+streak.count+'</span>';
 html+='<span class="engage-streak-label">Tage Streak</span></div>';
 html+='<div class="engage-streak-days">'+weekDots(streak)+'</div></div></div>';

 // N\u00e4chster Schritt
 if(next){
  html+='<div class="engage-card"><div class="engage-card-title"><span>\u25B6\uFE0F</span> Dein n\u00e4chster Schritt</div>';
  html+='<div class="engage-next" data-cid="'+next.course.id+'">';
  html+='<div class="engage-next-thumb">'+(next.course.thumbnail_url?'<img src="'+H.esc(next.course.thumbnail_url)+'">':'\uD83D\uDCDA')+'</div>';
  html+='<div class="engage-next-info"><div class="engage-next-course">Weitermachen</div>';
  html+='<div class="engage-next-title">'+H.esc(next.course.title||'Kurs')+'</div>';
  html+='<div class="engage-next-meta">'+(next.pct>0?next.pct+'% abgeschlossen':'Jetzt starten')+'</div>';
  if(next.pct>0)html+='<div class="engage-pbar"><div class="engage-pbar-fill" style="width:'+next.pct+'%"></div></div>';
  html+='</div><div class="engage-next-arrow">\u203A</div></div></div>';
 }

 // Kurs-Teasers
 if(data.courses.length){
  html+='<div class="engage-card"><div class="engage-card-title"><span>\uD83C\uDF93</span> Kurse f\u00fcr dich</div>';
  html+='<div class="engage-courses">';
  data.courses.slice(0,6).forEach(function(c){
   html+='<div class="engage-course" data-cid="'+c.id+'">';
   html+='<div class="engage-course-img">'+(c.thumbnail_url?'<img src="'+H.esc(c.thumbnail_url)+'">':'\uD83D\uDCDA')+'</div>';
   html+='<div class="engage-course-body"><div class="engage-course-name">'+H.esc(c.title||'Kurs')+'</div>';
   html+='<div class="engage-course-vid">'+(c.video_count||0)+' Videos</div></div></div>';
  });
  html+='</div></div>';
 }

 // Community Highlights
 if(full&&data.feed.length){
  html+='<div class="engage-card"><div class="engage-card-title"><span>\uD83D\uDCAC</span> Community Highlights</div>';
  data.feed.slice(0,4).forEach(function(p){
   var an=(p.author&&p.author.name)||H.fullName(p)||'Mitglied';
   var av=(p.author&&p.author.avatar)||p.avatar_url;
   html+='<div class="engage-hl"><div class="engage-hl-av">'+(av?'<img src="'+H.esc(av)+'">':'\uD83D\uDC64')+'</div>';
   html+='<div class="engage-hl-txt"><strong>'+H.esc(an)+'</strong> '+H.esc(H.truncate(p.content||'',80))+'</div>';
   html+='<div class="engage-hl-time">'+H.ago(p.created_at)+'</div></div>';
  });
  html+='</div>';
 }

 // Badges
 if(full&&data.achievements.length){
  html+='<div class="engage-card"><div class="engage-card-title"><span>\uD83C\uDFC6</span> Deine Badges</div>';
  html+='<div class="engage-badges">';
  data.achievements.slice(0,8).forEach(function(a){
   html+='<div class="engage-badge"><span class="engage-badge-ico">'+(a.icon||'\u2B50')+'</span>'+H.esc(a.title)+'</div>';
  });
  html+='</div></div>';
 }
 html+='</div>';
 return html;
}

function bindClicks(container){
 container.querySelectorAll('[data-cid]').forEach(function(el){
  el.addEventListener('click',function(){Router.navigate('/courses/'+el.dataset.cid);});
 });
}

/* --- Desktop: Welcome ersetzen (NUR bei community-Section) --- */
function tryInjectWelcome(wel){
 if(!_data)return;
 var sec=getActiveSection();
 // Nur bei community oder initial (kein aktiver Button)
 if(sec&&sec!=='community')return;
 wel.style.cssText='width:100%;height:100%;overflow-y:auto;display:block;padding:0';
 wel.innerHTML=buildHTML(_data,true);
 bindClicks(wel);
}

/* --- Mobile: Compact-Header \u00fcber Liste --- */
function injectMobileHeader(){
 if(!_data||window.innerWidth>768)return;
 var sec=getActiveSection();
 if(sec&&sec!=='community')return;
 var items=document.getElementById('wa-items');if(!items)return;
 var old=items.querySelector('.engage-mobile-header');if(old)old.remove();
 var div=document.createElement('div');div.className='engage-mobile-header';
 div.innerHTML=buildHTML(_data,false);
 items.insertBefore(div,items.firstChild);
 bindClicks(div);
}

/* --- Auto-Open auf Desktop verhindern --- */
function blockAutoOpen(){
 if(_blocked)return;_blocked=true;
 var wait=setInterval(function(){
  if(typeof WaDash==='undefined')return;
  clearInterval(wait);
  var orig=WaDash.selectItem;var firstCall=true;
  WaDash.selectItem=function(id,item){
   if(firstCall&&window.innerWidth>768){firstCall=false;return;}
   firstCall=false;orig.call(WaDash,id,item);
  };
 },50);
}

/* --- Hauptlogik --- */
async function init(){
 if(_injected)return;_injected=true;
 ensureCSS();blockAutoOpen();
 _data=await loadAll();
 var wel=document.getElementById('wa-welcome');
 if(wel)tryInjectWelcome(wel);
 injectMobileHeader();
}

/* MutationObserver: wa-welcome nur bei community-Section ersetzen */
new MutationObserver(function(muts){
 muts.forEach(function(m){m.addedNodes.forEach(function(n){
  if(n.nodeType!==1)return;
  var w=n.id==='wa-welcome'?n:n.querySelector&&n.querySelector('#wa-welcome');
  if(w&&_data)tryInjectWelcome(w);
 });});
}).observe(document.body,{childList:true,subtree:true});

/* Warten bis Dashboard geladen */
var _poll=setInterval(function(){
 if(location.pathname!=='/dashboard')return;
 if(!document.getElementById('wa-shell'))return;
 clearInterval(_poll);init();
},200);
/* Re-Init bei Navigation */
var _lastPath='';setInterval(function(){
 if(location.pathname===_lastPath)return;_lastPath=location.pathname;
 if(location.pathname==='/dashboard'){_injected=false;init();}
},300);
})();
