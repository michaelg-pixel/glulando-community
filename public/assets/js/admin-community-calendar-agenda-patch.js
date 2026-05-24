/**
 * admin-community-calendar-agenda-patch.js v1.0
 * Mobile: Listen-/Agenda-Ansicht als Alternative zum Monats-Grid.
 * Toggle "Liste | Monat". Auf Mobile ist Liste Default (lesbarer, volle Titel,
 * kein verschwendeter Platz fuer leere Tage).
 * Liest die bereits gerenderten .cal-day/.cal-post aus #cal-grid (entkoppelt,
 * kein Eingriff in admin-community-calendar.js). Tap -> oeffnet bestehendes Modal.
 * Loop-sicher: gezielter Observer auf #cal-grid (childList, KEIN subtree),
 * body-Observer nur fuer idempotentes Re-Attach.
 */
(function(){
'use strict';
if (document.getElementById('cal-agenda-css-v1')) return;

var CSS = `
#cal-view-toggle{display:none}
@media(max-width:768px){
 #cal-view-toggle{display:flex;gap:6px;margin-bottom:10px}
 #cal-view-toggle button{flex:1;padding:8px;border-radius:10px;border:1px solid var(--border);
   background:var(--bg-card,#fff);color:var(--text-muted);font-size:13px;font-weight:600;
   min-height:42px;-webkit-tap-highlight-color:transparent;transition:background .15s,color .15s}
 #cal-view-toggle button.active{background:var(--primary,#3b82f6);color:#fff;border-color:var(--primary,#3b82f6)}
 #cal-agenda{display:none}
 .cal-ag-day{font-size:12px;font-weight:700;color:var(--text-muted);
   padding:14px 2px 6px;text-transform:capitalize;display:flex;align-items:center;gap:8px}
 .cal-ag-today{background:var(--primary,#3b82f6);color:#fff;font-size:10px;
   padding:1px 7px;border-radius:10px;font-weight:600;text-transform:none}
 .cal-ag-item{display:flex;align-items:center;gap:10px;padding:12px;margin-bottom:6px;
   border:1px solid var(--border);border-radius:12px;background:var(--bg-card,#fff);
   cursor:pointer;-webkit-tap-highlight-color:transparent;transition:background .15s,transform .1s}
 .cal-ag-item:active{background:var(--bg-hover,#f3f4f6);transform:scale(.985)}
 .cal-ag-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
 .cal-ag-text{flex:1;font-size:14px;line-height:1.35;overflow:hidden;
   display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
 .cal-ag-chev{color:var(--text-muted);font-size:18px;flex-shrink:0;opacity:.45}
 .cal-ag-empty{text-align:center;color:var(--text-muted);padding:44px 16px;font-size:14px;line-height:1.6}
}
@media(min-width:769px){#cal-view-toggle{display:none!important}#cal-agenda{display:none!important}}
`;
var st=document.createElement('style');st.id='cal-agenda-css-v1';st.textContent=CSS;document.head.appendChild(st);

function isMobile(){return window.innerWidth<=768;}
function mode(){try{return localStorage.getItem('calViewMode')||'agenda';}catch(e){return 'agenda';}}
function setStored(m){try{localStorage.setItem('calViewMode',m);}catch(e){}}

function todayStr(){var d=new Date();return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');}
function dayLabel(ds){try{return new Date(ds+'T00:00:00').toLocaleDateString('de-DE',{weekday:'long',day:'numeric',month:'long'});}catch(e){return ds;}}
function esc(s){return String(s||'').replace(/</g,'&lt;').replace(/>/g,'&gt;');}

function buildAgenda(){
  var grid=document.getElementById('cal-grid'),ag=document.getElementById('cal-agenda');
  if(!grid||!ag)return;
  var tStr=todayStr(),html='',count=0;
  grid.querySelectorAll('.cal-day').forEach(function(day){
    var posts=day.querySelectorAll('.cal-post');if(!posts.length)return;
    var ds=day.getAttribute('data-date');if(!ds)return;
    var today=ds===tStr?'<span class="cal-ag-today">Heute</span>':'';
    html+='<div class="cal-ag-day">'+esc(dayLabel(ds))+today+'</div>';
    posts.forEach(function(p){
      count++;
      var full=(p.getAttribute('title')||p.textContent||'').trim();
      var color='#9ca3af';try{color=getComputedStyle(p).borderLeftColor||color;}catch(e){}
      var rec=(p.textContent||'').indexOf('\u{1F501}')>=0?'\u{1F501} ':'';
      html+='<div class="cal-ag-item" data-agenda-id="'+esc(p.getAttribute('data-id'))+'">'
        +'<span class="cal-ag-dot" style="background:'+color+'"></span>'
        +'<span class="cal-ag-text">'+rec+esc(full)+'</span>'
        +'<span class="cal-ag-chev">\u203A</span></div>';
    });
  });
  ag.innerHTML=count?html:'<div class="cal-ag-empty">\u{1F4ED} Keine geplanten Posts in diesem Monat.<br>Tippe auf \u201E+\u201C um einen zu planen.</div>';
  ag.querySelectorAll('.cal-ag-item').forEach(function(it){
    it.addEventListener('click',function(){
      var real=grid.querySelector('.cal-post[data-id="'+it.getAttribute('data-agenda-id')+'"]');
      if(real)real.click();
    });
  });
}

function setMode(m){
  setStored(m);
  var grid=document.getElementById('cal-grid'),ag=document.getElementById('cal-agenda'),
      bar=document.getElementById('cal-view-toggle'),mobile=isMobile();
  var showAg=mobile&&m==='agenda';
  if(grid)grid.style.display=showAg?'none':'';
  if(ag)ag.style.display=showAg?'block':'none';
  if(bar)bar.querySelectorAll('button').forEach(function(b){b.classList.toggle('active',b.getAttribute('data-mode')===m);});
  if(showAg)buildAgenda();
}

function injectToggle(){
  var grid=document.getElementById('cal-grid');if(!grid||!grid.parentNode)return;
  if(!document.getElementById('cal-agenda')){
    var ag=document.createElement('div');ag.id='cal-agenda';
    grid.parentNode.insertBefore(ag,grid.nextSibling);
  }
  if(!document.getElementById('cal-view-toggle')){
    var bar=document.createElement('div');bar.id='cal-view-toggle';
    bar.innerHTML='<button data-mode="agenda">\u{1F4CB} Liste</button><button data-mode="grid">\u{1F4C5} Monat</button>';
    grid.parentNode.insertBefore(bar,grid);
    bar.querySelectorAll('button').forEach(function(b){b.addEventListener('click',function(){setMode(b.getAttribute('data-mode'));});});
    setMode(isMobile()?mode():'grid');
  }
}

/* Gezielter Observer auf #cal-grid: feuert nur bei Monatswechsel (innerHTML-Replace
   = direkte Kind-Aenderung). subtree:false -> ignoriert compactDays des mobile-patch. */
var gridObs=null,watchedGrid=null,bt=null;
function watchGrid(){
  var grid=document.getElementById('cal-grid');
  if(!grid||grid===watchedGrid)return;
  if(gridObs)gridObs.disconnect();
  watchedGrid=grid;
  gridObs=new MutationObserver(function(){
    if(isMobile()&&mode()==='agenda'){clearTimeout(bt);bt=setTimeout(buildAgenda,40);}
  });
  gridObs.observe(grid,{childList:true});
}

/* body-Observer NUR fuer Re-Attach (idempotent -> kein Loop): injectToggle und
   watchGrid aendern bei wiederholtem Lauf nichts mehr. Ruft NIE buildAgenda. */
var it_=null;
var bodyObs=new MutationObserver(function(){clearTimeout(it_);it_=setTimeout(function(){
  if(document.getElementById('cal-grid')){injectToggle();watchGrid();}
},100);});
bodyObs.observe(document.body,{childList:true,subtree:true});

setTimeout(function(){if(document.getElementById('cal-grid')){injectToggle();watchGrid();if(isMobile()&&mode()==='agenda')buildAgenda();}},300);

window.addEventListener('resize',function(){
  var grid=document.getElementById('cal-grid'),ag=document.getElementById('cal-agenda');
  if(!grid)return;
  if(!isMobile()){grid.style.display='';if(ag)ag.style.display='none';}
  else setMode(mode());
});

console.log('[CalAgenda] v1.0 geladen (Mobile Listen-Ansicht + Toggle)');
})();
