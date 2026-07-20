/**
 * member-wa-spaces-strip.js v3.2
 * v3.2: Desktop-Pills kompakter (kleinere Paddings/Font). Strip erzwingt keine
 *       intrinsische Breite mehr: width:0 + min-width:100% -> #wa-ct kann nicht
 *       mehr vom Strip verbreitert werden (Widgets rechts waren abgeschnitten).
 * v3.1: Desktop-Strip scrollt horizontal ohne sichtbaren Scrollbalken. Transparente
 *       Pfeile links/rechts (nur sichtbar wenn scrollbar). #wa-ct min-width:0 verhindert,
 *       dass viele Spaces den Feed verbreitern.
 * v3.0: DESKTOP-Support — horizontale Pill-Leiste (Icon + Name) oben im Content-Panel (#wa-ct),
 *       direkt unter .wa-ct-head, ueber dem Feed. Sichtbar bei Community-Feed & Space.
 *       Klick oeffnet Space direkt via WaContent.open (Left-List bleibt unberuehrt).
 *       Mobile-Verhalten (Strip im .wa-list) unveraendert.
 * v2.2: getWid() nimmt die in der Liste MARKIERTE Community (sonst erste joined, sonst gl_last_community).
 * v2.1: decodeIcon mappt Lucide-Namen auf Emojis. Fallback 📁.
 * v2.0: Strip OBEN im .wa-list verankert (zwischen Filter + Items).
 */
(function(){
'use strict';
if(typeof API==='undefined'||typeof Router==='undefined') return;

var BAR='wa-spaces-strip', DBAR='wa-spaces-strip-desk', POLL=1500, COOL=20000;
var TS=0, CACHE=[], LAST_W=null, LAST_HASH='', LAST_DHASH='';
var DESK_CTX=null, ACTIVE_SID=null;

var LUCIDE={
 MessageCircle:'\uD83D\uDCAC',Megaphone:'\uD83D\uDCE2',Calendar:'\uD83D\uDCC5',
 GraduationCap:'\uD83C\uDF93',HelpCircle:'\u2753',BarChart3:'\uD83D\uDCCA',
 Image:'\uD83D\uDDBC\uFE0F',ShoppingBag:'\uD83D\uDECD\uFE0F',BookMarked:'\uD83D\uDCD1',
 Book:'\uD83D\uDCDA',book:'\uD83D\uDCDA',Users:'\uD83D\uDC65',Star:'\u2B50',
 Heart:'\u2764\uFE0F',Folder:'\uD83D\uDCC1',Bookmark:'\uD83D\uDD16',Pin:'\uD83D\uDCCC'
};

function isMobile(){return window.innerWidth<=768;}
function onDash(){return location.pathname==='/dashboard';}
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
  '#'+DBAR+'{display:none!important}',
  '}',
  '@media(min-width:769px){',
  '#wa-ct{min-width:0!important;max-width:100%}',
  '#'+BAR+'{display:none!important}',
  '#'+DBAR+'{display:none;position:relative;background:#fff;border-bottom:1px solid #e9edef;flex-shrink:0;width:0;min-width:100%;max-width:100%;overflow:hidden;box-sizing:border-box}',
  '#'+DBAR+'.show{display:block}',
  '.wa-sdesk-scroll{display:flex;gap:6px;padding:6px 10px;overflow-x:auto;overflow-y:hidden;scrollbar-width:none;-ms-overflow-style:none;scroll-behavior:smooth}',
  '.wa-sdesk-scroll::-webkit-scrollbar{display:none}',
  '.wa-sdesk-it{flex:0 0 auto;display:flex;align-items:center;gap:5px;padding:5px 10px;border-radius:16px;background:#f0f2f5;cursor:pointer;font-size:12px;color:#54656f;white-space:nowrap;border:1px solid transparent;transition:background .15s,border-color .15s;-webkit-user-select:none;user-select:none}',
  '.wa-sdesk-it:hover{background:#e9edef}',
  '.wa-sdesk-it.active{background:rgba(0,168,132,.1);color:#00a884;border-color:#00a884;font-weight:600}',
  '.wa-sdesk-ic{font-size:14px;line-height:1;display:flex;align-items:center}',
  '.wa-sdesk-ic img{width:18px;height:18px;border-radius:5px;object-fit:cover;display:block}',
  '.wa-sdesk-arr{position:absolute;top:0;bottom:0;width:30px;display:none;align-items:center;justify-content:center;cursor:pointer;z-index:2;font-size:18px;color:#54656f;border:0;padding:0;background:transparent}',
  '.wa-sdesk-arr.vis{display:flex}',
  '.wa-sdesk-arr-r{right:0;background:linear-gradient(to left,#fff 55%,rgba(255,255,255,0))}',
  '.wa-sdesk-arr-l{left:0;background:linear-gradient(to right,#fff 55%,rgba(255,255,255,0))}',
  '.wa-sdesk-arr:hover{color:#00a884}',
  '}'
 ].join('');
 document.head.appendChild(s);
}

