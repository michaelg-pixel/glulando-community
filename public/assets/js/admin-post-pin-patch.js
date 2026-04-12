/**
 * admin-post-pin-patch.js v1.0
 * Adds 📌 Pin button to WFC post cards (admin only)
 * + Video-Lock when countdown is active
 */
(function(){
'use strict';

function isAdm(){return State.user&&(State.user.role==='admin'||State.user.role==='superadmin');}

/* ── Pin Button in Post-Karten ── */
function injectPinButtons(){
 if(!isAdm())return;
 document.querySelectorAll('.wfc-card[data-post-id]').forEach(function(card){
  var menu=card.querySelector('.wfc-menu');
  if(!menu||menu.querySelector('.pin-post'))return;
  var id=card.dataset.postId;
  var pinned=!!card.querySelector('.wfc-pin');
  var btn=document.createElement('button');
  btn.className='pin-post';
  btn.dataset.id=id;
  btn.title=pinned?'Loslösen':'Anpinnen';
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

/* ── Video-Lock bei aktivem Countdown ── */
function lockVideos(){
 var widgets=document.querySelectorAll('.cd-countdown-widget');
 widgets.forEach(function(w){
  var card=w.closest('[data-post-id]');if(!card)return;
  var vid=card.querySelector('.wfc-media video, .cf-card-media video');
  if(!vid||vid.dataset.cdLocked)return;

  // Check: Countdown noch aktiv?
  var boxes=w.querySelector('.cd-boxes');
  if(!boxes)return; // schon abgelaufen
  var vals=boxes.querySelectorAll('div[style*="font-size:22px"]');
  if(!vals.length)return; // kein Timer mehr

  vid.dataset.cdLocked='1';
  vid.removeAttribute('controls');
  vid.pause();
  vid.style.filter='blur(8px)';
  vid.style.pointerEvents='none';

  // Lock-Overlay
  var parent=vid.parentElement;
  if(parent.querySelector('.cd-video-lock'))return;
  var lock=document.createElement('div');
  lock.className='cd-video-lock';
  lock.style.cssText='position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgba(0,0,0,.4);border-radius:8px;z-index:2;pointer-events:none';
  lock.innerHTML='<div style="font-size:32px">\uD83D\uDD12</div><div style="color:#fff;font-size:13px;font-weight:600;margin-top:4px">Verf\u00fcgbar nach Countdown</div>';
  parent.style.position='relative';
  parent.appendChild(lock);
 });
}

function unlockVideos(){
 document.querySelectorAll('video[data-cd-locked]').forEach(function(vid){
  var card=vid.closest('[data-post-id]');if(!card)return;
  var w=card.querySelector('.cd-countdown-widget');
  if(!w)return;
  // Check: countdown abgelaufen? (kein cd-boxes mit Timer)
  var boxes=w.querySelector('.cd-boxes');
  if(boxes&&boxes.querySelectorAll('div[style*="font-size:22px"]').length>0)return;
  // Abgelaufen → unlock
  vid.removeAttribute('data-cd-locked');
  vid.setAttribute('controls','');
  vid.style.filter='';
  vid.style.pointerEvents='';
  var lock=vid.parentElement?.querySelector('.cd-video-lock');
  if(lock)lock.remove();
 });
}

/* ── Poll ── */
setInterval(function(){
 if(location.pathname!=='/dashboard'&&location.pathname!=='/feed')return;
 injectPinButtons();
 lockVideos();
 unlockVideos();
},800);

})();
