/**
 * member-profile.js v2.1 — Profil + Popup mit Fake-Member-Support
 * v2.1: Fake-Member-Profile — Interessen anzeigen, DM-Button ausblenden
 */
(function(){
if(typeof Router==='undefined')return;

/* ─── CSS fuer Popup ─── */
var sty=document.createElement('style');sty.textContent=`
.mp-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:mpFadeIn .2s}
.mp-modal{background:#fff;border-radius:20px;width:100%;max-width:380px;padding:32px 24px 24px;position:relative;text-align:center;animation:mpSlideUp .25s}
.dark .mp-modal{background:#1e293b}
.mp-modal-close{position:absolute;top:12px;right:14px;background:none;border:none;font-size:22px;color:#94a3b8;cursor:pointer;line-height:1}
.mp-modal-av{width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid #e5e7eb;margin-bottom:12px}
.mp-modal-av-ph{width:80px;height:80px;border-radius:50%;background:#e5e7eb;display:inline-flex;align-items:center;justify-content:center;font-size:28px;color:#9ca3af;margin-bottom:12px}
.mp-modal-name{font-size:20px;font-weight:700;margin-bottom:4px}
.mp-modal-role{font-size:13px;color:#64748b;margin-bottom:12px}
.mp-modal-bio{font-size:14px;color:#475569;line-height:1.5;margin-bottom:12px;white-space:pre-wrap;word-break:break-word}
.dark .mp-modal-bio{color:#94a3b8}
.mp-modal-tags{display:flex;flex-wrap:wrap;gap:6px;justify-content:center;margin-bottom:16px}
.mp-modal-tag{font-size:12px;padding:4px 12px;border-radius:20px;background:#f0f9ff;color:#0369a1;font-weight:500}
.dark .mp-modal-tag{background:#1e3a5f;color:#7dd3fc}
.mp-modal-since{font-size:12px;color:#94a3b8;margin-bottom:18px}
.mp-modal-dm{display:inline-flex;align-items:center;gap:6px;padding:10px 24px;border-radius:10px;background:#00a884;color:#fff;border:none;font-size:14px;font-weight:600;cursor:pointer}
.mp-modal-dm:hover{background:#009674}
@keyframes mpFadeIn{from{opacity:0}to{opacity:1}}
@keyframes mpSlideUp{from{transform:translateY(24px);opacity:0}to{transform:translateY(0);opacity:1}}
@media(max-width:480px){.mp-modal{max-width:100%;border-radius:16px;padding:24px 18px 20px}}
`;document.head.appendChild(sty);

/* ═══ /profile Route — Override von pages.js ═══ */
Router.add('/profile',async function(_,el){
 Layout.setTitle('Profil');
 var u=State.user;if(!u){el.innerHTML='<p>Nicht eingeloggt</p>';return;}
 var hasAv=!!(u.avatar_url&&u.avatar_url.length>4);
 var ini=typeof H!=='undefined'&&H.initials?H.initials(u):'?';

 el.innerHTML=
  '<h1 class="page-title">&#128100; Mein Profil</h1>'+
  '<div class="card"><div class="card-body">'+
   '<div style="display:flex;align-items:center;gap:20px;padding-bottom:20px;margin-bottom:20px;border-bottom:1px solid var(--border);flex-wrap:wrap;">'+
    '<div style="position:relative;flex-shrink:0;">'+
     '<div id="pp-av-wrap" style="width:80px;height:80px;border-radius:50%;overflow:hidden;background:var(--primary,#3b82f6);display:flex;align-items:center;justify-content:center;border:3px solid var(--border);">'+
      (hasAv?'<img id="pp-av-img" src="'+H.esc(u.avatar_url)+'" style="width:100%;height:100%;object-fit:cover;">':'<span id="pp-av-img" style="font-size:28px;font-weight:700;color:#fff;">'+ini+'</span>')+
     '</div>'+
     '<label for="pp-av-file" style="position:absolute;bottom:0;right:0;width:26px;height:26px;border-radius:50%;background:var(--primary,#3b82f6);color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:12px;border:2px solid #fff;">&#9998;</label>'+
     '<input type="file" id="pp-av-file" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;">'+
    '</div>'+
    '<div style="flex:1;min-width:150px;">'+
     '<div style="font-weight:700;font-size:17px;margin-bottom:2px;">'+H.esc(u.first_name||'')+' '+H.esc(u.last_name||u.name||'')+'</div>'+
     '<div style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">'+H.esc(u.email||'')+'</div>'+
     '<span class="badge '+(u.role==='admin'?'badge-info':'badge-neutral')+'">'+(u.role||'member')+'</span>'+
     '<div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">'+
      '<label for="pp-av-file" class="btn btn-primary btn-sm" style="cursor:pointer;">&#128247; Foto hochladen</label>'+
      '<button id="pp-av-rm" class="btn btn-ghost btn-sm" style="'+(hasAv?'':'display:none')+'">Entfernen</button>'+
     '</div>'+
     '<div style="font-size:11px;color:var(--text-muted);margin-top:4px;">JPG, PNG, WebP &middot; Max 2 MB</div>'+
    '</div>'+
   '</div>'+
   '<div class="form-row">'+
    '<div class="form-group"><label class="form-label">Vorname</label><input class="form-input" id="p-first" value="'+H.esc(u.first_name||u.name?.split(' ')[0]||'')+'"></div>'+
    '<div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="p-last" value="'+H.esc(u.last_name||'')+'"></div>'+
   '</div>'+
   '<div class="form-group"><label class="form-label">E-Mail</label><input class="form-input" type="email" id="p-email" value="'+H.esc(u.email||'')+'" disabled></div>'+
   '<div class="form-group"><label class="form-label">Bio</label>'+
    '<textarea class="form-textarea" id="p-bio" maxlength="500" rows="3" placeholder="Erz&auml;hle etwas &uuml;ber dich..." style="resize:vertical">'+H.esc(u.bio||'')+'</textarea>'+
    '<div style="text-align:right;font-size:12px;color:var(--text-muted);margin-top:4px"><span id="p-bio-cnt">'+(u.bio?u.bio.length:0)+'</span>/500</div>'+
   '</div>'+
   '<button class="btn btn-primary" id="save-profile">&#128190; Speichern</button>'+
  '</div></div>'+
  '<div class="card mt-4"><div class="card-body">'+
   '<h3 style="margin:0 0 16px;font-size:16px;">&#128274; Passwort &auml;ndern</h3>'+
   '<div class="form-group"><label class="form-label">Aktuelles Passwort</label><input class="form-input" type="password" id="p-pw-old" placeholder="&middot;&middot;&middot;&middot;&middot;&middot;&middot;&middot;"></div>'+
   '<div class="form-group"><label class="form-label">Neues Passwort</label><input class="form-input" type="password" id="p-pw" placeholder="Mind. 8 Zeichen"></div>'+
   '<button class="btn btn-secondary" id="save-pw">&#128273; Passwort &auml;ndern</button>'+
  '</div></div>'+
  '<div class="card mt-4" id="telephony-consent-panel"></div>'+
  '<div class="card mt-4"><div class="card-header"><h3>Datenschutz (DSGVO)</h3></div><div class="card-body">'+
   '<div class="flex gap-3">'+
    '<button class="btn btn-secondary" id="export-data">&#128229; Meine Daten exportieren</button>'+
    '<button class="btn btn-danger" id="delete-data">&#128465; Datenl&ouml;schung beantragen</button>'+
   '</div>'+
  '</div></div>';

 document.getElementById('p-bio')?.addEventListener('input',function(){document.getElementById('p-bio-cnt').textContent=this.value.length;});
 document.getElementById('pp-av-file')?.addEventListener('change',async function(e){var file=e.target.files[0];if(!file)return;if(file.size>2*1024*1024){Toast.error('Max 2 MB');e.target.value='';return;}Toast.info('Hochladen...');var fd=new FormData();fd.append('file',file);try{var res=await fetch(API.base+'/avatar/upload',{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});var d=await res.json();var url=d?.data?.avatar_url||d?.avatar_url;if(res.ok&&url){var w=document.getElementById('pp-av-wrap');if(w)w.innerHTML='<img id="pp-av-img" src="'+H.esc(url)+'" style="width:100%;height:100%;object-fit:cover;">';var rm=document.getElementById('pp-av-rm');if(rm)rm.style.display='inline-flex';if(State.user)State.user.avatar_url=url;Toast.success('Profilbild gespeichert!');}else Toast.error(d?.message||'Fehler');}catch(ex){Toast.error('Upload-Fehler');}e.target.value='';});
 document.getElementById('pp-av-rm')?.addEventListener('click',async function(){if(!confirm('Profilbild entfernen?'))return;try{await API.patch('/users/me',{avatar_url:''});var w=document.getElementById('pp-av-wrap');if(w)w.innerHTML='<span id="pp-av-img" style="font-size:28px;font-weight:700;color:#fff;">'+ini+'</span>';this.style.display='none';if(State.user)State.user.avatar_url=null;Toast.success('Entfernt');}catch(ex){Toast.error('Fehler');}});
 document.getElementById('save-profile')?.addEventListener('click',async function(){var p={first_name:(document.getElementById('p-first')?.value||'').trim(),last_name:(document.getElementById('p-last')?.value||'').trim(),bio:document.getElementById('p-bio')?.value||''};var res=await API.patch('/users/me',p);if(res){if(State.user){State.user.first_name=p.first_name;State.user.last_name=p.last_name;State.user.bio=p.bio;}Toast.success('Profil aktualisiert!');}});
 document.getElementById('save-pw')?.addEventListener('click',async function(){var o=document.getElementById('p-pw-old')?.value,n=document.getElementById('p-pw')?.value;if(!o){Toast.error('Aktuelles Passwort eingeben');return;}if(!n||n.length<8){Toast.error('Mind. 8 Zeichen');return;}var res=await API.patch('/users/me',{current_password:o,new_password:n});if(res){document.getElementById('p-pw-old').value='';document.getElementById('p-pw').value='';Toast.success('Passwort ge\u00e4ndert!');}});
 document.getElementById('export-data')?.addEventListener('click',async function(){var d=await API.get('/privacy/my-data');if(d){var b=new Blob([JSON.stringify(d,null,2)],{type:'application/json'});var a=document.createElement('a');a.href=URL.createObjectURL(b);a.download='meine-daten.json';a.click();Toast.success('Exportiert!');}});
 document.getElementById('delete-data')?.addEventListener('click',async function(){if(!confirm('Alle Daten l\u00f6schen?'))return;var res=await API.post('/privacy/delete-request');if(res)Toast.info('Anfrage eingereicht.');});
 if(typeof MemberTelephonyConsent!=='undefined'){try{var ch=await API.get('/member/telephony/consents');if(ch&&!ch.error)MemberTelephonyConsent.init('telephony-consent-panel');else document.getElementById('telephony-consent-panel')?.remove();}catch(e){document.getElementById('telephony-consent-panel')?.remove();}}else document.getElementById('telephony-consent-panel')?.remove();
},{auth:true});

/* ═══ Profil-Popup v2.1 — Fake Member Support ═══ */
window.showMemberProfile=async function(uid){
 if(!uid)return;
 if(State.user&&+uid===+State.user.id){Router.navigate('/profile');return;}

 var isFake=parseInt(uid)>=900000;
 var ov=document.createElement('div');ov.className='mp-overlay';
 ov.innerHTML='<div class="mp-modal"><button class="mp-modal-close">&times;</button><div style="padding:20px 0;color:#94a3b8">Lade...</div></div>';
 document.body.appendChild(ov);
 ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
 ov.querySelector('.mp-modal-close').onclick=function(){ov.remove();};

 try{
  var r=await API.get('/users/'+uid+'/public-profile');
  var p=r?.data||r;
  if(!p||!p.name){
   ov.querySelector('.mp-modal').innerHTML='<button class="mp-modal-close" onclick="this.closest(\'.mp-overlay\').remove()">&times;</button><div style="padding:20px;color:#94a3b8">Nicht gefunden</div>';
   return;
  }

  var avH=p.avatar_url
   ?'<img class="mp-modal-av" src="'+H.esc(p.avatar_url)+'">'
   :'<div class="mp-modal-av-ph">&#128100;</div>';

  var rl={admin:'Coach',member:'Mitglied',free:'Mitglied',superadmin:'Admin'};
  var since=p.member_since?new Date(p.member_since).toLocaleDateString('de-DE',{month:'long',year:'numeric'}):'';

  // v2.1: Interests as tags
  var tagsH='';
  if(p.interests){
   var tags=p.interests.split(',').map(function(t){return t.trim();}).filter(Boolean);
   if(tags.length){
    tagsH='<div class="mp-modal-tags">'+tags.map(function(t){
     return '<span class="mp-modal-tag">'+H.esc(t)+'</span>';
    }).join('')+'</div>';
   }
  }

  // v2.1: No DM button for fake members
  var dmH=isFake?'':'<button class="mp-modal-dm" id="mp-dm-btn">&#128172; Nachricht</button>';

  ov.querySelector('.mp-modal').innerHTML='<button class="mp-modal-close">&times;</button>'+avH+
   '<div class="mp-modal-name">'+H.esc(p.name)+'</div>'+
   '<div class="mp-modal-role">'+(rl[p.role]||'Mitglied')+'</div>'+
   (p.bio?'<div class="mp-modal-bio">'+H.esc(p.bio)+'</div>':'')+
   tagsH+
   (since?'<div class="mp-modal-since">Mitglied seit '+since+'</div>':'')+
   dmH;

  ov.querySelector('.mp-modal-close').onclick=function(){ov.remove();};
  if(!isFake){
   document.getElementById('mp-dm-btn')?.addEventListener('click',async function(){
    ov.remove();try{await API.post('/chat-rooms/dm/'+uid);}catch(e){}Router.navigate('/messages');
   });
  }
 }catch(er){
  ov.querySelector('.mp-modal').innerHTML='<button class="mp-modal-close" onclick="this.closest(\'.mp-overlay\').remove()">&times;</button><div style="padding:20px;color:#ef4444">Fehler</div>';
 }
};
})();
