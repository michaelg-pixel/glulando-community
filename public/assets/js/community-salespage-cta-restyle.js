/**
 * community-salespage-cta-restyle.js v1.0 (21.07.2026)
 *
 * Restyle des Salespage-Badges aus community-helpers.js::renderSalespageBadge()
 * ("🎓 Zum Kurs →" etc.). Der bisherige Button war ein blasser Lila-Chip
 * (rgba-Gradient .08) — wirkt unter dem Produktbild unfertig.
 *
 * Neu: vollwertiger Conversion-Button im Stil der .ccr-btn CTAs:
 *  - volle Breite, 14px Padding, Brand-Gradient (var(--primary))
 *  - weisse Schrift, Schatten, Hover-Lift, dezenter Puls-Glow
 *  - mobil optimiert (min. 44px Touch-Target)
 *
 * Additiv & nicht-destruktiv: erkennt die Badge-Anchors an ihrer eindeutigen
 * Inline-Style-Signatur (rgba(139,92,246,.08)), entfernt Inline-Style +
 * Hover-Handler und setzt die Klasse .gl-spcta. Kein Eingriff in
 * community-helpers.js. Kein MutationObserver auf document.body (CPU-Regel) —
 * Interval-Scan mit Guards. gl- Prefix. Max 300 Zeilen.
 */
(function(){
'use strict';

if(document.getElementById('gl-spcta-css'))return;
var st=document.createElement('style');st.id='gl-spcta-css';
st.textContent=
 '@keyframes gl-spcta-glow{0%,100%{box-shadow:0 4px 14px rgba(0,0,0,.15)}50%{box-shadow:0 6px 22px rgba(0,0,0,.28)}}'+
 '.gl-spcta{display:flex!important;width:100%;box-sizing:border-box;align-items:center;justify-content:center;gap:8px;'+
  'padding:14px 18px;min-height:44px;border-radius:12px;'+
  'background:linear-gradient(135deg,var(--primary,#1a9e7a),color-mix(in srgb,var(--primary,#1a9e7a) 65%,#000));'+
  'color:#fff!important;font-size:15px;font-weight:700;letter-spacing:.01em;text-decoration:none!important;'+
  'border:none!important;animation:gl-spcta-glow 2.6s ease-in-out infinite;'+
  'transition:transform .15s ease,filter .15s ease;text-align:center}'+
 '.gl-spcta:hover{transform:translateY(-1px);filter:brightness(1.06)}'+
 '.gl-spcta:active{transform:translateY(0) scale(.99)}'+
 '.gl-spcta-wrap{margin:12px 12px 6px!important}'+
 '@supports not (background:color-mix(in srgb,red 50%,blue)){'+
  '.gl-spcta{background:linear-gradient(135deg,var(--primary,#1a9e7a),#0d6b52)}}'+
 '@media(max-width:640px){.gl-spcta{padding:12px 14px;font-size:14px}.gl-spcta-wrap{margin:10px 8px 4px!important}}';
document.head.appendChild(st);

/* Eindeutige Signatur des Original-Badges aus renderSalespageBadge() */
var SIG='rgba(139,92,246,.08';

function restyle(a){
 if(a.classList.contains('gl-spcta'))return;
 a.classList.add('gl-spcta');
 a.removeAttribute('style');
 a.removeAttribute('onmouseover');
 a.removeAttribute('onmouseout');
 var wrap=a.parentElement;
 if(wrap&&wrap.tagName==='DIV'&&wrap.children.length===1){
  wrap.classList.add('gl-spcta-wrap');
  wrap.removeAttribute('style');
 }
}

function scan(){
 var anchors=document.querySelectorAll('a[data-link]:not(.gl-spcta)');
 for(var i=0;i<anchors.length;i++){
  var a=anchors[i];
  var s=a.getAttribute('style')||'';
  if(s.indexOf(SIG)!==-1)restyle(a);
 }
}

function isFeedish(){
 var p=location.pathname;
 return p==='/feed'||p==='/dashboard'||p.indexOf('/spaces')===0||p.indexOf('/community')===0;
}

/* Interval-Scan mit Guards — bewusst KEIN body-weiter MutationObserver */
setInterval(function(){if(isFeedish())scan();},1200);
if(isFeedish())setTimeout(scan,600);
})();
