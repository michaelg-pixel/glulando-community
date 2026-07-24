/**
 * member-header-icons-row-patch.js v1.4
 * Problem (mobil): Glocke (#gl-mbell), DM-Icon (#gl-dm-hdr) und Punkte-Chip
 *   (#m-rew-chip) sind drei unabhaengige position:fixed Elemente oben rechts.
 *   Der Chip waechst nach LINKS (variable Breite) und ueberlappt die Icons.
 * Fix: Alle werden in einen Container (#gl-hdr-row) adoptiert.
 *   DOM-Move erhaelt alle Event-Listener.
 * v1.4: Mobil DREIZEILIG — Zahnrad ueberlappte den Punkte-Chip (Zeile 2).
 *        Zeile 1: Glocke | DM
 *        Zeile 2: Punkte-Chip
 *        Zeile 3: Widget-Zahnrad (darunter, rechtsbuendig)
 *       Mobil wird das Zahnrad direkt in die Row (nach dem Chip) adoptiert,
 *       Desktop weiterhin einzeilig in #gl-hdr-icons: Glocke | DM | Zahnrad | Chip.
 * v1.3: Zahnrad (#cw-toggle aus community-widgets-sidebar.js) nur auf
 *       /dashboard adoptiert; Row mobil an right:12px; Header-Padding exakt.
 *       Verlaesst der User /dashboard, setzt placeToggle() aus dem
 *       Original-Skript das Zahnrad selbst wieder um (contains-Check).
 * v1.2/1.1: aeltere Versionen.
 */
(function(){
'use strict';
if(window.__glHdrRowPatch) return;
window.__glHdrRowPatch = true;

var ICON_IDS = ['gl-mbell','gl-dm-hdr'];
var GEAR_ID  = 'cw-toggle';
var CHIP_ID  = 'm-rew-chip';

function isMobile(){ return window.innerWidth <= 768; }

/* ── CSS ── */
var s = document.createElement('style');
s.id = 'gl-hdr-row-css';
s.textContent = [
 '#gl-hdr-row{position:fixed;top:12px;right:18px;z-index:9000;',
 ' display:flex;align-items:center;gap:8px}',
 '#gl-hdr-icons{display:flex;align-items:center;gap:8px}',
 /* Zahnrad in der Row: auf Icon-Groesse normieren (Original: 44px, absolut) */
 '#gl-hdr-row #cw-toggle{width:38px;height:38px;font-size:18px;',
 ' box-shadow:0 2px 8px rgba(0,168,132,.35)}',
 '@supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(12px + env(safe-area-inset-top))}}',
 '@media(max-width:768px){',
 ' #gl-hdr-row{top:8px;right:12px;flex-direction:column;align-items:flex-end;gap:8px}',
 ' #gl-hdr-icons{gap:8px}',
 ' #gl-hdr-row #cw-toggle{width:36px;height:36px;font-size:17px}',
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

 /* Chip in die Row (nach den Icons) */
 var chip = document.getElementById(CHIP_ID);
 if(chip){
  if(chip.parentNode !== c.row) c.row.appendChild(chip);
  if(chip.style.position !== 'relative') pinInline(chip);
 }

 /* Zahnrad nur im WA-Dashboard adoptieren.
    Mobil: LETZTES Element in der Row (eigene Zeile UNTER dem Chip).
    Desktop: letztes Icon in #gl-hdr-icons (einzeilig).
    Andere Routen: nicht anfassen — Original-Skript platziert selbst. */
 var gear = document.getElementById(GEAR_ID);
 if(gear){
  if(location.pathname === '/dashboard'){
   var target = isMobile() ? c.row : c.icons;
   if(gear.parentNode !== target || target.lastChild !== gear){
    target.appendChild(gear);
   }
   if(gear.style.position !== 'relative') pinInline(gear);
  } else if(gear.parentNode === c.icons || gear.parentNode === c.row){
   /* Route verlassen: rausnehmen, Original-Skript setzt ihn korrekt neu */
   gear.remove();
  }
 }

 /* Reihenfolge sichern: Icons immer zuerst, mobil Chip vor Zahnrad */
 if(c.row.firstChild !== c.icons) c.row.insertBefore(c.icons, c.row.firstChild);
 if(chip && gear && gear.parentNode === c.row && chip.parentNode === c.row){
  if(chip.nextSibling !== gear && c.row.lastChild !== gear) c.row.appendChild(gear);
  if(chip.compareDocumentPosition(gear) & Node.DOCUMENT_POSITION_PRECEDING){
   c.row.insertBefore(chip, gear);
  }
 }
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
