/**
 * member-wa-chat-patch.js v1.2 — Patches wa-content for WaChatRender
 * v1.2: Feed reversed (newest bottom), post_id included, reloadCurrent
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
  if(item.type==='channel'||item.type==='room')reloadChat(item);
  else if(item.type==='community')reloadCommunity(item);
 };

 WaContent.reloadCurrent=function(){
  var ctx=WaContent._lastItem;if(!ctx)return;
  if(ctx.type==='community')reloadCommunity(ctx);
  else if(ctx.type==='channel'||ctx.type==='room')reloadChat(ctx);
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
  /* Map to include sender info */
  var mapped=items.map(function(m){
   return {
    id:m.id,content:m.content,
    user_id:m.sender?.id||m.sender_id||m.user_id,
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

async function reloadCommunity(item){
 await sleep(350);
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 try{
  var r=await API.get('/feed?limit=50');
  var posts=r?.posts||[];

  /* REVERSE: API returns newest first, we want newest at bottom */
  posts.reverse();

  var mapped=posts.map(function(p){
   return {
    post_id:p.id, /* ← for delete */
    id:p.id,
    content:p.content||'',
    user_id:p.author?.id||p.user_id,
    sender_name:p.author?.name||'Mitglied',
    sender_avatar:p.author?.avatar||p.avatar_url||p.author_avatar,
    created_at:p.created_at,
    type:p.image_url?'image':(p.media_type==='video'?'video':'text'),
    file_url:p.image_url||p.media_url,
    image_url:p.image_url,
    is_mine:p.is_mine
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
