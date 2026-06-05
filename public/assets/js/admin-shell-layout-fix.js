/**
 * admin-shell-layout-fix.js v1.0 (05.06.2026)
 *
 * WURZEL-FIX fuer den Layout/Scroll-Bug beim SPA-Wechsel /admin/home ->
 * /admin/community-autopost (und andere Admin-Seiten).
 *
 * URSACHE (endlich gefunden): Router.resolve() baut bei JEDEM SPA-Wechsel die
 * komplette Shell neu auf -> `app.innerHTML = Layout.shell()`. Die Shell enthaelt
 * per Default die dunkle .sidebar (260px) + .main-content{margin-left:260px}.
 * Die Korrektur (body.admin-light / #admin-rail / body.ap-page) wird erst DANACH
 * per JS/requestAnimationFrame nachgezogen -> im ersten gerenderten Frame ist das
 * Layout verschoben + der Dokument-Scroll sitzt falsch, bis ein Refresh die Shell
 * gar nicht erst neu baut. Genau deshalb war nach Refresh immer alles ok.
 *
 * LOESUNG (timing-frei, ohne app.js anzufassen): Wir umhuellen Layout.shell so,
 * dass die zurueckgegebene Markup-Zeichenkette bei Admin/SuperAdmin sofort die
 * Klasse `gl-admin-shell` am .layout-Wrapper traegt. Dadurch greifen die
 * STATISCHEN CSS-Regeln (in sidebar-light-unified.css) ab Frame 1 -
 * .sidebar weg, .main-content ohne margin, Body scrollbar - voellig unabhaengig
 * von jeder spaeter gesetzten body-Klasse oder dem Rail-JS.
 *
 * Idempotent. Muss NACH app.js laden (Layout ist dann definiert).
 */
(function(){
'use strict';

function isAdminUser(){
 try{
  var r = (window.State && State.user && State.user.role) || '';
  return r === 'admin' || r === 'superadmin';
 }catch(e){ return false; }
}

function wrap(){
 if(typeof Layout==='undefined' || !Layout.shell){ setTimeout(wrap,40); return; }
 if(Layout._adminShellWrapped) return;
 Layout._adminShellWrapped = true;

 var _shell = Layout.shell.bind(Layout);
 Layout.shell = function(){
  var html = _shell();
  // Bei Admin/SuperAdmin: gl-admin-shell genau einmal in den .layout-Wrapper.
  if(isAdminUser() && typeof html === 'string' && html.indexOf('gl-admin-shell')===-1){
   html = html.replace('<div class="layout">', '<div class="layout gl-admin-shell">');
  }
  return html;
 };
}

wrap();

console.log('[AdminShellLayoutFix] v1.0 active');
})();
