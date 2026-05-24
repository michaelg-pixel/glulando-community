/**
 * member-chat-rooms-create-patch.js v1.3
 * v1.3: Header umbenannt → "💬 Neuer Gruppen-Chat" (klarer Chat-Kontext,
 *       Abgrenzung zu Community-Spaces). Chat-Rooms bleiben bestehen.
 * v1.2: GUARD — Default-Sichtbarkeit auf Öffentlich gesetzt + entfernt fremde
 *       Composer-Chips (Umfrage/Countdown/Video-Link/Geplant), die globale
 *       Composer-Observer ins Gruppen-Modal injizieren. Scoped MutationObserver
 *       nur auf #cg-modal, disconnect beim Schliessen → kein Body-Loop.
 * v1.1: Fix avatar upload — use /upload/image instead of /avatar/upload
 *       to prevent overwriting user's personal avatar
 * v1.0: Remove credits, invite link, dashboard redirect
 * Loads AFTER member-chat-rooms-create.js
 */
(function(){
'use strict';

var _origShow = window.showCreateGroupModal;
if(!_origShow) return;

/* ── GUARD: Default Öffentlich ── */
function applyVisibilityDefault(){
 var pub = document.getElementById('cg-vis-public');
 var sec = document.getElementById('cg-vis-secret');
 if(pub && sec){ pub.classList.add('active'); sec.classList.remove('active'); }
}

/* ── GUARD: fremde Composer-Chips aus dem Modal entfernen ── */
function stripStrayComposerChips(){
 var modal = document.getElementById('cg-modal');
 if(!modal) return;
 /* composer-extras Buttons (Video-Link / Geplant) */
 modal.querySelectorAll('.wce-btn').forEach(function(b){ b.remove(); });
 /* Text-basiert (Umfrage/Countdown/...), aber NIE modal-eigene cg-* Buttons */
 modal.querySelectorAll('button').forEach(function(b){
  if(b.id && b.id.indexOf('cg-') === 0) return;
  var t = (b.textContent || '').replace(/[^\wäöüÄÖÜß]/g, '');
  if(/^(VideoLink|Umfrage|Countdown|Geplant)$/i.test(t)) b.remove();
 });
}

var _cgGuardObs = null;
function installModalGuardObserver(){
 var modal = document.getElementById('cg-modal');
 if(!modal) return;
 if(_cgGuardObs){ _cgGuardObs.disconnect(); _cgGuardObs = null; }
 _cgGuardObs = new MutationObserver(function(){
  if(!document.getElementById('cg-modal')){ _cgGuardObs.disconnect(); _cgGuardObs = null; return; }
  stripStrayComposerChips();
 });
 /* scoped nur aufs Modal — kein document.body-Loop */
 _cgGuardObs.observe(modal, { childList:true, subtree:true });
}

window.showCreateGroupModal = async function(){
 await _origShow();

 setTimeout(function(){
  var body = document.querySelector('#cg-modal .cg-body, #cg-modal-wrap .cg-body');
  if(!body) return;

  /* 0. GUARD: Default Öffentlich + Fremd-Chips entfernen + Observer */
  applyVisibilityDefault();
  stripStrayComposerChips();
  installModalGuardObserver();

  /* v1.3: Header umbenennen → klarer Chat-Kontext */
  var cgHead = document.querySelector('#cg-modal .cg-head h3');
  if(cgHead) cgHead.innerHTML = '&#128172; Neuer Gruppen-Chat';

  /* 1. Remove credits display */
  body.querySelectorAll('div').forEach(function(d){
   if(d.textContent.indexOf('Credits') !== -1 && d.textContent.indexOf('kostet') !== -1){
    d.remove();
   }
  });

  /* 4. Fix avatar upload — replace handler to use /upload/image */
  var avFile = document.getElementById('cg-av-file');
  if(avFile){
   var newFile = avFile.cloneNode(true);
   avFile.parentNode.replaceChild(newFile, avFile);
   newFile.addEventListener('change', async function(e){
    var file = e.target.files[0];
    if(!file) return;
    if(file.size > 2*1024*1024){ Toast.error('Max 2 MB'); e.target.value=''; return; }
    Toast.info('Wird hochgeladen...');
    var fd = new FormData();
    fd.append('file', file);
    fd.append('type', 'group_avatar');
    try{
     var res = await fetch(API.base + '/upload/image', {
      method:'POST',
      headers:{'Authorization':'Bearer '+State.token},
      credentials:'include',
      body:fd
     });
     var d = await res.json();
     var url = d?.data?.url || d?.url;
     if(res.ok && url){
      var avCircle = document.getElementById('cg-av-circle');
      var emoji = document.getElementById('cg-av-emoji');
      if(emoji) emoji.style.display = 'none';
      var existImg = avCircle?.querySelector('img.cg-av-preview');
      if(!existImg && avCircle){
       existImg = document.createElement('img');
       existImg.className = 'cg-av-preview';
       existImg.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:50%;';
       avCircle.insertBefore(existImg, avCircle.querySelector('.cg-av-edit'));
      }
      if(existImg) existImg.src = url;
      Toast.success('Gruppenbild gesetzt!');
     }else{
      Toast.error(d?.message || 'Upload fehlgeschlagen');
     }
    }catch(ex){ Toast.error('Upload-Fehler'); }
    e.target.value = '';
   });
   /* Re-bind click on circle to trigger new file input */
   var avCircle = document.getElementById('cg-av-circle');
   if(avCircle){
    var newCircle = avCircle.cloneNode(true);
    /* Move newFile into newCircle */
    var oldFileInClone = newCircle.querySelector('#cg-av-file');
    if(oldFileInClone) oldFileInClone.parentNode.replaceChild(newFile, oldFileInClone);
    avCircle.parentNode.replaceChild(newCircle, avCircle);
    newCircle.addEventListener('click', function(){ newFile.click(); });
   }
  }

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

   var isPublic = document.getElementById('cg-vis-public')?.classList.contains('active') || false;

   var avImg = document.querySelector('.cg-av-preview');
   var avatarUrl = avImg ? avImg.src : null;

   newBtn.disabled = true;
   newBtn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';

   var payload = { type:'group', name:name, description:desc, is_public:isPublic, member_ids:ids };
   if(avatarUrl) payload.avatar_url = avatarUrl;

   try{
    var res = await API.post('/chat-rooms', payload);
    if(res?.room_id){
     if(_cgGuardObs){ _cgGuardObs.disconnect(); _cgGuardObs = null; }
     var wrap = document.getElementById('cg-modal-wrap');
     if(wrap) wrap.remove();
     document.querySelectorAll('[id^="cg-modal"]').forEach(function(el){el.remove();});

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
