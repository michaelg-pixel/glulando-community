/**
 * member-wa-spaces-strip.js v2.2
 * v2.2: getWid() nimmt die in der Liste MARKIERTE Community (sonst erste joined, sonst gl_last_community).
 *       So zeigt der Strip immer Spaces — auch ohne vorher eine Community geoeffnet zu haben.
 * v2.1: decodeIcon mappt Lucide-Namen ("BookMarked","book"...) auf Emojis (Fix "kMar"-Anzeige). Fallback 📁.
 * v2.0: Strip OBEN im .wa-list verankert (zwischen Filter + Items) statt fixed unten.
 * v1.1: Hash-Check, Click-Retry-Loop, Resize-Refresh
 * Mobile-only: Horizontale Spaces-Bar. Tap = Section 'channels' + Item-Click.
 * Sichtbar nur auf /dashboard, wenn Spaces vorhanden und kein Chat/Space-Feed offen.
 */
(function(){
'use strict';
if(typeof API==='undefined'||typeof Router==='undefined') return;

var BAR='wa-spaces-strip', POLL=1500, COOL=20000;
var TS=0, CACHE=[], LAST_W=null, LAST_HASH='';

/* Lucide-Icon-Namen → Emoji (Spaces speichern teils Lucide-Namen statt Emojis) */
var LUCIDE={
 MessageCircle:'\uD83D\uDCAC',Megaphone:'\uD83D\uDCE2',Calendar:'\uD83D\uDCC5',
 GraduationCap:'\uD83C\uDF93',HelpCircle:'\u2753',BarChart3:'\uD83D\uDCCA',
 Image:'\uD83D\uDDBC\uFE0F',ShoppingBag:'\uD83D\uDECD\uFE0F',BookMarked:'\uD83D\uDCD1',
 Book:'\uD83D\uDCDA',book:'\uD83D\uDCDA',Users:'\uD83D\uDC65',Star:'\u2B50',
 Heart:'\u2764\uFE0F',Folder:'\uD83D\uDCC1',Bookmark:'\uD83D\uDD16',Pin:'\uD83D\uDCCC'
};

function isMobile(){return window.innerWidth<=768;}
function onDash(){return location.pathname==='/dashboard';}
/* Webapp-Kontext: markierte Community in der Liste > erste joined > zuletzt geoeffnete */
function getWid(){
 try{
  var act=document.querySelector('#wa-items .wa-it.active[data-id^="com-"]')
        ||document.querySelector('#wa-items .wa-com-joined[data-id^="com-"]')
        ||document.querySelector('#wa-items .wa-it[data-id^="com-"]');
  if(act&&act.dataset.id) return act.dataset.id.replace('com-','');
 }catch(e){}
 try{return localStorage.getItem('gl_last_community')||null;}catch(e){}
 return null;
}
function ctOpen(){return !!document.querySelector('.wa-shell.wa-show-ct');}
function isSuper(){return typeof State!=='undefined'&&State.user&&State.user.role==='superadmin';}

function injectCSS(){
 if(document.getElementById('wa-strip-css')) return;
 var s=document.createElement('style');s.id='wa-strip-css';
 s.textContent=[
  '@media(max-width:768px){',
  '#'+BAR+'{display:none;background:#fff;border-bottom:1px solid #e9edef;padding:8px 0 6px;overflow-x:auto;overflow-y:hidden;-webkit-overflow-scrolling:touch;scrollbar-width:none;scroll-snap-type:x proximity;flex-shrink:0}',
  '#'+BAR+'::-webkit-scrollbar{display:none}',
  '#'+BAR+'.show{display:flex;gap:4px;padding-left:8px;padding-right:8px}',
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
 s=String(s==null?'':s).trim();
 if(!s) return '\uD83D\uDCAC';
 if(LUCIDE[s]) return LUCIDE[s];
 /* HTML-Entity (z.B. &#128172;) dekodieren */
 if(s.charAt(0)==='&'){var d=document.createElement('div');d.innerHTML=s;return d.textContent||'\uD83D\uDCC1';}
 /* reiner ASCII-Wortname (unbekanntes Lucide-Icon) → Fallback statt kaputter Text */
 if(/^[A-Za-z][A-Za-z0-9 _-]*$/.test(s)) return '\uD83D\uDCC1';
 return s; /* echtes Emoji */
}

function hide(bar){
 if(bar) bar.classList.remove('show');
 LAST_HASH='';
}

function buildHash(){
 var path=location.pathname;
 return getWid()+'|'+path+'|'+CACHE.map(function(s){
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

var _rsT=null;
window.addEventListener('resize',function(){
 if(_rsT) clearTimeout(_rsT);
 _rsT=setTimeout(function(){ refresh(false); },200);
});

window.refreshSpacesStrip=function(){LAST_HASH='';refresh(true);};

})();
