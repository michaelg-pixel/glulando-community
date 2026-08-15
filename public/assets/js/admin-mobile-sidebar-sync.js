/**
 * admin-mobile-sidebar-sync.js v3.8 (Lite)
 * v3.8 15.08.2026: + /admin/referral (Empfehlungen, Link-Icon) direkt nach
 *                  "Punkte & Rewards" — synchron zu sidebar-lite-patch v2.23.
 *                  Grund: Auf Mobile blendet dieser Patch die .sidebar-nav
 *                  komplett aus und baut #ams-nav aus der NAV-Liste unten.
 *                  Ein Link, der nur in sidebar-lite-patch steht, ist auf dem
 *                  Handy deshalb UNSICHTBAR — genau das war beim
 *                  Empfehlungs-Programm der Fall. Wer hier einen Admin-Link
 *                  ergaenzt, muss ihn IMMER an beiden Stellen pflegen.
 *                  data-v 37 -> 38 erzwingt Rebuild im Browser.
 * v3.7 05.07.2026: + /admin/knowledge (KI-Wissensbasis, DB-Icon) nach
 *                  Videokurse — synchron zu Desktop-Rail v4.3 und
 *                  sidebar-lite-patch v2.18. data-v 36 -> 37 erzwingt Rebuild.
 * v3.6 02.07.2026: + /admin/builder (Funnels & Seiten, Puzzle-Icon) zwischen
 *                  Auto-Post-Kalender und Push — synchron zu Desktop
 *                  sidebar-lite-patch v2.17. data-v 35 -> 36 erzwingt Rebuild.
 * v3.5 13.05.2026: + /admin/courses (Videokurse, Video-Icon) und
 *                  /admin/gamification (Punkte & Rewards, Trophy-Icon).
 * v3.4 02.05.2026: isAdm() role-aware.
 * v3.3 01.05.2026: Pfade synchron zu admin-layout-rail v3.5.
 * v3.2 01.05.2026: + Push-Nachrichten Eintrag (Bell), KI-Experten entfernt.
 * v3.1: NAV exakt synchron zu sidebar-lite-patch.js v2.0.
 */
