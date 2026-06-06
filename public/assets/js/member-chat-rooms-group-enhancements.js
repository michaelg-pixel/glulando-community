/**
 * member-chat-rooms-group-enhancements.js v3.0
 * Ergänzt member-chat-rooms-create-patch.js (lädt DANACH).
 *
 * 1. Öffentliche Gruppe: nach Erstellen Invite-Link via API + Share-Modal
 *    (create-patch zeigt Link nur bei GEHEIMEN Gruppen → hier öffentliche).
 * 2. Video-Upload-Limit: max 3 Videos pro Gruppe.
 *
 * v3.0: Video-Limit korrigiert — Gruppen zeigen FEED (#wgf-vid), nicht Chat.
 *       Zählt jetzt den Feed (/feed), Raum-ID aus WaContent._lastItem.
 *       Funktioniert dadurch mobil UND desktop (beides läuft über WaDash-Feed).
 */
(function(){
'use strict';

/* ════════ 1. Share-Link für öffentliche Gruppen ════════ */
var _pending = null;

document.addEventListener('click', function(e){
  var btn = e.target.closest('#cg-submit');
  if(!btn) return;
  var nameEl = document.getElementById('cg-name');
  var name = nameEl && nameEl.value.trim();
  if(!name || name.length < 2) return;
  var isPublic = document.getElementById('cg-vis-public')?.classList.contains('active') || false;
  _pending = isPublic ? { name: name } : null;
}, true);

var _origPost = API.post.bind(API);
API.post = async function(path, body){
  var res = await _origPost(path, body);
  try{
    if(path === '/chat-rooms' && _pending && res && res.room_id){
      var pg = _pending; _pending = null;
      var rid = res.room_id;
      var link = res.invite_link || null;
      if(!link){
        try{ var lr = await _origPost('/chat-rooms/' + rid + '/invite-link'); link = lr && lr.link; }catch(e){}
      }
      if(link) setTimeout(function(){ showShareModal(link, pg.name); }, 900);
    }
  }catch(ex){ console.warn('[group-enh]', ex); }
  return res;
};

function showShareModal(link, groupName){
  if(document.getElementById('cg-share-wrap')) return;
  var safe = (groupName||'Gruppe').replace(/[<>"&]/g,function(c){return {'<':'&lt;','>':'&gt;','"':'&quot;','&':'&amp;'}[c];});
  var ov = document.createElement('div');
  ov.id = 'cg-share-wrap';
  ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1010;display:flex;align-items:center;justify-content:center;padding:16px';
  ov.innerHTML =
    '<div style="background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:440px;padding:24px;box-shadow:0 20px 60px rgba(0,0,0,.3)">'+
     '<div style="text-align:center;margin-bottom:16px">'+
      '<div style="font-size:40px;margin-bottom:8px">&#128279;</div>'+
      '<h3 style="margin:0 0 4px;font-size:17px;font-weight:700">Gruppe erstellt!</h3>'+
      '<p style="margin:0;font-size:13px;color:var(--text-muted)">Teile diesen Link – auch au\u00dferhalb der Community – um Leute in <strong>'+safe+'</strong> einzuladen:</p>'+
     '</div>'+
     '<div style="display:flex;gap:8px;margin-bottom:14px">'+
      '<input id="cgs-url" readonly value="'+H.esc(link)+'" style="flex:1;min-width:0;padding:10px 12px;border:1px solid var(--border,#e5e7eb);border-radius:10px;font-size:13px;background:var(--bg-hover,#f3f4f6);font-family:monospace;color:var(--text)">'+
      '<button id="cgs-copy" style="padding:10px 16px;border-radius:10px;border:none;background:var(--primary,#3b82f6);color:#fff;font-weight:600;cursor:pointer;font-size:13px;white-space:nowrap">Kopieren</button>'+
     '</div>'+
     '<div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap">'+
      '<button id="cgs-wa" style="display:flex;align-items:center;gap:6px;padding:10px 18px;border-radius:10px;background:#25D366;color:#fff;font-weight:600;font-size:14px;cursor:pointer;border:none">\uD83D\uDCAC WhatsApp</button>'+
      '<button id="cgs-done" style="padding:10px 22px;border-radius:10px;border:1px solid var(--border,#e5e7eb);background:none;cursor:pointer;font-size:14px;font-weight:600;color:var(--text);font-family:inherit">Weiter</button>'+
     '</div>'+
    '</div>';
  document.body.appendChild(ov);

  document.getElementById('cgs-copy').addEventListener('click', function(){
    var inp = document.getElementById('cgs-url');
    if(navigator.clipboard){ navigator.clipboard.writeText(inp.value).then(function(){ Toast.success('Link kopiert!'); }); }
    else { inp.select(); try{document.execCommand('copy');}catch(e){} Toast.success('Link kopiert!'); }
    this.textContent = 'Kopiert!';
  });
  document.getElementById('cgs-wa').addEventListener('click', function(){
    window.open('https://wa.me/?text=' + encodeURIComponent('Tritt meiner Gruppe "'+groupName+'" bei: '+link), '_blank');
  });
  function close(){ ov.remove(); }
  document.getElementById('cgs-done').addEventListener('click', close);
  ov.addEventListener('click', function(e){ if(e.target === ov) close(); });
}

/* ════════ 2. Video-Limit im Gruppen-FEED (mobil + desktop) ════════ */
var VIDEO_MAX = 3;

// Raum-ID des aktuell geöffneten Gruppen-Feeds (WaContent merkt sich _lastItem)
function activeRoomId(){
  try{
    var it = (typeof WaContent !== 'undefined') && WaContent._lastItem;
    if(it && it.type === 'room') return (it.raw && it.raw.id) || it.id;
  }catch(e){}
  return null;
}

// Hängt am echten Video-Input #wgf-vid im Feed-Composer (capture, VOR dem Upload-Handler)
document.addEventListener('change', async function(e){
  var inp = e.target;
  if(!inp || inp.id !== 'wgf-vid') return;
  if(!(inp.files && inp.files[0])) return;

  var rid = activeRoomId();
  if(!rid) return; // ohne Raum-Kontext nicht blocken

  try{
    var data = await API.get('/chat-rooms/' + rid + '/feed?page=1&limit=100');
    var posts = (data && data.posts) || [];
    var count = posts.filter(function(p){ return p.media_type === 'video' && p.media_url; }).length;
    if(count >= VIDEO_MAX){
      inp.value = '';
      var T = window.Toast || window.safeToast;
      if(T) T.error('Maximal ' + VIDEO_MAX + ' Videos pro Gruppe erlaubt.');
      e.stopImmediatePropagation(); // verhindert den nachfolgenden Upload-Handler
    }
  }catch(ex){ console.warn('[group-enh] Video-Check:', ex); }
}, true);

})();
