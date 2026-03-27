/**
 * member-wa-chat-patch.js v2.1
 * v2.1: Gruppen-Header bekommt Info-Button (⋮) → oeffnet showGroupInfo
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
  if(item.type==='channel'||item.type==='room'){
   reloadChat(item);
   /* v2.1: Gruppen-Header: Info-Button hinzufuegen */
   if(item.type==='room'){
    setTimeout(function(){
     injectGroupInfoBtn(item);
    },100);
   }
  }
 };

 WaContent.reloadCurrent=function(){
  var ctx=WaContent._lastItem;if(!ctx)return;
  if(ctx.type==='channel'||ctx.type==='room')reloadChat(ctx);
 };
 return true;
}

/**
 * v2.1: Info-Button (⋮) in den Gruppen-Chat-Header einfuegen.
 * Laedt Raum-Daten und ruft showGroupInfo() auf.
 */
function injectGroupInfoBtn(item){
 var head=document.querySelector('.wa-ct-head');
 if(!head||head.dataset.infoBound) return;
 head.dataset.infoBound='1';

 var btn=document.createElement('button');
 btn.className='wa-back';
 btn.style.cssText='margin-left:auto;font-size:20px;font-weight:400;padding:4px 8px;flex-shrink:0;color:var(--text-muted,#54656f)';
 btn.innerHTML='&#8942;'; // ⋮
 btn.title='Gruppeninfo';
 head.appendChild(btn);

 btn.addEventListener('click',async function(e){
  e.stopPropagation();
  btn.disabled=true;
  try{
   var raw=item.raw;
   if(!raw||!raw.id){btn.disabled=false;return;}
   // Raum-Details inkl. Members laden
   var r=await API.get('/chat-rooms/'+raw.id+'/messages?limit=1');
   var roomData=r&&r.room;
   if(!roomData){btn.disabled=false;return;}
   // showGroupInfo braucht room.members
   if(!roomData.members||!roomData.members.length){
    // Fallback: members aus dem raw-item versuchen
    roomData.members=raw.members||[];
   }
   if(typeof showGroupInfo==='function'){
    showGroupInfo(roomData);
   } else {
    Toast.error('Gruppen-Info nicht verfuegbar');
   }
  }catch(ex){
   Toast.error('Fehler beim Laden');
  }
  btn.disabled=false;
 });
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
