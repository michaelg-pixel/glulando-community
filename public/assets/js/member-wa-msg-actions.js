/**
 * member-wa-msg-actions.js v1.0 — Delete own messages + context menu
 * Long-press (mobile) or right-click (desktop) on own messages
 */
(function(){
var _menu=null;

/* Watch for new messages and attach handlers */
var _obs=new MutationObserver(function(){
 document.querySelectorAll('.wa-bub-out:not([data-act]),.wa-msg-out:not([data-act]),.wa-fc[data-pid]:not([data-act])').forEach(function(el){
  el.dataset.act='1';
  /* Right click (desktop) */
  el.addEventListener('contextmenu',function(e){e.preventDefault();showMenu(el,e.clientX,e.clientY);});
  /* Long press (mobile) */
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
 var items=[];
 var pid=el.dataset?.pid;var isFeedCard=el.classList.contains('wa-fc');
 items.push({label:'&#128465; L\u00f6schen',cls:'wa-ctx-del',act:'delete'});
 items.push({label:'&#128203; Kopieren',act:'copy'});
 _menu.innerHTML=items.map(function(i){
  return '<button class="wa-ctx-item '+(i.cls||'')+'" data-act="'+i.act+'">'+i.label+'</button>';
 }).join('');

 /* Position */
 _menu.style.cssText='position:fixed;left:'+x+'px;top:'+y+'px;z-index:100';
 document.body.appendChild(_menu);

 /* Adjust if off-screen */
 var r=_menu.getBoundingClientRect();
 if(r.right>window.innerWidth)_menu.style.left=(window.innerWidth-r.width-8)+'px';
 if(r.bottom>window.innerHeight)_menu.style.top=(y-r.height)+'px';

 /* Delete handler */
 _menu.querySelector('[data-act="delete"]')?.addEventListener('click',async function(){
  closeMenu();
  if(!confirm('Nachricht l\u00f6schen?'))return;
  if(isFeedCard&&pid){
   await API.del('/posts/'+pid);el.remove();Toast.success('Gel\u00f6scht');
  }else{
   /* Try to find message ID from data attributes or parent */
   var msgId=el.dataset?.msgId||el.closest('[data-msg-id]')?.dataset?.msgId;
   if(msgId){
    await API.del('/messages/'+msgId);el.closest('.wa-mr')?.remove()||el.remove();Toast.success('Gel\u00f6scht');
   }else{
    /* Visual delete only */
    var row=el.closest('.wa-mr')||el;
    row.style.opacity='.3';
    row.innerHTML='<div class="wa-bub wa-bub-out" style="font-style:italic;opacity:.5;font-size:13px">&#128465; Diese Nachricht wurde gel\u00f6scht</div>';
    Toast.info('Lokal gel\u00f6scht');
   }
  }
 });

 /* Copy handler */
 _menu.querySelector('[data-act="copy"]')?.addEventListener('click',function(){
  closeMenu();
  var text=el.querySelector('.wa-bub-text,.wa-fc-text,.wa-msg')?.textContent||el.textContent;
  navigator.clipboard?.writeText(text).then(function(){Toast.success('Kopiert!');}).catch(function(){});
 });

 setTimeout(function(){document.addEventListener('click',function rm(){closeMenu();document.removeEventListener('click',rm);},{once:true});},10);
}

function closeMenu(){if(_menu){_menu.remove();_menu=null;}}

/* CSS */
if(!document.getElementById('wa-ctx-css')){var s=document.createElement('style');s.id='wa-ctx-css';
s.textContent=
 '.wa-ctx-menu{background:#fff;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.15);overflow:hidden;min-width:150px}'+
 '.wa-ctx-item{display:block;width:100%;text-align:left;padding:12px 16px;border:none;background:none;cursor:pointer;font-size:14px;transition:background .1s}'+
 '.wa-ctx-item:hover{background:#f0f2f5}'+
 '.wa-ctx-del{color:#e74c3c}'+
 '.wa-ctx-del:hover{background:#fef2f2}';
document.head.appendChild(s);}
})();
