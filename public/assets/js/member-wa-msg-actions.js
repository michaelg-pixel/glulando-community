/**
 * member-wa-msg-actions.js v1.2 — Delete/Copy on mobile + desktop
 * v1.2: Fix mobile touch targets (wa-mr-out row, not just wa-bub-out)
 *       Bottom-sheet style on mobile, proper z-index
 */
(function(){
var _menu=null;

var _obs=new MutationObserver(function(){
 /* Target the ROW (.wa-mr-out) not the bubble, so touch works on full width */
 document.querySelectorAll('.wa-mr-out:not([data-act]),.wa-fc[data-pid]:not([data-act])').forEach(function(el){
  el.dataset.act='1';
  /* Desktop: right click */
  el.addEventListener('contextmenu',function(e){e.preventDefault();showMenu(el,e.clientX,e.clientY);});
  /* Mobile: long press */
  var timer=null,moved=false;
  el.addEventListener('touchstart',function(e){
   moved=false;
   timer=setTimeout(function(){
    if(!moved)showMenu(el,e.touches[0].clientX,e.touches[0].clientY);
   },400);
  },{passive:true});
  el.addEventListener('touchend',function(){clearTimeout(timer);},{passive:true});
  el.addEventListener('touchmove',function(){moved=true;clearTimeout(timer);},{passive:true});
 });
});
_obs.observe(document.body,{childList:true,subtree:true});

function isMobile(){return window.innerWidth<=768;}

function showMenu(el,x,y){
 closeMenu();
 /* Backdrop for mobile */
 var bd=null;
 if(isMobile()){
  bd=document.createElement('div');
  bd.id='wa-ctx-bd';
  bd.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.3);z-index:199';
  document.body.appendChild(bd);
  bd.addEventListener('click',function(){closeMenu();});
 }

 _menu=document.createElement('div');_menu.className='wa-ctx-menu';_menu.id='wa-ctx';
 _menu.innerHTML=
  '<button class="wa-ctx-item wa-ctx-del" data-act="delete">&#128465; L\u00f6schen</button>'+
  '<button class="wa-ctx-item" data-act="copy">&#128203; Kopieren</button>';

 if(isMobile()){
  /* Bottom sheet on mobile */
  _menu.style.cssText='position:fixed;bottom:0;left:0;right:0;z-index:200;border-radius:16px 16px 0 0;animation:wa-slide-up .2s ease-out';
 }else{
  _menu.style.cssText='position:fixed;left:'+x+'px;top:'+y+'px;z-index:200';
 }
 document.body.appendChild(_menu);

 /* Adjust desktop position */
 if(!isMobile()){
  var r=_menu.getBoundingClientRect();
  if(r.right>window.innerWidth)_menu.style.left=(window.innerWidth-r.width-8)+'px';
  if(r.bottom>window.innerHeight)_menu.style.top=(y-r.height)+'px';
 }

 _menu.querySelector('[data-act="delete"]').addEventListener('click',async function(){
  closeMenu();
  if(!confirm('L\u00f6schen?'))return;
  var row=el.closest('.wa-mr')||el;
  var postId=row.dataset?.postId||el.dataset?.pid;
  var msgId=row.dataset?.msgId;
  try{
   if(postId)await API.del('/posts/'+postId);
   else if(msgId)await API.del('/chat-rooms/messages/'+msgId);
   row.remove();Toast.success('Gel\u00f6scht');
  }catch(e){Toast.error('Fehler');}
 });

 _menu.querySelector('[data-act="copy"]').addEventListener('click',function(){
  closeMenu();
  var text=el.querySelector('.wa-bub-text,.wa-fc-text')?.textContent||el.textContent||'';
  navigator.clipboard?.writeText(text).then(function(){Toast.success('Kopiert');}).catch(function(){});
 });

 if(!isMobile()){
  setTimeout(function(){document.addEventListener('click',function rm(){closeMenu();document.removeEventListener('click',rm);},{once:true});},10);
 }
}

function closeMenu(){
 if(_menu){_menu.remove();_menu=null;}
 var bd=document.getElementById('wa-ctx-bd');if(bd)bd.remove();
}

/* CSS */
if(!document.getElementById('wa-ctx-css2')){var s=document.createElement('style');s.id='wa-ctx-css2';
s.textContent=
 '.wa-ctx-menu{background:#fff;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.15);overflow:hidden;min-width:150px}'+
 '.wa-ctx-item{display:block;width:100%;text-align:left;padding:12px 16px;border:none;background:none;cursor:pointer;font-size:14px}'+
 '.wa-ctx-item:hover{background:#f0f2f5}'+
 '.wa-ctx-del{color:#e74c3c}'+
 '@keyframes wa-slide-up{from{transform:translateY(100%)}to{transform:translateY(0)}}';
document.head.appendChild(s);}
})();
