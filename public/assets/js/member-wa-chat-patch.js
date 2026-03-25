/**
 * member-wa-chat-patch.js v1.3 — Patches wa-content for WaChatRender
 * v1.3: Voice/doc detection from image_url extension, correct type mapping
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

function detectType(p){
 var url=p.image_url||p.media_url||'';
 var content=p.content||'';
 /* Voice marker from input-bar */
 if(content.startsWith('[voice:'))return 'voice';
 /* Audio file extension */
 if(/\.(webm|ogg|mp3|wav|m4a)$/i.test(url))return 'voice';
 /* Video */
 if(p.media_type==='video'||/\.(mp4|mov)$/i.test(url))return 'video';
 /* Document */
 if(/\.(pdf|doc|docx|txt|zip)$/i.test(url))return 'document';
 /* Image */
 if(url&&/\.(jpg|jpeg|png|gif|webp|svg)$/i.test(url))return 'image';
 if(url)return 'image';
 return 'text';
}

function cleanContent(content){
 /* Remove [voice:...] marker, show nothing for voice */
 if(!content)return '';
 if(content.startsWith('[voice:'))return '';
 return content;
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

async function reloadCommunity(item){
 await sleep(350);
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 try{
  var r=await API.get('/feed?limit=50');
  var posts=r?.posts||[];
  posts.reverse();

  var mapped=posts.map(function(p){
   var t=detectType(p);
   var url=p.image_url||p.media_url||'';
   return {
    post_id:p.id,id:p.id,
    content:cleanContent(p.content||''),
    user_id:p.author?.id||p.user_id,
    sender_name:p.author?.name||'Mitglied',
    sender_avatar:p.author?.avatar||p.avatar_url||p.author_avatar,
    created_at:p.created_at,
    type:t,
    file_url:url,
    image_url:t==='image'?url:'',
    media_url:url,
    file_name:p.content&&!p.content.startsWith('[voice:')?p.content:'',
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
