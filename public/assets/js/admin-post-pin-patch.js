/**
 * admin-post-pin-patch.js v1.4
 * v1.4: + hide [live-counter] while countdown active, show at zero
 * v1.3: robust Bunny iframe lock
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

/* ── CSS ── */
if(!document.getElementById('cd-lock-css')){
 var s=document.createElement('style');s.id='cd-lock-css';
 s.textContent=
  '.cd-lock-wrap{position:relative!important}'+
  '.cd-lock-blur{filter:blur(8px)!important;pointer-events:none!important}'+
  '.cd-lock-overlay{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgba(0,0,0,.5);border-radius:8px;z-index:10;pointer-events:none}'+
  '.cd-lock-overlay .lock-icon{font-size:36px}'+
  '.cd-lock-overlay .lock-text{color:#fff;font-size:14px;font-weight:700;margin-top:6px;text-shadow:0 1px 4px rgba(0,0,0,.5)}'+
  '.lc-countdown-hidden{display:none!important}';
 document.head.appendChild(s);
}

/* ── Is countdown still active? ── */
function isCountdownActive(card){
 var w=card.querySelector('.cd-countdown-widget');
 if(!w)return false;
 if(w.querySelector('a[href]'))return false;
 if(w.textContent.indexOf('Es ist soweit')!==-1)return false;
 var boxes=w.querySelector('.cd-boxes');
 return boxes&&boxes.children.length>0;
}

/* ── Lock video + hide counter while countdown active ── */
function lockMedia(){
 document.querySelectorAll('.wfc-card[data-post-id]').forEach(function(card){
  var active=isCountdownActive(card);

  /* ── Video lock ── */
  var media=card.querySelector('.wfc-media');
  if(media&&active&&!media.dataset.cdLocked){
   var vid=media.querySelector('video');
   var bv=media.querySelector('.bv-embed');
   if(vid||bv){
    media.dataset.cdLocked='1';
    media.classList.add('cd-lock-wrap');
    if(vid){vid.classList.add('cd-lock-blur');vid.removeAttribute('controls');vid.pause();}
    if(bv){bv.classList.add('cd-lock-blur');var ifr=bv.querySelector('iframe');if(ifr)ifr.style.pointerEvents='none';}
    if(!media.querySelector('.cd-lock-overlay')){
     var ov=document.createElement('div');ov.className='cd-lock-overlay';
     ov.innerHTML='<div class="lock-icon">\uD83D\uDD12</div><div class="lock-text">Verf\u00fcgbar nach Countdown</div>';
     media.appendChild(ov);
    }
   }
  }

  /* ── Counter hide/show ── */
  var counters=card.querySelectorAll('[data-lc-widget],.lc-widget');
  counters.forEach(function(lc){
   if(active) lc.classList.add('lc-countdown-hidden');
   else lc.classList.remove('lc-countdown-hidden');
  });
 });
}

/* ── Unlock video + show counter when countdown reaches zero ── */
function unlockMedia(){
 document.querySelectorAll('.wfc-media[data-cd-locked]').forEach(function(media){
  var card=media.closest('.wfc-card[data-post-id]');
  if(!card||isCountdownActive(card))return;
  media.removeAttribute('data-cd-locked');
  media.classList.remove('cd-lock-wrap');
  var vid=media.querySelector('video');
  if(vid){vid.classList.remove('cd-lock-blur');vid.setAttribute('controls','');}
  var bv=media.querySelector('.bv-embed');
  if(bv){bv.classList.remove('cd-lock-blur');var ifr=bv.querySelector('iframe');if(ifr)ifr.style.pointerEvents='';}
  var ov=media.querySelector('.cd-lock-overlay');if(ov)ov.remove();
 });
}

/* ── Reorder: move media ABOVE countdown widget ── */
function reorderElements(){
 document.querySelectorAll('.wfc-card[data-post-id]').forEach(function(card){
  if(card.dataset.reordered)return;
  var cd=card.querySelector('.cd-countdown-widget');
  var media=card.querySelector('.wfc-media');
  if(!cd||!media)return;
  /* Media should be BEFORE countdown */
  if(media.compareDocumentPosition(cd)&Node.DOCUMENT_POSITION_PRECEDING){
   /* countdown is before media — swap: put media before countdown */
   cd.parentElement.insertBefore(media,cd);
   card.dataset.reordered='1';
  }
 });
}

/* ── Poll ── */
setInterval(function(){
 if(location.pathname!=='/dashboard'&&location.pathname!=='/feed')return;
 injectPinButtons();
 reorderElements();
 lockMedia();
 unlockMedia();
},800);

})();
