/**
 * member-wa-chat-render.js v1.1 — WhatsApp Chat Renderer
 * v1.1: Own msg ⋮ menu with delete, post_id on bubbles, scroll bottom
 */
(function(){
if(!document.getElementById('wa-chat-css')){
 var l=document.createElement('link');l.id='wa-chat-css';l.rel='stylesheet';
 l.href='/assets/css/member-wa-chat.css?v=20260325b';document.head.appendChild(l);
}

var WaChatRender={};

WaChatRender.render=function(container,messages,opts){
 if(!container||!messages)return;
 opts=opts||{};
 var myId=opts.myId||State.user?.id;
 var isGroup=opts.isGroup!==false;
 container.innerHTML='';
 if(!messages.length){
  container.innerHTML='<div style="text-align:center;padding:60px 20px;opacity:.4"><div style="font-size:40px;margin-bottom:8px">&#128172;</div><div style="font-size:14px">Noch keine Nachrichten</div></div>';
  return;
 }

 var lastDate=null,lastSender=null;
 messages.forEach(function(m){
  var ts=m.created_at?new Date(m.created_at):null;
  var dateStr=ts?formatDate(ts):null;

  if(dateStr&&dateStr!==lastDate){
   var sep=document.createElement('div');sep.className='wa-date-sep';
   sep.innerHTML='<span>'+dateStr+'</span>';
   container.appendChild(sep);lastDate=dateStr;lastSender=null;
  }

  var isOwn=(m.user_id==myId)||(m.sender_id==myId)||(m.sender?.id==myId)||(m.is_mine===true);
  var senderId=m.user_id||m.sender_id||m.sender?.id;
  var isNewSender=senderId!==lastSender;
  lastSender=senderId;

  var row=document.createElement('div');
  row.className='wa-mr '+(isOwn?'wa-mr-out':'wa-mr-in');
  if(m.post_id)row.dataset.postId=m.post_id;
  if(m.id)row.dataset.msgId=m.id;

  /* Avatar */
  if(!isOwn&&isGroup&&isNewSender){
   var av=document.createElement('div');av.className='wa-mr-av';
   var avUrl=m.sender_avatar||m.avatar_url||m.sender?.avatar;
   if(avUrl)av.innerHTML='<img src="'+H.esc(avUrl)+'">';
   else av.textContent=(m.sender_name||m.sender?.name||m.first_name||'?')[0].toUpperCase();
   row.appendChild(av);
  }else if(!isOwn&&isGroup){
   var spacer=document.createElement('div');spacer.style.cssText='width:28px;flex-shrink:0';
   row.appendChild(spacer);
  }

  /* Bubble */
  var bub=document.createElement('div');
  bub.className='wa-bub '+(isOwn?'wa-bub-out':'wa-bub-in');
  if(isNewSender)bub.classList.add(isOwn?'wa-bub-tail-out':'wa-bub-tail-in');

  var html='';

  /* Sender name */
  if(!isOwn&&isGroup&&isNewSender){
   html+='<span class="wa-bub-sender">'+H.esc(m.sender_name||m.sender?.name||'Mitglied')+'</span>';
  }

  /* Content */
  var content=m.content||m.message||'';
  var mType=m.type||m.media_type||m.message_type||'text';
  var fileUrl=m.file_url||m.media_url||m.image_url||'';

  if(mType==='voice'||mType==='audio'){
   html+=voiceHtml(fileUrl);
  }else if(mType==='image'||(fileUrl&&/\.(jpg|jpeg|png|gif|webp)/i.test(fileUrl))){
   html+='<img class="wa-bub-img" src="'+H.esc(fileUrl||content)+'" loading="lazy">';
   if(content&&content!==fileUrl&&!/^https?:/.test(content))html+='<div class="wa-bub-text">'+linkify(H.esc(content))+'</div>';
  }else if(mType==='video'){
   html+='<video src="'+H.esc(fileUrl)+'" controls style="max-width:280px;width:100%;border-radius:6px;margin-bottom:4px"></video>';
  }else if(mType==='file'||mType==='document'){
   html+=fileHtml(fileUrl,m.file_name||content||'Datei',m.file_size);
  }else{
   if(content){
    var escaped=H.esc(content);
    if(/https?:\/\/\S+/.test(content)){var urlM=content.match(/(https?:\/\/\S+)/);if(urlM)html+=linkPreview(urlM[1]);}
    html+='<div class="wa-bub-text">'+linkify(escaped).replace(/\n/g,'<br>')+'</div>';
   }
  }

  /* Time + check */
  var timeStr=ts?ts.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'}):'';
  html+='<span class="wa-bub-meta"><span class="wa-bub-time">'+timeStr+'</span>';
  if(isOwn)html+='<span class="wa-bub-check">&#10003;&#10003;</span>';
  html+='</span>';

  bub.innerHTML=html;

  /* ⋮ Delete button on own messages */
  if(isOwn){
   var menuBtn=document.createElement('button');
   menuBtn.className='wa-bub-menu';
   menuBtn.innerHTML='&#8942;';
   menuBtn.addEventListener('click',function(e){
    e.stopPropagation();
    showBubbleMenu(row,m);
   });
   bub.appendChild(menuBtn);
  }

  row.appendChild(bub);
  container.appendChild(row);
 });

 /* Scroll to bottom */
 requestAnimationFrame(function(){container.scrollTop=container.scrollHeight;});
};

function showBubbleMenu(row,msg){
 var old=document.querySelector('.wa-bub-dd');if(old)old.remove();
 var dd=document.createElement('div');dd.className='wa-bub-dd';
 dd.innerHTML='<button data-a="delete" style="color:#e74c3c">&#128465; L\u00f6schen</button><button data-a="copy">&#128203; Kopieren</button>';
 row.style.position='relative';
 row.appendChild(dd);

 dd.querySelector('[data-a="delete"]').addEventListener('click',async function(){
  dd.remove();
  if(!confirm('Nachricht l\u00f6schen?'))return;
  var pid=msg.post_id||row.dataset.postId;
  var mid=msg.id||row.dataset.msgId;
  try{
   if(pid){await API.del('/posts/'+pid);Toast.success('Gel\u00f6scht');}
   else if(mid){await API.del('/chat-rooms/messages/'+mid);Toast.success('Gel\u00f6scht');}
  }catch(e){Toast.error('Fehler beim L\u00f6schen');}
  row.remove();
 });

 dd.querySelector('[data-a="copy"]').addEventListener('click',function(){
  dd.remove();
  var text=msg.content||'';
  navigator.clipboard?.writeText(text).then(function(){Toast.success('Kopiert');}).catch(function(){});
 });

 setTimeout(function(){document.addEventListener('click',function rm(){dd.remove();document.removeEventListener('click',rm);},{once:true});},50);
}

function formatDate(d){
 var now=new Date();var diff=Math.floor((now-d)/86400000);
 if(diff===0)return 'Heute';
 if(diff===1)return 'Gestern';
 if(diff<7)return['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'][d.getDay()];
 return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric'});
}
function linkify(t){return t.replace(/(https?:\/\/[^\s<]+)/g,'<a href="$1" target="_blank" rel="noopener" style="color:#027eb5;text-decoration:none;word-break:break-all">$1</a>');}
function voiceHtml(url){return '<div class="wa-bub-voice"><button class="wa-bub-voice-play" onclick="var a=this.nextElementSibling;a.paused?a.play():a.pause();this.textContent=a.paused?\'&#9654;\':\'&#10074;&#10074;\'">&#9654;</button><audio src="'+H.esc(url)+'" preload="none"></audio><div class="wa-bub-voice-wave"></div></div>';}
function fileHtml(url,name,size){var ext=(name||'').split('.').pop().toUpperCase();return '<a class="wa-bub-file" href="'+H.esc(url)+'" target="_blank"><div class="wa-bub-file-ico">'+H.esc(ext.substring(0,3))+'</div><div class="wa-bub-file-info"><div class="wa-bub-file-name">'+H.esc(name)+'</div>'+(size?'<div class="wa-bub-file-size">'+formatSize(size)+'</div>':'')+'</div></a>';}
function linkPreview(url){try{var u=new URL(url);return '<a class="wa-bub-link" href="'+H.esc(url)+'" target="_blank"><div class="wa-bub-link-title">'+H.esc(u.hostname)+'</div><div class="wa-bub-link-url">'+H.esc(url.substring(0,60))+'</div></a>';}catch(e){return '';}}
function formatSize(b){if(b<1024)return b+' B';if(b<1048576)return Math.round(b/1024)+' KB';return(b/1048576).toFixed(1)+' MB';}

window.WaChatRender=WaChatRender;
})();
