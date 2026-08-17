/**
 * admin-layout-rail.js v4.6 (LITE)
 * v4.6 17.08.2026: + NAV "Empfehlungen" (/admin/referral, Share-Icon) direkt
 *                  nach "Punkte & Rewards". Die Seite war ueber
 *                  sidebar-lite-patch v2.23 nur im Mobile-Drawer sichtbar; im
 *                  Desktop-Rail fehlte sie, und die Rail blendet die klassische
 *                  .sidebar per CSS komplett aus -> auf dem Desktop war der
 *                  Empfehlungs-/Geschenk-/Provisions-Bereich NUR per direkter
 *                  URL erreichbar. Gleicher Fehler wie zuvor bei "Termine"
 *                  (v4.5) und "Funnels & Seiten" (v4.2). data-lite-v 44 -> 45
 *                  erzwingt Rail-Rebuild. Route: admin-referral.js.
 * v4.5 22.07.2026: + NAV "Termine" (/admin/booking, Kalender-Icon) nach
 *                  Auto-Post-Kalender. Der Termin-/Booking-Bereich (Calendly-Clone)
 *                  war ueber sidebar-lite-patch nur im Mobile-Drawer sichtbar, im
 *                  Desktop-Rail fehlte er komplett (eigenes NAV-Array). data-lite-v
 *                  43 -> 44 erzwingt Rail-Rebuild. Route: admin-booking.js.
 * v4.4 20.07.2026: isA() erkennt jetzt auch die Member-Tool-Routen /diary und
 *                  /fridge-scan. Ein als Admin eingeloggter Nutzer, der diese
 *                  Tools direkt aufruft (nicht ueber die Space-Kachel), bekam
 *                  sonst KEIN Rail-Layout -> body.admin-light fehlte -> die dunkle
 *                  Standard-.sidebar (Footer-Links + User-Badge) blieb sichtbar
 *                  als "Menue-Rest" links. Betraf nur Admins, nicht echte Member.
 * v4.3 05.07.2026: + NAV "KI-Wissensbasis" (/admin/knowledge, DB-Icon) nach
 *                  Videokurse. Synchron zu Mobile-Sync v3.7 und
 *                  sidebar-lite-patch v2.18. data-lite-v -> '43' (Rebuild).
 * v4.2 03.07.2026: + NAV "Funnels & Seiten" (/admin/builder) nach Affiliate-Produkte.
 *                  Der KI-Page/Funnel-Builder war ueber die Rail NICHT erreichbar
 *                  (fehlte im NAV-Array) -> Kaeufer-Admins hatten keinen Zugang,
 *                  obwohl Route+Backend (Rolle admin, webapp_id-scoped) korrekt sind.
 *                  Funnel-Icon (SVG_FUNNEL) ergaenzt. data-lite-v -> '42' (Rebuild).
 * v4.1 04.06.2026: FIX Layout/Scroll-Bug bei NEUEN Accounts beim Ersteintritt.
 *                  State.user ist beim ersten SPA-Render noch null (Auth laedt async).
 *                  Frueher returnte injectRail() hart -> admin-light fehlte ->
 *                  dunkle .sidebar sichtbar + .main-content margin-left:260px ->
 *                  Layout verrutscht + body-Scroll blockiert bis manuellem Refresh.
 *                  Jetzt: Light-Mode+CSS sofort setzen, Rail-Aufbau bis State.user da
 *                  ist verschieben (kurzes Retry-Fenster). data-lite-v -> '41'.
 * v4.0 12.05.2026: + Videokurse-Icon (/admin/courses) direkt nach Push-Nachrichten.
 *                  Ersetzt floating "Videokurse"-Button (admin-courses-fab.js → No-Op).
 *                  data-lite-v auf '40' gebumpt (erzwingt Rail-Rebuild).
 * v3.9 09.05.2026: + Trophy-Icon "Punkte & Rewards" (/admin/gamification) nach Push-Nachrichten.
 * v3.8 05.05.2026: REVERT v3.7 wa-rail-Hide. Doppel-Rail bewusst akzeptiert.
 * v3.7 04.05.2026: + body.admin-light .wa-rail{display:none} (revert)
 * v3.6 02.05.2026: FIX /profile zu isA() ergaenzt
 * v3.5 01.05.2026: + Push-Nachrichten Icon (Bell)
 * v3.4 01.05.2026: KI-Experten-NAV-Eintrag entfernt
 * v3.3 30.04.2026: + NAV "Affiliate-Produkte"
 * v3.2: NAV "Affiliate" raus
 * v3.1: FIX Calendar-Route-Pfad
 * v3.0: NAV-Array auf Lite-Inhalte gekuerzt
 */
