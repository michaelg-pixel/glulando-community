/**
 * admin-home-center-fix.js v1.0
 * FIX: Inhalt klatscht beim Routen zu /admin/home manchmal links am Menue,
 *      bis der naechste Refresh laeuft.
 *
 * Ursache: Race-Condition zwischen admin-layout-rail.js (setzt body.admin-light
 *          → versteckt Default-Sidebar + main-content margin-left:0) und dem
 *          ersten Render der /admin/home Page beim internen Routing.
 *          Wenn admin-light nicht rechtzeitig gesetzt ist, bleibt die alte
 *          Sidebar sichtbar und main-content behaelt das Default-Margin →
 *          #ah-wrap wirkt nach links versetzt.
 *
 * Loesung:
 *  1. CSS-Fallback der UNABHAENGIG von body.admin-light auf admin-Routes greift
 *  2. Defensive Synchron-Setzung von admin-light + margin-left:0 vor Render
 *  3. MutationObserver, der admin-light wieder setzt falls etwas sie entfernt
 */
(function(){
'use strict';

/* ═══ 1. CSS-Fallback (greift auch ohne admin-light Klasse) ═══ */
function injectFallbackCSS(){
 if(document.getElementById('ahcf-css'))return;
 var s=document.createElement('style');s.id='ahcf-css';
 s.textContent=[
  /* Auf Admin-Routes: main-content darf kein margin-left haben (Rail uebernimmt) */
  '@media(min-width:769px){',
  ' body[data-admin-route="1"] .main-content{margin-left:0!important}',
  ' body[data-admin-route="1"] .sidebar:not(.sidebar-mobile-only){display:none!important}',
  ' body[data-admin-route="1"] .sidebar-backdrop{display:none!important}',
  '}',
  /* #ah-wrap auf /admin/home: full width + zentriert per max-width */
  '#ah-wrap{width:100%!important;box-sizing:border-box!important}',
  '@media(min-width:769px){',
  ' #ah-wrap{margin-left:auto!important;margin-right:auto!important}',
  '}'
 ].join('\n');
 document.head.appendChild(s);
}

/* ═══ 2. Layout sofort & synchron fixieren ═══ */
function isAdminRoute(){
 var p=location.pathname;
 return p==='/admin'||p.indexOf('/admin/')===0||p==='/dashboard'||p.indexOf('/posts/')===0;
}

function applyLayout(){
 var admin=isAdminRoute();
 if(admin){
  document.body.setAttribute('data-admin-route','1');
  /* admin-light defensiv setzen falls layout-rail noch nicht gelaufen ist */
  if(!document.body.classList.contains('admin-light')){
   document.body.classList.add('admin-light');
  }
  /* main-content inline-style als Sicherheits-Backup */
  var mc=document.querySelector('.main-content');
  if(mc&&window.innerWidth>768&&mc.style.marginLeft!=='0px'){
   mc.style.marginLeft='0';
  }
 }else{
  document.body.removeAttribute('data-admin-route');
 }
}

/* ═══ 3. Router-Hook: VOR jedem Resolve Layout setzen ═══ */
function hook(){
 if(typeof Router==='undefined')return false;
 if(Router._ahcfHooked)return true;
 Router._ahcfHooked=true;
 var _o=Router.resolve.bind(Router);
 Router.resolve=async function(){
  applyLayout();
  await _o();
  applyLayout();
 };
 return true;
}

/* ═══ 4. MutationObserver: admin-light beibehalten ═══ */
function watchBody(){
 var obs=new MutationObserver(function(){
  if(isAdminRoute()&&!document.body.classList.contains('admin-light')){
   document.body.classList.add('admin-light');
  }
 });
 obs.observe(document.body,{attributes:true,attributeFilter:['class']});
}

/* ═══ Bootstrap ═══ */
injectFallbackCSS();
applyLayout();
watchBody();

var poll=setInterval(function(){
 if(hook()){clearInterval(poll);}
},80);
setTimeout(function(){clearInterval(poll);},5000);

/* History-Events fangen (falls Router-Hook zu spaet kommt) */
window.addEventListener('popstate',applyLayout);
window.addEventListener('hashchange',applyLayout);

})();
