/**
 * member-profile.js v1.1 — Profil-Popup + Bio-Patch fuer /profile
 * showMemberProfile(userId): Modal mit fremdem Profil
 * Bio-Textarea Injection in bestehende /profile Seite
 */
(function(){

/* ─── CSS ─── */
var sty=document.createElement('style');sty.textContent=`
/* ─── Profil-Popup (Modal) ─── */
.mp-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:mpFadeIn .2s}
.mp-modal{background:#fff;border-radius:20px;width:100%;max-width:380px;padding:32px 24px 24px;position:relative;text-align:center;animation:mpSlideUp .25s}
.dark .mp-modal{background:#1e293b}
.mp-modal-close{position:absolute;top:12px;right:14px;background:none;border:none;font-size:22px;color:#94a3b8;cursor:pointer;line-height:1}
.mp-modal-av{width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid #e5e7eb;margin-bottom:12px}
.mp-modal-av-ph{width:80px;height:80px;border-radius:50%;background:#e5e7eb;display:inline-flex;align-items:center;justify-content:center;font-size:28px;color:#9ca3af;margin-bottom:12px}
.mp-modal-name{font-size:20px;font-weight:700;margin-bottom:4px}
.mp-modal-role{font-size:13px;color:#64748b;margin-bottom:12px}
.mp-modal-bio{font-size:14px;color:#475569;line-height:1.5;margin-bottom:16px;white-space:pre-wrap;word-break:break-word}
.dark .mp-modal-bio{color:#94a3b8}
.mp-modal-since{font-size:12px;color:#94a3b8;margin-bottom:18px}
.mp-modal-dm{display:inline-flex;align-items:center;gap:6px;padding:10px 24px;border-radius:10px;background:#00a884;color:#fff;border:none;font-size:14px;font-weight:600;cursor:pointer}
.mp-modal-dm:hover{background:#009674}
@keyframes mpFadeIn{from{opacity:0}to{opacity:1}}
@keyframes mpSlideUp{from{transform:translateY(24px);opacity:0}to{transform:translateY(0);opacity:1}}
@media(max-width:480px){.mp-modal{max-width:100%;border-radius:16px;padding:24px 18px 20px}}
`;document.head.appendChild(sty);

/* ═══ Bio-Injection in bestehende /profile Seite ═══ */
var bioInjected=false;
setInterval(function(){
 if(location.pathname!=='/profile'){bioInjected=false;return;}
 if(bioInjected)return;
 // Warte auf das save-profile Button als Anker
 var saveBtn=document.getElementById('save-profile');
 if(!saveBtn)return;
 // Pruefe ob Bio schon existiert
 if(document.getElementById('p-bio'))return;
 bioInjected=true;

 // Bio-Feld VOR dem Speichern-Button einfuegen
 var bioGroup=document.createElement('div');
 bioGroup.className='form-group';
 bioGroup.innerHTML='<label class="form-label">Bio</label>'+
  '<textarea class="form-textarea" id="p-bio" maxlength="500" rows="3" placeholder="Erz&auml;hle etwas &uuml;ber dich..." style="resize:vertical">'+(H.esc(State.user?.bio||''))+'</textarea>'+
  '<div style="text-align:right;font-size:12px;color:var(--text-muted);margin-top:4px"><span id="p-bio-cnt">'+(State.user?.bio?State.user.bio.length:0)+'</span>/500</div>';
 saveBtn.parentNode.insertBefore(bioGroup,saveBtn);

 document.getElementById('p-bio')?.addEventListener('input',function(){
  document.getElementById('p-bio-cnt').textContent=this.value.length;
 });

 // Patch: save-profile Button soll bio mitsenden
 var origClick=saveBtn.onclick;
 saveBtn.replaceWith(saveBtn.cloneNode(true));
 var newBtn=document.getElementById('save-profile');
 newBtn.addEventListener('click',async function(){
  var payload={
   first_name:(document.getElementById('p-first')?.value||'').trim(),
   last_name:(document.getElementById('p-last')?.value||'').trim(),
   bio:document.getElementById('p-bio')?.value||''
  };
  var res=await API.patch('/users/me',payload);
  if(res){
   if(State.user){State.user.first_name=payload.first_name;State.user.last_name=payload.last_name;State.user.bio=payload.bio;}
   Toast.success('Profil aktualisiert!');
  }
 });
},600);

/* ═══ Profil-Popup (global) ═══ */
window.showMemberProfile=async function(userId){
 if(!userId)return;
 if(State.user&&+userId===+State.user.id){Router.navigate('/profile');return;}

 var ov=document.createElement('div');ov.className='mp-overlay';
 ov.innerHTML='<div class="mp-modal"><button class="mp-modal-close">&times;</button><div style="padding:20px 0;color:#94a3b8">Lade Profil...</div></div>';
 document.body.appendChild(ov);
 ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
 ov.querySelector('.mp-modal-close').addEventListener('click',function(){ov.remove();});

 try{
  var r=await API.get('/users/'+userId+'/public-profile');
  var p=r?.data||r;
  if(!p||!p.name){ov.querySelector('.mp-modal').innerHTML='<button class="mp-modal-close">&times;</button><div style="padding:20px;color:#94a3b8">Profil nicht gefunden</div>';ov.querySelector('.mp-modal-close').addEventListener('click',function(){ov.remove();});return;}

  var avH=p.avatar_url?'<img class="mp-modal-av" src="'+H.esc(p.avatar_url)+'">':'<div class="mp-modal-av-ph">&#128100;</div>';
  var roleL={admin:'Admin',member:'Mitglied',free:'Mitglied',superadmin:'Admin'};
  var since=p.member_since?new Date(p.member_since).toLocaleDateString('de-DE',{month:'long',year:'numeric'}):'';

  ov.querySelector('.mp-modal').innerHTML='<button class="mp-modal-close">&times;</button>'+avH+
   '<div class="mp-modal-name">'+H.esc(p.name)+'</div>'+
   '<div class="mp-modal-role">'+(roleL[p.role]||'Mitglied')+'</div>'+
   (p.bio?'<div class="mp-modal-bio">'+H.esc(p.bio)+'</div>':'')+
   (since?'<div class="mp-modal-since">Mitglied seit '+since+'</div>':'')+
   '<button class="mp-modal-dm" id="mp-dm-btn">&#128172; Nachricht senden</button>';

  ov.querySelector('.mp-modal-close').addEventListener('click',function(){ov.remove();});
  document.getElementById('mp-dm-btn')?.addEventListener('click',async function(){
   ov.remove();
   try{
    var dm=await API.post('/chat-rooms/dm/'+userId);
    if(dm?.room?.id||dm?.id)Router.navigate('/messages');
    else Router.navigate('/messages');
   }catch(e){Router.navigate('/messages');}
  });
 }catch(er){
  ov.querySelector('.mp-modal').innerHTML='<button class="mp-modal-close">&times;</button><div style="padding:20px;color:#ef4444">Fehler beim Laden</div>';
  ov.querySelector('.mp-modal-close').addEventListener('click',function(){ov.remove();});
 }
};
})();
