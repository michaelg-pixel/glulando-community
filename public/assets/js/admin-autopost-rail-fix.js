/**
 * admin-autopost-rail-fix.js v1.2 (04.06.2026)
 *
 * FIX: /admin/community-autopost - beim SPA-Eintritt (z.B. von /admin/home):
 *   (a) Icon-Rail nicht ganz links / dunkle .sidebar blitzt auf,
 *   (b) Layout horizontal versetzt,
 *   (c) oberer Bereich abgeschnitten + kein Scrollen moeglich
 *       (haengende Scroll-Position / Container oben "verschoben").
 *   Erst manuelles Refresh korrigiert alles.
 *
 * Ursache: Seite rendert in einem Frame, in dem State.user noch null ist und
 *   die Layout-Klassen/Container-Hoehe noch nicht final sind. Die Scroll-
 *   Position des inneren Containers bleibt dabei "verschoben" haengen.
 *
 * Loesung v1.2 (self-healing, hook-unabhaengig):
 *  - body.admin-light defensiv setzen (State.user-null-Frame).
 *  - AdminRail.inject() (kanonischer Pfad).
 *  - Rail VOR .main-content einsortieren (Flex-Reihenfolge).
 *  - NEU: horizontalen Versatz auf #app/.layout neutralisieren.
 *  - NEU: Scroll-Container + window nach ganz oben zuruecksetzen, damit der
 *    obere Bereich sichtbar/scrollbar ist (behebt (c)).
 *  - Settle-Fenster (~14 Frames) faengt async State + spaeten Render ab.
 *  - Idempotent, mobil unkritisch.
 *
 * Laedt NACH admin-layout-rail.js + admin-rail-bot-cleanup.js.
 */
(function(){
'use strict';

function isAP(){ return location.pathname === '/admin/community-autopost'; }

function adminOK(){
 try{
  return !window.State || !State.user ||
         State.user.role === 'admin' || State.user.role === 'superadmin';
 }catch(e){ return true; }
}

function fix(){
 if(!isAP() || !adminOK()) return;

 var b = document.body, d = document.documentElement;

 // 1) admin-light defensiv erzwingen (State.user-null-Frame).
 if(!b.classList.contains('admin-light')){
  b.classList.add('admin-light');
  b.classList.remove('dark');
  d.classList.remove('dark');
 }

 // 2) Kanonischer Pfad: Rail + CSS sicherstellen (no-op wenn ok).
 try{ if(window.AdminRail && window.AdminRail.inject) window.AdminRail.inject(); }catch(e){}

 var layout = document.querySelector('.layout');
 var rail   = document.getElementById('admin-rail');
 var mc     = document.querySelector('.main-content');

 // 3) Flex-Reihenfolge: Rail VOR .main-content.
 if(layout && rail && mc){
  if(!(rail.compareDocumentPosition(mc) & 4)){
   layout.insertBefore(rail, mc);
  }
 }

 // 4) Horizontalen Versatz neutralisieren (nur Desktop).
 if(window.innerWidth > 768){
  var app = document.getElementById('app');
  [app, layout].forEach(function(el){
   if(!el) return;
   var st = el.style;
   if(st.maxWidth) st.maxWidth = '';
   if(st.marginLeft && st.marginLeft !== '0px') st.marginLeft = '';
   if(st.marginRight && st.marginRight !== '0px') st.marginRight = '';
   if(st.paddingLeft && st.paddingLeft !== '0px') st.paddingLeft = '';
   if(st.margin && st.margin.indexOf('auto') !== -1) st.margin = '';
  });
 }

 // 5) Scroll-Container + window nach ganz oben (behebt "oben abgeschnitten /
 //    kein Scrollen"). Innerer Scroll-Container ist .page-content bzw.
 //    .main-content; window deckt den Dokument-Scroll ab.
 var pc = document.getElementById('page-content');
 if(pc && pc.scrollTop !== 0) pc.scrollTop = 0;
 if(mc && mc.scrollTop !== 0) mc.scrollTop = 0;
 if(window.scrollY !== 0) window.scrollTo(0, 0);
}

// Self-healing: ~14 Frames lang nachziehen, dann stoppen (kein Dauer-Loop).
function settle(){
 if(!isAP()) return;
 var n = 0;
 (function loop(){
  fix();
  if(++n < 14 && isAP()) requestAnimationFrame(loop);
 })();
}

// Router-Hook: VOR Render (kein falscher Erstpaint) + Settle nach Render.
function hook(){
 if(typeof Router === 'undefined' || !Router.resolve){ setTimeout(hook, 80); return; }
 if(Router._apRailFixHooked) return;
 Router._apRailFixHooked = true;
 var _o = Router.resolve.bind(Router);
 Router.resolve = async function(){
  if(isAP()) fix();
  var r = await _o();
  if(isAP()) settle();
  return r;
 };
}

hook();
window.addEventListener('popstate', settle);
settle();

console.log('[AutopostRailFix] v1.2 active');
})();
