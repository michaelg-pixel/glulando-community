/**
 * sidebar-autopin-community.js v1.0
 * FIX: Adds permanent Community section to autopin sidebar
 * so admins can navigate to /dashboard from mobile sidebar.
 * Also ensures desktop rail Community button works reliably.
 */
(function(){
'use strict';

var CSS_ID = 'sp-com-css';
var SECTION_ID = 'sp-community-section';

function injectCSS(){
 if(document.getElementById(CSS_ID)) return;
 var s = document.createElement('style');
 s.id = CSS_ID;
 s.textContent = [
  '#'+SECTION_ID+'{padding:8px 12px 12px;border-top:1px solid rgba(255,255,255,.08);margin-top:auto}',
  '#'+SECTION_ID+' .sp-com-label{font-size:10px;text-transform:uppercase;letter-spacing:.5px;color:rgba(255,255,255,.35);padding:0 8px 6px;font-weight:600}',
  '#'+SECTION_ID+' .sp-com-link{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;cursor:pointer;transition:background .15s;color:rgba(255,255,255,.75);font-size:14px;font-weight:500;text-decoration:none}',
  '#'+SECTION_ID+' .sp-com-link:hover{background:rgba(255,255,255,.08)}',
  '#'+SECTION_ID+' .sp-com-link.active{background:rgba(0,168,132,.15);color:#00a884}',
  '#'+SECTION_ID+' .sp-com-ico{width:20px;height:20px;flex-shrink:0}',
  '#'+SECTION_ID+' .sp-com-ico svg{width:100%;height:100%}'
 ].join('\n');
 document.head.appendChild(s);
}

var svgHome = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12l9-9 9 9"/><path d="M9 21V9h6v12"/></svg>';
var svgFeed = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>';
var svgChat = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>';
var svgBook = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>';

var LINKS = [
 {path:'/dashboard', ico:svgHome, label:'Community'},
 {path:'/chat',      ico:svgChat, label:'KI-Coach'},
 {path:'/feed',      ico:svgFeed, label:'Feed'},
 {path:'/courses',   ico:svgBook, label:'Kurse'}
];

function renderSection(){
 var navEl = document.querySelector('.sidebar-nav');
 if(!navEl || !navEl.dataset.autopinActive) return;
 if(document.getElementById(SECTION_ID)) {
  updateActive();
  return;
 }
 injectCSS();
 var sec = document.createElement('div');
 sec.id = SECTION_ID;
 var cur = location.pathname;
 sec.innerHTML = '<div class="sp-com-label">Community</div>' +
  LINKS.map(function(l){
   var active = cur === l.path || (l.path.length > 1 && cur.startsWith(l.path) && l.path !== '/');
   return '<a class="sp-com-link'+(active?' active':'')+'" data-link href="'+l.path+'" data-com-route="'+l.path+'">'+
    '<span class="sp-com-ico">'+l.ico+'</span>'+
    '<span>'+l.label+'</span></a>';
  }).join('');
 navEl.appendChild(sec);
}

function updateActive(){
 var cur = location.pathname;
 document.querySelectorAll('#'+SECTION_ID+' .sp-com-link').forEach(function(a){
  var href = a.getAttribute('href');
  var active = cur === href || (href.length > 1 && cur.startsWith(href) && href !== '/');
  a.classList.toggle('active', active);
 });
}

/* Poll: inject section when autopin sidebar appears */
setInterval(function(){
 if(typeof State === 'undefined' || !State.user) return;
 if(State.user.role !== 'admin' && State.user.role !== 'superadmin') return;
 var navEl = document.querySelector('.sidebar-nav');
 if(!navEl || !navEl.dataset.autopinActive) return;
 renderSection();
}, 300);

})();
