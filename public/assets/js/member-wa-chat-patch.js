/**
 * member-wa-chat-patch.js v1.1 — Patches wa-content for WaChatRender
 * v1.1: No double-load, exposes reloadCurrent for post-upload refresh
 */
(function(){
function patch(){
 if(typeof WaContent==='undefined'||typeof WaChatRender==='undefined')return false;
 if(WaContent._chatPatched)return true;
 WaContent._chatPatched=true;

 var _origOpenFn=WaContent.open;
 WaContent.open=function(item){
  _origOpenFn.call(WaContent,item);
  if(!item)return;
  if(item.type==='channel'||item.type==='room')reloadChat(item);
  else if(item.type==='community')reloadCommunity(item);
 };

 /* Expose reload for external callers (e.g. after upload) */
 WaContent.reloadCurrent=function(){
  var ctx=WaContent._lastItem;
  if(!ctx)return;
  if(ctx.type==='community')reloadCommunity(ctx);
  else if(ctx.type==='channel'||ctx.type==='room')reloadChat(ctx);
 };

 /* Store last opened item */
 var _origOpen2=WaContent.open;
 WaContent.open=function(item){
  WaContent._lastItem=item;
  _origOpen2.call(WaContent,item);
 };

 return true;
}

async function reloadChat(item){
 await sleep(250);
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var raw=item.raw;if(!raw)return;
 try{
  var ep=item.type==='room'?'/chat-rooms/'+raw.id+'/messages':'/hub/channels/'+raw.id+'/messages';
  var r=await API.get(ep);
  WaChatRender.render(msgs,r?.messages||[],{isGroup:item.type==='room',myId:State.user?.id});
 }catch(e){}
}

async function reloadCommunity(item){
 await sleep(350);
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 try{
  var r=await API.get('/feed?limit=50');
  var posts=r?.posts||[];
  /* Map posts to chat messages format with image support */
  var mapped=posts.map(function(p){
   return {
    content:p.content||'',user_id:p.user_id,
    sender_name:p.author?.name||H.fullName(p)||'Mitglied',
    sender_avatar:p.author?.avatar||p.avatar_url||p.author_avatar,
    created_at:p.created_at,
    type:p.image_url?'image':(p.media_type==='video'?'video':'text'),
    file_url:p.image_url||p.media_url,
    image_url:p.image_url
   };
  });
  WaChatRender.render(msgs,mapped,{isGroup:true,myId:State.user?.id});
 }catch(e){}
}

function sleep(ms){return new Promise(function(r){setTimeout(r,ms);});}

var _tries=0;
var _iv=setInterval(function(){
 _tries++;if(_tries>60){clearInterval(_iv);return;}
 if(patch())clearInterval(_iv);
},300);
})();
