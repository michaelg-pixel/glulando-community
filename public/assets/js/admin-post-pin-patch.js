/**
 * admin-post-pin-patch.js v1.2
 * v1.2: + Bunny iframe lock support (bv-embed)
 * v1.1: Pin only on coach posts
 */
(function(){
'use strict';

function isAdm(){return State.user&&(State.user.role==='admin'||State.user.role==='superadmin');}

function injectPinButtons(){
 if(!isAdm())return;
 document.querySelectorAll('.wfc-card[data-post-id]').forEach(function(card){
  var menu=card.querySelector('.wfc-menu');
  if(!menu||menu.querySelector('.pin-post'))return;
  if(!card.querySelector('.wfc-badge'))return;
  var id=card.dataset.postId;
  var pinned=!!card.querySelector('.wfc-pin');
  var btn=document.createElement('button');
  btn.className='pin-post';btn.dataset.id=id;
  btn.title=pinned?'Losl\u00f6sen':'Anpinnen';
  btn.textContent=pinned?'\uD83D\uDCCC':'\uD83D\uDCCD';
  btn.style.cssText='background:none;border:none;cursor:pointer;padding:2px;color:#8696a0;font-size:14px;line-height:1';
  btn.addEventListener('click',async function(){
   btn.disabled=true;
   var r=await API.post('/posts/'+id+'/pin');
   if(r!=null){
    Toast.success(r.is_pinned?'Angepinnt':'Losgel\u00f6st');
    if(typeof WaContent!=='undefined'&&WaContent.reloadCurrent)WaContent.reloadCurrent();
   }
   btn.disabled=false;
  });
  menu.insertBefore(btn,menu.firstChild);
 });
}

/* ── Video-Lock (native video + Bunny iframe) ── */
function lockMedia(){
 document.querySelectorAll('.cd-countdown-widget').forEach(function(w){
  var card=w.closest('[data-post-id]');if(!card)return;
  var boxes=w.querySelector('.cd-boxes');
  if(!boxes||!boxes.querySelector('div[style*="font-size:22px"]'))return;

  // Native video
  var vid=card.querySelector('.wfc-media video');
  if(vid&&!vid.dataset.cdLocked){
   vid.dataset.cdLocked='1';vid.removeAttribute('controls');vid.pause();
   vid.style.filter='blur(8px)';vid.style.pointerEvents='none';
   addLock(vid.parentElement);
  }

  // Bunny iframe
  var bv=card.querySelector('.bv-embed');
  if(bv&&!bv.dataset.cdLocked){
   bv.dataset.cdLocked='1';bv.style.filter='blur(8px)';bv.style.pointerEvents='none';
   addLock(bv);
  }
 });
}

function addLock(parent){
 if(!parent||parent.querySelector('.cd-video-lock'))return;
 var lock=document.createElement('div');lock.className='cd-video-lock';
 lock.style.cssText='position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgba(0,0,0,.4);border-radius:8px;z-index:2;pointer-events:none';
 lock.innerHTML='<div style="font-size:32px">\uD83D\uDD12</div><div style="color:#fff;font-size:13px;font-weight:600;margin-top:4px">Verf\u00fcgbar nach Countdown</div>';
 parent.style.position='relative';parent.appendChild(lock);
}

function unlockMedia(){
 document.querySelectorAll('[data-cd-locked]').forEach(function(el){
  var card=el.closest('[data-post-id]');if(!card)return;
  var w=card.querySelector('.cd-countdown-widget');if(!w)return;
  var boxes=w.querySelector('.cd-boxes');
  if(boxes&&boxes.querySelector('div[style*="font-size:22px"]'))return;
  el.removeAttribute('data-cd-locked');
  el.style.filter='';el.style.pointerEvents='';
  if(el.tagName==='VIDEO')el.setAttribute('controls','');
  var lock=el.parentElement?.querySelector('.cd-video-lock')||el.querySelector('.cd-video-lock');
  if(lock)lock.remove();
 });
}

setInterval(function(){
 if(location.pathname!=='/dashboard'&&location.pathname!=='/feed')return;
 injectPinButtons();lockMedia();unlockMedia();
},800);

})();
