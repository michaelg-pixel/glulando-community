/**
 * admin-mobile-sidebar-sync.js v2.5
 * v2.5: + Scroll-Hinweis Pfeil am unteren Rand (verschwindet beim Scrollen)
 * v2.4: FIX mobile sidebar scroll — sidebar is now flex column with 100dvh,
 *       #ams-nav gets min-height:0 + safe-area padding for full scroll
 * v2.3: +Webinare Eintrag nach Kurse
 * v2.2: +VSL Eintrag nach Funnels
 * v2.1: +CRM in NAV
 * v2.0: Robust rewrite — injects own nav AFTER original sidebar-nav,
 *       hides original via CSS. Polling ensures persistence.
 */
(function(){
'use strict';

var SVG_PAL='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="13.5" cy="6.5" r="1.5" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1.5" fill="currentColor"/><circle cx="8.5" cy="7.5" r="1.5" fill="currentColor"/><circle cx="6.5" cy="12" r="1.5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c1.1 0 2-.9 2-2v-.09c0-.9.7-1.6 1.5-1.6.4 0 .8.2 1.1.5A2 2 0 0020 20.5 10 10 0 0012 2z"/></svg>';
var SVG_BRAIN='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9.5 2a6.5 6.5 0 00-2.7 12.4L9.5 22l2.7-7.6A6.5 6.5 0 009.5 2z"/><path d="M14.5 2a6.5 6.5 0 012.7 12.4L14.5 22l-2.7-7.6A6.5 6.5 0 0114.5 2z"/></svg>';
var SVG_PHONE='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6 19.79 19.79 0 01-3.07-8.67A2 2 0 014.11 2h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>';
var SVG_COACH='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var SVG_GROUP='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var SVG_WEBINAR='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/><circle cx="12" cy="10" r="2"/><path d="M8 10a4 4 0 018 0" opacity=".5"/></svg>';

var NAV=[
 {p:'/admin/home',i:'home',l:'Home'},
 {p:'/admin/courses',i:'book',l:'Kurse'},
 {p:'/admin/webinars',i:'_webinar',l:'Webinare'},
 {p:'/admin/landing-pages',i:'globe',l:'Landing Pages'},
 {p:'/admin/branding',i:'_pal',l:'Branding'},
 {p:'/admin/members',i:'users',l:'Members'},
 {p:'/admin/analytics',i:'chart',l:'Analytics'},
 {p:'/admin/content',i:'zap',l:'ContentFlow'},
 {p:'/admin/rag',i:'_brain',l:'Wissen (RAG)'},
 {p:'/admin/funnels',i:'link',l:'Funnels'},
 {p:'/admin/vsls',i:'video',l:'VSLs'},
 {p:'/admin/crm',i:'target',l:'SmartCRM'},
 {p:'/admin/telephony',i:'_phone',l:'KI-Telefonie'},
 {p:'/admin/coaching',i:'_coach',l:'1:1 Coaching'},
 {p:'/admin/group-coaching',i:'_group',l:'Gruppen Coaching'},
 {p:'/admin/integrations',i:'plug',l:'Integrationen'},
 {p:'/admin/credits',i:'credit',l:'Credits'},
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
 if(typeof Icons!=='undefined'&&Icons[k])return Icons[k];
 return '';
}

function isAdm(){return location.pathname==='/admin'||location.pathname.startsWith('/admin/');}

function injectCSS(){
 if(document.getElementById('ams-css'))return;
 var s=document.createElement('style');s.id='ams-css';
 s.textContent=[
  '@media(max-width:768px){',
  ' body.admin-light .sidebar{',
  '  background:#fff!important;color:#1e293b!important;',
  '  display:flex!important;flex-direction:column!important;',
  '  height:100vh!important;height:100dvh!important;',
  '  max-height:100vh!important;max-height:100dvh!important;',
  '  overflow:hidden!important}',
  ' body.admin-light .sidebar-logo{',
  '  border-bottom-color:#e2e8f0!important;color:#1e293b!important;',
  '  flex-shrink:0!important}',
  ' body.admin-light .sidebar-logo span{color:#1E40AF!important}',
  ' body.admin-light .sidebar-close{background:#f1f5f9!important;color:#64748b!important}',
  ' body.admin-light .sidebar-footer{',
  '  border-top-color:#e2e8f0!important;flex-shrink:0!important}',
  ' body.admin-light .sidebar-footer *{color:#1e293b!important}',
  ' body.admin-light .sidebar-footer .badge{color:#fff!important}',
  ' body.admin-light .sidebar-nav{display:none!important}',
  ' .ams-wrap{position:relative;flex:1 1 0%!important;min-height:0!important;overflow:hidden}',
  ' #ams-nav{',
  '  height:100%;overflow-y:auto!important;overflow-x:hidden!important;',
  '  padding:8px 0;padding-bottom:env(safe-area-inset-bottom,20px);',
  '  -webkit-overflow-scrolling:touch;overscroll-behavior:contain}',
  ' #ams-scroll-hint{',
  '  position:absolute;bottom:0;left:0;right:0;height:44px;',
  '  display:flex;align-items:center;justify-content:center;',
  '  background:linear-gradient(transparent,rgba(255,255,255,.95) 40%);',
  '  pointer-events:none;transition:opacity .3s;z-index:2}',
  ' #ams-scroll-hint.hidden{opacity:0}',
  ' #ams-scroll-hint svg{',
  '  width:20px;height:20px;color:#94a3b8;',
  '  animation:amsArrowBounce 1.8s ease-in-out infinite}',
  ' @keyframes amsArrowBounce{',
  '  0%,100%{transform:translateY(0)}',
  '  50%{transform:translateY(5px)}}',
  ' .ams-i{display:flex;align-items:center;gap:12px;padding:11px 20px;',
  '  color:#475569;font-size:14px;font-weight:500;cursor:pointer;',
  '  border-left:3px solid transparent;transition:all .15s;min-height:44px}',
  ' .ams-i:active{background:#f1f5f9}',
  ' .ams-i.on{background:rgba(0,168,132,.06);color:#00a884;',
  '  border-left-color:#00a884;font-weight:600}',
  ' .ams-i .icon{width:18px;height:18px;opacity:.6;flex-shrink:0}',
  ' .ams-i svg{width:18px;height:18px}',
  ' .ams-i.on .icon{opacity:1}',
  ' .ams-i.on svg{opacity:1}',
  ' .ams-i:last-child{margin-bottom:16px}',
  '}'
 ].join('\n');
 document.head.appendChild(s);
}

function buildNav(){
 if(window.innerWidth>768)return;
 if(!isAdm())return;
 var sidebar=document.getElementById('sidebar');
 if(!sidebar)return;

 var existing=document.getElementById('ams-nav');
 if(existing){updateActive();return;}

 injectCSS();

 // Wrapper fuer relative Positionierung des Scroll-Hints
 var wrap=document.createElement('div');
 wrap.className='ams-wrap';

 var cur=location.pathname;
 var el=document.createElement('div');
 el.id='ams-nav';

 NAV.forEach(function(n){
  var a=document.createElement('div');
  a.className='ams-i';
  a.dataset.path=n.p;
  var on=(cur===n.p)||(n.p==='/admin/home'&&cur==='/admin')||(n.p!=='/admin/home'&&n.p.length>6&&cur.startsWith(n.p));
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

 // Scroll-Hint Pfeil
 var hint=document.createElement('div');
 hint.id='ams-scroll-hint';
 hint.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>';

 wrap.appendChild(el);
 wrap.appendChild(hint);

 var sn=sidebar.querySelector('.sidebar-nav');
 if(sn)sn.after(wrap);
 else sidebar.insertBefore(wrap,sidebar.querySelector('.sidebar-footer'));

 // Scroll-Listener: Pfeil ausblenden wenn unten angekommen
 function checkScroll(){
  var remaining=el.scrollHeight-el.scrollTop-el.clientHeight;
  hint.classList.toggle('hidden',remaining<30);
 }
 el.addEventListener('scroll',checkScroll,{passive:true});
 // Initial Check nach kurzem Delay (DOM muss gerendert sein)
 setTimeout(checkScroll,200);
}

function updateActive(){
 var cur=location.pathname;
 document.querySelectorAll('#ams-nav .ams-i').forEach(function(a){
  var p=a.dataset.path;
  var on=(cur===p)||(p==='/admin/home'&&cur==='/admin')||(p!=='/admin/home'&&p.length>6&&cur.startsWith(p));
  a.classList.toggle('on',on);
 });
}

function cleanup(){
 var wrap=document.querySelector('.ams-wrap');
 if(wrap)wrap.remove();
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
