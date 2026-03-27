/**
 * member-wa-group-delete-sidebar.js v1.0
 * Fuegt 3-Punkte-Menu auf Gruppen-Items in der Sidebar hinzu
 * Optionen: Gruppe loeschen (Owner) / Verlassen (Member)
 */
(function(){
'use strict';

// Nach jedem renderItems die Buttons injizieren
var _bound=false;
setInterval(function(){
 if(typeof WaDash==='undefined')return;
 if(location.pathname!=='/dashboard')return;
 var items=document.querySelectorAll('#wa-items .wa-it[data-id^="rm-"]');
 if(!items.length)return;
 items.forEach(function(el){
  if(el.dataset.menuDone)return;
  el.dataset.menuDone='1';
  el.style.position='relative';

  var btn=document.createElement('button');
  btn.className='wgd-menu-btn';
  btn.innerHTML='&#8942;';
  btn.title='Optionen';
  el.appendChild(btn);

  btn.addEventListener('click',function(e){
   e.stopPropagation();
   e.preventDefault();
   var roomId=el.dataset.id.replace('rm-','');
   showGroupMenu(roomId,btn);
  });
 });

 if(!_bound){_bound=true;injectStyles();}
},800);

async function showGroupMenu(roomId,triggerBtn){
 closeMenus();
 triggerBtn.disabled=true;

 // Raum-Daten laden
 var roomData=null;
 try{
  var r=await API.get('/chat-rooms/'+roomId+'/messages?limit=1');
  roomData=r&&r.room;
 }catch(e){}
 triggerBtn.disabled=false;
 if(!roomData)return;

 var myId=State.user&&State.user.id;
 var myMember=(roomData.members||[]).find(function(m){return String(m.id)===String(myId);});
 var isOwner=myMember&&myMember.role==='owner';
 var groupName=roomData.name||'Gruppe';

 var dd=document.createElement('div');
 dd.className='wgd-dropdown';
 dd.innerHTML=
  '<div class="wgd-dd-header">'+H.esc(groupName)+'</div>'+
  (isOwner
   ? '<button class="wgd-dd-item wgd-dd-danger" data-action="delete">&#128465; Gruppe l\u00f6schen</button>'
   : '<button class="wgd-dd-item" data-action="leave">&#128682; Gruppe verlassen</button>');

 triggerBtn.parentElement.appendChild(dd);

 // L\u00f6schen
 dd.querySelector('[data-action="delete"]')?.addEventListener('click',async function(e){
  e.stopPropagation();
  if(!confirm('Gruppe "'+groupName+'" wirklich f\u00fcr alle Mitglieder l\u00f6schen?\n\nDies kann nicht r\u00fcckg\u00e4ngig gemacht werden.'))return;
  this.disabled=true;this.textContent='L\u00f6sche...';
  try{
   var res=await fetch(API.base+'/chat-rooms/'+roomId+'/delete-group',{
    method:'DELETE',
    headers:{'Authorization':'Bearer '+State.token,'Content-Type':'application/json'},
    credentials:'include'
   });
   if(res.ok){
    closeMenus();
    Toast.success('Gruppe gel\u00f6scht');
    // Sidebar neu laden
    if(typeof WaDash!=='undefined')WaDash.switchSection('chats');
   }else{
    var d={};try{d=await res.json();}catch(ex){}
    Toast.error(d.message||'Fehler beim L\u00f6schen');
    this.disabled=false;this.textContent='&#128465; Gruppe l\u00f6schen';
   }
  }catch(ex){
   Toast.error('Verbindungsfehler');
   this.disabled=false;this.textContent='&#128465; Gruppe l\u00f6schen';
  }
 });

 // Verlassen
 dd.querySelector('[data-action="leave"]')?.addEventListener('click',async function(e){
  e.stopPropagation();
  if(!confirm('Gruppe "'+groupName+'" wirklich verlassen?'))return;
  this.disabled=true;this.textContent='Verlasse...';
  try{
   var res=await fetch(API.base+'/chat-rooms/'+roomId,{
    method:'DELETE',
    headers:{'Authorization':'Bearer '+State.token},
    credentials:'include'
   });
   if(res.ok){
    closeMenus();
    Toast.info('Gruppe verlassen');
    if(typeof WaDash!=='undefined')WaDash.switchSection('chats');
   }else{
    Toast.error('Fehler');
    this.disabled=false;this.textContent='&#128682; Gruppe verlassen';
   }
  }catch(ex){
   Toast.error('Verbindungsfehler');
   this.disabled=false;this.textContent='&#128682; Gruppe verlassen';
  }
 });

 // Ausserhalb klicken = schliessen
 setTimeout(function(){
  document.addEventListener('click',function rm(ev){
   if(!dd.contains(ev.target)){closeMenus();document.removeEventListener('click',rm);}
  });
 },50);
}

function closeMenus(){
 document.querySelectorAll('.wgd-dropdown').forEach(function(d){d.remove();});
}

function injectStyles(){
 if(document.getElementById('wgd-css'))return;
 var s=document.createElement('style');s.id='wgd-css';
 s.textContent=
  '.wgd-menu-btn{position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;font-size:18px;color:var(--text-muted,#667781);padding:4px 6px;border-radius:6px;opacity:0;transition:opacity .2s;z-index:2;line-height:1}'+
  '.wa-it:hover .wgd-menu-btn,.wa-it.active .wgd-menu-btn{opacity:1}'+
  '@media(max-width:768px){.wgd-menu-btn{opacity:1}}'+
  '.wgd-menu-btn:hover{background:rgba(0,0,0,.06)}'+
  '.wgd-dropdown{position:absolute;right:4px;top:100%;background:var(--bg-card,#fff);border:1px solid var(--border,#e9edef);border-radius:10px;box-shadow:0 4px 16px rgba(0,0,0,.12);z-index:10;min-width:200px;overflow:hidden}'+
  '.wgd-dd-header{padding:10px 14px;font-weight:600;font-size:13px;color:var(--text-muted,#667781);border-bottom:1px solid var(--border,#e9edef)}'+
  '.wgd-dd-item{display:block;width:100%;background:none;border:none;text-align:left;padding:10px 14px;font-size:14px;cursor:pointer;color:var(--text,#111b21);transition:background .15s}'+
  '.wgd-dd-item:hover{background:rgba(0,0,0,.04)}'+
  '.wgd-dd-danger{color:#ef4444}'+
  '.wgd-dd-danger:hover{background:rgba(239,68,68,.06)}';
 document.head.appendChild(s);
}

})();
