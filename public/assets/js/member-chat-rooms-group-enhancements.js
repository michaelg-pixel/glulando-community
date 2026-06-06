/**
 * member-chat-rooms-group-enhancements.js v1.1
 * - Credits-Hinweis aus Gruppe-Erstellen-Modal entfernen (kein Credit-System in Lite)
 * - Nach Gruppen-Erstellen: Share-Link-Modal mit externem Invite-Link + WhatsApp
 * - Video-Upload-Limit: max 3 Videos pro Gruppe
 * v1.1: patchCreateModal vereinfacht (kein rekursiver setTimeout-Patch)
 */
(function(){
'use strict';

/* ── 1. Credits-Hinweis entfernen via MutationObserver ── */
new MutationObserver(function(){
  var hint = document.querySelector('#cg-modal .cg-body > div:last-of-type');
  if(hint && hint.textContent.indexOf('Credits') !== -1){
    hint.remove();
  }
}).observe(document.body, {childList:true, subtree:true});

/* ── 2. Share-Link-Modal ── */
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
    '.cg-link-input{flex:1;padding:10px 12px;border:1px solid var(--border,#e5e7eb);border-radius:8px;font-size:13px;background:var(--bg-input,#f9fafb);color:var(--text);font-family:inherit;min-width:0}',
    '.cg-copy-btn{padding:10px 16px;border-radius:8px;border:none;background:var(--primary,#3b82f6);color:#fff;font-weight:600;font-size:13px;cursor:pointer;white-space:nowrap;flex-shrink:0;transition:opacity .15s}',
    '.cg-copy-btn:hover{opacity:.85}',
    '.cg-share-actions{display:flex;gap:8px;justify-content:center;flex-wrap:wrap}',
    '.cg-share-wa{display:flex;align-items:center;gap:8px;padding:10px 20px;border-radius:10px;background:#25D366;color:#fff;font-weight:600;font-size:14px;cursor:pointer;border:none;transition:opacity .15s}',
    '.cg-share-wa:hover{opacity:.85}',
    '.cg-share-skip{padding:10px 20px;border-radius:10px;background:none;border:1px solid var(--border,#e5e7eb);color:var(--text-muted);font-size:13px;cursor:pointer}',
    '@media(max-width:480px){#cg-share-box{border-radius:16px 16px 0 0}#cg-share-wrap{align-items:flex-end;padding:0}}'
  ].join('\n');
  document.head.appendChild(s);
}

function showShareModal(roomId, groupName){
  injectCSS();
  document.getElementById('cg-share-wrap')?.remove();

  var shareLink = location.origin + '/messages/' + roomId;
  var safeName = (groupName || 'Gruppe').replace(/[<>"&]/g, function(c){ return {'<':'&lt;','>':'&gt;','"':'&quot;','&':'&amp;'}[c]; });

  var wrap = document.createElement('div');
  wrap.id = 'cg-share-wrap';
  wrap.innerHTML =
    '<div id="cg-share-box">' +
      '<div style="text-align:center;font-size:36px">\uD83C\uDF89</div>' +
      '<h3>Gruppe erstellt!</h3>' +
      '<p style="font-size:13px;color:var(--text-muted);text-align:center;margin:0">Teile diesen Link mit anderen – auch au\u00dferhalb der Community:</p>' +
      '<div class="cg-link-row">' +
        '<input class="cg-link-input" id="cg-inv-link" value="' + shareLink + '" readonly>' +
        '<button class="cg-copy-btn" id="cg-copy-link">Kopieren</button>' +
      '</div>' +
      '<div class="cg-share-actions">' +
        '<button class="cg-share-wa" id="cg-share-wa">\uD83D\uDCAC WhatsApp</button>' +
        '<button class="cg-share-skip" id="cg-share-skip">Sp\u00e4ter</button>' +
      '</div>' +
    '</div>';

  document.body.appendChild(wrap);

  document.getElementById('cg-copy-link').addEventListener('click', function(){
    var btn = this;
    try{
      navigator.clipboard ? navigator.clipboard.writeText(shareLink) : document.execCommand('copy');
      var inp = document.getElementById('cg-inv-link');
      if(inp){ inp.select(); try{ document.execCommand('copy'); }catch(x){} }
    }catch(e){}
    btn.textContent = '\u2713 Kopiert!';
    setTimeout(function(){ if(document.getElementById('cg-copy-link')) document.getElementById('cg-copy-link').textContent = 'Kopieren'; }, 2000);
  });

  document.getElementById('cg-share-wa').addEventListener('click', function(){
    var text = 'Tritt meiner Gruppe "' + groupName + '" bei: ' + shareLink;
    window.open('https://wa.me/?text=' + encodeURIComponent(text), '_blank');
  });

  function closeShare(){ wrap.remove(); }
  document.getElementById('cg-share-skip').addEventListener('click', closeShare);
  wrap.addEventListener('click', function(e){ if(e.target === wrap) closeShare(); });
}

/* ── 3. Router.navigate patchen → Share-Modal nach Gruppen-Erstellung ── */
var _pendingGroup = null; // { name: string }

// Submit-Button Klick abfangen (capture) → Gruppenname speichern
document.addEventListener('click', function(e){
  var btn = e.target.closest('#cg-submit');
  if(!btn) return;
  var nameEl = document.getElementById('cg-name');
  if(nameEl && nameEl.value.trim()){
    _pendingGroup = { name: nameEl.value.trim() };
  }
}, true);

// Router.navigate patchen
function patchRouter(){
  if(!window.Router || typeof window.Router.navigate !== 'function'){
    setTimeout(patchRouter, 400);
    return;
  }
  var _orig = window.Router.navigate.bind(window.Router);
  window.Router.navigate = function(path){
    var m = typeof path === 'string' && path.match(/^\/messages\/(\d+)/);
    if(m && _pendingGroup){
      var pg = _pendingGroup;
      _pendingGroup = null;
      var ret = _orig(path);
      setTimeout(function(){ showShareModal(m[1], pg.name); }, 700);
      return ret;
    }
    _pendingGroup = null;
    return _orig(path);
  };
}
patchRouter();

/* ── 4. Video-Upload-Limit (max 3 Videos pro Chat-Raum) ── */
var VIDEO_MAX = 3;

document.addEventListener('change', async function(e){
  var inp = e.target;
  if(!inp || inp.type !== 'file') return;
  if(!(inp.accept || '').toLowerCase().includes('video')) return;
  var file = inp.files && inp.files[0];
  if(!file) return;
  var m = location.pathname.match(/\/messages\/(\d+)/);
  if(!m) return;
  var roomId = m[1];
  try{
    var r = await API.get('/chat-rooms/' + roomId + '/messages?type=video&limit=50');
    var msgs = r?.data || r?.messages || [];
    var count = msgs.filter(function(msg){ return msg.message_type === 'video'; }).length;
    if(count >= VIDEO_MAX){
      inp.value = '';
      var T = window.Toast || window.safeToast;
      if(T) T.error('Maximal ' + VIDEO_MAX + ' Videos pro Gruppe erlaubt.');
    }
  }catch(ex){
    console.warn('[group-enh] Video-Limit-Check Fehler:', ex);
  }
}, true);

})();
