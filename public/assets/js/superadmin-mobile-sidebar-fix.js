/**
 * superadmin-mobile-sidebar-fix.js v1.0 (21.05.2026)
 *
 * BUGFIX: Auf dem Handy war das SuperAdmin-Menue leer.
 * Ursache: admin-mobile-sidebar-sync.js versteckt auf Mobile die native
 * .sidebar-nav (display:none) und baut #ams-nav — aber NUR fuer /admin-Routes.
 * Fuer /superadmin/* gab es kein Mobile-Pendant -> leeres Menue.
 *
 * Diese Datei ist das fehlende SuperAdmin-Gegenstueck: eigenstaendig,
 * additiv, kein Eingriff in bestehende Files. Baut #sa-nav (weisse
 * Mobile-Sidebar, dunkle Items) analog zum Admin-Pattern. NAV synchron
 * zu sidebar-lite-patch.js v2.11 (SuperAdmin-Struktur).
 */
(function () {
'use strict';

var NAV = [
 { p: '/superadmin',                 i: 'chart',    l: 'Dashboard' },
 { p: '/superadmin/tenants',         i: 'users',    l: 'Kunden' },
 { p: '/superadmin/finance',         i: 'dollar',   l: 'Plans & Billing' },
 { p: '/superadmin/features',        i: 'settings', l: 'Angebote / Features' },
 { p: '/superadmin/providers',       i: 'plug',     l: 'AI-Fallback' },
 { p: '/superadmin/partners',        i: 'share',    l: 'Affiliate-Pool' },
 { p: '/superadmin/tutorial-videos', i: 'video',    l: 'Tutorials' },
 { p: '/superadmin/support',         i: 'headset',  l: 'Support-Inbox' },
 { p: '/superadmin/settings',        i: 'settings', l: 'System' }
];

function isMob()  { return window.innerWidth <= 768; }
function isSA()   { return location.pathname.indexOf('/superadmin') === 0; }
function isSuper(){ return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin'; }
function ico(k)   { return (typeof Icons !== 'undefined' && Icons[k]) ? Icons[k] : ''; }

function activeFor(p, cur) {
 return cur === p ||
   (p !== '/superadmin' && cur.indexOf(p) === 0 && (cur.length === p.length || cur.charAt(p.length) === '/'));
}

function injectCSS() {
 if (document.getElementById('sams-css')) return;
 var s = document.createElement('style'); s.id = 'sams-css';
 s.textContent = [
  '@media(max-width:768px){',
  ' body[data-sa-mobile] .sidebar{background:#fff!important;color:#1e293b!important;',
  '  display:block!important;height:100vh!important;height:100dvh!important;',
  '  overflow-y:auto!important;overflow-x:hidden!important;-webkit-overflow-scrolling:touch}',
  ' body[data-sa-mobile] .sidebar-logo{border-bottom-color:#e2e8f0!important;color:#1e293b!important;',
  '  padding:10px 16px!important;position:sticky;top:0;z-index:3;background:#fff!important}',
  ' body[data-sa-mobile] .sidebar-logo span{color:#1E40AF!important}',
  ' body[data-sa-mobile] .sidebar-close{background:#f1f5f9!important;color:#64748b!important}',
  ' body[data-sa-mobile] .sidebar-footer{border-top:1px solid #e2e8f0!important;',
  '  padding:10px 16px!important;margin-top:4px;background:#fff!important}',
  ' body[data-sa-mobile] .sidebar-footer *{color:#1e293b!important}',
  ' body[data-sa-mobile] .sidebar-footer .badge{color:#fff!important}',
  ' body[data-sa-mobile] .sidebar-nav{display:none!important}',
  ' body[data-sa-mobile] #sa-nav{display:block;padding:4px 0;background:#fff}',
  ' #sa-nav .sams-i{display:flex;align-items:center;gap:10px;padding:9px 16px;',
  '  color:#475569;font-size:14px;font-weight:500;cursor:pointer;',
  '  border-left:3px solid transparent;transition:all .15s}',
  ' #sa-nav .sams-i:active{background:#f1f5f9}',
  ' #sa-nav .sams-i.on{background:rgba(30,64,175,.06);color:#1E40AF;',
  '  border-left-color:#1E40AF;font-weight:600}',
  ' #sa-nav .sams-i .icon{width:18px;height:18px;opacity:.6;flex-shrink:0}',
  ' #sa-nav .sams-i svg{width:18px;height:18px}',
  ' #sa-nav .sams-i.on .icon{opacity:1}',
  '}'
 ].join('\n');
 document.head.appendChild(s);
}

function build() {
 if (!isMob() || !isSA() || !isSuper()) { cleanup(); return; }
 var sidebar = document.getElementById('sidebar');
 if (!sidebar) return;

 document.body.setAttribute('data-sa-mobile', '1');
 injectCSS();

 var existing = document.getElementById('sa-nav');
 if (existing && existing.getAttribute('data-v') === '1') { updateActive(); return; }
 if (existing) existing.remove();

 var cur = location.pathname;
 var el = document.createElement('div');
 el.id = 'sa-nav'; el.setAttribute('data-v', '1');

 NAV.forEach(function (n) {
  var a = document.createElement('div');
  a.className = 'sams-i';
  a.dataset.path = n.p;
  if (activeFor(n.p, cur)) a.classList.add('on');
  a.innerHTML = '<span class="icon">' + ico(n.i) + '</span>' + n.l;
  a.addEventListener('click', function () {
   if (typeof Layout !== 'undefined') Layout.closeSidebar();
   setTimeout(function () { if (typeof Router !== 'undefined') Router.navigate(n.p); }, 120);
  });
  el.appendChild(a);
 });

 var sn = sidebar.querySelector('.sidebar-nav');
 if (sn) sn.after(el);
 else sidebar.insertBefore(el, sidebar.querySelector('.sidebar-footer'));
}

function updateActive() {
 var cur = location.pathname;
 document.querySelectorAll('#sa-nav .sams-i').forEach(function (a) {
  a.classList.toggle('on', activeFor(a.dataset.path, cur));
 });
}

function cleanup() {
 document.body.removeAttribute('data-sa-mobile');
 var el = document.getElementById('sa-nav');
 if (el) el.remove();
}

var _last = '';
setInterval(function () {
 var p = location.pathname;
 if (p !== _last) { _last = p; setTimeout(build, 80); }
 if (isMob() && isSA() && isSuper() && !document.getElementById('sa-nav')) build();
 if ((!isSA() || !isMob()) && document.body.hasAttribute('data-sa-mobile')) cleanup();
}, 400);

var _boot = setInterval(function () {
 if (typeof Router === 'undefined' || typeof Icons === 'undefined') return;
 clearInterval(_boot);
 setTimeout(build, 150);
}, 100);

window.addEventListener('resize', function () { if (!isMob()) cleanup(); else build(); });

console.log('[SA-MobileSidebar] v1.0 - SuperAdmin Mobile-Nav Fix');
})();
