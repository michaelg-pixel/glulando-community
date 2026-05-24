/**
 * member-wa-spaces-strip.js v2.0
 * v2.0: Strip OBEN im .wa-list verankert (zwischen Filter + Items) statt fixed unten.
 *       Behebt Overlap mit Plus-Menue ("Neue Gruppe"/"Neuer Beitrag") auf Mobile.
 * v1.1: Hash-Check, Click-Retry-Loop, Resize-Refresh
 * Mobile-only: Horizontale Spaces-Bar. Tap = Section 'channels' + Item-Click.
 * Sichtbar nur auf /dashboard, wenn Spaces vorhanden und kein Chat/Space-Feed offen.
 */
(function(){
'use strict';
if(typeof API==='undefined'||typeof Router==='undefined') return;

var BAR='wa-spaces-strip', POLL=1500, COOL=20000;
var TS=0, CACHE=[], LAST_W=null, LAST_HASH='';

function isMobile(){return window.innerWidth<=768;}
function onDash(){return location.pathname==='/dashboard';}
function getWid(){try{return localStorage.getItem('gl_last_community')||null;}catch(e){return null;}}
function ctOpen(){return !!document.querySelector('.wa-shell.wa-show-ct');}
function isSuper(){return typeof State!=='undefined'&&State.user&&State.user.role==='superadmin';}

function injectCSS(){
 if(document.getElementById('wa-strip-css')) return;
 var s=document.createElement('style');s.id='wa-strip-css';
 s.textContent=[
  '@media(max-width:768px){',
  '#'+BAR+'{display:none;background:#fff;border-bottom:1px solid #e9edef;padding:8px 8px 6px;overflow-x:auto;overflow-y:hidden;-webkit-overflow-scrolling:touch;scrollbar-width:none;scroll-snap-type:x proximity;flex-shrink:0}',
  '#'+BAR+'::-webkit-scrollbar{display:none}',
  '#'+BAR+'.show{display:flex;gap:4px}',
  '.wa-strip-it{flex:0 0 auto;display:flex;flex-direction:column;align-items:center;gap:3px;width:62px;cursor:pointer;scroll-snap-align:start;-webkit-tap-highlight-color:transparent;padding:2px 0}',
  '.wa-strip-av{width:46px;height:46px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:20px;background:#f0f2f5;overflow:hidden;border:2px solid transparent;transition:border-color .15s;flex-shrink:0}',
  '.wa-strip-av img{width:100%;height:100%;object-fit:cover;border-radius:12px}',
  '.wa-strip-it.active .wa-strip-av{border-color:#00a884}',
  '.wa-strip-nm{font-size:11px;color:#54656f;text-align:center;width:62px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.2}',
  '.wa-strip-it.active .wa-strip-nm{color:#00a884;font-weight:600}',
  '}',
  '@media(min-width:769px){#'+BAR+'{display:none!important}}'
 ].join('');
 document.head.appendChild(s);
}

/* Strip OBEN im List-Panel verankern: in .wa-list, direkt vor #wa-items. */
function ensureBar(){
 var b=document.getElementById(BAR);
 var list=document.querySelector('.wa-list');
 var items=document.getElementById('wa-items');
 if(!list||!items){ if(b) b.remove(); return null; }
 if(b){
  /* falls noch nicht (oder falsch) platziert → korrekt vor #wa-items einhaengen */
  if(b.parentNode!==list || b.nextSibling!==items){ list.insertBefore(b,items); }
  return b;
 }
 b=document.createElement('div');b.id=BAR;
 list.insertBefore(b,items);
 return b;
}

async function fetchSpaces(force){
 var now=Date.now(),wid=getWid();
 if(wid!==LAST_W){TS=0;LAST_W=wid;LAST_HASH='';}
 if(!force && now-TS<COOL && CACHE.length) return CACHE;
 TS=now;
 try{
  var url=wid?'/spaces?webapp_id='+wid:'/spaces';
  var r=await API.get(url);
  CACHE=(r&&r.spaces)?r.spaces:[];
 }catch(e){CACHE=[];}
 return CACHE;
}

function esc(s){
 if(s==null) return '';
 return String(s).replace(/[&<>"']/g,function(c){
  return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
 });
}
function decodeIcon(s){
 var d=document.createElement('div');d.innerHTML=String(s||'&#128172;');
 return d.textContent||'?';
}

function hide(bar){
 if(bar) bar.classList.remove('show');
 LAST_HASH='';
}

function buildHash(){
 var path=location.pathname;
 return path+'|'+CACHE.map(function(s){
  return s.id+':'+(s.name||'')+':'+(s.image_url||'')+':'+(s.icon||'')+':'+(s.has_access?1:0);
 }).join(',');
}

function gotoSpace(sid){
 try{
  if(typeof WaDash!=='undefined'&&WaDash.switchSection){
   WaDash.switchSection('channels');
   var tries=0;
   var t=setInterval(function(){
    tries++;
    var item=document.querySelector('.wa-it[data-id="sp-'+sid+'"]');
    if(item){clearInterval(t);item.click();}
    else if(tries>15){clearInterval(t);}
   },150);
   return;
  }
 }catch(e){}
 Router.navigate('/spaces/'+sid);
}

function render(){
 var bar=ensureBar();
 if(!bar) return;
 if(!isMobile()||!onDash()||ctOpen()||isSuper()||!CACHE.length){
  hide(bar);return;
 }
 /* Hash-Check: nur neu rendern wenn sich was \u00e4ndert (Scroll-Position bleibt) */
 var newHash=buildHash();
 if(newHash===LAST_HASH && bar.classList.contains('show')) return;
 LAST_HASH=newHash;

 var path=location.pathname;
 var html=CACHE.map(function(s){
  var locked=!s.has_access&&s.access_type!=='free';
  var name=s.name||'Space';
  var ic=s.image_url
   ?'<img src="'+esc(s.image_url)+'" alt="">'
   :decodeIcon(s.icon);
  var col=s.color||'#6366F1';
  var act=path==='/spaces/'+s.id?' active':'';
  return '<div class="wa-strip-it'+act+'" data-sid="'+s.id+'" title="'+esc(name)+'">'
       +'<div class="wa-strip-av" style="background:'+col+'15;color:'+col+'">'+ic+'</div>'
       +'<div class="wa-strip-nm">'+(locked?'\uD83D\uDD12 ':'')+esc(name)+'</div>'
       +'</div>';
 }).join('');
 bar.innerHTML=html;
 bar.classList.add('show');
 bar.querySelectorAll('.wa-strip-it').forEach(function(el){
  el.addEventListener('click',function(){
   var sid=el.dataset.sid;if(!sid) return;
   gotoSpace(sid);
  });
 });
}

async function refresh(force){
 if(!isMobile()||!onDash()||isSuper()){ hide(document.getElementById(BAR)); return; }
 await fetchSpaces(force);
 render();
}

injectCSS();

setInterval(function(){
 if(typeof State==='undefined'||!State.user) return;
 var wid=getWid();
 var force=wid!==LAST_W;
 refresh(force);
},POLL);

/* Resize: sofort reagieren statt auf n\u00e4chsten Polling-Tick warten */
var _rsT=null;
window.addEventListener('resize',function(){
 if(_rsT) clearTimeout(_rsT);
 _rsT=setTimeout(function(){ refresh(false); },200);
});

window.refreshSpacesStrip=function(){LAST_HASH='';refresh(true);};

})();