/* ===== Helpers ===== */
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
 if(s.charAt(0)==='&'){var d=document.createElement('div');d.innerHTML=s;return d.textContent||'\uD83D\uDCC1';}
 if(/^[A-Za-z][A-Za-z0-9 _-]*$/.test(s)) return '\uD83D\uDCC1';
 return s;
}

async function fetchSpaces(force){
 var now=Date.now(),wid=getWid();
 if(wid!==LAST_W){TS=0;LAST_W=wid;LAST_HASH='';LAST_DHASH='';}
 if(!force && now-TS<COOL && CACHE.length) return CACHE;
 TS=now;
 try{
  var url=wid?'/spaces?webapp_id='+wid:'/spaces';
  var r=await API.get(url);
  CACHE=(r&&r.spaces)?r.spaces:[];
 }catch(e){CACHE=[];}
 return CACHE;
}

/* ===== Mobile Strip (unveraendert) ===== */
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
function hide(bar){ if(bar) bar.classList.remove('show'); LAST_HASH=''; }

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

function renderMobile(){
 var bar=ensureBar();
 if(!bar) return;
 if(!isMobile()||!onDash()||ctOpen()||isSuper()||!CACHE.length){ hide(bar);return; }
 var newHash=buildHash();
 if(newHash===LAST_HASH && bar.classList.contains('show')) return;
 LAST_HASH=newHash;
 var path=location.pathname;
 bar.innerHTML=CACHE.map(function(s){
  var locked=!s.has_access&&s.access_type!=='free';
  var name=s.name||'Space';
  var ic=s.image_url?'<img src="'+esc(s.image_url)+'" alt="">':decodeIcon(s.icon);
  var col=s.color||'#6366F1';
  var act=path==='/spaces/'+s.id?' active':'';
  return '<div class="wa-strip-it'+act+'" data-sid="'+s.id+'" title="'+esc(name)+'">'
       +'<div class="wa-strip-av" style="background:'+col+'15;color:'+col+'">'+ic+'</div>'
       +'<div class="wa-strip-nm">'+(locked?'\uD83D\uDD12 ':'')+esc(name)+'</div>'
       +'</div>';
 }).join('');
 bar.classList.add('show');
 bar.querySelectorAll('.wa-strip-it').forEach(function(el){
  el.addEventListener('click',function(){ var sid=el.dataset.sid;if(sid) gotoSpace(sid); });
 });
}

