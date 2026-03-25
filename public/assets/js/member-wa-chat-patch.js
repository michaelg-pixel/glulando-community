/**
 * member-wa-chat-patch.js v2.0
 * v2.0: Community-Chat-Bubbles ENTFERNT — nur noch Channels + Rooms
 *       Community wird von member-wa-feed-cards-patch.js als Cards gerendert
 */
(function(){
function patch(){
 if(typeof WaContent==='undefined'||typeof WaChatRender==='undefined')return false;
 if(WaContent._chatPatched)return true;
 WaContent._chatPatched=true;

 var _origOpenFn=WaContent.open;
 WaContent.open=function(item){
  WaContent._lastItem=item;
  _origOpenFn.call(WaContent,item);
  if(!item)return;
  /* NUR Channels + Rooms — NICHT Community */
  if(item.type==='channel'||item.type==='room')reloadChat(item);
 };

 WaContent.reloadCurrent=function(){
  var ctx=WaContent._lastItem;if(!ctx)return;
  if(ctx.type==='channel'||ctx.type==='room')reloadChat(ctx);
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
  var items=r?.messages||[];
  var mapped=items.map(function(m){
   return {
    id:m.id,content:m.content,
    user_id:m.sender?.id||m.sender_id,
    sender_name:m.sender?.name||m.sender_name||'',
    sender_avatar:m.sender?.avatar||m.sender_avatar,
    created_at:m.created_at,
    type:m.message_type||'text',
    file_url:m.media_url,
    is_mine:m.is_mine
   };
  });
  WaChatRender.render(msgs,mapped,{isGroup:item.type==='room',myId:State.user?.id});
 }catch(e){}
}

function sleep(ms){return new Promise(function(r){setTimeout(r,ms);});}

var _tries=0;
var _iv=setInterval(function(){
 _tries++;if(_tries>60){clearInterval(_iv);return;}
 if(patch())clearInterval(_iv);
},300);
})();
