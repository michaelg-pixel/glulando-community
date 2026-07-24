/**
 * member-header-icons-row-patch.js v1.3
 * Problem (mobil): Glocke (#gl-mbell), DM-Icon (#gl-dm-hdr) und Punkte-Chip
 *   (#m-rew-chip) sind drei unabhaengige position:fixed Elemente oben rechts.
 *   Der Chip waechst nach LINKS (variable Breite) und ueberlappt die Icons.
 * Fix: Alle werden in einen Container (#gl-hdr-row) adoptiert.
 *   DOM-Move erhaelt alle Event-Listener.
 * v1.3: + Widget-Zahnrad (#cw-toggle aus community-widgets-sidebar.js,
 *       absolut top:16/right:16 im .wa-ct) ueberlappte mobil die Icons.
 *       Nur auf /dashboard: Zahnrad wird als drittes Icon in #gl-hdr-icons
 *       adoptiert (Glocke | DM | Zahnrad) und auf Icon-Groesse normiert.
 *       Row rueckt mobil an right:12px (kein Reservat mehr noetig).
 *       Header-Padding-Berechnung jetzt exakt: innerWidth - rect.left + 10.
 *       Verlaesst der User /dashboard, setzt placeToggle() aus dem
 *       Original-Skript das Zahnrad selbst wieder um (contains-Check).
 * v1.2: Mobiles Layout ZWEIZEILIG:
 *        Zeile 1: Glocke | DM | Zahnrad   Zeile 2: Punkte-Chip (rechtsbuendig)
 *       Desktop einzeilig: Icons | Chip.
 * v1.1: Inline-Styles beim Adoptieren schlagen jede Stylesheet-Regel.
 */
(function(){
'use strict';
if(window.__glHdrRowPatch) return;
window.__glHdrRowPatch = true;

var ICON_IDS = ['gl-mbell','gl-dm-hdr'];
var GEAR_ID  = 'cw-toggle';
var CHIP_ID  = 'm-rew-chip';

/* ── CSS ── */
var s = document.createElement('style');
s.id = 'gl-hdr-row-css';
s.textContent = [
 '#gl-hdr-row{position:fixed;top:12px;right:18px;z-index:9000;',
 ' display:flex;align-items:center;gap:8px}',
 '#gl-hdr-icons{display:flex;align-items:center;gap:8px}',
 /* Zahnrad in der Row: auf Icon-Groesse normieren (Original: 44px, absolut) */
 '#gl-hdr-icons #cw-toggle{width:38px;height:38px;font-size:18px;',
 ' box-shadow:0 2px 8px rgba(0,168,132,.35)}',
 '@supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(12px + env(safe-area-inset-top))}}',
 '@media(max-width:768px){',
 ' #gl-hdr-row{top:8px;right:12px;flex-direction:column;align-items:flex-end;gap:6px}',
 ' #gl-hdr-icons{gap:8px}',
 ' #gl-hdr-icons #cw-toggle{width:34px;height:34px;font-size:16px}',
 ' @supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(8px + env(safe-area-inset-top))}}',
 ' #gl-hdr-row #m-rew-chip .m-rew-lvl{display:none!important}',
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

/* Inline-Styles — schlagen jede Stylesheet-Regel der Original-Skripte. */
function pinInline(el){
 el.style.position = 'relative';
 el.style.top = 'auto';
 el.style.right = 'auto';
 el.style.left = 'auto';
 el.style.bottom = 'auto';
 el.style.flexShrink = '0';
}

/* ── Adoptieren + Reihenfolge sichern ── */
function adopt(){
 var c = ensureRow();
 var movedIcons = false;

 ICON_IDS.forEach(function(id){
  var el = document.getElementById(id);
  if(!el) return;
  if(el.parentNode !== c.icons){ c.icons.appendChild(el); movedIcons = true; }
  if(el.style.position !== 'relative') pinInline(el);
 });
 if(movedIcons){
  ICON_IDS.forEach(function(id){
   var el = document.getElementById(id);
   if(el && el.parentNode === c.icons) c.icons.appendChild(el);
  });
 }

 /* v1.3: Widget-Zahnrad nur im WA-Dashboard adoptieren.
    Auf anderen Routen platziert community-widgets-sidebar.js den Button
    selbst (page-content/body, teils bottom-fixed) — dort nicht anfassen. */
 var gear = document.getElementById(GEAR_ID);
 if(gear){
  if(location.pathname === '/dashboard'){
   if(gear.parentNode !== c.icons){ c.icons.appendChild(gear); }
   if(gear.style.position !== 'relative') pinInline(gear);
  } else if(gear.parentNode === c.icons){
   /* Route verlassen: rausnehmen, Original-Skript setzt ihn korrekt neu */
   gear.remove();
  }
 }
 /* Zahnrad immer als letztes Icon */
 if(gear && gear.parentNode === c.icons && c.icons.lastChild !== gear){
  c.icons.appendChild(gear);
 }

 var chip = document.getElementById(CHIP_ID);
 if(chip){
  if(chip.parentNode !== c.row) c.row.appendChild(chip);
  if(chip.style.position !== 'relative') pinInline(chip);
 }
 if(c.row.firstChild !== c.icons) c.row.insertBefore(c.icons, c.row.firstChild);
}

/* ── Header-Padding via ResizeObserver (exakt: Abstand linke Row-Kante → rechter Rand) ── */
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

/* ── Boot: dauerhafter 1s-Check (billig), Elemente entstehen zeitversetzt ── */
var c0 = ensureRow();
watchWidth(c0.row);
adopt();
setInterval(adopt, 1000);

})();