/* ===== Desktop Strip (v3.2) ===== */
function hookWaContent(){
 if(typeof window.WaContent==='undefined'||!WaContent.open||WaContent.__glStrip) return;
 WaContent.__glStrip=1;
 var o=WaContent.open;
 WaContent.open=function(item){
  DESK_CTX=item&&item.type?item.type:null;
  if(DESK_CTX!=='space') ACTIVE_SID=null;
  var r=o.apply(this,arguments);
  LAST_DHASH='';
  setTimeout(renderDesk,60);
  return r;
 };
 if(WaContent.openCoach){
  var oc=WaContent.openCoach;
  WaContent.openCoach=function(){DESK_CTX='coach';ACTIVE_SID=null;var r=oc.apply(this,arguments);setTimeout(renderDesk,60);return r;};
 }
}
function ensureBarDesk(){
 var ct=document.getElementById('wa-ct');
 var b=document.getElementById(DBAR);
 if(!ct){ if(b) b.remove(); return null; }
 var head=ct.querySelector('.wa-ct-head');
 if(!head){ if(b) b.remove(); return null; }
 if(b&&b.parentNode===ct&&b.previousElementSibling===head) return b;
 if(b) b.remove();
 b=document.createElement('div');b.id=DBAR;
 head.insertAdjacentElement('afterend',b);
 return b;
}
function deskVisible(){
 if(isMobile()||!onDash()||isSuper()||!CACHE.length) return false;
 return DESK_CTX===null||DESK_CTX==='community'||DESK_CTX==='space';
}
function updArr(bar){
 var sc=bar.querySelector('.wa-sdesk-scroll');if(!sc) return;
 var l=bar.querySelector('.wa-sdesk-arr-l'),r=bar.querySelector('.wa-sdesk-arr-r');
 var max=sc.scrollWidth-sc.clientWidth;
 if(l) l.classList.toggle('vis',sc.scrollLeft>4);
 if(r) r.classList.toggle('vis',max-sc.scrollLeft>4);
}
function renderDesk(){
 var bar=ensureBarDesk();
 if(!bar) return;
 if(!deskVisible()){ bar.classList.remove('show'); LAST_DHASH=''; return; }
 var newHash=buildHash()+'|'+ACTIVE_SID;
 if(newHash===LAST_DHASH && bar.classList.contains('show')){ updArr(bar); return; }
 LAST_DHASH=newHash;
 var items=CACHE.map(function(s){
  var locked=!s.has_access&&s.access_type!=='free';
  var name=s.name||'Space';
  var ic=s.image_url?'<img src="'+esc(s.image_url)+'" alt="">':decodeIcon(s.icon);
  var act=String(s.id)===String(ACTIVE_SID)?' active':'';
  return '<div class="wa-sdesk-it'+act+'" data-sid="'+s.id+'" title="'+esc(name)+'">'
       +'<span class="wa-sdesk-ic">'+ic+'</span>'
       +'<span>'+(locked?'\uD83D\uDD12 ':'')+esc(name)+'</span>'
       +'</div>';
 }).join('');
 bar.innerHTML='<button type="button" class="wa-sdesk-arr wa-sdesk-arr-l" aria-label="Zur\u00fcck">\u2039</button>'
  +'<div class="wa-sdesk-scroll">'+items+'</div>'
  +'<button type="button" class="wa-sdesk-arr wa-sdesk-arr-r" aria-label="Weiter">\u203A</button>';
 bar.classList.add('show');
 var sc=bar.querySelector('.wa-sdesk-scroll');
 bar.querySelectorAll('.wa-sdesk-it').forEach(function(el){
  el.addEventListener('click',function(){
   var sid=el.dataset.sid;if(!sid) return;
   var s=CACHE.find(function(x){return String(x.id)===String(sid);});
   if(!s){ Router.navigate('/spaces/'+sid); return; }
   ACTIVE_SID=sid;
   try{
    if(typeof window.WaContent!=='undefined'&&WaContent.open){
     WaContent.open({id:'sp-'+s.id,type:'space',name:s.name||'Space',ico:'\uD83C\uDF10',raw:s});
     return;
    }
   }catch(e){}
   Router.navigate('/spaces/'+sid);
  });
 });
 var al=bar.querySelector('.wa-sdesk-arr-l'),ar=bar.querySelector('.wa-sdesk-arr-r');
 if(sc){
  if(al) al.addEventListener('click',function(){sc.scrollBy({left:-260,behavior:'smooth'});});
  if(ar) ar.addEventListener('click',function(){sc.scrollBy({left:260,behavior:'smooth'});});
  sc.addEventListener('scroll',function(){updArr(bar);});
 }
 setTimeout(function(){updArr(bar);},50);
}

/* ===== Refresh-Loop ===== */
async function refresh(force){
 if(!onDash()||isSuper()){
  hide(document.getElementById(BAR));
  var d=document.getElementById(DBAR);if(d){d.classList.remove('show');LAST_DHASH='';}
  return;
 }
 hookWaContent();
 await fetchSpaces(force);
 renderMobile();
 renderDesk();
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

window.refreshSpacesStrip=function(){LAST_HASH='';LAST_DHASH='';refresh(true);};

})();
