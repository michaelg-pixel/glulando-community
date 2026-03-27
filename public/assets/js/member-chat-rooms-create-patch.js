/**
 * member-chat-rooms-create-patch.js v1.0
 * Patches:
 * 1. Removes credits display from group creation modal
 * 2. Shows invite link for secret groups after creation
 * 3. Redirects to /dashboard instead of /messages/{id}
 * Loads AFTER member-chat-rooms-create.js
 */
(function(){
'use strict';

var _origShow = window.showCreateGroupModal;
if(!_origShow) return;

window.showCreateGroupModal = async function(){
 await _origShow();

 /* 1. Remove credits display */
 setTimeout(function(){
  var body = document.querySelector('#cg-modal .cg-body, #cg-modal-wrap .cg-body');
  if(!body) return;
  body.querySelectorAll('div').forEach(function(d){
   if(d.textContent.indexOf('Credits') !== -1 && d.textContent.indexOf('kostet') !== -1){
    d.remove();
   }
  });

  /* 2+3. Override submit button handler */
  var oldBtn = document.getElementById('cg-submit');
  if(!oldBtn) return;
  var newBtn = oldBtn.cloneNode(true);
  oldBtn.parentNode.replaceChild(newBtn, oldBtn);

  newBtn.addEventListener('click', async function(){
   var nameEl = document.getElementById('cg-name');
   var name = nameEl?.value?.trim();
   if(!name){ Toast.error('Gruppenname eingeben'); if(nameEl) nameEl.focus(); return; }
   if(name.length < 2){ Toast.error('Name: mindestens 2 Zeichen'); return; }

   var desc = document.getElementById('cg-desc')?.value?.trim() || null;
   var cgMembers = document.getElementById('cg-members');
   var ids = cgMembers
    ? [].slice.call(cgMembers.querySelectorAll('.cg-check:checked')).map(function(c){ return parseInt(c.value); })
    : [];

   /* Read visibility state */
   var isPublic = document.getElementById('cg-vis-public')?.classList.contains('active') || false;

   /* Read avatar */
   var avImg = document.querySelector('.cg-av-preview');
   var avatarUrl = avImg ? avImg.src : null;

   newBtn.disabled = true;
   newBtn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';

   var payload = { type:'group', name:name, description:desc, is_public:isPublic, member_ids:ids };
   if(avatarUrl) payload.avatar_url = avatarUrl;

   try{
    var res = await API.post('/chat-rooms', payload);
    if(res?.room_id){
     /* Close create modal */
     var wrap = document.getElementById('cg-modal-wrap');
     if(wrap) wrap.remove();
     document.querySelectorAll('[id^="cg-modal"]').forEach(function(el){el.remove();});

     /* 2. Show invite link for secret groups */
     if(!isPublic && res.invite_link){
      showInviteLinkModal(res.invite_link, name, res.room_id);
     }else{
      Toast.success('Gruppe erstellt!');
      goToDashboardRoom(res.room_id);
     }
    }else{
     newBtn.disabled = false;
     newBtn.innerHTML = '&#10003; Gruppe erstellen';
    }
   }catch(ex){
    newBtn.disabled = false;
    newBtn.innerHTML = '&#10003; Gruppe erstellen';
    Toast.error('Fehler beim Erstellen');
   }
  });
 }, 100);
};

function showInviteLinkModal(link, groupName, roomId){
 document.getElementById('cg-invite-modal')?.remove();
 var ov = document.createElement('div');
 ov.id = 'cg-invite-modal';
 ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1010;display:flex;align-items:center;justify-content:center;padding:16px';
 ov.innerHTML =
  '<div style="background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:440px;padding:24px;box-shadow:0 20px 60px rgba(0,0,0,.3)">'+
   '<div style="text-align:center;margin-bottom:16px">'+
    '<div style="font-size:40px;margin-bottom:8px">&#128279;</div>'+
    '<h3 style="margin:0 0 4px;font-size:17px;font-weight:700">Gruppe erstellt!</h3>'+
    '<p style="margin:0;font-size:13px;color:var(--text-muted)">Teile diesen Link, um Leute in <strong>'+H.esc(groupName)+'</strong> einzuladen:</p>'+
   '</div>'+
   '<div style="display:flex;gap:8px;margin-bottom:16px">'+
    '<input id="cg-invite-url" readonly value="'+H.esc(link)+'" style="flex:1;padding:10px 12px;border:1px solid var(--border,#e5e7eb);border-radius:10px;font-size:13px;background:var(--bg-hover,#f3f4f6);font-family:monospace;color:var(--text)">'+
    '<button id="cg-copy-link" style="padding:10px 16px;border-radius:10px;border:none;background:var(--primary,#3b82f6);color:#fff;font-weight:600;cursor:pointer;font-size:13px;white-space:nowrap">Kopieren</button>'+
   '</div>'+
   '<div style="text-align:center">'+
    '<button id="cg-invite-done" style="padding:10px 28px;border-radius:10px;border:1px solid var(--border,#e5e7eb);background:none;cursor:pointer;font-size:14px;font-weight:600;color:var(--text);font-family:inherit">Weiter zur Gruppe</button>'+
   '</div>'+
  '</div>';
 document.body.appendChild(ov);

 document.getElementById('cg-copy-link').addEventListener('click', function(){
  var inp = document.getElementById('cg-invite-url');
  if(!inp) return;
  if(navigator.clipboard){
   navigator.clipboard.writeText(inp.value).then(function(){
    Toast.success('Link kopiert!');
    document.getElementById('cg-copy-link').textContent = 'Kopiert!';
   });
  }else{
   inp.select(); document.execCommand('copy');
   Toast.success('Link kopiert!');
  }
 });

 document.getElementById('cg-invite-done').addEventListener('click', function(){
  ov.remove();
  goToDashboardRoom(roomId);
 });

 ov.addEventListener('click', function(e){
  if(e.target === ov){ ov.remove(); goToDashboardRoom(roomId); }
 });
}

function goToDashboardRoom(roomId){
 /* 3. Redirect to /dashboard and open the room in chat section */
 if(location.pathname === '/dashboard' && typeof WaDash !== 'undefined'){
  WaDash.switchSection('chats');
  setTimeout(function(){
   WaDash.selectItem('rm-'+roomId, {id:'rm-'+roomId, type:'room', name:'Gruppe'});
  }, 500);
 }else{
  Router.navigate('/dashboard');
  setTimeout(function(){
   if(typeof WaDash !== 'undefined'){
    WaDash.switchSection('chats');
    setTimeout(function(){
     WaDash.selectItem('rm-'+roomId, {id:'rm-'+roomId, type:'room', name:'Gruppe'});
    }, 500);
   }
  }, 800);
 }
}

})();
