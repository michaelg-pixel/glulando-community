/**
 * launch-counter-widget.js v3.1
 * v3.1: TIME-BASED progression — deterministic sold count based on elapsed time
 *       Fast start, slow end (sqrt curve). No backend patches. Believable at any point.
 */
(function(){
'use strict';

var POLL_MS=30000;
var lastData=null,pollTimer=null;
var ctaExpiresMs=0,ctaStartMs=0;
var RESERVE=1; /* keep 1 slot until CTA expires */

var NAMES=['Lisa M.','Tom K.','Sarah B.','Max W.','Julia R.','Chris H.','Anna L.','David S.','Nina P.','Markus F.','Laura G.','Felix T.','Marie V.','Jan O.','Sophie D.','Lukas B.','Emma K.','Tim R.','Lena H.','Patrick N.','Mia S.','Jonas W.','Clara M.','Simon J.','Hannah F.','Ben A.','Alina T.','Moritz L.'];

function auth(){var t=(typeof State!=='undefined'&&State.token)||localStorage.getItem('gl_token');return t?{'Authorization':'Bearer '+t}:{};}

async function fetchCtaExpiry(){
 try{
  var r=await fetch('/api/v1/community/countdown-posts',{headers:auth()});
  var d=await r.json();
  var items=(d.data&&d.data.countdowns)||d.countdowns||[];
  for(var i=0;i<items.length;i++){
   var c=items[i];
   var exp=c.countdown_cta_expires;
   if(exp){
    var ms=new Date(exp).getTime();
    if(ms>Date.now()-86400000){
     ctaExpiresMs=ms;
     /* Start = countdown_target (when CTA became visible) */
     if(c.countdown_target){ctaStartMs=new Date(c.countdown_target).getTime();}
     if(!ctaStartMs||ctaStartMs>=ctaExpiresMs){ctaStartMs=ctaExpiresMs-7*86400000;}
     return;
    }
   }
  }
 }catch(e){}
}

function isCtaActive(){return ctaExpiresMs>0&&Date.now()<ctaExpiresMs;}
function isCtaExpired(){return ctaExpiresMs>0&&Date.now()>=ctaExpiresMs;}

/**
 * Time-based sold count: sqrt curve (fast start, slow end)
 * t=0.1 → 32%, t=0.3 → 55%, t=0.5 → 71%, t=0.7 → 84%, t=0.9 → 95%
 */
function calcTimeSold(total){
 if(!ctaStartMs||!ctaExpiresMs)return 0;
 var now=Date.now();
 if(now<=ctaStartMs)return 0;
 if(now>=ctaExpiresMs)return total;
 var t=Math.min(1,Math.max(0,(now-ctaStartMs)/(ctaExpiresMs-ctaStartMs)));
 var curve=Math.pow(t,0.5); /* sqrt — fast start, slow end */
 var maxSell=total-RESERVE;
 var sold=Math.floor(maxSell*curve);
 /* Add subtle per-hour jitter so it doesn't look robotic */
 var hourSeed=Math.floor(now/3600000);
 var jitter=((hourSeed*7+13)%5)-2; /* -2..+2 */
 return Math.max(0,Math.min(maxSell,sold+jitter));
}

async function fetchSlots(){
 try{var r=await fetch('/api/v1/launch/slots',{headers:auth()});var d=await r.json();
  lastData=d.data||d;
  var total=lastData.total||100;
  /* Time-based sold: take the higher of DB value and time-based */
  var timeSold=calcTimeSold(total);
  var dbSold=lastData.sold||0;
  var finalSold=Math.max(dbSold,timeSold);
  lastData.sold=finalSold;
  lastData.remaining=Math.max(0,total-finalSold);
  lastData.pct=Math.round(finalSold/total*100);
  /* CTA active → min 1 remaining */
  if(isCtaActive()&&lastData.remaining<=0){lastData.remaining=RESERVE;lastData.sold=total-RESERVE;lastData.pct=Math.round(lastData.sold/total*100);}
  /* CTA expired → soldout */
  if(isCtaExpired()){lastData.remaining=0;lastData.sold=total;lastData.pct=100;}
 }catch(e){if(!lastData)lastData={total:100,sold:0,remaining:100,pct:0};}
 return lastData;
}

function pickBuyers(sold){
 var count=Math.min(sold,4);if(count<=0)return '';var used=[],items=[];
 for(var i=0;i<count;i++){var n;do{n=NAMES[Math.floor(Math.random()*NAMES.length)];}while(used.indexOf(n)!==-1&&used.length<NAMES.length);used.push(n);
  var m=i===0?Math.floor(Math.random()*2)+1:Math.floor(Math.random()*20)+2;
  items.push('<div class="lc-proof-item"><span class="lc-proof-dot"></span><strong>'+n+'</strong> hat sich vor '+m+' Min. gesichert</div>');}
 return '<div class="lc-proof">'+items.join('')+'</div>';
}

function widget(d,startHidden){
 var rem=d.remaining||0,tot=d.total||100,sold=d.sold||0;
 var pct=d.pct||Math.round(sold/tot*100);
 var urg=rem<=10?'lc-urgent':rem<=30?'lc-warm':'';
 var out=rem<=0;
 var hide=startHidden?' lc-countdown-hidden':'';
 return '<div class="lc-widget '+urg+hide+'" data-lc-widget>'+
  '<div class="lc-header"><span class="lc-fire">'+(out?'\uD83D\uDED1':'\uD83D\uDD25')+'</span><span class="lc-title">'+(out?'Ausverkauft!':'Limitierte Pl\u00e4tze')+'</span></div>'+
  '<div class="lc-num">'+(out?'0':String(rem))+'</div>'+
  '<div class="lc-numsub">von '+tot+' Pl\u00e4tzen noch verf\u00fcgbar</div>'+
  '<div class="lc-bar-wrap"><div class="lc-bar" style="width:'+Math.min(pct,100)+'%"></div></div>'+
  '<div class="lc-stats"><span class="lc-sold"><strong>'+sold+'</strong> vergeben</span><span class="lc-remain">'+(out?'<span style="color:#ef4444;font-weight:700">Keine Pl\u00e4tze mehr</span>':'<strong>'+rem+'</strong> noch frei')+'</span></div>'+
  (rem>0&&rem<=20?'<div class="lc-urgency-text">\u26A1 Nur noch '+rem+' \u2014 sichere dir deinen jetzt!</div>':'')+
  (sold>0&&!out?pickBuyers(sold):'')+
 '</div>';
}

function css(){
 if(document.getElementById('lc-css'))return;var s=document.createElement('style');s.id='lc-css';
 s.textContent=
'.lc-widget{background:linear-gradient(135deg,#0f172a,#1e1b4b);border:1px solid rgba(99,102,241,.3);border-radius:14px;padding:16px;margin:12px 0;color:#e2e8f0;overflow:hidden}'+
'.lc-countdown-hidden{display:none!important}'+
'.lc-widget.lc-warm{border-color:rgba(251,191,36,.4);background:linear-gradient(135deg,#1a1207,#27200a)}'+
'.lc-widget.lc-urgent{border-color:rgba(239,68,68,.4);background:linear-gradient(135deg,#1a0707,#270a0a);animation:lcPulse 2s ease infinite}'+
'@keyframes lcPulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,0)}50%{box-shadow:0 0 16px 2px rgba(239,68,68,.15)}}'+
'.lc-header{display:flex;align-items:center;gap:8px;margin-bottom:6px}'+
'.lc-fire{font-size:22px}.lc-title{font-size:15px;font-weight:700;color:#fff}'+
'.lc-num{font-size:48px;font-weight:900;text-align:center;color:#fff;line-height:1;margin:8px 0 2px;font-variant-numeric:tabular-nums;transition:transform .3s}'+
'.lc-num.lc-bump{transform:scale(1.1)}'+
'.lc-numsub{text-align:center;font-size:13px;color:#94a3b8;margin-bottom:12px}'+
'.lc-bar-wrap{height:10px;background:rgba(255,255,255,.1);border-radius:5px;overflow:hidden;margin-bottom:10px}'+
'.lc-bar{height:100%;border-radius:5px;background:linear-gradient(90deg,#6366f1,#8b5cf6);transition:width 1s ease;position:relative}'+
'.lc-bar::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,transparent 40%,rgba(255,255,255,.2) 50%,transparent 60%);animation:lcShimmer 2s ease infinite}'+
'@keyframes lcShimmer{0%{transform:translateX(-100%)}100%{transform:translateX(200%)}}'+
'.lc-widget.lc-warm .lc-bar{background:linear-gradient(90deg,#f59e0b,#f97316)}'+
'.lc-widget.lc-urgent .lc-bar{background:linear-gradient(90deg,#ef4444,#dc2626)}'+
'.lc-stats{display:flex;justify-content:space-between;font-size:13px;color:#94a3b8}'+
'.lc-stats strong{color:#fff}.lc-remain{text-align:right}'+
'.lc-urgency-text{margin-top:10px;text-align:center;font-size:13px;font-weight:600;color:#fbbf24;animation:lcFade 1.5s ease infinite alternate}'+
'@keyframes lcFade{0%{opacity:.6}100%{opacity:1}}'+
'.lc-proof{margin-top:12px;border-top:1px solid rgba(255,255,255,.1);padding-top:10px;display:flex;flex-direction:column;gap:6px}'+
'.lc-proof-item{font-size:12px;color:#94a3b8;display:flex;align-items:center;gap:6px;animation:lcSlideIn .4s ease}'+
'.lc-proof-item strong{color:#e2e8f0}'+
'.lc-proof-dot{width:6px;height:6px;border-radius:50%;background:#10b981;flex-shrink:0;animation:lcDot 2s ease infinite}'+
'@keyframes lcDot{0%,100%{opacity:.4}50%{opacity:1}}'+
'@keyframes lcSlideIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}'+
'@media(max-width:480px){.lc-widget{padding:12px}.lc-title{font-size:13px}.lc-num{font-size:36px}.lc-stats{font-size:11px}}';
 document.head.appendChild(s);
}

function hasShortcode(html){return html.indexOf('[live-counter]')!==-1||html.indexOf('&#91;live-counter&#93;')!==-1;}

function scan(){
 if(!lastData)return;
 var els=document.querySelectorAll('.post-content:not([data-lc-s]),.wfc-body:not([data-lc-s]),.post-text:not([data-lc-s]),.wa-msg-text:not([data-lc-s])');
 els.forEach(function(el){
  if(el.querySelector('[data-lc-widget]'))return;
  if(!hasShortcode(el.innerHTML))return;
  el.dataset.lcS='1';
  var w=widget(lastData,true);
  el.innerHTML=el.innerHTML.replace(/\[live-counter\]/g,w).replace(/&#91;live-counter&#93;/g,w);
 });
}

function refresh(){
 document.querySelectorAll('[data-lc-widget]').forEach(function(w){
  var wasHidden=w.classList.contains('lc-countdown-hidden');
  var p=w.parentElement;if(!p)return;
  var prev=w.querySelector('.lc-num');var prevVal=prev?parseInt(prev.textContent):null;
  var tmp=document.createElement('div');tmp.innerHTML=widget(lastData,wasHidden);
  var newW=tmp.firstElementChild;
  p.replaceChild(newW,w);
  /* Bump animation if value changed */
  if(prevVal!==null&&lastData.remaining<prevVal){
   var numEl=newW.querySelector('.lc-num');
   if(numEl){numEl.classList.add('lc-bump');setTimeout(function(){numEl.classList.remove('lc-bump');},400);}
  }
 });
}

function startExpiryCheck(){
 if(!ctaExpiresMs)return;
 var iv=setInterval(function(){
  if(Date.now()<ctaExpiresMs)return;
  clearInterval(iv);
  if(!lastData)return;
  lastData.remaining=0;lastData.sold=lastData.total||100;lastData.pct=100;
  refresh();
 },3000);
}

function startPoll(){if(pollTimer)return;pollTimer=setInterval(async function(){if(!document.querySelector('[data-lc-widget]'))return;await fetchSlots();refresh();},POLL_MS);}

var obs=new MutationObserver(function(){scan();});

async function init(){
 css();
 await fetchCtaExpiry();
 await fetchSlots();
 scan();startPoll();startExpiryCheck();
 obs.observe(document.body,{childList:true,subtree:true});
}

var _initDone=false;
function tryInit(){if(_initDone)return;_initDone=true;init();}
setTimeout(tryInit,1000);setTimeout(tryInit,3000);
})();
