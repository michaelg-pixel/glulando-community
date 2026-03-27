/**
 * member-chat-rooms-create.js v1.1
 * v1.1: Bugfixes:
 *   - arguments.callee entfernt (verboten in strict mode)
 *   - avFile-Referenz immer frisch aus DOM gelesen (stale ref fix)
 *   - Escape-Listener wird beim Schliessen korrekt entfernt
 * v1.0: Neues Gruppen-Erstellungs-Modal mit Avatar, Beschreibung, Sichtbarkeit
 */
(function(){
'use strict';

var CSS_ID = 'cg-create-css';

function injectCSS(){
 if(document.getElementById(CSS_ID)) return;
 var s = document.createElement('style');
 s.id = CSS_ID;
 s.textContent = [
  '#cg-modal-wrap{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1000;display:flex;align-items:center;justify-content:center;padding:16px}',
  '#cg-modal{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:500px;max-height:90vh;display:flex;flex-direction:column;box-shadow:0 20px 60px rgba(0,0,0,.3);overflow:hidden}',
  '.cg-head{display:flex;align-items:center;justify-content:space-between;padding:18px 20px 14px;border-bottom:1px solid var(--border)}',
  '.cg-head h3{margin:0;font-size:17px;font-weight:700}',
  '.cg-body{overflow-y:auto;padding:20px;flex:1;display:flex;flex-direction:column;gap:16px}',
  '.cg-foot{padding:14px 20px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:10px;flex-shrink:0}',
  '.cg-av-wrap{display:flex;align-items:center;gap:16px}',
  '.cg-av-circle{width:72px;height:72px;border-radius:50%;background:var(--primary,#3b82f6);display:flex;align-items:center;justify-content:center;font-size:28px;flex-shrink:0;overflow:hidden;cursor:pointer;position:relative;border:3px solid var(--border)}',
  '.cg-av-circle img{width:100%;height:100%;object-fit:cover}',
  '.cg-av-edit{position:absolute;bottom:0;right:0;width:22px;height:22px;border-radius:50%;background:var(--primary,#3b82f6);color:#fff;display:flex;align-items:center;justify-content:center;font-size:10px;border:2px solid #fff;pointer-events:none}',
  '.cg-av-info{flex:1;font-size:13px;color:var(--text-muted);line-height:1.4}',
  '.cg-vis-row{display:flex;gap:8px}',
  '.cg-vis-btn{flex:1;padding:10px 12px;border-radius:10px;border:2px solid var(--border,#e5e7eb);background:none;cursor:pointer;font-family:inherit;font-size:13px;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:4px;transition:all .15s;color:var(--text)}',
  '.cg-vis-btn.active{border-color:var(--primary,#3b82f6);background:rgba(59,130,246,.08);color:var(--primary,#3b82f6)}',
  '.cg-vis-btn span.ico{font-size:20px}',
  '.cg-vis-btn span.lbl{font-size:12px;font-weight:700}',
  '.cg-vis-btn span.sub{font-size:11px;opacity:.6;font-weight:400}',
  '.cg-members-list{max-height:180px;overflow-y:auto;border:1px solid var(--border,#e5e7eb);border-radius:8px;padding:4px}',
  '.cg-member-row{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:6px;cursor:pointer;transition:background .1s}',
  '.cg-member-row:hover{background:var(--bg-hover,#f3f4f6)}',
  '.cg-member-av{width:32px;height:32px;border-radius:50%;background:var(--primary,#3b82f6);color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0;overflow:hidden}',
  '.cg-member-av img{width:100%;height:100%;object-fit:cover}',
  '.cg-member-name{flex:1;font-size:13px;font-weight:500}',
  '.cg-member-cb{width:18px;height:18px;accent-color:var(--primary,#3b82f6);cursor:pointer}',
  '@media(max-width:480px){#cg-modal{max-height:100vh;border-radius:16px 16px 0 0;margin-top:auto}#cg-modal-wrap{align-items:flex-end;padding:0}}'
 ].join('\n');
 document.head.appendChild(s);
}

window.showCreateGroupModal = async function(){
 injectCSS();
 document.getElementById('cg-modal-wrap')?.remove();

 var members = [];
 try{
  var r = await API.get('/users?limit=50&role=member');
  var all = r?.data || r?.users || [];
  members = all.filter(function(u){ return u.id !== (State.user && State.user.id); });
 }catch(e){}

 var overlay = document.createElement('div');
 overlay.id = 'cg-modal-wrap';
 overlay.innerHTML =
  '<div id="cg-modal" role="dialog" aria-modal="true">'+
   '<div class="cg-head">'+
    '<h3>&#128101; Neue Gruppe</h3>'+
    '<button id="cg-close" style="background:none;border:none;cursor:pointer;font-size:20px;color:var(--text-muted);padding:4px">&#10005;</button>'+
   '</div>'+
   '<div class="cg-body">'+
    '<div class="cg-av-wrap">'+
     '<div class="cg-av-circle" id="cg-av-circle" title="Gruppenbild hochladen">'+
      '<span id="cg-av-emoji" style="color:#fff;user-select:none">&#128101;</span>'+
      '<span class="cg-av-edit">&#9998;</span>'+
      /* FIX: file input bleibt immer im DOM, wird nie durch innerHTML-Ersatz entfernt */
      '<input type="file" id="cg-av-file" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;position:absolute">'+
     '</div>'+
     '<div class="cg-av-info">'+
      '<strong>Gruppenbild</strong><br>Klicke auf den Kreis um ein Foto hochzuladen.<br>'+
      '<span style="font-size:11px">JPG, PNG, WebP &bull; Max 2 MB</span>'+
     '</div>'+
    '</div>'+
    '<div>'+
     '<label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px">Gruppenname *</label>'+
     '<input class="form-input" id="cg-name" placeholder="z.B. Mastermind Q2, Fitness-Gruppe..." maxlength="100" autocomplete="off">'+
    '</div>'+
    '<div>'+
     '<label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px">Beschreibung <span style="font-weight:400;opacity:.5">(optional)</span></label>'+
     '<textarea class="form-input" id="cg-desc" placeholder="Worum geht es in dieser Gruppe?" rows="2" maxlength="500" style="resize:none;font-family:inherit"></textarea>'+
    '</div>'+
    '<div>'+
     '<label style="font-size:13px;font-weight:600;display:block;margin-bottom:8px">Sichtbarkeit</label>'+
     '<div class="cg-vis-row">'+
      '<button class="cg-vis-btn" id="cg-vis-public">'+
       '<span class="ico">&#127758;</span><span class="lbl">&#214;ffentlich</span><span class="sub">Wird angezeigt &amp; findbar</span>'+
      '</button>'+
      '<button class="cg-vis-btn active" id="cg-vis-secret">'+
       '<span class="ico">&#128274;</span><span class="lbl">Geheim</span><span class="sub">Nur per Einladung</span>'+
      '</button>'+
     '</div>'+
    '</div>'+
    (members.length
     ? '<div>'+
        '<label style="font-size:13px;font-weight:600;display:block;margin-bottom:6px">Mitglieder einladen <span style="font-weight:400;opacity:.5" id="cg-sel-count"></span></label>'+
        '<div class="cg-members-list" id="cg-members">'+
         members.map(function(u){
          var ini = (u.first_name||u.name||u.email||'?')[0].toUpperCase();
          var avHtml = u.avatar_url ? '<img src="'+H.esc(u.avatar_url)+'" loading="lazy">' : ini;
          var displayName = H.esc(u.first_name || u.name || u.email || '?');
          return '<label class="cg-member-row">'+
           '<div class="cg-member-av">'+avHtml+'</div>'+
           '<span class="cg-member-name">'+displayName+'</span>'+
           '<input type="checkbox" class="cg-member-cb cg-check" value="'+u.id+'">'+
          '</label>';
         }).join('')+
        '</div>'+
       '</div>'
     : '<p style="font-size:13px;color:var(--text-muted)">Keine weiteren Mitglieder gefunden.</p>')+
    '<div style="font-size:12px;color:var(--text-muted);background:var(--bg-hover,#f3f4f6);border-radius:8px;padding:10px 12px;">'+
     '&#128142; Erstellen kostet <strong>5 Credits</strong>.'+
    '</div>'+
   '</div>'+
   '<div class="cg-foot">'+
    '<button class="btn btn-secondary" id="cg-cancel">Abbrechen</button>'+
    '<button class="btn btn-primary" id="cg-submit">&#10003; Gruppe erstellen</button>'+
   '</div>'+
  '</div>';

 document.body.appendChild(overlay);

 var avatarUrl = null;
 var isPublic  = false;

 // ── FIX Bug 3: Escape-Listener als benannte Funktion, damit er in closeModal entfernt werden kann ──
 function onEscape(e){ if(e.key === 'Escape') closeModal(); }

 function closeModal(){
  overlay.remove();
  document.removeEventListener('keydown', onEscape); // FIX: wird jetzt sicher entfernt
 }

 document.getElementById('cg-close').addEventListener('click', closeModal);
 document.getElementById('cg-cancel').addEventListener('click', closeModal);
 overlay.addEventListener('click', function(e){ if(e.target === overlay) closeModal(); });
 document.addEventListener('keydown', onEscape);

 // ── FIX Bug 1 + 2: Avatar-Upload ohne arguments.callee, avFile immer frisch lesen ──
 var avCircle = document.getElementById('cg-av-circle');

 // FIX: Klick-Handler liest cg-av-file immer frisch aus dem DOM
 avCircle.addEventListener('click', function(){
  var fi = document.getElementById('cg-av-file');
  if(fi) fi.click();
 });

 // FIX: Upload-Handler als benannte Funktion, wird einmalig auf avFile registriert
 async function handleAvatarUpload(e){
  var file = e.target.files[0];
  if(!file) return;
  if(file.size > 2*1024*1024){ Toast.error('Max 2 MB'); e.target.value=''; return; }
  Toast.info('Wird hochgeladen...');
  var fd = new FormData();
  fd.append('file', file);
  try{
   var res = await fetch(API.base + '/avatar/upload', {
    method:'POST',
    headers:{'Authorization':'Bearer '+State.token},
    credentials:'include',
    body:fd
   });
   var d = await res.json();
   var url = d?.data?.avatar_url || d?.avatar_url;
   if(res.ok && url){
    avatarUrl = url;
    // FIX: Nur Vorschau-Inhalt ersetzen, file-input BLEIBT im DOM
    var emoji = document.getElementById('cg-av-emoji');
    if(emoji) emoji.style.display = 'none';
    // Bild als absolut positioniertes Element einsetzen (überlegt Kreis)
    var existImg = avCircle.querySelector('img.cg-av-preview');
    if(!existImg){
     existImg = document.createElement('img');
     existImg.className = 'cg-av-preview';
     existImg.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:50%;';
     avCircle.insertBefore(existImg, avCircle.querySelector('.cg-av-edit'));
    }
    existImg.src = url;
    Toast.success('Gruppenbild gesetzt!');
   }else{
    Toast.error(d?.message || 'Upload fehlgeschlagen');
   }
  }catch(ex){ Toast.error('Upload-Fehler'); }
  e.target.value = ''; // Input resetten damit dasselbe Bild erneut gewählt werden kann
 }

 document.getElementById('cg-av-file').addEventListener('change', handleAvatarUpload);

 // ── Sichtbarkeit ──
 document.getElementById('cg-vis-public').addEventListener('click', function(){
  isPublic = true;
  document.getElementById('cg-vis-public').classList.add('active');
  document.getElementById('cg-vis-secret').classList.remove('active');
 });
 document.getElementById('cg-vis-secret').addEventListener('click', function(){
  isPublic = false;
  document.getElementById('cg-vis-secret').classList.add('active');
  document.getElementById('cg-vis-public').classList.remove('active');
 });

 // ── Mitglieder Zähler ──
 var cgMembers = document.getElementById('cg-members');
 if(cgMembers){
  cgMembers.addEventListener('change', function(){
   var count = cgMembers.querySelectorAll('.cg-check:checked').length;
   var countEl = document.getElementById('cg-sel-count');
   if(countEl) countEl.textContent = count > 0 ? '('+count+' ausgew\u00e4hlt)' : '';
  });
 }

 // Enter im Name-Feld → Submit
 document.getElementById('cg-name').addEventListener('keydown', function(e){
  if(e.key === 'Enter'){ e.preventDefault(); document.getElementById('cg-submit').click(); }
 });
 document.getElementById('cg-name').focus();

 // ── Gruppe erstellen ──
 document.getElementById('cg-submit').addEventListener('click', async function(){
  var name = document.getElementById('cg-name')?.value?.trim();
  if(!name){ Toast.error('Gruppenname eingeben'); document.getElementById('cg-name').focus(); return; }
  if(name.length < 2){ Toast.error('Name: mindestens 2 Zeichen'); return; }

  var desc = document.getElementById('cg-desc')?.value?.trim() || null;
  var ids = cgMembers
   ? [...cgMembers.querySelectorAll('.cg-check:checked')].map(function(c){ return parseInt(c.value); })
   : [];

  var btn = document.getElementById('cg-submit');
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';

  var payload = { type:'group', name:name, description:desc, is_public:isPublic, member_ids:ids };
  if(avatarUrl) payload.avatar_url = avatarUrl;

  try{
   var res = await API.post('/chat-rooms', payload);
   if(res?.room_id){
    closeModal();
    Toast.success('Gruppe erstellt!');
    Router.navigate('/messages/' + res.room_id);
   }else{
    btn.disabled = false;
    btn.innerHTML = '&#10003; Gruppe erstellen';
   }
  }catch(ex){
   btn.disabled = false;
   btn.innerHTML = '&#10003; Gruppe erstellen';
   Toast.error('Fehler beim Erstellen');
  }
 });
};

})();
