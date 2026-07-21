/**
 * community-salespage-cta-restyle.js v1.3 (21.07.2026)
 *
 * Restyle der Feed-CTA-Buttons ("🎓 Zum Kurs →" etc.) als vollwertige,
 * lesbare Conversion-Buttons.
 *
 * v1.3: SPEZIFITAETS-FIX — v1.2 setzte die Klasse .gl-spcta korrekt, aber
 *       eine spaeter geladene Fremd-Regel (Gradient rgba(59,130,246,.16)…
 *       rgba(139,92,246,.22) mit !important) ueberschrieb meinen Hintergrund
 *       trotz !important, weil sie SPAETER im <head> steht. Fixes:
 *       - Selektor-Spezifitaet massiv erhoeht: html body a.gl-spcta.gl-spcta
 *         (schlaegt jede einfache Klassenregel, auch mit !important).
 *       - <style> wird bei jedem Scan ans ENDE des <head> verschoben, damit
 *         bei Gleichstand meine Regel gewinnt.
 *       - Zusaetzlich hartes Inline-Style-Override direkt am Element (setProperty
 *         mit 'important') als Guertel-und-Hosentraeger.
 * v1.2: + [button:]-Token-Anchors. v1.1: Kontrast-Fix (Luminanz). v1.0: Basis.
 *
 * Additiv, gl- Prefix, mobil optimiert. Kein body-weiter MutationObserver
 * (CPU-Regel) — Interval-Scan mit Guards. Max 300 Zeilen.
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

var _colA='rgb(79,70,229)',_colB='rgb(55,48,163)';
function computeBrandColors(){
 var raw=getComputedStyle(document.documentElement).getPropertyValue('--primary');
 var c=parseColor(raw)||[79,70,229];
 var guard=0;
 while(luminance(c)>0.28&&guard<8){c=darken(c,0.82);guard++;}
 _colA=rgb(c);_colB=rgb(darken(c,0.72));
 document.documentElement.style.setProperty('--gl-spcta-a',_colA);
 document.documentElement.style.setProperty('--gl-spcta-b',_colB);
}

function ensureStyle(){
 var st=document.getElementById('gl-spcta-css');
 if(!st){
  st=document.createElement('style');st.id='gl-spcta-css';
  st.textContent=
   '@keyframes gl-spcta-glow{0%,100%{box-shadow:0 4px 14px rgba(0,0,0,.16)}50%{box-shadow:0 6px 22px rgba(0,0,0,.30)}}'+
   /* v1.3: hohe Spezifitaet (html body + doppelte Klasse) schlaegt fremde !important-Klassenregeln */
   'html body a.gl-spcta.gl-spcta{display:flex!important;width:100%!important;box-sizing:border-box!important;'+
    'align-items:center!important;justify-content:center!important;gap:8px!important;'+
    'margin:10px 0 4px!important;padding:14px 18px!important;min-height:44px!important;border-radius:12px!important;'+
    'background:linear-gradient(135deg,var(--gl-spcta-a,#4f46e5),var(--gl-spcta-b,#3730a3))!important;'+
    'background-color:var(--gl-spcta-a,#4f46e5)!important;'+
    'color:#fff!important;font-size:15px!important;font-weight:700!important;letter-spacing:.01em!important;'+
    'text-decoration:none!important;border:none!important;animation:gl-spcta-glow 2.6s ease-in-out infinite!important;'+
    'transition:transform .15s ease,filter .15s ease!important;text-align:center!important;text-shadow:0 1px 2px rgba(0,0,0,.25)!important}'+
   'html body a.gl-spcta.gl-spcta:hover{transform:translateY(-1px)!important;filter:brightness(1.08)!important}'+
   'html body .gl-spcta-wrap{margin:12px 12px 6px!important}'+
   '@media(max-width:640px){html body a.gl-spcta.gl-spcta{padding:12px 14px!important;font-size:14px!important}html body .gl-spcta-wrap{margin:10px 8px 4px!important}}';
 }
 /* v1.3: ans ENDE des head schieben -> gewinnt bei Gleichstand-Spezifitaet */
 if(st.parentNode!==document.head||document.head.lastElementChild!==st){
  document.head.appendChild(st);
 }
}

computeBrandColors();
setTimeout(computeBrandColors,1500);
setTimeout(computeBrandColors,4000);

/* Signaturen der Ziel-Anchors */
var SIG_BADGE='rgba(139,92,246,.08';            /* renderSalespageBadge */
function isTokenBtn(s){                          /* [button:]-Token (renderContent) */
 return s.indexOf('background:var(--primary)')!==-1&&s.indexOf('padding:10px 20px')!==-1;
}
function isGradientCta(s){                        /* der tatsaechliche Feed-CTA (v1.3) */
 return s.indexOf('rgba(59,130,246')!==-1&&s.indexOf('rgba(139,92,246')!==-1;
}

function restyle(a,isBadge){
 if(!a.classList.contains('gl-spcta')){
  a.classList.add('gl-spcta');
  a.removeAttribute('onmouseover');
  a.removeAttribute('onmouseout');
  a.removeAttribute('style');
  if(isBadge){
   var wrap=a.parentElement;
   if(wrap&&wrap.tagName==='DIV'&&wrap.children.length===1){
    wrap.classList.add('gl-spcta-wrap');
    wrap.removeAttribute('style');
   }
  }
 }
 /* v1.3: Guertel-und-Hosentraeger — hartes Inline-Override (schlaegt ALLES) */
 a.style.setProperty('background','linear-gradient(135deg,'+_colA+','+_colB+')','important');
 a.style.setProperty('color','#fff','important');
}

function scan(){
 ensureStyle();
 var anchors=document.querySelectorAll('.wfc-card a, .feed-post a, .cf-card a, .post-content a[target="_blank"], .wfc-body a[target="_blank"], a[data-link]');
 for(var i=0;i<anchors.length;i++){
  var a=anchors[i];
  if(a.classList.contains('gl-spcta')){restyle(a,false);continue;} /* Farbe frisch halten falls Branding spaeter laedt */
  var s=a.getAttribute('style')||'';
  if(s.indexOf(SIG_BADGE)!==-1){restyle(a,true);}
  else if(isTokenBtn(s)){restyle(a,false);}
  else if(isGradientCta(s)){restyle(a,false);}
 }
}

function isFeedish(){
 var p=location.pathname;
 return p==='/feed'||p==='/dashboard'||p.indexOf('/spaces')===0||p.indexOf('/admin/spaces')===0||p.indexOf('/community')===0;
}

setInterval(function(){if(isFeedish())scan();},1200);
if(isFeedish())setTimeout(scan,600);
})();
