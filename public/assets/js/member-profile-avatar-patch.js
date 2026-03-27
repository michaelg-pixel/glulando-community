/**
 * member-profile-avatar-patch.js v1.0
 * Avatar-Upload direkt auf der /profile Seite.
 * Patch-Ansatz: ueberschreibt PageProfile nach dem Laden.
 * Abhaengig von: pages.js (PageProfile), routes-avatar.php (/avatar/upload)
 */
(function(){
'use strict';

var _orig=null;

function waitForProfileRoute(){
 if(typeof Router==='undefined'||typeof PageProfile==='undefined'){
  setTimeout(waitForProfileRoute,200);return;
 }
 // Original-Funktion sichern
 _orig=PageProfile;

 // Neue PageProfile — Avatar-Section + bestehende Felder
 window.PageProfile=async function(_,el){
  Layout.setTitle('Profil');
  var u=State.user;
  var hasAvatar=!!(u&&u.avatar_url&&u.avatar_url.length>5);
  var avHtml=hasAvatar
   ?'<img id="pp-av-img" src="'+H.esc(u.avatar_url)+'" style="width:80px;height:80px;border-radius:50%;object-fit:cover;display:block">'
   :'<div id="pp-av-img" style="width:80px;height:80px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700">'+H.initials(u)+'</div>';

  el.innerHTML=
   '<h1 class="page-title" style="display:flex;align-items:center;gap:10px">&#128100; Mein Profil</h1>'+

   // === Karte 1: Profil + Avatar ===
   '<div class="card" style="margin-bottom:16px"><div class="card-body">'+

    // Avatar-Bereich
    '<div style="display:flex;align-items:center;gap:20px;padding-bottom:20px;margin-bottom:20px;border-bottom:1px solid var(--border);flex-wrap:wrap">'+
     '<div style="position:relative;flex-shrink:0">'+
      avHtml+
      '<label for="pp-file" style="position:absolute;bottom:0;right:0;width:26px;height:26px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:13px;border:2px solid #fff" title="Bild \u00e4ndern">&#9998;</label>'+
      '<input type="file" id="pp-file" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none">'+
     '</div>'+
     '<div style="flex:1;min-width:160px">'+
      '<div style="font-size:16px;font-weight:700;margin-bottom:2px">'+H.esc((u&&u.first_name?u.first_name+' ':'')+((u&&u.last_name)||''))+'</div>'+
      '<div style="font-size:13px;color:var(--text-muted);margin-bottom:6px">'+H.esc((u&&u.email)||'')+'</div>'+
      '<span class="badge '+(u&&u.role==='admin'?'badge-info':u&&u.role==='superadmin'?'badge-warning':'badge-neutral')+'">'+(u&&u.role||'member')+'</span>'+
      '<div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">'+
       '<label for="pp-file" class="btn btn-primary btn-sm" style="cursor:pointer">&#128247; Foto \u00e4ndern</label>'+
       '<button id="pp-av-rm" class="btn btn-ghost btn-sm" style="'+(hasAvatar?'':'display:none')+'">Entfernen</button>'+
      '</div>'+
      '<div id="pp-av-hint" style="font-size:11px;color:var(--text-muted);margin-top:4px">JPG, PNG, WebP &bull; Max 2 MB</div>'+
     '</div>'+
    '</div>'+

    // Formularfelder
    '<div class="form-group"><label class="form-label">Vorname</label>'+
    '<input class="form-input" id="p-first" value="'+H.esc((u&&u.first_name)||(u&&u.name?u.name.split(' ')[0]:'')||'')+'"></div>'+

    '<div class="form-group"><label class="form-label">Nachname</label>'+
    '<input class="form-input" id="p-last" value="'+H.esc((u&&u.last_name)||'')+'"></div>'+

    '<div class="form-group"><label class="form-label">E-Mail</label>'+
    '<input class="form-input" type="email" id="p-email" value="'+H.esc((u&&u.email)||'')+'" disabled style="opacity:.6"></div>'+

    '<div style="display:flex;justify-content:flex-end;margin-top:8px">'+
     '<button class="btn btn-primary" id="save-profile">&#128190; Speichern</button>'+
    '</div>'+
   '</div></div>'+

   // === Karte 2: Passwort ===
   '<div class="card" style="margin-bottom:16px"><div class="card-body">'+
    '<h3 style="margin:0 0 16px;font-size:16px">&#128274; Passwort \u00e4ndern</h3>'+
    '<div class="form-group"><label class="form-label">Aktuelles Passwort</label>'+
    '<input class="form-input" type="password" id="p-pw-cur" placeholder="&#9679;&#9679;&#9679;&#9679;&#9679;&#9679;&#9679;&#9679;"></div>'+
    '<div class="form-group"><label class="form-label">Neues Passwort</label>'+
    '<input class="form-input" type="password" id="p-pw" placeholder="Mind. 8 Zeichen"></div>'+
    '<div style="display:flex;justify-content:flex-end">'+
     '<button class="btn btn-secondary" id="save-pw">&#128273; Passwort \u00e4ndern</button>'+
    '</div>'+
   '</div></div>'+

   // === Karte 3: Einstellungen ===
   '<div class="card" style="margin-bottom:16px"><div class="card-body">'+
    '<h3 style="margin:0 0 16px;font-size:16px">&#9881;&#65039; Einstellungen</h3>'+
    '<div style="display:flex;align-items:center;justify-content:space-between">'+
     '<span>Dark Mode</span>'+
     '<input type="checkbox" id="p-dark" '+(document.body.classList.contains('dark')?'checked':'')+' style="width:18px;height:18px;cursor:pointer">'+
    '</div>'+
   '</div></div>'+

   // === Karte 4: Datenschutz ===
   '<div id="telephony-consent-panel"></div>'+
   '<div class="card"><div class="card-body">'+
    '<h3 style="margin:0 0 12px;font-size:16px">&#128274; Datenschutz (DSGVO)</h3>'+
    '<div style="display:flex;gap:10px;flex-wrap:wrap">'+
     '<button class="btn btn-secondary btn-sm" id="export-data">&#128229; Meine Daten exportieren</button>'+
     '<button class="btn btn-danger btn-sm" id="delete-data">&#128465;&#65039; Datenlöschung beantragen</button>'+
    '</div>'+
   '</div></div>';

  // === Avatar Upload ===
  document.getElementById('pp-file').addEventListener('change',async function(e){
   var file=e.target.files[0];if(!file)return;
   if(file.size>2*1024*1024){Toast.error('Max 2 MB');e.target.value='';return;}
   Toast.info('Wird hochgeladen...');
   var fd=new FormData();fd.append('file',file);
   try{
    var res=await fetch(API.base+'/avatar/upload',{
     method:'POST',
     headers:{'Authorization':'Bearer '+State.token},
     credentials:'include',
     body:fd
    });
    var d=await res.json();
    var url=d?.data?.avatar_url||d?.avatar_url;
    if(res.ok&&url){
     // Vorschau aktualisieren
     var prev=document.getElementById('pp-av-img');
     if(prev){
      prev.outerHTML='<img id="pp-av-img" src="'+H.esc(url)+'" style="width:80px;height:80px;border-radius:50%;object-fit:cover;display:block">';
     }
     var rm=document.getElementById('pp-av-rm');if(rm)rm.style.display='inline-flex';
     if(State.user)State.user.avatar_url=url;
     Toast.success('Profilbild gespeichert!');
    }else{
     Toast.error(d?.message||'Upload fehlgeschlagen');
    }
   }catch(ex){Toast.error('Upload-Fehler');}
   e.target.value='';
  });

  // === Avatar Entfernen ===
  document.getElementById('pp-av-rm').addEventListener('click',async function(){
   if(!confirm('Profilbild entfernen?'))return;
   try{
    await API.patch('/users/me',{avatar_url:''});
    var prev=document.getElementById('pp-av-img');
    if(prev){
     var ini=H.initials(State.user);
     prev.outerHTML='<div id="pp-av-img" style="width:80px;height:80px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:700">'+ini+'</div>';
    }
    this.style.display='none';
    if(State.user)State.user.avatar_url=null;
    Toast.success('Profilbild entfernt');
   }catch(e){Toast.error('Fehler');}
  });

  // === Profil Speichern ===
  document.getElementById('save-profile').addEventListener('click',async function(){
   var payload={
    first_name:document.getElementById('p-first').value.trim(),
    last_name:document.getElementById('p-last').value.trim()
   };
   var res=await API.patch('/users/me',payload);
   if(res){
    if(State.user){State.user.first_name=payload.first_name;State.user.last_name=payload.last_name;}
    Toast.success('Profil aktualisiert!');
   }
  });

  // === Passwort ===
  document.getElementById('save-pw').addEventListener('click',async function(){
   var cur=document.getElementById('p-pw-cur').value;
   var nv=document.getElementById('p-pw').value;
   if(!cur){Toast.error('Bitte aktuelles Passwort eingeben');return;}
   if(nv.length<8){Toast.error('Neues Passwort: mind. 8 Zeichen');return;}
   var res=await API.patch('/users/me',{current_password:cur,new_password:nv});
   if(res){document.getElementById('p-pw-cur').value='';document.getElementById('p-pw').value='';Toast.success('Passwort ge\u00e4ndert!');}
  });

  // === Dark Mode ===
  document.getElementById('p-dark').addEventListener('change',function(){
   document.body.classList.toggle('dark',this.checked);
   document.documentElement.classList.toggle('dark',this.checked);
   try{localStorage.setItem('gl_dark',this.checked?'1':'0');}catch(e){}
  });

  // === Datenschutz ===
  document.getElementById('export-data').addEventListener('click',async function(){
   var data=await API.get('/privacy/my-data');
   if(data){var b=new Blob([JSON.stringify(data,null,2)],{type:'application/json'});var a=document.createElement('a');a.href=URL.createObjectURL(b);a.download='meine-daten.json';a.click();Toast.success('Daten exportiert!');}
  });
  document.getElementById('delete-data').addEventListener('click',async function(){
   if(!confirm('Bist du sicher? Dies beantragt die L\u00f6schung ALLER deiner Daten.'))return;
   var res=await API.post('/privacy/delete-request');if(res)Toast.info('L\u00f6schanfrage eingereicht.');
  });

  // === Telefonie-Consent (optional) ===
  if(typeof MemberTelephonyConsent!=='undefined'){
   try{
    var check=await API.get('/member/telephony/consents');
    if(check&&!check.error)MemberTelephonyConsent.init('telephony-consent-panel');
    else document.getElementById('telephony-consent-panel')?.remove();
   }catch(e){document.getElementById('telephony-consent-panel')?.remove();}
  }else{
   document.getElementById('telephony-consent-panel')?.remove();
  }
 };

 // Route neu registrieren (spaetere Router.add-Calls überschreiben frühere)
 Router.add('/profile',window.PageProfile,{auth:true});
}

waitForProfileRoute();
})();
