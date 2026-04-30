/**
 * admin-layout-rail.js v2.1
 * v2.1 30.04.2026: Support-Icon im ar-bot von Sprechblase (Icons.support)
 *                  auf Headset (Icons.headset) geaendert -> kein visuelles
 *                  Duplikat zur Community-Sprechblase im NAV mehr.
 * v2.0: FIX Layout-Sprung beim Routing zwischen Admin-Unterseiten.
 *       forceLight() + injectCSS() laufen jetzt VOR await _o(),
 *       damit die neu gerenderte Page sofort mit korrektem Layout
 *       erscheint (kein Flash mit Standard-Sidebar + margin-left).
 *       setTimeout 30ms entfernt -> Rail wird synchron nach Resolve gesetzt.
 * v1.9: + window.AdminRail = { inject, remove, update } global API
 *       (wird von admin-feature-gate-fix.js aufgerufen wenn baseResolve bypassed)
 * v1.8: + /admin/legal Rechtliches-Eintrag (Shield-Icon) vor Einstellungen
 * v1.7: + Community-Eintrag im Rail → /dashboard
 * v1.6: +Tools nach VSLs, +Coach-Profil nach Branding
 * v1.5: +Webinare Eintrag nach Kurse
 * v1.4: +VSL Eintrag nach Funnels
 * Icon Rail sidebar on ALL /admin routes
 * Forces light mode, hides default sidebar on desktop
 * Mobile: keeps existing sidebar (hamburger)
 */
