/**
 * admin-mobile-sidebar-sync.js v2.9
 * v2.9: + Post-Kalender Eintrag
 * v2.8: + Community, Push, Launch, Coach-Profil, Tools Einträge
 * v2.7: FIX Leerraum — sidebar scrollt als Ganzes
 */
(function(){
'use strict';

var SVG_PAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="13.5" cy="6.5" r="1.5" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1.5" fill="currentColor"/><circle cx="8.5" cy="7.5" r="1.5" fill="currentColor"/><circle cx="6.5" cy="12" r="1.5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c1.1 0 2-.9 2-2v-.09c0-.9.7-1.6 1.5-1.6.4 0 .8.2 1.1.5A2 2 0 0020 20.5 10 10 0 0012 2z"/></svg>';
var SVG_BRAIN='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9.5 2a6.5 6.5 0 00-2.7 12.4L9.5 22l2.7-7.6A6.5 6.5 0 009.5 2z"/><path d="M14.5 2a6.5 6.5 0 012.7 12.4L14.5 22l-2.7-7.6A6.5 6.5 0 0114.5 2z"/></svg>';
var SVG_PHONE='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>';
var SVG_COACH='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var SVG_GROUP='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var SVG_WEBINAR='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/><circle cx="12" cy="10" r="2"/><path d="M8 10a4 4 0 018 0" opacity=".5"/></svg>';
var SVG_COMMUNITY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>';
var SVG_TOOLS='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>';
var SVG_TROPHY='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/></svg>';
var SVG_ROCKET='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 00-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 012-3.95A12.88 12.88 0 0122 2c0 2.72-.78 7.5-6 11.5A22.18 22.18 0 0112 15z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 4 0 4 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-4 0-4"/></svg>';
var SVG_PUSH='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>';
var SVG_CAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';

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
 {p:'/admin/community-calendar',i:'_cal',l:'Post-Kalender'},
 {p:'/admin/rag',i:'_brain',l:'Wissen (RAG)'},
 {p:'/admin/funnels',i:'link',l:'Funnels'},
 {p:'/admin/vsls',i:'video',l:'VSLs'},
 {p:'/admin/tools',i:'_tools',l:'Tools'},
 {p:'/admin/crm',i:'target',l:'SmartCRM'},
 {p:'/admin/telephony',i:'_phone',l:'KI-Telefonie'},
 {p:'/admin/coaching',i:'_coach',l:'1:1 Coaching'},
 {p:'/admin/group-coaching',i:'_group',l:'Gruppen Coaching'},
 {p:'/admin/integrations',i:'plug',l:'Integrationen'},
 {p:'/admin/credits',i:'credit',l:'Credits'},
 {p:'/admin/push',i:'_push',l:'Push'},
 {p:'/admin/launch-content',i:'_rocket',l:'Launch'},
 {p:'/admin/referral',i:'share',l:'Affiliate'},
 {p:'/admin/settings',i:'settings',l:'Einstellungen'},
 {p:'/admin/support',i:'support',l:'Support'}
];

function ico(k){
 if(k==='_pal')return SVG_PAL;
 if(k==='_brain')return SVG_BRAIN;
 if(k==='_phone')return SVG_PHONE;
 if(k==='_coach')return SVG_COACH;
 if(k==='_group')return SVG_GROUP;
 if(k==='_webinar')return SVG_WEBINAR;
 if(k==='_community')return SVG_COMMUNITY;
 if(k==='_tools')return SVG_TOOLS;
 if(k==='_trophy')return SVG_TROPHY;
 if(k==='_rocket')return SVG_ROCKET;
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
  ' body.admin-light .sidebar{',
  '  background:#fff!important;color:#1e293b!important;',
  '  display:block!important;',
  '  height:100vh!important;height:100dvh!important;',
  '  overflow-y:auto!important;overflow-x:hidden!important;',
  '  -webkit-overflow-scrolling:touch}',
  ' body.admin-light .sidebar-logo{',
  '  border-bottom-color:#e2e8f0!important;color:#1e293b!important;',
  '  padding:10px 16px!important;position:sticky;top:0;z-index:3;',
  '  background:#fff!important}',
  ' body.admin-light .sidebar-logo span{color:#1E40AF!important}',
  ' body.admin-light .sidebar-close{background:#f1f5f9!important;color:#64748b!important}',
  ' body.admin-light .sidebar-footer{',
  '  border-top:1px solid #e2e8f0!important;',
  '  padding:10px 16px!important;margin-top:4px}',
  ' body.admin-light .sidebar-footer *{color:#1e293b!important}',
  ' body.admin-light .sidebar-footer .badge{color:#fff!important}',
  ' body.admin-light .sidebar-nav{display:none!important}',
  ' #ams-nav{padding:4px 0}',
  ' .ams-i{display:flex;align-items:center;gap:10px;padding:7px 16px;',
  '  color:#475569;font-size:13.5px;font-weight:500;cursor:pointer;',
  '  border-left:3px solid transparent;transition:all .15s}',
  ' .ams-i:active{background:#f1f5f9}',
  ' .ams-i.on{background:rgba(0,168,132,.06);color:#00a884;',
  '  border-left-color:#00a884;font-weight:600}',
  ' .ams-i .icon{width:17px;height:17px;opacity:.6;flex-shrink:0}',
  ' .ams-i svg{width:17px;height:17px}',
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