(function(){
'use strict';

var SVG_PAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="13.5" cy="6.5" r="1.5" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1.5" fill="currentColor"/><circle cx="8.5" cy="7.5" r="1.5" fill="currentColor"/><circle cx="6.5" cy="12" r="1.5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c1.1 0 2-.9 2-2v-.09c0-.9.7-1.6 1.5-1.6.4 0 .8.2 1.1.5A2 2 0 0020 20.5 10 10 0 0012 2z"/></svg>';
var SVG_COMMUNITY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>';
var SVG_CAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
var SVG_BELL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 00-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>';
var SVG_SHOP='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 3h2l2.4 12.3a2 2 0 002 1.7h9.7a2 2 0 002-1.6L23 8H6"/><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/></svg>';
var SVG_SHIELD='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2l8 4v6c0 5-3.5 9-8 10-4.5-1-8-5-8-10V6l8-4z"/></svg>';
var SVG_VIDEO='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>';
var SVG_TROPHY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/></svg>';
var SVG_PUZZLE='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="7" rx="1"/><rect x="3" y="14" width="8" height="7" rx="1"/><rect x="15" y="14" width="6" height="7" rx="1"/></svg>';
// v3.7: Wissensbasis-Icon (Datenbank)
var SVG_DB='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>';
// v3.8: Empfehlungen-Icon (Kettenglied)
var SVG_LINK='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/></svg>';

/* Lite-NAV v3.8: synchron zu sidebar-lite-patch v2.23 / Rail v4.3 */
var NAV=[
 {p:'/admin',i:'home',l:'Dashboard'},
 {p:'/dashboard',i:'_community',l:'Community'},
 {p:'/admin/community-calendar',i:'_cal',l:'Auto-Post-Kalender'},
 {p:'/admin/builder',i:'_puzzle',l:'Funnels & Seiten'},
 {p:'/admin/push',i:'_bell',l:'Push-Nachrichten'},
 {p:'/admin/courses',i:'_video',l:'Videokurse'},
 {p:'/admin/knowledge',i:'_db',l:'KI-Wissensbasis'},
 {p:'/admin/gamification',i:'_trophy',l:'Punkte & Rewards'},
 {p:'/admin/referral',i:'_link',l:'Empfehlungen'},
 {p:'/admin/affiliate-products',i:'_shop',l:'Affiliate-Produkte'},
 {p:'/admin/branding',i:'_pal',l:'Branding'},
 {p:'/admin/members',i:'users',l:'Mitglieder'},
 {p:'/admin/integrations',i:'plug',l:'Integrationen (AI-Key)'},
 {p:'/admin/support',i:'support',l:'Support'},
 {p:'/admin/legal',i:'_shield',l:'Legal/DSGVO'},
 {p:'/admin/settings',i:'settings',l:'Einstellungen'}
];

function ico(k){
 if(k==='_pal')return SVG_PAL;
 if(k==='_community')return SVG_COMMUNITY;
 if(k==='_cal')return SVG_CAL;
 if(k==='_bell')return SVG_BELL;
 if(k==='_shop')return SVG_SHOP;
 if(k==='_shield')return SVG_SHIELD;
 if(k==='_video')return SVG_VIDEO;
 if(k==='_trophy')return SVG_TROPHY;
 if(k==='_puzzle')return SVG_PUZZLE;
 if(k==='_db')return SVG_DB;
 if(k==='_link')return SVG_LINK;
 if(typeof Icons!=='undefined'&&Icons[k])return Icons[k];
 return '';
}

/* v3.4: Role-aware. Admin/Superadmin sehen Mobile-Nav auf allen Routes ausser /superadmin/* */
function isAdm(){
 var p=location.pathname;
 if(p==='/admin'||p.indexOf('/admin/')===0)return true;
 if(p==='/dashboard'||p.indexOf('/posts/')===0)return true;
 // Shared-Routes (/profile, /feed, /support, /legal/*, /settings) fuer Admin/Superadmin
 if(typeof State!=='undefined'&&State.user){
  var r=State.user.role;
  if((r==='admin'||r==='superadmin')&&p.indexOf('/superadmin')!==0)return true;
 }
 return false;
}

function injectCSS(){
 if(document.getElementById('ams-css'))return;
 var s=document.createElement('style');s.id='ams-css';
 s.textContent=[
  '@media(max-width:768px){',
  ' body .sidebar{',
  '  background:#fff!important;color:#1e293b!important;',
  '  display:block!important;',
  '  height:100vh!important;height:100dvh!important;',
  '  overflow-y:auto!important;overflow-x:hidden!important;',
  '  -webkit-overflow-scrolling:touch}',
  ' body .sidebar-logo{',
  '  border-bottom-color:#e2e8f0!important;color:#1e293b!important;',
  '  padding:10px 16px!important;position:sticky;top:0;z-index:3;',
  '  background:#fff!important}',
  ' body .sidebar-logo span{color:#1E40AF!important}',
  ' body .sidebar-close{background:#f1f5f9!important;color:#64748b!important}',
  ' body .sidebar-footer{',
  '  border-top:1px solid #e2e8f0!important;',
  '  padding:10px 16px!important;margin-top:4px;',
  '  background:#fff!important}',
  ' body .sidebar-footer *{color:#1e293b!important}',
  ' body .sidebar-footer .badge{color:#fff!important}',
  ' body .sidebar-nav{display:none!important}',
  ' #ams-nav{padding:4px 0;background:#fff}',
  ' .ams-i{display:flex;align-items:center;gap:10px;padding:9px 16px;',
  '  color:#475569;font-size:14px;font-weight:500;cursor:pointer;',
  '  border-left:3px solid transparent;transition:all .15s}',
  ' .ams-i:active{background:#f1f5f9}',
  ' .ams-i.on{background:rgba(0,168,132,.06);color:#00a884;',
  '  border-left-color:#00a884;font-weight:600}',
  ' .ams-i .icon{width:18px;height:18px;opacity:.6;flex-shrink:0}',
  ' .ams-i svg{width:18px;height:18px}',
  ' .ams-i.on .icon{opacity:1}',
  ' .ams-i.on svg{opacity:1}',
  '}'
 ].join('\n');
 document.head.appendChild(s);
}

function buildNav(){
 if(window.innerWidth>768)return;
 if(!isAdm())return;
 if(!State.user||(State.user.role!=='admin'&&State.user.role!=='superadmin'))return;
 var sidebar=document.getElementById('sidebar');
 if(!sidebar)return;

 var existing=document.getElementById('ams-nav');
 if(existing && existing.getAttribute('data-v')==='38'){updateActive();return;}
 if(existing) existing.remove();

 injectCSS();

 var cur=location.pathname;
 var el=document.createElement('div');
 el.id='ams-nav';
 el.setAttribute('data-v','38');

 NAV.forEach(function(n){
  var a=document.createElement('div');
  a.className='ams-i';
  a.dataset.path=n.p;
  var on=(cur===n.p)||(n.p==='/admin'&&cur==='/admin/home')||(n.p==='/dashboard'&&cur.startsWith('/posts/'))||(n.p!=='/admin'&&n.p!=='/dashboard'&&n.p.length>6&&cur.startsWith(n.p));
  if(on)a.classList.add('on');
  a.innerHTML='<span class="icon">'+ico(n.i)+'</span>'+n.l;
  a.addEventListener('click',function(){
   if(typeof Layout!=='undefined')Layout.closeSidebar();
   setTimeout(function(){
    if(typeof Router!=='undefined')Router.navigate(n.p);
   },120);
  });
  el.appendChild(a);
 });

 var sn=sidebar.querySelector('.sidebar-nav');
 if(sn)sn.after(el);
 else sidebar.insertBefore(el,sidebar.querySelector('.sidebar-footer'));
}

function updateActive(){
 var cur=location.pathname;
 document.querySelectorAll('#ams-nav .ams-i').forEach(function(a){
  var p=a.dataset.path;
  var on=(cur===p)||(p==='/admin'&&cur==='/admin/home')||(p==='/dashboard'&&cur.startsWith('/posts/'))||(p!=='/admin'&&p!=='/dashboard'&&p.length>6&&cur.startsWith(p));
  a.classList.toggle('on',on);
 });
}

function cleanup(){
 var el=document.getElementById('ams-nav');
 if(el)el.remove();
}

var _lastP='';
setInterval(function(){
 var p=location.pathname;
 if(p!==_lastP){
  _lastP=p;
  if(isAdm())setTimeout(buildNav,80);
  else cleanup();
 }
 if(isAdm()&&window.innerWidth<=768&&!document.getElementById('ams-nav')){
  buildNav();
 }
},400);

var _boot=setInterval(function(){
 if(typeof Router==='undefined'||typeof Icons==='undefined')return;
 clearInterval(_boot);
 if(isAdm())setTimeout(buildNav,150);
},100);

console.log('[MobileSidebar] v3.8 - + Empfehlungen');
})();