(function(){
'use strict';

var SVG_PAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="13.5" cy="6.5" r="1.5" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1.5" fill="currentColor"/><circle cx="8.5" cy="7.5" r="1.5" fill="currentColor"/><circle cx="6.5" cy="12" r="1.5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c1.1 0 2-.9 2-2v-.09c0-.9.7-1.6 1.5-1.6.4 0 .8.2 1.1.5A2 2 0 0020 20.5 10 10 0 0012 2z"/></svg>';
var SVG_COMMUNITY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>';
var SVG_LEGAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2L4 6v6c0 5 3.5 9.5 8 10 4.5-.5 8-5 8-10V6l-8-4z"/><path d="M9 12l2 2 4-4"/></svg>';
var SVG_CALENDAR='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
// v4.5: Termine-Icon (Kalender mit Punkt) fuer /admin/booking — visuell abgrenzbar vom Auto-Post-Kalender
var SVG_BOOKING='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><circle cx="12" cy="15" r="1.6" fill="currentColor"/></svg>';
var SVG_SHOP='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 3h2l2.4 12.3a2 2 0 002 1.7h9.7a2 2 0 002-1.6L23 8H6"/><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/></svg>';
var SVG_BELL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 00-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>';
var SVG_TROPHY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/></svg>';
var SVG_VIDEO='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>';
// v4.2: Funnel-Icon (drei nach unten verjuengende Balken) fuer "Funnels & Seiten"
var SVG_FUNNEL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 5h18l-7 8v6l-4 2v-8L3 5z"/></svg>';
// v4.3: Wissensbasis-Icon (Datenbank)
var SVG_DB='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>';
// v4.6: Share-Icon (drei verbundene Knoten) fuer "Empfehlungen" /admin/referral
var SVG_SHARE='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.6" y1="10.5" x2="15.4" y2="6.5"/><line x1="8.6" y1="13.5" x2="15.4" y2="17.5"/></svg>';

// === LITE-NAV (16 Eintraege - + Empfehlungen nach Punkte & Rewards) ===
var NAV=[
 {p:'/admin/home',i:'home',l:'Home'},
 {p:'/dashboard',i:'_community',l:'Community'},
 {p:'/admin/community-calendar',i:'_calendar',l:'Auto-Post-Kalender'},
 {p:'/admin/booking',i:'_booking',l:'Termine'},
 {p:'/admin/push',i:'_bell',l:'Push-Nachrichten'},
 {p:'/admin/courses',i:'_video',l:'Videokurse'},
 {p:'/admin/knowledge',i:'_db',l:'KI-Wissensbasis'},
 {p:'/admin/gamification',i:'_trophy',l:'Punkte & Rewards'},
 {p:'/admin/referral',i:'_share',l:'Empfehlungen'},
 {p:'/admin/affiliate-products',i:'_shop',l:'Affiliate-Produkte'},
 {p:'/admin/builder',i:'_funnel',l:'Funnels & Seiten'},
 {p:'/admin/branding',i:'_pal',l:'Branding'},
 {p:'/admin/members',i:'users',l:'Members'},
 {p:'/admin/integrations',i:'plug',l:'Integrationen'},
 {p:'/admin/legal',i:'_legal',l:'Rechtliches'},
 {p:'/admin/settings',i:'settings',l:'Einstellungen'}
];

function ico(k){
 if(k==='_pal')return SVG_PAL;
 if(k==='_community')return SVG_COMMUNITY;
 if(k==='_legal')return SVG_LEGAL;
 if(k==='_calendar')return SVG_CALENDAR;
 if(k==='_booking')return SVG_BOOKING;
 if(k==='_shop')return SVG_SHOP;
 if(k==='_bell')return SVG_BELL;
 if(k==='_trophy')return SVG_TROPHY;
 if(k==='_video')return SVG_VIDEO;
 if(k==='_funnel')return SVG_FUNNEL;
 if(k==='_db')return SVG_DB;
 if(k==='_share')return SVG_SHARE;
 return(typeof Icons!=='undefined'&&Icons[k])||'';
}
// v4.4: /diary + /fridge-scan ergaenzt — Admin-Direktaufruf der Member-Tools
// soll das Rail-Layout behalten (sonst dunkle .sidebar-Reste sichtbar).
function isA(){var p=location.pathname;return p==='/admin'||p.startsWith('/admin/')||p==='/dashboard'||p.startsWith('/posts/')||p==='/profile'||p==='/diary'||p==='/fridge-scan';}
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
  /* v4.0: Floating Videokurse-FAB ausblenden, falls Altcode noch injiziert */
  'body.admin-light #gl-courses-fab{display:none!important}',
  '#gl-courses-fab{display:none!important}',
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
 // v4.1: Bei neuem Account ist State.user beim Ersteintritt noch null (Auth laedt async).
 // Frueher: harter return -> admin-light fehlte -> dunkle .sidebar sichtbar +
 // .main-content margin-left:260px -> Layout verrutscht + body-Scroll blockiert.
 // Jetzt: Light-Mode + CSS sofort setzen (korrektes Layout/Scroll), Rail-Aufbau
 // verschieben bis State.user da ist (kurzes Retry-Fenster, idempotent).
 if(!State.user){
  forceLight();injectCSS();
  if(!injectRail._waiting){
   injectRail._waiting=true;
   var tries=0;
   (function wait(){
    if(!isA()){injectRail._waiting=false;return;}
    if(State.user){injectRail._waiting=false;injectRail();return;}
    if(++tries<60){setTimeout(wait,100);return;}
    injectRail._waiting=false;
   })();
  }
  return;
 }
 if(State.user.role !== 'admin' && State.user.role !== 'superadmin') return;
 forceLight();injectCSS();
 var existing = document.getElementById('admin-rail');
 if(existing && existing.getAttribute('data-lite-v') === '45'){updateActive();return;}
 if(existing) existing.remove();
 var rail=document.createElement('div');rail.id='admin-rail';rail.setAttribute('data-lite-v','45');
 var top='<div class="ar-top">'+NAV.map(function(n){
  return '<button class="ar-btn" data-path="'+n.p+'" title="'+n.l+'"><span class="icon">'+ico(n.i)+'</span></button>';
 }).join('')+'</div>';
 var u=(typeof State!=='undefined'&&State.user)||{};
 var ini=(typeof H!=='undefined')?H.initials(u):'?';
 var bot='<div class="ar-bot"><button class="ar-btn" data-path="/admin/support" title="Support"><span class="icon">'+((typeof Icons!=='undefined')?Icons.support:'')+'</span></button><div class="ar-av" id="ar-prof">'+ini+'</div></div>';
 rail.innerHTML=top+bot;
 var layout=document.querySelector('.layout');
 var mc=document.querySelector('.main-content');
 if(layout&&mc)layout.insertBefore(rail,mc);
 rail.querySelectorAll('.ar-btn[data-path]').forEach(function(b){
  b.addEventListener('click',function(){if(typeof Router!=='undefined')Router.navigate(b.dataset.path);});
 });
 document.getElementById('ar-prof')?.addEventListener('click',function(){if(typeof Router!=='undefined')Router.navigate('/profile');});
 // v4.0: Alten Floating-FAB defensiv entfernen, falls noch im DOM
 var fab=document.getElementById('gl-courses-fab');if(fab)fab.remove();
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

function hook(){
 if(typeof Router==='undefined')return false;
 if(Router._railHooked)return true;
 Router._railHooked=true;
 var _o=Router.resolve.bind(Router);
 Router.resolve=async function(){
  if(isA()){
   try{
    if(!State.user || (State.user.role==='admin' || State.user.role==='superadmin')){
     forceLight();injectCSS();
    }
   }catch(e){}
  }
  await _o();
  if(isA())injectRail();else removeRail();
 };
 return true;
}

var poll=setInterval(function(){
 if(hook()){clearInterval(poll);if(isA())setTimeout(injectRail,50);}
},80);

window.AdminRail = { inject: injectRail, remove: removeRail, update: updateActive };

console.log('[AdminRail] v4.6 LITE - + Empfehlungen (/admin/referral)');
})();
