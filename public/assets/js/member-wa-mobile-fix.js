/**
 * member-wa-mobile-fix.js v1.0 — Mobile-specific fixes
 * Fix 1: KI Bubble hide/show via JS (CSS can't reach it)
 * Fix 2: Input bar always visible
 * Fix 3: Delete via tap on ⋮ button (not just long-press)
 * Fix 4: Back button reliable
 * Fix 5: Home button in chat header
 */
(function(){
if(window.innerWidth>768)return; /* Desktop doesn't need this */

var _iv=null;

/* ── FIX 1: KI Bubble visibility ── */
function manageBubble(){
 var bt=document.querySelector('.bubble-toggle');
 if(!bt||location.pathname!=='/dashboard')return;
 var shell=document.getElementById('wa-shell');
 var chatOpen=shell&&shell.classList.contains('wa-show-ct');
 if(chatOpen){
  bt.style.display='none';
 }else{
  bt.style.display='';
  bt.style.position='fixed';
  bt.style.bottom='76px';
  bt.style.right='12px';
  bt.style.zIndex='55';
  bt.style.width='48px';
  bt.style.height='48px';
  bt.style.background='#fff';
  bt.style.color='#111';
  bt.style.boxShadow='0 2px 12px rgba(0,0,0,.12)';
  bt.style.border='1px solid #e2e8f0';
 }
}
_iv=setInterval(manageBubble,300);

/* ── FIX 2: Input bar always visible ── */
function fixInputBar(){
 var foot=document.querySelector('.wa-ct-foot');
 if(!foot)return;
 foot.style.position='relative';
 foot.style.zIndex='10';
 foot.style.flexShrink='0';
 /* Ensure all buttons visible */
 foot.querySelectorAll('.wa-ib-btn,.wa-ib-action').forEach(function(b){
  b.style.flexShrink='0';
  b.style.minWidth='36px';
  b.style.minHeight='36px';
 });
}
var _obsInput=new MutationObserver(function(){
 if(location.pathname!=='/dashboard')return;
 fixInputBar();
});
_obsInput.observe(document.body,{childList:true,subtree:true});

/* ── FIX 3: Delete — add tap handler to ⋮ buttons ── */
/* The ⋮ button is rendered by chat-render.js, but on mobile
   users tap it (not long-press). The click handler is already
   there from chat-render.js, but we need to make sure it works
   by preventing touch events from being swallowed */
var _obsDel=new MutationObserver(function(){
 document.querySelectorAll('.wa-bub-menu:not([data-mf])').forEach(function(btn){
  btn.dataset.mf='1';
  /* Make touch target bigger */
  btn.style.padding='6px 8px';
  btn.style.minWidth='34px';
  btn.style.minHeight='34px';
  btn.style.touchAction='manipulation';
 });
});
_obsDel.observe(document.body,{childList:true,subtree:true});

/* ── FIX 4: Back button ── */
var _obsBack=new MutationObserver(function(){
 var back=document.getElementById('wa-back-btn');
 if(!back||back.dataset.mf)return;
 back.dataset.mf='1';
 /* Clone to remove all old handlers */
 var newBack=back.cloneNode(true);
 newBack.dataset.mf='1';
 back.parentNode.replaceChild(newBack,back);
 newBack.addEventListener('click',function(e){
  e.preventDefault();e.stopPropagation();
  var shell=document.getElementById('wa-shell');
  if(shell)shell.classList.remove('wa-show-ct');
 });
 newBack.addEventListener('touchend',function(e){
  e.preventDefault();
  var shell=document.getElementById('wa-shell');
  if(shell)shell.classList.remove('wa-show-ct');
 });
});
_obsBack.observe(document.body,{childList:true,subtree:true});

/* ── FIX 5: Prevent body scroll when dashboard is open ── */
function preventBodyScroll(){
 if(location.pathname==='/dashboard'){
  document.body.style.overflow='hidden';
  document.body.style.position='fixed';
  document.body.style.width='100%';
  document.body.style.height='100%';
 }else{
  document.body.style.overflow='';
  document.body.style.position='';
  document.body.style.width='';
  document.body.style.height='';
 }
}
var _lastPath='';
setInterval(function(){
 if(location.pathname!==_lastPath){
  _lastPath=location.pathname;
  preventBodyScroll();
 }
},300);

/* ── Cleanup on leave ── */
var _wasDash=false;
setInterval(function(){
 var on=location.pathname==='/dashboard';
 if(!on&&_wasDash){
  var bt=document.querySelector('.bubble-toggle');
  if(bt){
   bt.style.display='';bt.style.position='';
   bt.style.bottom='';bt.style.right='';bt.style.zIndex='';
   bt.style.width='';bt.style.height='';
   bt.style.background='';bt.style.color='';
   bt.style.boxShadow='';bt.style.border='';
  }
  document.body.style.overflow='';
  document.body.style.position='';
  document.body.style.width='';
  document.body.style.height='';
 }
 _wasDash=on;
},400);

})();
