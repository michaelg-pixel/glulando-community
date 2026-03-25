/**
 * member-wa-chat-patch.js v1.0 — Patches wa-content to use WaChatRender
 * Overrides loadChatMessages + loadCommunityFeed to render WhatsApp-style
 */
(function(){
var _origOpen=null;

function patch(){
 if(typeof WaContent==='undefined'||typeof WaChatRender==='undefined')return false;
 if(WaContent._chatPatched)return true;
 WaContent._chatPatched=true;

 var _origOpenFn=WaContent.open;
 WaContent.open=function(item){
  _origOpenFn.call(WaContent,item);
  /* After original renders, re-render messages with WaChatRender */
  if(!item)return;
  if(item.type==='channel'||item.type==='room')reloadChat(item);
  else if(item.type==='community')reloadCommunity(item);
 };
 return true;
}

async function reloadChat(item){
 await sleep(200);
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var raw=item.raw;if(!raw)return;
 try{
  var ep=item.type==='room'?'/chat-rooms/'+raw.id+'/messages':'/hub/channels/'+raw.id+'/messages';
  var r=await API.get(ep);
  var items=r?.messages||[];
  WaChatRender.render(msgs,items,{
   isGroup:item.type==='room',
   myId:State.user?.id
  });
 }catch(e){}
}

async function reloadCommunity(item){
 await sleep(300);
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 try{
  var r=await API.get('/feed?limit=50');
  var posts=r?.posts||[];
  WaChatRender.renderFeed(msgs,posts,{
   isGroup:true,
   myId:State.user?.id
  });
 }catch(e){}
}

function sleep(ms){return new Promise(function(r){setTimeout(r,ms);});}

/* Wait for both WaContent + WaChatRender to exist */
var _tries=0;
var _iv=setInterval(function(){
 _tries++;
 if(_tries>60){clearInterval(_iv);return;}
 if(patch())clearInterval(_iv);
},300);
})();
