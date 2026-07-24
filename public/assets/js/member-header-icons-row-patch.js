/**
 * member-header-icons-row-patch.js v1.1
 * Problem (mobil): Glocke (#gl-mbell), DM-Icon (#gl-dm-hdr) und Punkte-Chip
 *   (#m-rew-chip) sind drei unabhaengige position:fixed Elemente oben rechts.
 *   Der Chip waechst nach LINKS (variable Breite) und ueberlappt die Icons.
 * Fix: Alle drei werden in einen Flex-Container (#gl-hdr-row) adoptiert ->
 *   feste Reihenfolge Glocke | DM | Chip, nie Overlap. DOM-Move erhaelt
 *   alle Event-Listener.
 * v1.1: CSS-Kaskade reichte nicht (Chip blieb fixed und lag unter den
 *   Icons). Jetzt werden beim Adoptieren INLINE-Styles gesetzt
 *   (position:relative + top/right:auto) — schlagen jede Stylesheet-Regel.
 *   Adopt-Check laeuft dauerhaft (1s, sehr billig) statt 30s-Limit, damit
 *   spaet erstellte Elemente sicher einsortiert werden.
 * Zusaetzlich mobil: "Lvl N"-Badge im Chip ausgeblendet (steht im Sheet),
 *   Header-Titel-Padding dynamisch per CSS-Var (--gl-hdrrow-w) via
 *   ResizeObserver.
 */
(function(){
'use strict';
if(window.__glHdrRowPatch) return;
window.__glHdrRowPatch = true;

var IDS = ['gl-mbell','gl-dm-hdr','m-rew-chip']; // Reihenfolge links -> rechts

/* ── CSS ── */
var s = document.createElement('style');
s.id = 'gl-hdr-row-css';
s.textContent = [
 '#gl-hdr-row{position:fixed;top:12px;right:18px;z-index:9000;',
 ' display:flex;align-items:center;gap:8px}',
 '@supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(12px + env(safe-area-inset-top))}}',
 '@media(max-width:768px){',
 ' #gl-hdr-row{top:8px;right:56px;gap:6px}',
 ' @supports(top:env(safe-area-inset-top)){#gl-hdr-row{top:calc(8px + env(safe-area-inset-top))}}',
 /* Chip kompakt: Lvl-Badge nur im Sheet, nicht im Chip */
 ' #gl-hdr-row #m-rew-chip .m-rew-lvl{display:none!important}',
 /* Titel-Platz dynamisch statt statischer 116px */
 ' .wa-ct-head,.wa-header{padding-right:var(--gl-hdrrow-w,116px)!important;box-sizing:border-box}',
 '}'
].join('');
document.head.appendChild(s);

/* ── Container ── */
function ensureRow(){
 var row = document.getElementById('gl-hdr-row');
 if(row) return row;
 row = document.createElement('div');
 row.id = 'gl-hdr-row';
 document.body.appendChild(row);
 return row;
}

/* v1.1: Inline-Styles — schlagen jede Stylesheet-Regel der Original-Skripte.
   position:relative (statt static): bleibt im Flex-Flow UND verankert die
   absolut positionierten Badges (#gl-mbell-badge/#gl-dm-hdr-badge).
   top/right:auto zwingend, sonst verschieben die Original-Werte
   (top:8px/right:150px) das relative Element. */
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
 var row = ensureRow();
 var moved = false;
 IDS.forEach(function(id){
  var el = document.getElementById(id);
  if(!el) return;
  if(el.parentNode !== row){
   row.appendChild(el);
   moved = true;
  }
  /* Inline-Styles immer sicherstellen (billig, idempotent) */
  if(el.style.position !== 'relative') pinInline(el);
 });
 /* Reihenfolge normalisieren, falls einzeln nachtraeglich adoptiert */
 if(moved){
  IDS.forEach(function(id){
   var el = document.getElementById(id);
   if(el && el.parentNode === row) row.appendChild(el);
  });
 }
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

/* ── Boot: Elemente entstehen zeitversetzt (State-Race) ──
   v1.1: dauerhafter 1s-Check (3x getElementById + Parent-Vergleich = billig),
   damit auch spaet erstellte/neu erzeugte Elemente sicher landen. */
var row = ensureRow();
watchWidth(row);
adopt();
setInterval(adopt, 1000);

})();
