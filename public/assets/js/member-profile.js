/**
 * member-profile.js v1.0 — Eigenes Profil bearbeiten + Profil-Popup
 * /profile: Bio, Avatar, Name bearbeiten
 * showMemberProfile(userId): Modal mit fremdem Profil
 */
(function(){
if(typeof Router==='undefined')return;

/* ─── CSS ─── */
var sty=document.createElement('style');sty.textContent=`
.mp-page{max-width:520px;margin:0 auto;padding:24px 16px 80px}
.mp-card{background:#fff;border-radius:16px;padding:28px 24px;box-shadow:0 2px 12px rgba(0,0,0,.06)}
.mp-av-wrap{text-align:center;margin-bottom:20px}
.mp-av{width:88px;height:88px;border-radius:50%;object-fit:cover;border:3px solid #e5e7eb}
.mp-av-placeholder{width:88px;height:88px;border-radius:50%;background:#e5e7eb;display:inline-flex;align-items:center;justify-content:center;font-size:32px;color:#9ca3af}
.mp-av-btn{display:inline-block;margin-top:10px;font-size:13px;color:#00a884;cursor:pointer;font-weight:600}
.mp-field{margin-bottom:18px}
.mp-field label{display:block;font-size:13px;font-weight:600;color:#64748b;margin-bottom:6px}
.mp-field input,.mp-field textarea{width:100%;border:1.5px solid #e2e8f0;border-radius:10px;padding:10px 14px;font-size:15px;font-family:inherit;background:#fafbfc;transition:border .2s;box-sizing:border-box}
.mp-field input:focus,.mp-field textarea:focus{outline:none;border-color:#00a884}
.mp-field textarea{resize:vertical;min-height:80px}
.mp-counter{text-align:right;font-size:12px;color:#94a3b8;margin-top:4px}
.mp-save{width:100%;padding:13px;border:none;border-radius:12px;background:#00a884;color:#fff;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px}
.mp-save:disabled{opacity:.5;cursor:default}
.mp-save:hover:not(:disabled){background:#009674}

/* ─── Profil-Popup (Modal) ─── */
.mp-overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;animation:mpFadeIn .2s}
.mp-modal{background:#fff;border-radius:20px;width:100%;max-width:380px;padding:32px 24px 24px;position:relative;text-align:center;animation:mpSlideUp .25s}
.mp-modal-close{position:absolute;top:12px;right:14px;background:none;border:none;font-size:22px;color:#94a3b8;cursor:pointer;line-height:1}
.mp-modal-av{width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid #e5e7eb;margin-bottom:12px}
.mp-modal-av-ph{width:80px;height:80px;border-radius:50%;background:#e5e7eb;display:inline-flex;align-items:center;justify-content:center;font-size:28px;color:#9ca3af;margin-bottom:12px}
.mp-modal-name{font-size:20px;font-weight:700;color:#1e293b;margin-bottom:4px}
.mp-modal-role{font-size:13px;color:#64748b;margin-bottom:12px}
.mp-modal-bio{font-size:14px;color:#475569;line-height:1.5;margin-bottom:16px;white-space:pre-wrap;word-break:break-word}
.mp-modal-since{font-size:12px;color:#94a3b8;margin-bottom:18px}
.mp-modal-dm{display:inline-flex;align-items:center;gap:6px;padding:10px 24px;border-radius:10px;background:#00a884;color:#fff;border:none;font-size:14px;font-weight:600;cursor:pointer}
.mp-modal-dm:hover{background:#009674}
@keyframes mpFadeIn{from{opacity:0}to{opacity:1}}
@keyframes mpSlideUp{from{transform:translateY(24px);opacity:0}to{transform:translateY(0);opacity:1}}
@media(max-width:480px){.mp-modal{max-width:100%;border-radius:16px;padding:24px 18px 20px}}
`;document.head.appendChild(sty);

/* ═══ /profile Route ═══ */
Router.add('/profile',async function(_,el){
 Layout.setTitle('Mein Profil');
 var sb=document.querySelector('.sidebar');if(sb)sb.style.display='';
 var tb=document.querySelector('.topbar');if(tb)tb.style.display='';
 var u=State.user;if(!u){el.innerHTML='<p>Nicht eingeloggt</p>';return;}

 var av=u.avatar_url,has=av&&av.length>1;
 el.innerHTML='<div class="mp-page"><div class="mp-card">'+
  '<div class="mp-av-wrap">'+(has?'<img class="mp-av" id="mp-av-img" src="'+H.esc(av)+'">':'<div class="mp-av-placeholder" id="mp-av-img">&#128100;</div>')+
  '<br><label class="mp-av-btn">Bild aendern<input type="file" id="mp-av-file" accept="image/jpeg,image/png,image/webp" style="display:none"></label></div>'+
  '<div class="mp-field"><label>Name</label><input id="mp-name" value="'+H.esc(u.name||'')+'" maxlength="80"></div>'+
  '<div class="mp-field"><label>Bio</label><textarea id="mp-bio" maxlength="500" placeholder="Erz&auml;hle etwas &uuml;ber dich...">'+(H.esc(u.bio||''))+'</textarea>'+
  '<div class="mp-counter"><span id="mp-bio-cnt">'+(u.bio?u.bio.length:0)+'</span>/500</div></div>'+
  '<button class="mp-save" id="mp-save">Speichern</button>'+
 '</div></div>';

 document.getElementById('mp-bio')?.addEventListener('input',function(){
  document.getElementById('mp-bio-cnt').textContent=this.value.length;
 });

 document.getElementById('mp-av-file')?.addEventListener('change',async function(e){
  var file=e.target.files[0];if(!file)return;
  if(file.size>2*1024*1024){Toast.error('Max 2 MB');return;}
  Toast.info('Hochladen...');
  var fd=new FormData();fd.append('file',file);
  try{
   var res=await fetch(API.base+'/avatar/upload',{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});
   var d=await res.json();
   if(res.ok&&d.data?.avatar_url){
    var img=document.getElementById('mp-av-img');
    if(img.tagName==='IMG'){img.src=d.data.avatar_url;}
    else{var ni=document.createElement('img');ni.className='mp-av';ni.id='mp-av-img';ni.src=d.data.avatar_url;img.replaceWith(ni);}
    State.user.avatar_url=d.data.avatar_url;Toast.success('Bild gespeichert!');
   }else Toast.error(d.message||'Fehler');
  }catch(er){Toast.error('Upload-Fehler');}
  e.target.value='';
 });

 document.getElementById('mp-save')?.addEventListener('click',async function(){
  var btn=this;btn.disabled=true;
  var name=document.getElementById('mp-name').value.trim();
  var bio=document.getElementById('mp-bio').value;
  if(!name){Toast.error('Name darf nicht leer sein');btn.disabled=false;return;}
  try{
   var r=await API.patch('/users/me',{name:name,bio:bio});
   if(r?.user){State.user=Object.assign(State.user,r.user);}
   Toast.success('Profil gespeichert!');
  }catch(er){Toast.error('Speichern fehlgeschlagen');}
  btn.disabled=false;
 });
},{auth:true});

/* ═══ Profil-Popup (global) ═══ */
window.showMemberProfile=async function(userId){
 if(!userId)return;
 // Eigenes Profil? -> zur Seite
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
    if(dm?.room?.id||dm?.id){Router.navigate('/messages');}
    else Router.navigate('/messages');
   }catch(e){Router.navigate('/messages');}
  });
 }catch(er){
  ov.querySelector('.mp-modal').innerHTML='<button class="mp-modal-close">&times;</button><div style="padding:20px;color:#ef4444">Fehler beim Laden</div>';
  ov.querySelector('.mp-modal-close').addEventListener('click',function(){ov.remove();});
 }
};
})();
