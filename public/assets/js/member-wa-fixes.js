/**
 * member-wa-fixes.js v2.0
 * v2.0: FIX — Bei _lastItem===null NICHT blockieren, sondern Original aufrufen
 *       (Coach setzt nur interne _ctx, nie _lastItem)
 * v1.0: Chat send field names, upload reload, state restore, bubble theme
 */
(function(){

/* ── FIX 1: Patch WaContent send methods ── */
var _waitContent=setInterval(function(){
 if(typeof WaContent==='undefined')return;
 clearInterval(_waitContent);

 var _origDoSend=WaContent.doSend;

 WaContent.doSend=function(){
  var inp=document.getElementById('wa-input');
  if(!inp)return;
  var msg=inp.value.trim();
  if(!msg)return;
  inp.value='';
  inp.dispatchEvent(new Event('input'));

  var ctx=WaContent._lastItem||null;

  /* v2.0: Wenn _lastItem null → Original aufrufen (Coach nutzt interne _ctx) */
  if(!ctx){
   inp.value=msg;
   if(_origDoSend)_origDoSend.call(WaContent);
   return;
  }

  if(ctx.type==='room'){
   sendRoomFixed(msg,ctx);
  }else if(ctx.type==='channel'){
   sendChannelFixed(msg,ctx);
  }else{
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

/* ── FIX 2: reloadCurrent Fallback ── */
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
  localStorage.setItem(_stateKey,JSON.stringify({sec:sec,itemId:item?.id||null,itemType:item?.type||null,ts:Date.now()}));
 }catch(e){}
}
setInterval(function(){if(location.pathname!=='/dashboard')return;if(typeof WaContent==='undefined')return;saveState();},3000);

var _waitRouter=setInterval(function(){
 if(typeof WaDash==='undefined')return;
 clearInterval(_waitRouter);
 WaDash._stateRestored=false;
 setTimeout(function(){
  if(WaDash._stateRestored)return;
  WaDash._stateRestored=true;
  try{
   var s=JSON.parse(localStorage.getItem(_stateKey)||'{}');
   if(!s.sec||Date.now()-s.ts>86400000)return;
   if(s.sec&&s.sec!=='community') WaDash.switchSection(s.sec);
  }catch(e){}
 },800);
},300);

/* ── FIX 4: KI Bubble white theme ── */
function patchBubble(){
 if(location.pathname!=='/dashboard')return;
 var toggle=document.querySelector('.bubble-toggle');
 if(!toggle)return;
 toggle.style.display='';
 toggle.style.background='#fff';toggle.style.color='#111';
 toggle.style.boxShadow='0 2px 12px rgba(0,0,0,.12)';
 toggle.style.border='1px solid #e2e8f0';
}
setInterval(function(){if(location.pathname!=='/dashboard')return;patchBubble();},1000);

if(!document.getElementById('wa-bubble-css')){
 var s=document.createElement('style');s.id='wa-bubble-css';
 s.textContent='body:not(.dark) .bubble-toggle.wa-light{background:#fff!important;color:#111!important;box-shadow:0 2px 12px rgba(0,0,0,.12)!important;border:1px solid #e2e8f0!important}';
 document.head.appendChild(s);
}

})();
