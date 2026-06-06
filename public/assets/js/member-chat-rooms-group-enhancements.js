/**
 * member-chat-rooms-group-enhancements.js v1.0
 * - Credits-Hinweis aus Gruppe-Erstellen-Modal entfernen (kein Credit-System in Lite)
 * - Nach Gruppen-Erstellen: Share-Link-Modal mit externem Invite-Link
 * - Video-Upload-Limit: max 3 Videos pro Gruppe (kein unbegrenztes Hochladen)
 */
(function(){
'use strict';

/* ── 1. Credits-Hinweis entfernen ── */
var _origShow = window.showCreateGroupModal;
if(typeof _origShow === 'function'){
  window.showCreateGroupModal = async function(){
    await _origShow.apply(this, arguments);
    // Credits-Hinweis suchen und entfernen
    var hints = document.querySelectorAll('#cg-modal .cg-body > div');
    hints.forEach(function(el){
      if(el.textContent && el.textContent.indexOf('Credits') !== -1){
        el.remove();
      }
    });
  };
}

/* ── 2. Share-Link nach Gruppenerstellen ── */
var CSS_ID = 'cg-enh-css';
function injectCSS(){
  if(document.getElementById(CSS_ID)) return;
  var s = document.createElement('style');
  s.id = CSS_ID;
  s.textContent = [
    '#cg-share-wrap{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1001;display:flex;align-items:center;justify-content:center;padding:16px}',
    '#cg-share-box{background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:440px;padding:24px;box-shadow:0 20px 60px rgba(0,0,0,.3);display:flex;flex-direction:column;gap:16px}',
    '#cg-share-box h3{margin:0;font-size:17px;font-weight:700;text-align:center}',
    '.cg-link-row{display:flex;gap:8px;align-items:center}',
    '.cg-link-input{flex:1;padding:10px 12px;border:1px solid var(--border,#e5e7eb);border-radius:8px;font-size:13px;background:var(--bg-input,#f9fafb);color:var(--text);font-family:inherit;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
    '.cg-copy-btn{padding:10px 16px;border-radius:8px;border:none;background:var(--primary,#3b82f6);color:#fff;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap;flex-shrink:0;transition:opacity .15s}',
    '.cg-copy-btn:hover{opacity:.85}',
    '.cg-share-actions{display:flex;gap:8px;justify-content:center}',
    '.cg-share-wa{display:flex;align-items:center;gap:8px;padding:10px 20px;border-radius:10px;background:#25D366;color:#fff;font-weight:600;font-size:14px;cursor:pointer;border:none;transition:opacity .15s}',
    '.cg-share-wa:hover{opacity:.85}',
    '.cg-share-skip{padding:10px 20px;border-radius:10px;background:none;border:1px solid var(--border,#e5e7eb);color:var(--text-muted);font-size:13px;cursor:pointer}',
    '@media(max-width:480px){#cg-share-box{border-radius:16px 16px 0 0;margin-top:auto}#cg-share-wrap{align-items:flex-end;padding:0}}'
  ].join('\n');
  document.head.appendChild(s);
}

function showShareModal(roomId, groupName){
  injectCSS();
  document.getElementById('cg-share-wrap')?.remove();

  var origin = location.origin;
  var shareLink = origin + '/messages/' + roomId;

  var wrap = document.createElement('div');
  wrap.id = 'cg-share-wrap';
  wrap.innerHTML =
    '<div id="cg-share-box">' +
      '<div style="text-align:center;font-size:32px">\uD83C\uDF89</div>' +
      '<h3>Gruppe &bdquo;' + H.esc(groupName) + '&ldquo; erstellt!</h3>' +
      '<p style="font-size:13px;color:var(--text-muted);text-align:center;margin:0">Teile diesen Link, um Mitglieder einzuladen:</p>' +
      '<div class="cg-link-row">' +
        '<input class="cg-link-input" id="cg-inv-link" value="' + H.esc(shareLink) + '" readonly>' +
        '<button class="cg-copy-btn" id="cg-copy-link">Kopieren</button>' +
      '</div>' +
      '<div class="cg-share-actions">' +
        '<button class="cg-share-wa" id="cg-share-wa">' +
          '\uD83D\uDCAC WhatsApp' +
        '</button>' +
        '<button class="cg-share-skip" id="cg-share-skip">Sp\u00e4ter</button>' +
      '</div>' +
    '</div>';

  document.body.appendChild(wrap);

  document.getElementById('cg-copy-link').addEventListener('click', function(){
    var inp = document.getElementById('cg-inv-link');
    inp.select();
    try{ document.execCommand('copy'); }catch(e){ navigator.clipboard && navigator.clipboard.writeText(shareLink); }
    this.textContent = '\u2713 Kopiert!';
    setTimeout(function(){ var b = document.getElementById('cg-copy-link'); if(b) b.textContent = 'Kopieren'; }, 2000);
  });

  document.getElementById('cg-share-wa').addEventListener('click', function(){
    var text = 'Ich habe die Gruppe &bdquo;' + groupName + '&ldquo; erstellt. Tritt jetzt bei: ' + shareLink;
    window.open('https://wa.me/?text=' + encodeURIComponent('Ich habe die Gruppe "' + groupName + '" erstellt. Tritt jetzt bei: ' + shareLink), '_blank');
  });

  document.getElementById('cg-share-skip').addEventListener('click', function(){ wrap.remove(); });
  wrap.addEventListener('click', function(e){ if(e.target === wrap) wrap.remove(); });
}

/* ── 3. API-Interception: Share-Link nach Gruppen-Erstellen ── */
// Wir patchen das Submit im Create-Modal via Event-Delegation
document.addEventListener('click', function(e){
  var btn = e.target.closest('#cg-submit');
  if(!btn) return;
  // Submit-Handler läuft im Original. Wir lauschen auf erfolgreiche Navigation.
}, true);

// Router-Hook: wenn wir auf /messages/NEU navigieren nach Modal-Schließen
var _origNavigate = window.Router && window.Router.navigate;
var _pendingGroupName = null;
var _pendingGroupRoom = null;

// Patch showCreateGroupModal: Name merken, nach Navigate Share-Modal zeigen
(function patchCreateModal(){
  var _base = window.showCreateGroupModal;
  if(typeof _base !== 'function'){ setTimeout(patchCreateModal, 300); return; }
  window.showCreateGroupModal = async function(){
    await _base.apply(this, arguments);
    // Submit-Button patchen
    var submitBtn = document.getElementById('cg-submit');
    if(!submitBtn) return;
    var _origClick = submitBtn.onclick;
    submitBtn.addEventListener('click', function captureSubmit(){
      var nameEl = document.getElementById('cg-name');
      if(nameEl) _pendingGroupName = nameEl.value.trim();
    }, true);
  };
})();

// Router.navigate patchen
function patchRouter(){
  if(!window.Router || !window.Router.navigate) { setTimeout(patchRouter, 500); return; }
  var _orig = window.Router.navigate.bind(window.Router);
  window.Router.navigate = function(path){
    var m = path && path.match(/^\/messages\/(\d+)/);
    if(m && _pendingGroupName){
      var gName = _pendingGroupName;
      var rid = m[1];
      _pendingGroupName = null;
      _orig(path);
      setTimeout(function(){ showShareModal(rid, gName); }, 600);
      return;
    }
    return _orig(path);
  };
}
patchRouter();

/* ── 4. Video-Upload-Limit (max 3 Videos pro Gruppe/Chat-Room) ── */
var VIDEO_MAX = 3;

document.addEventListener('change', async function(e){
  var inp = e.target;
  if(!inp || inp.type !== 'file') return;
  // Nur Video-Inputs
  var accept = (inp.accept || '').toLowerCase();
  if(!accept.includes('video')) return;

  var file = inp.files && inp.files[0];
  if(!file) return;

  // Raum-ID aus URL
  var m = location.pathname.match(/\/messages\/(\d+)/);
  var roomId = m ? m[1] : null;
  if(!roomId) return;

  // Anzahl Videos in diesem Raum prüfen
  try{
    var r = await API.get('/chat-rooms/' + roomId + '/messages?type=video&limit=100');
    var videos = r?.data || r?.messages || [];
    var count = videos.filter(function(msg){ return msg.message_type === 'video'; }).length;
    if(count >= VIDEO_MAX){
      inp.value = '';
      var T = window.Toast || window.safeToast;
      if(T) T.error('Maximal ' + VIDEO_MAX + ' Videos pro Gruppe erlaubt.');
      return;
    }
  }catch(ex){
    // Bei API-Fehler: kein Block, nur warnen
    console.warn('[group-enh] Video-Limit-Check fehlgeschlagen:', ex);
  }
}, true);

})();
