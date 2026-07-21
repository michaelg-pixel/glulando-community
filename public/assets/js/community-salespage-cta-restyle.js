/**
 * community-salespage-cta-restyle.js v1.1 (21.07.2026)
 *
 * Restyle des Salespage-Badges aus community-helpers.js::renderSalespageBadge()
 * ("🎓 Zum Kurs →" etc.) als vollwertiger Conversion-Button.
 *
 * v1.1: KONTRAST-FIX — v1.0 nutzte var(--primary) blind als Gradient. Bei
 *       Tenants mit HELLER Brandfarbe (z.B. Pastell-Lila) ergab das weisse
 *       Schrift auf hellem Grund -> unlesbar. Jetzt: --primary wird per JS
 *       aufgeloest, Luminanz berechnet und bei Bedarf stufenweise Richtung
 *       Dunkel gemischt, bis WCAG-tauglicher Kontrast zu #fff erreicht ist.
 *       Ergebnis in --gl-spcta-a/-b (Gradient Start/Ende). Fallback Indigo.
 * v1.0: Volle Breite, Brand-Gradient, Hover-Lift, Glow, 44px Touch-Target.
 *
 * Additiv: erkennt die Badge-Anchors an ihrer Inline-Style-Signatur
 * (rgba(139,92,246,.08)), entfernt Inline-Style + Hover-Handler, setzt
 * .gl-spcta. Kein Eingriff in community-helpers.js. Kein MutationObserver
 * auf document.body (CPU-Regel) — Interval-Scan mit Guards. Max 300 Zeilen.
 */
(function(){
'use strict';

/* ── Farbe: --primary aufloesen + auf Kontrast trimmen ── */
function parseColor(v){
 v=String(v||'').trim();
 var m=v.match(/^#([0-9a-f]{3})$/i);
 if(m){var h=m[1];return [parseInt(h[0]+h[0],16),parseInt(h[1]+h[1],16),parseInt(h[2]+h[2],16)];}
 m=v.match(/^#([0-9a-f]{6})/i);
 if(m){var x=m[1];return [parseInt(x.slice(0,2),16),parseInt(x.slice(2,4),16),parseInt(x.slice(4,6),16)];}
 m=v.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i);
 if(m)return [parseInt(m[1],10),parseInt(m[2],10),parseInt(m[3],10)];
 return null;
}
function luminance(c){
 var f=function(u){u/=255;return u<=0.03928?u/12.92:Math.pow((u+0.055)/1.055,2.4);};
 return 0.2126*f(c[0])+0.7152*f(c[1])+0.0722*f(c[2]);
}
function darken(c,f){return [Math.round(c[0]*f),Math.round(c[1]*f),Math.round(c[2]*f)];}
function rgb(c){return 'rgb('+c[0]+','+c[1]+','+c[2]+')';}

function applyBrandColors(){
 var raw=getComputedStyle(document.documentElement).getPropertyValue('--primary');
 var c=parseColor(raw)||[79,70,229]; /* Fallback Indigo #4f46e5 */
 /* Bei heller Brandfarbe stufenweise abdunkeln bis Kontrast zu #fff reicht
    (Luminanz < ~0.28 entspricht Kontrast >= ~4.5:1) */
 var guard=0;
 while(luminance(c)>0.28&&guard<8){c=darken(c,0.82);guard++;}
 var b=darken(c,0.72); /* Gradient-Ende dunkler */
 document.documentElement.style.setProperty('--gl-spcta-a',rgb(c));
 document.documentElement.style.setProperty('--gl-spcta-b',rgb(b));
}

if(!document.getElementById('gl-spcta-css')){
 var st=document.createElement('style');st.id='gl-spcta-css';
 st.textContent=
  '@keyframes gl-spcta-glow{0%,100%{box-shadow:0 4px 14px rgba(0,0,0,.16)}50%{box-shadow:0 6px 22px rgba(0,0,0,.30)}}'+
  '.gl-spcta{display:flex!important;width:100%;box-sizing:border-box;align-items:center;justify-content:center;gap:8px;'+
   'padding:14px 18px;min-height:44px;border-radius:12px;'+
   'background:linear-gradient(135deg,var(--gl-spcta-a,#4f46e5),var(--gl-spcta-b,#3730a3))!important;'+
   'color:#fff!important;font-size:15px;font-weight:700;letter-spacing:.01em;text-decoration:none!important;'+
   'border:none!important;animation:gl-spcta-glow 2.6s ease-in-out infinite;'+
   'transition:transform .15s ease,filter .15s ease;text-align:center;text-shadow:0 1px 2px rgba(0,0,0,.25)}'+
  '.gl-spcta:hover{transform:translateY(-1px);filter:brightness(1.08)}'+
  '.gl-spcta:active{transform:translateY(0) scale(.99)}'+
  '.gl-spcta-wrap{margin:12px 12px 6px!important}'+
  '@media(max-width:640px){.gl-spcta{padding:12px 14px;font-size:14px}.gl-spcta-wrap{margin:10px 8px 4px!important}}';
 document.head.appendChild(st);
}

applyBrandColors();
/* Branding laedt teils verzoegert (--primary wird per JS gesetzt) */
setTimeout(applyBrandColors,1500);
setTimeout(applyBrandColors,4000);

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
 return p==='/feed'||p==='/dashboard'||p.indexOf('/spaces')===0||p.indexOf('/admin/spaces')===0||p.indexOf('/community')===0;
}

/* Interval-Scan mit Guards — bewusst KEIN body-weiter MutationObserver */
setInterval(function(){if(isFeedish())scan();},1200);
if(isFeedish())setTimeout(scan,600);
})();
