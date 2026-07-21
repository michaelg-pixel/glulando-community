/**
 * community-countdown-post.js v1.6
 * v1.6: + SPACES-SUPPORT — Widget rendert jetzt auch auf /spaces* und
 *       /admin/spaces (vorher NUR /feed + /dashboard -> Kampagnen-Countdown
 *       war in der Spaces-Ansicht unsichtbar, obwohl in metadata vorhanden).
 * v1.5: TIMEZONE-FIX — countdown_target + countdown_cta_expires werden jetzt
 *       als UTC geparst (parseUtc: 'Y-m-d H:i:s' -> +'Z'). Die DB speichert
 *       UTC (ScheduledPostController v3.2 / Campaign v1.5), der Browser
 *       parste den String aber als Lokalzeit -> Countdown endete in CEST
 *       2h zu frueh. Gleiches Muster wie community-counter-render.js.
 * v1.4: + countdown_banner_color (green|blue|purple|red|orange|dark) für CTA-Banner-Gradient
 * v1.3: CTA button expires at countdown_cta_expires, shows expired_text after
 * v1.2: countdown disappears at zero, only CTA link remains
 */
(function(){
'use strict';

var countdowns=null,timers=[];

/* Banner-Farben (CTA-Banner nach Ablauf) */
var BG={
 green:  ['#059669','#10b981'],
 blue:   ['#1d4ed8','#3b82f6'],
 purple: ['#7c3aed','#a855f7'],
 red:    ['#dc2626','#ef4444'],
 orange: ['#ea580c','#f97316'],
 dark:   ['#1e293b','#475569']
};
function gradient(c){var p=BG[c]||BG.green;return 'linear-gradient(135deg,'+p[0]+','+p[1]+')';}
function ctaTextColor(c){var p=BG[c]||BG.green;return p[0];}

/* v1.6: Widget-Routen — Feed, Dashboard UND Spaces */
function isCdPage(){
 var p=location.pathname;
 return p==='/feed'||p==='/dashboard'||p.indexOf('/spaces')===0||p.indexOf('/admin/spaces')===0;
}

/* v1.5: DB-Strings sind UTC — ohne Offset/Z als UTC interpretieren */
function parseUtc(s){
 if(!s)return 0;
 var d=String(s);
 if(d.length>=19&&!d.endsWith('Z')&&!/[+-]\d{2}:\d{2}$/.test(d))d=d.replace(' ','T')+'Z';
 var t=new Date(d).getTime();
 return isNaN(t)?0:t;
}

async function loadCountdowns(){
 try{var res=await API.get('/community/countdown-posts');countdowns=res?.countdowns||[];}
 catch(e){countdowns=[];}
}

function injectCountdowns(){
 if(!countdowns||!countdowns.length)return;
 document.querySelectorAll('[data-post-id]').forEach(function(postEl){
  if(postEl.querySelector('.cd-countdown-widget'))return;
  var postId=postEl.dataset.postId;if(!postId)return;
  var cd=countdowns.find(function(c){return String(c.post_id)===String(postId);});
  if(!cd)return;

  var div=document.createElement('div');
  div.className='cd-countdown-widget';
  div.style.cssText='margin:10px 12px 6px;padding:16px;background:linear-gradient(135deg,#0f172a,#1e293b);border-radius:14px;text-align:center;position:relative;overflow:hidden';
  div.innerHTML=
   '<div style="position:absolute;top:-30px;left:50%;transform:translateX(-50%);width:200px;height:60px;background:radial-gradient(ellipse,rgba(16,185,129,.25),transparent);pointer-events:none"></div>'+
   '<div class="cd-inner" style="position:relative;z-index:1">'+
    '<div style="font-size:20px;margin-bottom:2px">'+(cd.countdown_emoji||'\ud83d\ude80')+'</div>'+
    '<div style="font-size:13px;font-weight:700;color:#e2e8f0;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">'+esc(cd.countdown_label||'Launch Countdown')+'</div>'+
    '<div class="cd-boxes" style="display:flex;justify-content:center;gap:8px;margin-bottom:8px"></div>'+
    '<div class="cd-date" style="font-size:12px;color:#94a3b8;font-weight:500"></div>'+
   '</div>';

  var content=postEl.querySelector('.post-content,.wfc-body');
  if(content)content.parentElement.insertBefore(div,content.nextSibling);
  else postEl.appendChild(div);

  startTimer(div,cd);
 });
}

function box(val,label){
 return '<div style="background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);border-radius:10px;padding:8px 10px;min-width:56px"><div style="font-size:22px;font-weight:800;color:#fff;font-variant-numeric:tabular-nums">'+val+'</div><div style="font-size:10px;color:#cbd5e1;text-transform:uppercase;letter-spacing:.5px;margin-top:2px">'+label+'</div></div>';
}

function startTimer(widget,cd){
 var inner=widget.querySelector('.cd-inner');
 var boxesEl=widget.querySelector('.cd-boxes');
 var dateEl=widget.querySelector('.cd-date');
 /* v1.5: UTC-Parse statt new Date(rawString) */
 var endMs=parseUtc(cd.countdown_target);
 var ctaUrl=cd.countdown_url||'';
 var ctaExpMs=cd.countdown_cta_expires?parseUtc(cd.countdown_cta_expires):0;
 var expText=cd.countdown_expired_text||'Dieses Angebot ist nicht mehr verf\u00fcgbar.';
 var bannerBg=gradient(cd.countdown_banner_color);
 var ctaTxt=ctaTextColor(cd.countdown_banner_color);
 var done=false;

 dateEl.textContent=new Date(endMs).toLocaleDateString('de-DE',{day:'2-digit',month:'long',year:'numeric',hour:'2-digit',minute:'2-digit'})+' Uhr';

 function update(){
  if(done)return;
  var now=Date.now();
  var diff=Math.max(0,endMs-now);

  if(diff<=0){
   done=true;
   if(ctaExpMs&&now>ctaExpMs){
    widget.style.cssText='margin:10px 12px 6px;padding:16px;background:linear-gradient(135deg,#1e293b,#334155);border-radius:14px;text-align:center';
    inner.innerHTML='<div style="font-size:24px;margin-bottom:6px">\uD83D\uDD12</div><div style="font-size:14px;color:#94a3b8;font-weight:500">'+esc(expText)+'</div>';
   } else if(ctaUrl){
    widget.style.cssText='margin:10px 12px 6px;padding:16px 20px;background:'+bannerBg+';border-radius:14px;text-align:center';
    var ctaExpInfo=ctaExpMs?'<div style="font-size:11px;color:rgba(255,255,255,.7);margin-top:8px">\u23f0 Angebot endet '+new Date(ctaExpMs).toLocaleDateString('de-DE',{day:'2-digit',month:'long',hour:'2-digit',minute:'2-digit'})+' Uhr</div>':'';
    inner.innerHTML=
     '<div style="font-size:24px;margin-bottom:6px">\ud83c\udf89</div>'+
     '<div style="font-size:15px;font-weight:700;color:#fff;margin-bottom:12px">Es ist soweit!</div>'+
     '<a href="'+esc(ctaUrl)+'" target="_blank" rel="noopener" style="display:inline-block;padding:12px 28px;background:#fff;color:'+ctaTxt+';border-radius:10px;text-decoration:none;font-weight:700;font-size:15px;box-shadow:0 4px 12px rgba(0,0,0,.15);transition:transform .15s" onmouseover="this.style.transform=\'scale(1.05)\'" onmouseout="this.style.transform=\'scale(1)\'">\ud83d\ude80 Jetzt sichern</a>'+
     ctaExpInfo;
    if(ctaExpMs){
     var ctaIv=setInterval(function(){
      if(Date.now()>ctaExpMs){
       clearInterval(ctaIv);
       widget.style.cssText='margin:10px 12px 6px;padding:16px;background:linear-gradient(135deg,#1e293b,#334155);border-radius:14px;text-align:center';
       inner.innerHTML='<div style="font-size:24px;margin-bottom:6px">\uD83D\uDD12</div><div style="font-size:14px;color:#94a3b8;font-weight:500">'+esc(expText)+'</div>';
      }
     },5000);
     timers.push(ctaIv);
    }
   } else {
    widget.style.cssText='margin:10px 12px 6px;padding:16px;background:'+bannerBg+';border-radius:14px;text-align:center';
    inner.innerHTML='<div style="font-size:24px">\ud83c\udf89</div><div style="font-size:16px;font-weight:700;color:#fff;margin-top:6px">Es ist soweit!</div>';
   }
   return;
  }

  var d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);
  boxesEl.innerHTML=box(pad(d),'Tage')+box(pad(h),'Std')+box(pad(m),'Min')+box(pad(s),'Sek');
  if(diff<86400000)widget.style.background='linear-gradient(135deg,#450a0a,#7f1d1d)';
  else if(diff<259200000)widget.style.background='linear-gradient(135deg,#1c1917,#451a03)';
 }
 update();timers.push(setInterval(update,1000));
}

function pad(n){return n<10?'0'+n:''+n;}
function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}

async function init(){
 await loadCountdowns();if(!countdowns.length)return;
 injectCountdowns();
 if(!window._cdObs){window._cdObs=new MutationObserver(function(){injectCountdowns();});window._cdObs.observe(document.body,{childList:true,subtree:true});}
}

window.reinitCountdowns=function(){
 timers.forEach(clearInterval);timers=[];
 document.querySelectorAll('.cd-countdown-widget').forEach(function(w){w.remove();});
 setTimeout(init,500);
};

var lastPath='';
setInterval(function(){var p=location.pathname;if(p===lastPath)return;lastPath=p;timers.forEach(clearInterval);timers=[];if(isCdPage())setTimeout(init,600);},400);
if(isCdPage())setTimeout(init,800);

})();
