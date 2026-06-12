/**
 * member-wa-feed-edit-post.js v1.0
 * Bearbeiten-Button (Inline-Edit) fuer Admin-eigene Posts im Dashboard-Feed.
 * Nur Admin/SuperAdmin, nur eigene Posts (data-author-id == State.user.id).
 * Member sehen den Button nicht. Speichern via PATCH /posts/{id}.
 * Additiv: aendert keine bestehenden Files. MutationObserver-Pattern wie
 * member-wa-msg-actions.js. Mobil-optimiert (volle Breite, grosse Touch-Targets).
 */
(function(){
'use strict';

function isAdm(){
 return typeof State!=='undefined'&&State.user&&(State.user.role==='admin'||State.user.role==='superadmin');
}
function myId(){
 return (typeof State!=='undefined'&&State.user)?parseInt(State.user.id,10):0;
}

/* CSS einmalig */
if(!document.getElementById('wfc-edit-css')){
 var s=document.createElement('style');s.id='wfc-edit-css';
 s.textContent=
  '.wfc-edit-btn{background:none;border:none;cursor:pointer;padding:2px;color:#8696a0;font-size:14px;line-height:1}'+
  '.wfc-edit-btn:hover{color:#00a884}'+
  '.wfc-edit-box{padding:8px 12px 0}'+
  '.wfc-edit-box textarea{width:100%;box-sizing:border-box;border:1px solid #00a884;border-radius:8px;padding:10px;font-size:13px;line-height:1.5;font-family:inherit;resize:vertical;min-height:80px;outline:none}'+
  '.wfc-edit-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:8px;flex-wrap:wrap}'+
  '.wfc-edit-actions button{padding:8px 16px;border-radius:8px;border:none;cursor:pointer;font-size:13px;font-family:inherit;font-weight:600}'+
  '.wfc-edit-save{background:#00a884;color:#fff}'+
  '.wfc-edit-save:disabled{opacity:.6;cursor:default}'+
  '.wfc-edit-cancel{background:#f0f2f5;color:#374151}'+
  '@media(max-width:768px){.wfc-edit-actions button{flex:1}}';
 document.head.appendChild(s);
}

function injectBtn(card){
 if(!isAdm())return;
 var authorId=parseInt(card.dataset.authorId||'0',10);
 if(!authorId||authorId!==myId())return; /* nur eigene Posts */
 var menu=card.querySelector('.wfc-menu');
 if(!menu||menu.querySelector('.wfc-edit-btn'))return;
 var pid=card.dataset.postId;if(!pid)return;
 var btn=document.createElement('button');
 btn.className='wfc-edit-btn';btn.title='Bearbeiten';
 btn.innerHTML='\u270F\uFE0F';
 /* Edit-Button vor den anderen Menue-Buttons einsetzen */
 menu.insertBefore(btn,menu.firstChild);
 btn.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();openEdit(card,pid);});
}

function openEdit(card,pid){
 var body=card.querySelector('.wfc-body.post-content');
 if(!body||card.querySelector('.wfc-edit-box'))return;
 var raw=body.dataset.raw!=null?decodeEntities(body.dataset.raw):(body.textContent||'');
 body.style.display='none';

 var box=document.createElement('div');box.className='wfc-edit-box';
 var ta=document.createElement('textarea');ta.value=raw;ta.maxLength=5000;
 var acts=document.createElement('div');acts.className='wfc-edit-actions';
 var cancel=document.createElement('button');cancel.className='wfc-edit-cancel';cancel.textContent='Abbrechen';
 var save=document.createElement('button');save.className='wfc-edit-save';save.textContent='Speichern';
 acts.appendChild(cancel);acts.appendChild(save);
 box.appendChild(ta);box.appendChild(acts);
 body.parentNode.insertBefore(box,body.nextSibling);
 ta.focus();

 function close(){box.remove();body.style.display='';}
 cancel.addEventListener('click',close);

 save.addEventListener('click',async function(){
  var val=ta.value.trim();
  if(!val){if(typeof Toast!=='undefined')Toast.error('Beitrag darf nicht leer sein');return;}
  save.disabled=true;save.textContent='...';
  try{
   /* API.patch liefert bei Fehler null (kein throw) + zeigt eigenen Toast */
   var res=await API.patch('/posts/'+pid,{content:val});
   if(res===null){save.disabled=false;save.textContent='Speichern';return;}
   /* Body aktualisieren */
   body.dataset.raw=encodeEntities(val);
   var role=body.dataset.role||'member';
   body.innerHTML=(typeof renderContent==='function')?renderContent(val,role):escHtml(val);
   close();
   if(typeof Toast!=='undefined')Toast.success('Gespeichert');
  }catch(err){
   if(typeof Toast!=='undefined')Toast.error('Fehler beim Speichern');
   save.disabled=false;save.textContent='Speichern';
  }
 });
}

/* data-raw nutzt H.esc beim Rendern -> hier dieselbe Entity-Logik umkehren */
function decodeEntities(str){
 var t=document.createElement('textarea');t.innerHTML=str;return t.value;
}
function encodeEntities(str){
 if(typeof H!=='undefined'&&typeof H.esc==='function')return H.esc(str);
 return escHtml(str);
}
function escHtml(str){
 return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

var _obs=new MutationObserver(function(){
 document.querySelectorAll('.wfc-card.feed-post:not([data-edit-bound])').forEach(function(card){
  card.dataset.editBound='1';
  injectBtn(card);
 });
});
_obs.observe(document.body,{childList:true,subtree:true});

/* initial sweep falls Karten schon da sind */
document.querySelectorAll('.wfc-card.feed-post:not([data-edit-bound])').forEach(function(card){
 card.dataset.editBound='1';injectBtn(card);
});
})();
