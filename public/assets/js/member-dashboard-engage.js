/**
 * member-dashboard-engage.js v1.0 — Engagement Widgets
 * Ersetzt den leeren Welcome-Screen mit:
 * 1. Dein n\u00e4chster Schritt (Kursfortschritt)
 * 2. Login-Streak + Badges
 * 3. Community-Highlights
 * 4. Kurs-Teaser Cards
 * Null API-Kosten — nur DB-Endpoints.
 */
(function(){
if(typeof Router==='undefined')return;

var _loaded=false,_data={};

/* --- Streak via localStorage --- */
function updateStreak(){
 var key='gl_streak',today=new Date().toISOString().slice(0,10);
 var raw=null;try{raw=JSON.parse(localStorage.getItem(key));}catch(e){}
 if(!raw)raw={days:[],count:0};
 if(raw.days[raw.days.length-1]===today)return raw;
 var yest=new Date();yest.setDate(yest.getDate()-1);
 var yestStr=yest.toISOString().slice(0,10);
 if(raw.days[raw.days.length-1]===yestStr){
  raw.days.push(today);raw.count++;
 }else{
  raw.days=[today];raw.count=1;
 }
 if(raw.days.length>7)raw.days=raw.days.slice(-7);
 try{localStorage.setItem(key,JSON.stringify(raw));}catch(e){}
 return raw;
}

function getWeekDots(streak){
 var days=['Mo','Di','Mi','Do','Fr','Sa','So'];
 var todayIdx=new Date().getDay();todayIdx=todayIdx===0?6:todayIdx-1;
 var html='';
 for(var i=0;i<7;i++){
  var isActive=i<=todayIdx&&streak.count>todayIdx-i;
  var isToday=i===todayIdx;
  html+='<div class="engage-streak-dot'+(isActive?' active':'')+(isToday?' today':'')+'" title="'+days[i]+'">'+days[i][0]+'</div>';
 }
 return html;
}

/* --- Daten laden --- */
async function loadAll(){
 var results={courses:[],progress:[],achievements:[],feed:[]};
 try{
  var p=await Promise.allSettled([
   API.get('/courses'),
   API.get('/courses/my/progress'),
   API.get('/engagement/achievements'),
   API.get('/feed?limit=5')
  ]);
  results.courses=(p[0].status==='fulfilled'?(p[0].value?.courses||[]):[]);
  results.progress=(p[1].status==='fulfilled'?(p[1].value?.progress||p[1].value||[]):[]);
  results.achievements=(p[2].status==='fulfilled'?(p[2].value?.achievements||[]):[]);
  results.feed=(p[3].status==='fulfilled'?(p[3].value?.posts||[]):[]);
 }catch(e){}
 return results;
}

/* --- N\u00e4chsten Schritt finden --- */
function findNextStep(courses,progress){
 if(!courses.length)return null;
 var progMap={};
 if(Array.isArray(progress)){
  progress.forEach(function(p){
   var cid=p.course_id||p.courseId;
   if(!progMap[cid])progMap[cid]={pct:0,total:0,done:0};
   progMap[cid].total++;
   if(p.completed)progMap[cid].done++;
   var pp=parseFloat(p.progress_percent)||0;
   if(pp>progMap[cid].pct)progMap[cid].pct=pp;
  });
 }
 // Finde Kurs mit Progress > 0 aber < 100
 var active=null,activePct=0;
 courses.forEach(function(c){
  var pm=progMap[c.id];
  var pct=c.progress_pct||(pm?Math.round((pm.done/Math.max(pm.total,1))*100):0);
  if(pct>0&&pct<100&&pct>activePct){active=c;activePct=pct;}
 });
 if(active)return{course:active,pct:activePct};
 // Kein aktiver? Ersten ungestarteten
 var unstarted=courses.find(function(c){
  var pm=progMap[c.id];
  var pct=c.progress_pct||(pm?Math.round((pm.done/Math.max(pm.total,1))*100):0);
  return pct===0;
 });
 if(unstarted)return{course:unstarted,pct:0};
 return null;
}

/* --- Render --- */
function render(el,data){
 var u=State.user,name=u?(u.first_name||u.name||''):'';
 var hour=new Date().getHours();
 var greet=hour<12?'Guten Morgen':'Guten Tag';
 if(hour>=17)greet='Guten Abend';
 var streak=updateStreak();
 var next=findNextStep(data.courses,data.progress);

 var html='<div class="engage-wrap">';
 // Greeting
 html+='<div class="engage-greeting">'+greet+(name?', '+H.esc(name):'')+'!</div>';
 html+='<div class="engage-sub">Dein \u00dcberblick f\u00fcr heute</div>';

 // Streak
 html+='<div class="engage-streak">';
 html+='<div class="engage-streak-fire">\uD83D\uDD25</div>';
 html+='<div style="flex:1"><div style="display:flex;align-items:baseline;gap:6px"><span class="engage-streak-num">'+streak.count+'</span><span class="engage-streak-label">Tage Streak</span></div>';
 html+='<div class="engage-streak-days">'+getWeekDots(streak)+'</div></div></div>';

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
 if(data.feed.length){
  html+='<div class="engage-card"><div class="engage-card-title"><span>\uD83D\uDCAC</span> Community Highlights</div>';
  data.feed.slice(0,4).forEach(function(p){
   var aName=(p.author&&p.author.name)||H.fullName(p)||'Mitglied';
   var aAvatar=(p.author&&p.author.avatar)||p.avatar_url;
   var txt=H.truncate(p.content||'',80);
   html+='<div class="engage-hl">';
   html+='<div class="engage-hl-av">'+(aAvatar?'<img src="'+H.esc(aAvatar)+'">':'\uD83D\uDC64')+'</div>';
   html+='<div class="engage-hl-txt"><strong>'+H.esc(aName)+'</strong> '+H.esc(txt)+'</div>';
   html+='<div class="engage-hl-time">'+H.ago(p.created_at)+'</div></div>';
  });
  html+='</div>';
 }

 // Badges
 if(data.achievements.length){
  html+='<div class="engage-card"><div class="engage-card-title"><span>\uD83C\uDFC6</span> Deine Badges</div>';
  html+='<div class="engage-badges">';
  data.achievements.slice(0,8).forEach(function(a){
   html+='<div class="engage-badge"><span class="engage-badge-ico">'+(a.icon||'\u2B50')+'</span>'+H.esc(a.title)+'</div>';
  });
  html+='</div></div>';
 }

 html+='</div>';
 el.innerHTML=html;

 // Klick-Handler
 el.querySelectorAll('[data-cid]').forEach(function(card){
  card.addEventListener('click',function(){
   Router.navigate('/courses/'+card.dataset.cid);
  });
 });
}

/* --- Hook: Welcome-Screen ersetzen --- */
function hookWelcome(){
 var obs=new MutationObserver(function(muts){
  muts.forEach(function(m){
   m.addedNodes.forEach(function(n){
    if(n.id==='wa-welcome'||n.nodeType===1&&n.querySelector&&n.querySelector('#wa-welcome')){
     var wel=n.id==='wa-welcome'?n:n.querySelector('#wa-welcome');
     if(wel&&!wel.dataset.engaged){
      wel.dataset.engaged='1';
      injectEngagement(wel);
     }
    }
   });
  });
 });
 obs.observe(document.body,{childList:true,subtree:true});

 // Auch initial pruefen
 setTimeout(function(){
  var w=document.getElementById('wa-welcome');
  if(w&&!w.dataset.engaged){w.dataset.engaged='1';injectEngagement(w);}
 },600);
}

async function injectEngagement(wel){
 // CSS laden
 if(!document.getElementById('engage-css')){
  var l=document.createElement('link');l.id='engage-css';l.rel='stylesheet';
  l.href='/assets/css/member-engage.css?v=20260404-v001';document.head.appendChild(l);
 }
 // Styling anpassen
 wel.style.cssText='width:100%;height:100%;overflow-y:auto;display:block;padding:0';
 wel.innerHTML='<div class="engage-wrap" style="opacity:.5">Lade...</div>';

 _data=await loadAll();
 render(wel,_data);
 _loaded=true;
}

hookWelcome();
})();
