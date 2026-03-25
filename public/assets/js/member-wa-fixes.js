/**
 * member-wa-fixes.js v1.0 — Critical fixes for WA Dashboard
 * Fix 1: Chat send uses wrong field name (message→content)
 * Fix 2: Upload posts not persisting (reload after API confirms)
 * Fix 3: State restoration on re-enter (localStorage)
 * Fix 4: KI Bubble white theme on dashboard
 */
(function(){

/* ── FIX 1: Patch WaContent send methods to use correct field names ── */
var _waitContent=setInterval(function(){
 if(typeof WaContent==='undefined')return;
 clearInterval(_waitContent);

 /* sendRoom: controller expects {content:...} not {message:...} */
 WaContent._origSendRoom=null;
 var _origDoSend=WaContent.doSend;

 /* Monkey-patch the input handler to route chat-room sends correctly */
 WaContent.doSend=function(){
  var inp=document.getElementById('wa-input');
  if(!inp)return;
  var msg=inp.value.trim();
  if(!msg)return;
  inp.value='';
  inp.dispatchEvent(new Event('input'));

  var ctx=WaContent._lastItem||null;
  if(!ctx)return;

  if(ctx.type==='room'){
   sendRoomFixed(msg,ctx);
  }else if(ctx.type==='channel'){
   sendChannelFixed(msg,ctx);
  }else{
   /* For community/coach/space, restore value and call original */
   inp.value=msg;
   if(_origDoSend)_origDoSend.call(WaContent);
  }
 };
},200);

async function sendRoomFixed(msg,ctx){
 appendQuick(msg,'out');
 try{
  await API.post('/chat-rooms/'+ctx.raw.id+'/messages',{content:msg,message_type:'text'});
 }catch(e){console.error('sendRoom error',e);}
}

async function sendChannelFixed(msg,ctx){
 appendQuick(msg,'out');
 try{
  await API.post('/hub/channels/'+ctx.raw.id+'/messages',{content:msg});
 }catch(e){console.error('sendChannel error',e);}
}

function appendQuick(text,dir){
 var m=document.getElementById('wa-msgs');if(!m)return;
 var empty=m.querySelector('.wa-empty');if(empty)empty.remove();
 /* Use WaChatRender style if available */
 var row=document.createElement('div');
 row.className='wa-mr wa-mr-'+dir;
 var bub=document.createElement('div');
 bub.className='wa-bub wa-bub-'+dir+' wa-bub-tail-'+dir;
 var now=new Date();
 bub.innerHTML='<div class="wa-bub-text">'+H.esc(text).replace(/\n/g,'<br>')+'</div>'+
  '<span class="wa-bub-meta"><span class="wa-bub-time">'+now.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'})+'</span>'+
  '<span class="wa-bub-check">&#10003;&#10003;</span></span>';
 row.appendChild(bub);m.appendChild(row);
 requestAnimationFrame(function(){m.scrollTop=m.scrollHeight;});
}

/* ── FIX 2: Upload → post → wait → reload (no visual flash) ── */
/* Handled by input-bar v1.4 calling reloadCurrent after 600ms */
/* But we also need to make sure reloadCurrent exists and works */
var _waitReload=setInterval(function(){
 if(typeof WaContent==='undefined')return;
 clearInterval(_waitReload);
 if(!WaContent.reloadCurrent){
  WaContent.reloadCurrent=function(){
   var item=WaContent._lastItem;
   if(!item)return;
   if(item.type==='community'){
    var msgs=document.getElementById('wa-msgs');
    if(!msgs)return;
    API.get('/feed?limit=50').then(function(r){
     var posts=r?.posts||[];
     if(typeof WaChatRender!=='undefined'){
      var mapped=posts.map(function(p){
       return {
        content:p.content||'',user_id:p.author?.id||p.user_id,
        sender_name:p.author?.name||'Mitglied',
        sender_avatar:p.author?.avatar,
        created_at:p.created_at,
        type:p.image_url?'image':'text',
        file_url:p.image_url||p.media_url,
        image_url:p.image_url
       };
      });
      WaChatRender.render(msgs,mapped,{isGroup:true,myId:State.user?.id});
     }
    }).catch(function(){});
   }
  };
 }
},300);

/* ── FIX 3: State restoration ── */
var _stateKey='gl_wa_state';
function saveState(){
 try{
  var item=WaContent?._lastItem;
  var sec=document.querySelector('.wa-rb.active')?.dataset?.s||'community';
  localStorage.setItem(_stateKey,JSON.stringify({
   sec:sec,
   itemId:item?.id||null,
   itemType:item?.type||null,
   itemName:item?.name||null,
   rawId:item?.raw?.id||item?.raw?.webapp_id||null,
   ts:Date.now()
  }));
 }catch(e){}
}

/* Save state periodically while on dashboard */
setInterval(function(){
 if(location.pathname!=='/dashboard')return;
 if(typeof WaContent==='undefined')return;
 saveState();
},3000);

/* Restore state when dashboard loads */
var _origAdd=null;
var _waitRouter=setInterval(function(){
 if(typeof WaDash==='undefined')return;
 clearInterval(_waitRouter);

 var _origSwitch=WaDash.switchSection;
 WaDash._stateRestored=false;

 /* After initial load, try to restore state */
 setTimeout(function(){
  if(WaDash._stateRestored)return;
  WaDash._stateRestored=true;
  try{
   var s=JSON.parse(localStorage.getItem(_stateKey)||'{}');
   if(!s.sec||Date.now()-s.ts>86400000)return; /* Max 24h old */
   if(s.sec&&s.sec!=='community'){
    WaDash.switchSection(s.sec);
   }
  }catch(e){}
 },800);
},300);

/* ── FIX 4: KI Bubble white theme on dashboard ── */
function patchBubble(){
 if(location.pathname!=='/dashboard')return;
 var toggle=document.querySelector('.bubble-toggle');
 if(!toggle)return;
 /* Show it instead of hiding */
 toggle.style.display='';
 toggle.style.background='#fff';
 toggle.style.color='#111';
 toggle.style.boxShadow='0 2px 12px rgba(0,0,0,.12)';
 toggle.style.border='1px solid #e2e8f0';

 /* Also style the bubble panel if open */
 var panel=document.querySelector('.cb');
 if(panel){
  panel.style.background='#fff';
  panel.style.color='#111';
 }
}

/* Check bubble periodically on dashboard */
setInterval(function(){
 if(location.pathname!=='/dashboard')return;
 patchBubble();
},1000);

/* Initial run after short delay */
setTimeout(patchBubble,1500);

/* ── Inject bubble-override CSS ── */
if(!document.getElementById('wa-bubble-css')){
 var s=document.createElement('style');s.id='wa-bubble-css';
 s.textContent=
  'body:not(.dark) .bubble-toggle.wa-light{background:#fff!important;color:#111!important;box-shadow:0 2px 12px rgba(0,0,0,.12)!important;border:1px solid #e2e8f0!important}'+
  'body:not(.dark) .cb.wa-light-panel{background:#fff!important;color:#111!important;border:1px solid #e2e8f0!important}'+
  'body:not(.dark) .cb.wa-light-panel .cb-header{background:#f8f9fa!important;border-bottom:1px solid #e9edef!important}'+
  'body:not(.dark) .cb.wa-light-panel .cb-input{background:#f0f2f5!important;color:#111!important}';
 document.head.appendChild(s);
}

})();