(function(){
'use strict';

var SVG_PAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="13.5" cy="6.5" r="1.5" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1.5" fill="currentColor"/><circle cx="8.5" cy="7.5" r="1.5" fill="currentColor"/><circle cx="6.5" cy="12" r="1.5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c1.1 0 2-.9 2-2v-.09c0-.9.7-1.6 1.5-1.6.4 0 .8.2 1.1.5A2 2 0 0020 20.5 10 10 0 0012 2z"/></svg>';
var SVG_BRAIN='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9.5 2a6.5 6.5 0 00-2.7 12.4L9.5 22l2.7-7.6A6.5 6.5 0 009.5 2z"/><path d="M14.5 2a6.5 6.5 0 012.7 12.4L14.5 22l-2.7-7.6A6.5 6.5 0 0114.5 2z"/></svg>';
var SVG_PHONE='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>';
var SVG_COACH='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var SVG_GROUP='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var SVG_WEBINAR='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/><circle cx="12" cy="10" r="2"/><path d="M8 10a4 4 0 018 0" opacity=".5"/></svg>';
var SVG_TOOLS='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>';
var SVG_TROPHY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/></svg>';
var SVG_COMMUNITY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>';
var SVG_LEGAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2L4 6v6c0 5 3.5 9.5 8 10 4.5-.5 8-5 8-10V6l-8-4z"/><path d="M9 12l2 2 4-4"/></svg>';

var NAV=[
 {p:'/admin/home',i:'home',l:'Home'},
 {p:'/dashboard',i:'_community',l:'Community'},
 {p:'/admin/courses',i:'book',l:'Kurse'},
 {p:'/admin/webinars',i:'_webinar',l:'Webinare'},
 {p:'/admin/landing-pages',i:'globe',l:'Landing Pages'},
 {p:'/admin/branding',i:'_pal',l:'Branding'},
 {p:'/admin/coach-profile',i:'_trophy',l:'Coach-Profil'},
 {p:'/admin/members',i:'users',l:'Members'},
 {p:'/admin/analytics',i:'chart',l:'Analytics'},
 {p:'/admin/content',i:'zap',l:'ContentFlow'},
 {p:'/admin/rag',i:'_brain',l:'Wissen'},
 {p:'/admin/funnels',i:'link',l:'Funnels'},
 {p:'/admin/vsls',i:'video',l:'VSLs'},
 {p:'/admin/tools',i:'_tools',l:'Tools'},
 {p:'/admin/telephony',i:'_phone',l:'KI-Telefonie'},
 {p:'/admin/coaching',i:'_coach',l:'1:1 Coaching'},
 {p:'/admin/group-coaching',i:'_group',l:'Gruppen Coaching'},
 {p:'/admin/integrations',i:'plug',l:'Integrationen'},
 {p:'/admin/credits',i:'credit',l:'Credits'},
 {p:'/admin/referral',i:'share',l:'Affiliate'},
 {p:'/admin/legal',i:'_legal',l:'Rechtliches'},
 {p:'/admin/settings',i:'settings',l:'Einstellungen'}
];

function ico(k){
 if(k==='_pal')return SVG_PAL;
 if(k==='_brain')return SVG_BRAIN;
 if(k==='_phone')return SVG_PHONE;
 if(k==='_coach')return SVG_COACH;
 if(k==='_group')return SVG_GROUP;
 if(k==='_webinar')return SVG_WEBINAR;
 if(k==='_tools')return SVG_TOOLS;
 if(k==='_trophy')return SVG_TROPHY;
 if(k==='_community')return SVG_COMMUNITY;
 if(k==='_legal')return SVG_LEGAL;
 return(typeof Icons!=='undefined'&&Icons[k])||'';
}
function isA(){var p=location.pathname;return p==='/admin'||p.startsWith('/admin/')||p==='/dashboard'||p.startsWith('/posts/');}
var _wasDark=false;

function forceLight(){
 _wasDark=document.body.classList.contains('dark');
 document.body.classList.remove('dark');
 document.documentElement.classList.remove('dark');
 document.body.classList.add('admin-light');
}
function restoreMode(){
 document.body.classList.remove('admin-light');
 if(_wasDark||localStorage.getItem('gl_dark')==='1'){
  document.body.classList.add('dark');document.documentElement.classList.add('dark');
 }
}

function injectCSS(){
 if(document.getElementById('ar-css'))return;
 var s=document.createElement('style');s.id='ar-css';
 s.textContent=[
  'body.admin-light .sidebar{display:none!important}',
  'body.admin-light .sidebar-backdrop{display:none!important}',
  'body.admin-light .main-content{margin-left:0!important}',
  'body.admin-light .layout{display:flex}',
  '#admin-rail{width:56px;background:#fff;border-right:1px solid #e2e8f0;display:flex;flex-direction:column;justify-content:space-between;padding:8px 0;flex-shrink:0;overflow-y:auto;height:100vh;height:100dvh;position:sticky;top:0;z-index:30}',
  '#admin-rail::-webkit-scrollbar{width:0;display:none}',
  '.ar-top{display:flex;flex-direction:column;align-items:center;gap:1px}',
  '.ar-bot{display:flex;flex-direction:column;align-items:center;gap:4px;padding:8px 0}',
  '.ar-btn{width:42px;height:42px;border:none;background:none;border-radius:12px;cursor:pointer;display:flex;align-items:center;justify-content:center;color:#64748b;transition:all .15s;padding:0}',
  '.ar-btn:hover{background:rgba(0,0,0,.04);color:#334155}',
  '.ar-btn.on{background:rgba(0,168,132,.1);color:#00a884}',
  '.ar-btn .icon{width:20px;height:20px}',
  '.ar-btn .icon svg{width:100%;height:100%}',
  '.ar-av{width:32px;height:32px;border-radius:50%;background:#e2e8f0;color:#64748b;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;cursor:pointer}',
  'body.admin-light .dark-toggle{display:none!important}',
  'body.admin-light .topbar{background:#fff!important;border-bottom:1px solid #e2e8f0!important;color:#1e293b!important}',
  'body.admin-light #page-title{color:#1e293b!important}',
  'body.admin-light .page-content{background:#f0f2f5!important;color:#111b21!important}',
  'body.admin-light .btn{color:#334155}',
  'body.admin-light #logout-btn{color:#64748b}',
  'body.admin-light #logout-btn .icon svg{stroke:#64748b}',
  'body.admin-light .card{background:#fff!important;border-color:#e2e8f0!important;color:#1e293b!important}',
  'body.admin-light .form-input,body.admin-light .form-select,body.admin-light .form-textarea{background:#fff!important;border-color:#e2e8f0!important;color:#1e293b!important}',
  'body.admin-light .kpi-card{background:#fff!important}',
  'body.admin-light .modal{background:#fff!important;color:#1e293b!important}',
  'body.admin-light .empty-state{color:#64748b!important}',
  'body.admin-light .auth-page{background:#f0f2f5!important}',
  'body.admin-light #ah-community-panel{display:none!important}',
  'body.admin-light #bw-grid-wrap{display:none!important}',
  'body.admin-light .bw-drawer{display:none!important}',
  '@media(max-width:768px){',
  ' #admin-rail{display:none}',
  ' body.admin-light .sidebar{display:block!important;transform:translateX(-100%);transition:transform .3s}',
  ' body.admin-light .sidebar.open{transform:translateX(0)}',
  ' body.admin-light .sidebar-backdrop{display:block!important;pointer-events:none;opacity:0}',
  ' body.admin-light .sidebar-backdrop.visible{pointer-events:all;opacity:1}',
  '}'
 ].join('\n');
 document.head.appendChild(s);
}

function injectRail(){
 if(!isA())return;
 if(!State.user || (State.user.role !== 'admin' && State.user.role !== 'superadmin')) return;
 forceLight();injectCSS();
 if(document.getElementById('admin-rail')){updateActive();return;}
 var rail=document.createElement('div');rail.id='admin-rail';
 var top='<div class="ar-top">'+NAV.map(function(n){
  return '<button class="ar-btn" data-path="'+n.p+'" title="'+n.l+'"><span class="icon">'+ico(n.i)+'</span></button>';
 }).join('')+'</div>';
 var u=(typeof State!=='undefined'&&State.user)||{};
 var ini=(typeof H!=='undefined')?H.initials(u):'?';
 var bot='<div class="ar-bot"><button class="ar-btn" data-path="/admin/support" title="Support"><span class="icon">'+((typeof Icons!=='undefined')?Icons.headset:'')+'</span></button><div class="ar-av" id="ar-prof">'+ini+'</div></div>';
 rail.innerHTML=top+bot;
 var layout=document.querySelector('.layout');
 var mc=document.querySelector('.main-content');
 if(layout&&mc)layout.insertBefore(rail,mc);
 rail.querySelectorAll('.ar-btn[data-path]').forEach(function(b){
  b.addEventListener('click',function(){if(typeof Router!=='undefined')Router.navigate(b.dataset.path);});
 });
 document.getElementById('ar-prof')?.addEventListener('click',function(){if(typeof Router!=='undefined')Router.navigate('/profile');});
 updateActive();
}

function removeRail(){
 var r=document.getElementById('admin-rail');if(r)r.remove();
 restoreMode();
}

function updateActive(){
 var p=location.pathname;
 document.querySelectorAll('#admin-rail .ar-btn[data-path]').forEach(function(b){
  var m=b.dataset.path;
  var on=(p===m)||(m==='/admin/home'&&p==='/admin')||(m==='/dashboard'&&p.startsWith('/posts/'))||(m!=='/admin/home'&&m!=='/dashboard'&&m.length>6&&p.startsWith(m));
  b.classList.toggle('on',on);
 });
}

// v2.0: Pre-resolve Layout-Setup verhindert Flash/Sprung beim Navigieren.
// Standard-Sidebar wird ausgeblendet & main-content margin-left:0 BEVOR
// die neue Page rendert -> kein "Springen von links in die Mitte".
function hook(){
 if(typeof Router==='undefined')return false;
 if(Router._railHooked)return true;
 Router._railHooked=true;
 var _o=Router.resolve.bind(Router);
 Router.resolve=async function(){
  // PRE: Layout-Klassen vorab setzen, damit neue Page direkt korrekt rendert
  if(isA()){
   try{
    if(!State.user || (State.user.role==='admin' || State.user.role==='superadmin')){
     forceLight();injectCSS();
    }
   }catch(e){}
  }
  await _o();
  // POST: Rail synchron einfuegen (kein setTimeout -> kein Flash)
  if(isA())injectRail();else removeRail();
 };
 return true;
}

var poll=setInterval(function(){
 if(hook()){clearInterval(poll);if(isA())setTimeout(injectRail,50);}
},80);

var _tw=setInterval(function(){
 if(typeof Router==='undefined')return;clearInterval(_tw);
 Router.add('/admin/telephony',function(){
  Router.navigate('/admin/settings');
  setTimeout(function(){
   var tab=document.querySelector('[data-tab="telephony"]');
   if(tab)tab.click();
  },600);
 },{auth:true,admin:true});
},100);

// v1.9: Globale API fuer feature-gate-fix u.a. - falls baseResolve() bypassed wird
window.AdminRail = { inject: injectRail, remove: removeRail, update: updateActive };
})();
