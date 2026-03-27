/**
 * admin-mobile-sidebar-sync.js v1.0
 * Replaces old sidebar-nav content on mobile admin routes
 * with the same navigation items as the desktop icon rail.
 * Light theme, clean WhatsApp-style look.
 */
(function(){
'use strict';
if(typeof Router==='undefined'&&typeof State==='undefined')return;

var NAV=[
 {p:'/admin/home',i:'home',l:'Home'},
 {p:'/admin/courses',i:'book',l:'Kurse'},
 {p:'/admin/landing-pages',i:'globe',l:'Landing Pages'},
 {p:'/admin/branding',i:'palette',l:'Branding'},
 {p:'/admin/members',i:'users',l:'Members'},
 {p:'/admin/analytics',i:'chart',l:'Analytics'},
 {p:'/admin/content',i:'zap',l:'ContentFlow'},
 {p:'/admin/rag',i:'brain',l:'Wissen (RAG)'},
 {p:'/admin/funnels',i:'link',l:'Funnels'},
 {p:'/admin/telephony',i:'phone',l:'KI-Telefonie'},
 {p:'/admin/coaching',i:'coach',l:'1:1 Coaching'},
 {p:'/admin/group-coaching',i:'group',l:'Gruppen Coaching'},
 {p:'/admin/integrations',i:'plug',l:'Integrationen'},
 {p:'/admin/credits',i:'credit',l:'Credits'},
 {p:'/admin/referral',i:'share',l:'Affiliate'},
 {p:'/admin/settings',i:'settings',l:'Einstellungen'}
];

function getIcon(k){
 if(typeof Icons!=='undefined'&&Icons[k])return Icons[k];
 return '';
}

function isAdmin(){
 var p=location.pathname;
 return p==='/admin'||p.startsWith('/admin/');
}

function injectCSS(){
 if(document.getElementById('ams-css'))return;
 var s=document.createElement('style');s.id='ams-css';
 s.textContent=[
  '@media(max-width:768px){',
  ' body.admin-light .sidebar{background:#fff!important;color:#1e293b!important}',
  ' body.admin-light .sidebar-logo{border-bottom-color:#e2e8f0!important;color:#1e293b!important}',
  ' body.admin-light .sidebar-logo span{color:#1E40AF!important}',
  ' body.admin-light .sidebar-close{background:#f1f5f9!important;color:#64748b!important}',
  ' body.admin-light .sidebar-footer{border-top-color:#e2e8f0!important}',
  ' body.admin-light .sidebar-footer *{color:#1e293b!important}',
  ' body.admin-light .sidebar-footer .badge{color:#fff!important}',
  ' .ams-nav{padding:8px 0}',
  ' .ams-item{display:flex;align-items:center;gap:12px;padding:12px 20px;',
  '  color:#475569;font-size:15px;font-weight:500;cursor:pointer;',
  '  border-left:3px solid transparent;transition:all .15s;min-height:44px;',
  '  text-decoration:none}',
  ' .ams-item:hover{background:#f8fafc;color:#1e293b}',
  ' .ams-item.active{background:rgba(0,168,132,.06);color:#00a884;',
  '  border-left-color:#00a884;font-weight:600}',
  ' .ams-item .icon{width:18px;height:18px;opacity:.7;flex-shrink:0}',
  ' .ams-item.active .icon{opacity:1}',
  ' .ams-divider{height:1px;background:#e2e8f0;margin:8px 16px}',
  '}'
 ].join('\n');
 document.head.appendChild(s);
}

function syncSidebar(){
 if(window.innerWidth>768)return;
 if(!isAdmin())return;

 var nav=document.querySelector('.sidebar-nav');
 if(!nav)return;
 if(nav.dataset.amsSynced==='1'){
  updateActive();
  return;
 }
 nav.dataset.amsSynced='1';
 injectCSS();

 var cur=location.pathname;
 var html='<div class="ams-nav">';
 NAV.forEach(function(n){
  var on=(cur===n.p)||(n.p==='/admin/home'&&cur==='/admin')||(n.p!=='/admin/home'&&n.p.length>6&&cur.startsWith(n.p));
  html+='<a class="ams-item'+(on?' active':'')+'" data-path="'+n.p+'">';
  html+='<span class="icon">'+getIcon(n.i)+'</span>';
  html+=n.l+'</a>';
 });
 html+='<div class="ams-divider"></div>';
 html+='<a class="ams-item" data-path="/admin/support">';
 html+='<span class="icon">'+getIcon('support')+'</span>';
 html+='Support</a>';
 html+='</div>';

 nav.innerHTML=html;

 nav.querySelectorAll('.ams-item[data-path]').forEach(function(item){
  item.addEventListener('click',function(e){
   e.preventDefault();
   if(typeof Layout!=='undefined')Layout.closeSidebar();
   setTimeout(function(){
    if(typeof Router!=='undefined')Router.navigate(item.dataset.path);
   },150);
  });
 });
}

function updateActive(){
 var cur=location.pathname;
 document.querySelectorAll('.ams-item[data-path]').forEach(function(item){
  var p=item.dataset.path;
  var on=(cur===p)||(p==='/admin/home'&&cur==='/admin')||(p!=='/admin/home'&&p.length>6&&cur.startsWith(p));
  item.classList.toggle('active',on);
 });
}

function resetSidebar(){
 var nav=document.querySelector('.sidebar-nav');
 if(nav)nav.dataset.amsSynced='';
}

/* Hook into Router.resolve */
var _poll=setInterval(function(){
 if(typeof Router==='undefined')return;
 if(Router._amsSyncHooked)return;
 Router._amsSyncHooked=true;
 clearInterval(_poll);

 var _orig=Router.resolve.bind(Router);
 Router.resolve=async function(){
  await _orig();
  setTimeout(function(){
   if(isAdmin())syncSidebar();
   else resetSidebar();
  },60);
 };

 if(isAdmin())setTimeout(syncSidebar,100);
},80);

})();
