/**
 * admin-post-pin-patch.js v1.3
 * v1.3: robust Bunny iframe lock — blur iframe + overlay + unlock at zero
 * v1.2: Bunny iframe lock support
 * v1.1: Pin only on coach posts
 */
(function(){
'use strict';

function isAdm(){return State.user&&(State.user.role==='admin'||State.user.role==='superadmin');}

/* ── Pin Button ── */
function injectPinButtons(){
 if(!isAdm())return;
 document.querySelectorAll('.wfc-card[data-post-id]').forEach(function(card){
  var menu=card.querySelector('.wfc-menu');
  if(!menu||menu.querySelector('.pin-post'))return;
  if(!card.querySelector('.wfc-badge'))return;
  var id=card.dataset.postId,pinned=!!card.querySelector('.wfc-pin');
  var btn=document.createElement('button');
  btn.className='pin-post';btn.dataset.id=id;
  btn.title=pinned?'Losl\u00f6sen':'Anpinnen';
  btn.textContent=pinned?'\uD83D\uDCCC':'\uD83D\uDCCD';
  btn.style.cssText='background:none;border:none;cursor:pointer;padding:2px;color:#8696a0;font-size:14px;line-height:1';
  btn.addEventListener('click',async function(){
   btn.disabled=true;
   var r=await API.post('/posts/'+id+'/pin');
   if(r!=null){Toast.success(r.is_pinned?'Angepinnt':'Losgel\u00f6st');if(WaContent?.reloadCurrent)WaContent.reloadCurrent();}
   btn.disabled=false;
  });
  menu.insertBefore(btn,menu.firstChild);
 });
}

/* ── CSS for lock overlay ── */
if(!document.getElementById('cd-lock-css')){
 var s=document.createElement('style');s.id='cd-lock-css';
 s.textContent='.cd-lock-wrap{position:relative!important}.cd-lock-blur{filter:blur(8px)!important;pointer-events:none!important}.cd-lock-overlay{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgba(0,0,0,.5);border-radius:8px;z-index:10;pointer-events:none}.cd-lock-overlay .lock-icon{font-size:36px}.cd-lock-overlay .lock-text{color:#fff;font-size:14px;font-weight:700;margin-top:6px;text-shadow:0 1px 4px rgba(0,0,0,.5)}';
 document.head.appendChild(s);
}

/* ── Check if countdown is still active on a card ── */
function isCountdownActive(card){
 var w=card.querySelector('.cd-countdown-widget');
 if(!w)return false;
 /* If the widget shows the green "Es ist soweit" banner, countdown is done */
 if(w.querySelector('a[href]'))return false;
 if(w.textContent.indexOf('Es ist soweit')!==-1)return false;
 /* Check if timer boxes exist with numbers */
 var boxes=w.querySelector('.cd-boxes');
 if(!boxes)return false;
 return boxes.children.length>0;
}

/* ── Lock media (video + Bunny iframe) when countdown active ── */
function lockMedia(){
 document.querySelectorAll('.wfc-card[data-post-id]').forEach(function(card){
  if(!isCountdownActive(card))return;
  var media=card.querySelector('.wfc-media');
  if(!media||media.dataset.cdLocked)return;

  /* Find video or Bunny iframe */
  var vid=media.querySelector('video');
  var bv=media.querySelector('.bv-embed');
  if(!vid&&!bv)return;

  media.dataset.cdLocked='1';
  media.classList.add('cd-lock-wrap');

  /* Blur the content */
  if(vid){vid.classList.add('cd-lock-blur');vid.removeAttribute('controls');vid.pause();}
  if(bv){bv.classList.add('cd-lock-blur');var ifr=bv.querySelector('iframe');if(ifr)ifr.style.pointerEvents='none';}

  /* Add overlay */
  var ov=document.createElement('div');ov.className='cd-lock-overlay';
  ov.innerHTML='<div class="lock-icon">\uD83D\uDD12</div><div class="lock-text">Verf\u00fcgbar nach Countdown</div>';
  media.appendChild(ov);
 });
}

/* ── Unlock when countdown reaches zero ── */
function unlockMedia(){
 document.querySelectorAll('.wfc-media[data-cd-locked]').forEach(function(media){
  var card=media.closest('.wfc-card[data-post-id]');
  if(!card)return;
  if(isCountdownActive(card))return; /* still active — don't unlock */

  /* Unlock! */
  media.removeAttribute('data-cd-locked');
  media.classList.remove('cd-lock-wrap');

  var vid=media.querySelector('video');
  if(vid){vid.classList.remove('cd-lock-blur');vid.setAttribute('controls','');}

  var bv=media.querySelector('.bv-embed');
  if(bv){bv.classList.remove('cd-lock-blur');var ifr=bv.querySelector('iframe');if(ifr)ifr.style.pointerEvents='';}

  var ov=media.querySelector('.cd-lock-overlay');
  if(ov)ov.remove();
 });
}

/* ── Poll ── */
setInterval(function(){
 if(location.pathname!=='/dashboard'&&location.pathname!=='/feed')return;
 injectPinButtons();
 lockMedia();
 unlockMedia();
},800);

})();
