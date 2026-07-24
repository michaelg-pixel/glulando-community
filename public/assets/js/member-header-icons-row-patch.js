/**
 * member-header-icons-row-patch.js v1.2
 * Problem (mobil): Glocke (#gl-mbell), DM-Icon (#gl-dm-hdr) und Punkte-Chip
 *   (#m-rew-chip) sind drei unabhaengige position:fixed Elemente oben rechts.
 *   Der Chip waechst nach LINKS (variable Breite) und ueberlappt die Icons.
 * Fix: Alle drei werden in einen Container (#gl-hdr-row) adoptiert.
 *   DOM-Move erhaelt alle Event-Listener.
 * v1.2: Mobiles Layout ZWEIZEILIG (Wunsch):
 *        Zeile 1: Glocke | DM-Icon    (nebeneinander)
 *        Zeile 2: Punkte-Chip         (darunter, rechtsbuendig)
 *       Desktop bleibt einzeilig: Glocke | DM | Chip.
 *       Struktur: #gl-hdr-row > #gl-hdr-icons (Glocke+DM) + #m-rew-chip.
 * v1.1: Inline-Styles beim Adoptieren (position:relative + top/right:auto)
 *       — schlagen jede Stylesheet-Regel der Original-Skripte. Adopt-Check
 *       laeuft dauerhaft (1s, billig).
 * Zusaetzlich mobil: "Lvl N"-Badge im Chip ausgeblendet (steht im Sheet),
 *   Header-Titel-Padding dynamisch per CSS-Var (--gl-hdrrow-w) via
 *   ResizeObserver.
 */
(function(){
'use strict';
if(window.__glHdrRowPatch) return;
window.__glHdrRowPatch = true;

/* Ziel-Container je Element: Icons in den Wrapper, Chip direkt in die Row */
var ICON_IDS = ['gl-mbell','gl-dm-hdr'];
var CHIP_ID  = 'm-rew-chip';

/* ── CSS ── */
var s = document.createElement('style');
s.id = 'gl-hdr-row-css';
s.textContent = [
 '#gl-hdr-row{position:fixed;top:12px;right:18px;z-index:9000;',
 ' display:flex;align-items:center;gap:8px}',
 '#gl-hdr-icons{display:flex;align-items:center;gap:8px}',
 '@supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(12px + env(safe-area-inset-top))}}',
 '@media(max-width:768px){',
 /* Zweizeilig: Icons oben, Chip darunter, alles rechtsbuendig */
 ' #gl-hdr-row{top:8px;right:56px;flex-direction:column;align-items:flex-end;gap:6px}',
 ' #gl-hdr-icons{gap:6px}',
 ' @supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(8px + env(safe-area-inset-top))}}',
 /* Chip kompakt: Lvl-Badge nur im Sheet, nicht im Chip */
 ' #gl-hdr-row #m-rew-chip .m-rew-lvl{display:none!important}',
 /* Titel-Platz dynamisch statt statischer 116px */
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

/* Inline-Styles — schlagen jede Stylesheet-Regel der Original-Skripte.
   position:relative: bleibt im Flex-Flow UND verankert die absolut
   positionierten Badges. top/right:auto zwingend, sonst verschieben die
   Original-Werte (top:8px/right:150px) das relative Element. */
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
 /* Icon-Reihenfolge normalisieren: Glocke links, DM rechts */
 if(movedIcons){
  ICON_IDS.forEach(function(id){
   var el = document.getElementById(id);
   if(el && el.parentNode === c.icons) c.icons.appendChild(el);
  });
 }

 var chip = document.getElementById(CHIP_ID);
 if(chip){
  if(chip.parentNode !== c.row) c.row.appendChild(chip);
  if(chip.style.position !== 'relative') pinInline(chip);
 }
 /* Wrapper muss immer VOR dem Chip stehen */
 if(c.row.firstChild !== c.icons) c.row.insertBefore(c.icons, c.row.firstChild);
}

/* ── Header-Padding via ResizeObserver ── */
function watchWidth(row){
 var apply = function(){
  var w = Math.ceil(row.getBoundingClientRect().width);
  /* + rechter Offset (56) + Luft (10) */
  document.documentElement.style.setProperty('--gl-hdrrow-w', (w + 66) + 'px');
 };
 if(typeof ResizeObserver !== 'undefined'){
  new ResizeObserver(apply).observe(row);
 } else {
  setInterval(apply, 2000);
 }
 apply();
}

/* ── Boot: dauerhafter 1s-Check (billig), Elemente entstehen zeitversetzt ── */
var c0 = ensureRow();
watchWidth(c0.row);
adopt();
setInterval(adopt, 1000);

})();
