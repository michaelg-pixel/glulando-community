/**
 * member-wa-msg-actions.js v1.1 — Delete/Copy context menu
 * v1.1: Fix delete endpoints — /posts/{id} or /chat-rooms/messages/{id}
 */
(function(){
var _menu=null;

var _obs=new MutationObserver(function(){
 document.querySelectorAll('.wa-bub-out:not([data-act]),.wa-fc[data-pid]:not([data-act])').forEach(function(el){
  el.dataset.act='1';
  el.addEventListener('contextmenu',function(e){e.preventDefault();showMenu(el,e.clientX,e.clientY);});
  var timer=null;
  el.addEventListener('touchstart',function(e){timer=setTimeout(function(){showMenu(el,e.touches[0].clientX,e.touches[0].clientY);},500);},{passive:true});
  el.addEventListener('touchend',function(){clearTimeout(timer);},{passive:true});
  el.addEventListener('touchmove',function(){clearTimeout(timer);},{passive:true});
 });
});
_obs.observe(document.body,{childList:true,subtree:true});

function showMenu(el,x,y){
 closeMenu();
 _menu=document.createElement('div');_menu.className='wa-ctx-menu';_menu.id='wa-ctx';
 _menu.innerHTML='<button class="wa-ctx-item wa-ctx-del" data-act="delete">&#128465; L\u00f6schen</button><button class="wa-ctx-item" data-act="copy">&#128203; Kopieren</button>';
 _menu.style.cssText='position:fixed;left:'+x+'px;top:'+y+'px;z-index:100';
 document.body.appendChild(_menu);
 var r=_menu.getBoundingClientRect();
 if(r.right>window.innerWidth)_menu.style.left=(window.innerWidth-r.width-8)+'px';
 if(r.bottom>window.innerHeight)_menu.style.top=(y-r.height)+'px';

 _menu.querySelector('[data-act="delete"]').addEventListener('click',async function(){
  closeMenu();
  if(!confirm('L\u00f6schen?'))return;

  /* Find the correct ID and endpoint */
  var row=el.closest('.wa-mr')||el;
  var postId=row.dataset?.postId||el.dataset?.pid;
  var msgId=row.dataset?.msgId;

  try{
   if(postId){
    /* Community feed post */
    await API.del('/posts/'+postId);
   }else if(msgId){
    /* Chat room message */
    await API.del('/chat-rooms/messages/'+msgId);
   }
   row.remove();
   Toast.success('Gel\u00f6scht');
  }catch(e){
   Toast.error('Fehler');
  }
 });

 _menu.querySelector('[data-act="copy"]').addEventListener('click',function(){
  closeMenu();
  var text=el.querySelector('.wa-bub-text,.wa-fc-text')?.textContent||el.textContent||'';
  navigator.clipboard?.writeText(text).then(function(){Toast.success('Kopiert');}).catch(function(){});
 });

 setTimeout(function(){document.addEventListener('click',function rm(){closeMenu();document.removeEventListener('click',rm);},{once:true});},10);
}

function closeMenu(){if(_menu){_menu.remove();_menu=null;}}

if(!document.getElementById('wa-ctx-css')){var s=document.createElement('style');s.id='wa-ctx-css';
s.textContent='.wa-ctx-menu{background:#fff;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.15);overflow:hidden;min-width:150px}.wa-ctx-item{display:block;width:100%;text-align:left;padding:12px 16px;border:none;background:none;cursor:pointer;font-size:14px}.wa-ctx-item:hover{background:#f0f2f5}.wa-ctx-del{color:#e74c3c}.wa-ctx-del:hover{background:#fef2f2}';
document.head.appendChild(s);}
})();
