/**
 * member-wa-chat-render.js v1.0 — WhatsApp Chat Renderer
 * Renders messages with date separators, bubble tails, avatars, timestamps
 * Works for: community feed, group chat, DM, spaces
 */
(function(){
if(!document.getElementById('wa-chat-css')){
 var l=document.createElement('link');l.id='wa-chat-css';l.rel='stylesheet';
 l.href='/assets/css/member-wa-chat.css?v=20260325';document.head.appendChild(l);
}

var WaChatRender={};

/**
 * Render messages into a container
 * @param {Element} container - #wa-msgs element
 * @param {Array} messages - [{content,user_id,sender_name,sender_avatar,created_at,type,file_url,...}]
 * @param {Object} opts - {isGroup,myId,showAvatars}
 */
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
 messages.forEach(function(m,i){
  var ts=m.created_at?new Date(m.created_at):null;
  var dateStr=ts?formatDate(ts):null;

  /* Date separator */
  if(dateStr&&dateStr!==lastDate){
   var sep=document.createElement('div');sep.className='wa-date-sep';
   sep.innerHTML='<span>'+dateStr+'</span>';
   container.appendChild(sep);lastDate=dateStr;lastSender=null;
  }

  var isOwn=m.user_id==myId||m.sender_id==myId;
  var senderId=m.user_id||m.sender_id;
  var isNewSender=senderId!==lastSender;
  lastSender=senderId;

  /* Message row */
  var row=document.createElement('div');
  row.className='wa-mr '+(isOwn?'wa-mr-out':'wa-mr-in');

  /* Avatar for incoming in groups */
  if(!isOwn&&isGroup&&isNewSender){
   var av=document.createElement('div');av.className='wa-mr-av';
   if(m.sender_avatar||m.avatar_url){
    av.innerHTML='<img src="'+H.esc(m.sender_avatar||m.avatar_url)+'">';
   }else{
    av.textContent=(m.sender_name||m.first_name||'?')[0].toUpperCase();
   }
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
   var sName=m.sender_name||m.first_name||H.fullName(m)||'Mitglied';
   html+='<span class="wa-bub-sender">'+H.esc(sName)+'</span>';
  }

  /* Content by type */
  var content=m.content||m.message||'';
  var mType=m.type||m.media_type||'text';
  var fileUrl=m.file_url||m.media_url||m.image_url||'';

  if(mType==='voice'||mType==='audio'){
   html+=voiceHtml(fileUrl,m.duration);
  }else if(mType==='image'||(fileUrl&&/\.(jpg|jpeg|png|gif|webp)/i.test(fileUrl))){
   html+='<img class="wa-bub-img" src="'+H.esc(fileUrl||content)+'" loading="lazy">';
   if(content&&content!==fileUrl)html+='<div class="wa-bub-text">'+linkify(H.esc(content))+'</div>';
  }else if(mType==='video'){
   html+='<video src="'+H.esc(fileUrl)+'" controls style="max-width:280px;width:100%;border-radius:6px;margin-bottom:4px"></video>';
  }else if(mType==='file'||mType==='document'){
   html+=fileHtml(fileUrl,m.file_name||'Datei',m.file_size);
  }else{
   /* Text — detect links */
   var escaped=H.esc(content);
   /* Check for URLs in text */
   if(/https?:\/\/\S+/.test(content)){
    var urlMatch=content.match(/(https?:\/\/\S+)/);
    if(urlMatch)html+=linkPreview(urlMatch[1]);
   }
   html+='<div class="wa-bub-text">'+linkify(escaped).replace(/\n/g,'<br>')+'</div>';
  }

  /* Timestamp + read check */
  var timeStr=ts?ts.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'}):'';
  html+='<span class="wa-bub-meta"><span class="wa-bub-time">'+timeStr+'</span>';
  if(isOwn)html+='<span class="wa-bub-check">&#10003;&#10003;</span>';
  html+='</span>';

  bub.innerHTML=html;
  row.appendChild(bub);
  container.appendChild(row);
 });

 /* Scroll to bottom */
 requestAnimationFrame(function(){container.scrollTop=container.scrollHeight;});
};

/* Render feed posts as chat messages */
WaChatRender.renderFeed=function(container,posts,opts){
 if(!container||!posts)return;
 var msgs=posts.map(function(p){
  return {
   content:p.content,user_id:p.user_id,
   sender_name:H.fullName(p)||p.first_name||'Mitglied',
   sender_avatar:p.avatar_url,
   created_at:p.created_at,
   type:p.image_url?'image':'text',
   image_url:p.image_url,file_url:p.image_url,
   id:p.id,likes_count:p.likes_count,comments_count:p.comments_count
  };
 });
 WaChatRender.render(container,msgs,opts);
};

function formatDate(d){
 var now=new Date();var diff=Math.floor((now-d)/86400000);
 if(diff===0)return 'Heute';
 if(diff===1)return 'Gestern';
 if(diff<7){
  var days=['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
  return days[d.getDay()];
 }
 return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',year:'numeric'});
}

function linkify(text){
 return text.replace(/(https?:\/\/[^\s<]+)/g,'<a href="$1" target="_blank" rel="noopener" style="color:#027eb5;text-decoration:none;word-break:break-all">$1</a>');
}

function voiceHtml(url,dur){
 var d=dur||'0:00';
 return '<div class="wa-bub-voice">'+
  '<button class="wa-bub-voice-play" onclick="this.nextElementSibling.paused?this.nextElementSibling.play():this.nextElementSibling.pause();this.textContent=this.nextElementSibling.paused?\'&#9654;\':\'&#10074;&#10074;\'">&#9654;</button>'+
  '<audio src="'+H.esc(url)+'" preload="none"></audio>'+
  '<div class="wa-bub-voice-wave"></div>'+
  '<span class="wa-bub-voice-dur">'+H.esc(d)+'</span>'+
 '</div>';
}

function fileHtml(url,name,size){
 var ext=(name||'').split('.').pop().toUpperCase();
 var sizeStr=size?formatSize(size):'';
 return '<a class="wa-bub-file" href="'+H.esc(url)+'" target="_blank" rel="noopener">'+
  '<div class="wa-bub-file-ico">'+H.esc(ext.substring(0,3))+'</div>'+
  '<div class="wa-bub-file-info"><div class="wa-bub-file-name">'+H.esc(name)+'</div>'+
  (sizeStr?'<div class="wa-bub-file-size">'+sizeStr+'</div>':'')+
  '</div></a>';
}

function linkPreview(url){
 try{var u=new URL(url);
 return '<a class="wa-bub-link" href="'+H.esc(url)+'" target="_blank" rel="noopener">'+
  '<div class="wa-bub-link-title">'+H.esc(u.hostname)+'</div>'+
  '<div class="wa-bub-link-url">'+H.esc(url.substring(0,60))+'</div></a>';
 }catch(e){return '';}
}

function formatSize(bytes){
 if(bytes<1024)return bytes+' B';
 if(bytes<1048576)return Math.round(bytes/1024)+' KB';
 return (bytes/1048576).toFixed(1)+' MB';
}

window.WaChatRender=WaChatRender;
})();
