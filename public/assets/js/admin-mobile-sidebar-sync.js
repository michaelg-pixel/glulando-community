/**
 * admin-mobile-sidebar-sync.js v3.0
 * v3.0: Lite-NAV — alte Kategorien (Kurse/Webinare/LP/ContentFlow/RAG/Funnels/VSLs/Tools/CRM/Telefonie/Coaching/Credits/Launch) raus.
 *       CSS-Selector von body.admin-light auf body (Force Light auf mobile, da dark-mode-kill global aktiv ist).
 * v2.9: + Post-Kalender Eintrag
 * v2.8: + Community, Push, Launch, Coach-Profil, Tools Einträge
 * v2.7: FIX Leerraum — sidebar scrollt als Ganzes
 */
(function(){
'use strict';

var SVG_PAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="13.5" cy="6.5" r="1.5" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1.5" fill="currentColor"/><circle cx="8.5" cy="7.5" r="1.5" fill="currentColor"/><circle cx="6.5" cy="12" r="1.5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c1.1 0 2-.9 2-2v-.09c0-.9.7-1.6 1.5-1.6.4 0 .8.2 1.1.5A2 2 0 0020 20.5 10 10 0 0012 2z"/></svg>';
var SVG_COMMUNITY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>';
var SVG_TROPHY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/></svg>';
var SVG_PUSH='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>';
var SVG_CAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';

/* Lite-NAV: nur noch Kategorien aus GLULANDO_LITE_PLAN §2 */
var NAV=[
 {p:'/admin/home',i:'home',l:'Home'},
 {p:'/dashboard',i:'_community',l:'Community'},
 {p:'/admin/community-calendar',i:'_cal',l:'Post-Kalender'},
 {p:'/admin/branding',i:'_pal',l:'Branding'},
 {p:'/admin/coach-profile',i:'_trophy',l:'Coach-Profil'},
 {p:'/admin/members',i:'users',l:'Members'},
 {p:'/admin/analytics',i:'chart',l:'Analytics'},
 {p:'/admin/push',i:'_push',l:'Push'},
 {p:'/admin/integrations',i:'plug',l:'Integrationen'},
 {p:'/admin/referral',i:'share',l:'Affiliate'},
 {p:'/admin/settings',i:'settings',l:'Einstellungen'},
 {p:'/admin/support',i:'support',l:'Support'}
];

function ico(k){
 if(k==='_pal')return SVG_PAL;
 if(k==='_community')return SVG_COMMUNITY;
 if(k==='_trophy')return SVG_TROPHY;
 if(k==='_push')return SVG_PUSH;
 if(k==='_cal')return SVG_CAL;
 if(typeof Icons!=='undefined'&&Icons[k])return Icons[k];
 return '';
}

function isAdm(){return location.pathname==='/admin'||location.pathname.startsWith('/admin/')||location.pathname==='/dashboard'||location.pathname.startsWith('/posts/');}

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
 if(existing){updateActive();return;}

 injectCSS();

 var cur=location.pathname;
 var el=document.createElement('div');
 el.id='ams-nav';

 NAV.forEach(function(n){
  var a=document.createElement('div');
  a.className='ams-i';
  a.dataset.path=n.p;
  var on=(cur===n.p)||(n.p==='/admin/home'&&cur==='/admin')||(n.p==='/dashboard'&&cur.startsWith('/posts/'))||(n.p!=='/admin/home'&&n.p!=='/dashboard'&&n.p.length>6&&cur.startsWith(n.p));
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
  var on=(cur===p)||(p==='/admin/home'&&cur==='/admin')||(p==='/dashboard'&&cur.startsWith('/posts/'))||(p!=='/admin/home'&&p!=='/dashboard'&&p.length>6&&cur.startsWith(p));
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

})();
