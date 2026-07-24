/**
 * member-header-icons-row-patch.js v1.0
 * Problem (mobil): Glocke (#gl-mbell @right:156px), DM-Icon (#gl-dm-hdr
 *   @right:114px) und Punkte-Chip (#m-rew-chip @right:56px) sind drei
 *   unabhaengige position:fixed Elemente. Der Chip waechst nach LINKS
 *   (variable Breite durch Punkte + "Lvl N"-Badge) und wird von den
 *   Icons ueberdeckt -> Punkte unlesbar.
 * Fix: Alle drei Elemente werden in einen gemeinsamen Flex-Container
 *   (#gl-hdr-row) adoptiert -> feste Reihenfolge Glocke | DM | Chip,
 *   nie Overlap, egal wie breit der Chip ist. DOM-Move erhaelt alle
 *   Event-Listener. Zusaetzlich:
 *   - Mobil: "Lvl N"-Badge im Chip ausgeblendet (steht im Sheet) -> schmaler.
 *   - Header-Titel (.wa-ct-head/.wa-header) bekommt padding-right dynamisch
 *     per CSS-Var (--gl-hdrrow-w) via ResizeObserver -> Titel-Ellipsis
 *     statt Ueberlappung (ersetzt statische 116px aus
 *     member-header-badge-fix.js).
 * Kein MutationObserver auf body; nur ResizeObserver auf den Container
 * + kurzer Adopt-Poll.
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
 /* Adoptierte Kinder: fixed -> static; ID-Selektoren der Originale
    werden durch hoehere Spezifitaet ueberschrieben */
 '#gl-hdr-row #gl-mbell,#gl-hdr-row #gl-dm-hdr,#gl-hdr-row #m-rew-chip{',
 ' position:static;top:auto;right:auto;flex-shrink:0}',
 /* Badges brauchen relativen Anker, wenn Button in-flow ist */
 '#gl-hdr-row #gl-mbell,#gl-hdr-row #gl-dm-hdr{position:relative}',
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

/* ── Adoptieren (DOM-Move erhaelt Listener) ── */
function adopt(){
 var row = ensureRow();
 var moved = 0, present = 0;
 IDS.forEach(function(id){
  var el = document.getElementById(id);
  if(!el) return;
  present++;
  if(el.parentNode !== row){ row.appendChild(el); moved++; }
 });
 /* Reihenfolge sichern (falls einzeln nachtraeglich adoptiert) */
 if(moved){
  IDS.forEach(function(id){
   var el = document.getElementById(id);
   if(el && el.parentNode === row) row.appendChild(el);
  });
 }
 return present === IDS.length;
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

/* ── Boot: Elemente entstehen zeitversetzt (State-Race) ── */
var row = ensureRow();
watchWidth(row);
var tries = 0;
var iv = setInterval(function(){
 tries++;
 if(adopt() || tries > 60) clearInterval(iv); /* max 30s */
}, 500);
adopt();

})();
