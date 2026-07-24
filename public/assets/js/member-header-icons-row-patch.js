/**
 * member-header-icons-row-patch.js v1.5
 * Problem (mobil): Glocke (#gl-mbell), DM (#gl-dm-hdr), Punkte-Chip
 *   (#m-rew-chip) und Widget-Zahnrad (#cw-toggle) sind unabhaengige
 *   fixed/absolute Overlays oben rechts und ueberlappen sich.
 * Fix: Adoption in einen Container (#gl-hdr-row). DOM-Move erhaelt Listener.
 * v1.5: Chip blieb trotz Adoption an seiner fixed-Position sichtbar
 *       (Styles wurden ueberschrieben). Jetzt:
 *       - pinInline() setzt position/top/right/left/bottom per
 *         setProperty(..., 'important') -> schlaegt garantiert jede Regel.
 *       - Pin wird bei JEDEM Tick erneut gesetzt (nicht nur einmal).
 *       - Tick 500ms statt 1000ms.
 *       Layout mobil: Zeile 1 = Glocke | DM | Chip, Zeile 2 = Zahnrad.
 *       Desktop einzeilig: Glocke | DM | Chip | Zahnrad.
 * v1.4: Zahnrad mobil in eigene Zeile. v1.3: Zahnrad-Adoption nur /dashboard;
 *       verlaesst der User /dashboard, platziert community-widgets-sidebar.js
 *       ihn selbst neu (contains-Check). v1.2/1.1: aeltere Versionen.
 */
(function(){
'use strict';
if(window.__glHdrRowPatch) return;
window.__glHdrRowPatch = true;

var ICON_IDS = ['gl-mbell','gl-dm-hdr','m-rew-chip'];
var GEAR_ID  = 'cw-toggle';

function isMobile(){ return window.innerWidth <= 768; }

/* ── CSS ── */
var s = document.createElement('style');
s.id = 'gl-hdr-row-css';
s.textContent = [
 '#gl-hdr-row{position:fixed;top:12px;right:18px;z-index:9000;',
 ' display:flex;align-items:center;gap:8px}',
 '#gl-hdr-icons{display:flex;align-items:center;gap:8px}',
 '#gl-hdr-row #cw-toggle{width:38px;height:38px;font-size:18px;',
 ' box-shadow:0 2px 8px rgba(0,168,132,.35)}',
 '@supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(12px + env(safe-area-inset-top))}}',
 '@media(max-width:768px){',
 ' #gl-hdr-row{top:8px;right:12px;flex-direction:column;align-items:flex-end;gap:8px}',
 ' #gl-hdr-icons{gap:8px}',
 ' #gl-hdr-row #cw-toggle{width:36px;height:36px;font-size:17px}',
 ' @supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(8px + env(safe-area-inset-top))}}',
 ' #gl-hdr-icons #m-rew-chip .m-rew-lvl{display:none!important}',
 ' .wa-ct-head,.wa-header{padding-right:var(--gl-hdrrow-w,116px)!important;box-sizing:border-box}',
 '}'
].join('');
document.head.appendChild(s);

/* ── Container + Icon-Wrapper ── */
function ensureRow(){
 var row = document.getElementById('gl-hdr-row');
 if(!row){
  row = document.createElement('div');
  row.id = 'gl-hdr-row';
  document.body.appendChild(row);
 }
 var icons = document.getElementById('gl-hdr-icons');
 if(!icons){
  icons = document.createElement('div');
  icons.id = 'gl-hdr-icons';
  row.insertBefore(icons, row.firstChild);
 }
 return { row: row, icons: icons };
}

/* v1.5: !important-Inline-Styles — schlagen garantiert jede Regel,
   auch !important-Stylesheets. Wird bei jedem Tick erneut gesetzt. */
function pinInline(el){
 el.style.setProperty('position','relative','important');
 el.style.setProperty('top','auto','important');
 el.style.setProperty('right','auto','important');
 el.style.setProperty('left','auto','important');
 el.style.setProperty('bottom','auto','important');
 el.style.setProperty('flex-shrink','0','important');
}

/* ── Adoptieren + Reihenfolge sichern ── */
function adopt(){
 var c = ensureRow();

 /* Zeile 1: Glocke | DM | Chip — Reihenfolge bei jedem Tick erzwingen */
 ICON_IDS.forEach(function(id){
  var el = document.getElementById(id);
  if(!el) return;
  if(el.parentNode !== c.icons || c.icons.lastChild !== el){
   /* nur anfassen wenn Position/Reihenfolge falsch — appendChild in
      ICON_IDS-Reihenfolge stellt beides sicher */
   if(el.parentNode !== c.icons) c.icons.appendChild(el);
  }
  pinInline(el);
 });
 /* Reihenfolge normalisieren (falls Elemente zeitversetzt entstanden) */
 var prev = null;
 ICON_IDS.forEach(function(id){
  var el = document.getElementById(id);
  if(!el || el.parentNode !== c.icons) return;
  if(prev && prev.nextSibling !== el) c.icons.insertBefore(el, prev.nextSibling);
  else if(!prev && c.icons.firstChild !== el) c.icons.insertBefore(el, c.icons.firstChild);
  prev = el;
 });

 /* Zahnrad nur im WA-Dashboard adoptieren.
    Mobil: eigene Zeile UNTER den Icons (letztes Row-Kind).
    Desktop: letztes Icon in Zeile 1.
    Andere Routen: Original-Skript platziert selbst. */
 var gear = document.getElementById(GEAR_ID);
 if(gear){
  if(location.pathname === '/dashboard'){
   var target = isMobile() ? c.row : c.icons;
   if(gear.parentNode !== target || target.lastChild !== gear){
    target.appendChild(gear);
   }
   pinInline(gear);
  } else if(gear.parentNode === c.icons || gear.parentNode === c.row){
   gear.remove(); /* Original-Skript setzt ihn korrekt neu */
  }
 }

 if(c.row.firstChild !== c.icons) c.row.insertBefore(c.icons, c.row.firstChild);
}

/* ── Header-Padding: Abstand linke Row-Kante -> rechter Rand ── */
function watchWidth(row){
 var apply = function(){
  var r = row.getBoundingClientRect();
  var pad = Math.ceil(window.innerWidth - r.left) + 10;
  if(!isFinite(pad) || pad < 0) pad = 116;
  document.documentElement.style.setProperty('--gl-hdrrow-w', pad + 'px');
 };
 if(typeof ResizeObserver !== 'undefined'){
  new ResizeObserver(apply).observe(row);
 } else {
  setInterval(apply, 2000);
 }
 window.addEventListener('resize', apply);
 apply();
}

/* ── Boot: 500ms-Check, Elemente entstehen zeitversetzt ── */
var c0 = ensureRow();
watchWidth(c0.row);
adopt();
setInterval(adopt, 500);

})();
