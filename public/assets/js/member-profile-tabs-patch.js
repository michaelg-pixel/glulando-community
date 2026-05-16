/**
 * glulando — Member Profile Tabs Patch v2.1
 *
 * v2.1 (2026-05-16): BUGFIX — categorizeCard nutzt jetzt eindeutige
 *      Form-IDs (#save-profile, #save-pw, #export-data) statt Text-Match.
 *      Die Profil-Card enthielt kein "Mein Profil" als Text (nur in h1
 *      außerhalb der Card) → wurde nie versteckt.
 * v2.0: Konsolidierung 7-Tab-System (Profil/Sicherheit/Push/Gemerkt/
 *      Medien/Support/Datenschutz).
 * v1.0: Initial 4-Tab-System.
 */
(function(){
'use strict';

var TABS = [
  { id:'profile',   icon:'\uD83D\uDC64',           label:'Profil' },
  { id:'security',  icon:'\uD83D\uDD12',           label:'Sicherheit' },
  { id:'notif',     icon:'\uD83D\uDD14',           label:'Push' },
  { id:'bookmarks', icon:'\uD83D\uDD16',           label:'Gemerkt' },
  { id:'media',     icon:'\uD83D\uDCF7',           label:'Medien' },
  { id:'support',   icon:'\uD83D\uDCAC',           label:'Support' },
  { id:'privacy',   icon:'\uD83D\uDEE1\uFE0F',     label:'Datenschutz' }
];

var STATE_KEY = 'gl_profile_tab';
var _loaded = { bookmarks:false, media:false };

function isProfilePage(){ return location.pathname === '/profile'; }
function findContainer(){ return document.getElementById('page-content') || document.querySelector('.page-content'); }

function addStyles(){
  if(document.getElementById('mpt-style')) return;
  var s = document.createElement('style');
  s.id = 'mpt-style';
  s.textContent =
    '#mpt-tabs{display:flex;gap:4px;overflow-x:auto;-webkit-overflow-scrolling:touch;'+
      'padding:6px;margin:0 0 16px;background:var(--bg-secondary,#f1f5f9);border-radius:12px;scrollbar-width:none;}'+
    '#mpt-tabs::-webkit-scrollbar{display:none;}'+
    '.dark #mpt-tabs{background:rgba(255,255,255,.05);}'+
    '.mpt-tab{flex:0 0 auto;padding:10px 14px;border-radius:9px;background:transparent;border:none;cursor:pointer;'+
      'font-size:14px;font-weight:600;color:var(--text-muted,#64748b);white-space:nowrap;transition:all .15s;'+
      'display:flex;align-items:center;justify-content:center;gap:6px;font-family:inherit;}'+
    '.mpt-tab:hover{background:rgba(0,0,0,.04);color:var(--text,#1e293b);}'+
    '.dark .mpt-tab:hover{background:rgba(255,255,255,.06);color:#e2e8f0;}'+
    '.mpt-tab.active{background:var(--primary,#3b82f6);color:#fff;box-shadow:0 1px 3px rgba(0,0,0,.1);}'+
    '.mpt-tab.active:hover{background:var(--primary,#3b82f6);color:#fff;}'+
    '.mpt-tab-icon{font-size:16px;line-height:1;}'+
    '@media(max-width:520px){.mpt-tab{padding:9px 11px;font-size:13px;}'+
      '.mpt-tab-label{display:none;}.mpt-tab.active .mpt-tab-label{display:inline;}}'+
    '.mpt-hidden{display:none !important;}'+
    '.mpt-bm-item,.mpt-media-grid{margin-top:8px;}'+
    '.mpt-bm-item{display:flex;gap:10px;padding:10px;border:1px solid var(--border,#e5e7eb);border-radius:10px;margin-bottom:8px;}'+
    '.mpt-bm-av{width:36px;height:36px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:13px;background:#6366f1;}'+
    '.mpt-bm-body{flex:1;min-width:0;}'+
    '.mpt-bm-name{font-weight:700;font-size:13px;}'+
    '.mpt-bm-text{font-size:13px;line-height:1.4;color:var(--text,#111);white-space:pre-wrap;word-break:break-word;margin-top:2px;}'+
    '.mpt-bm-rm{background:none;border:none;cursor:pointer;font-size:16px;color:#00a884;padding:4px;flex-shrink:0;}'+
    '.mpt-media-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;}'+
    '.mpt-media-cell{position:relative;aspect-ratio:1;border-radius:8px;overflow:hidden;background:#f0f2f5;cursor:pointer;}'+
    '.mpt-media-cell img,.mpt-media-cell video{width:100%;height:100%;object-fit:cover;display:block;}'+
    '.mpt-empty{text-align:center;padding:28px 16px;color:var(--text-muted,#8696a0);font-size:13px;}'+
    '.mpt-empty-icon{font-size:36px;margin-bottom:8px;opacity:.7;}';
  document.head.appendChild(s);
}

function ensureExtraCards(){
  var c = findContainer();
  if(!c) return;

  if(!document.getElementById('mpt-card-bookmarks')){
    var b = document.createElement('div');
    b.className = 'card mt-4';
    b.id = 'mpt-card-bookmarks';
    b.innerHTML = '<div class="card-header"><h3>\uD83D\uDD16 Gemerkte Beitr&auml;ge</h3></div>'+
      '<div class="card-body"><div id="mpt-bm-content" class="mpt-empty">Wird geladen...</div></div>';
    c.appendChild(b);
  }
  if(!document.getElementById('mpt-card-media')){
    var m = document.createElement('div');
    m.className = 'card mt-4';
    m.id = 'mpt-card-media';
    m.innerHTML = '<div class="card-header"><h3>\uD83D\uDCF7 Meine Medien</h3></div>'+
      '<div class="card-body"><div id="mpt-media-content" class="mpt-empty">Wird geladen...</div></div>';
    c.appendChild(m);
  }
  if(!document.getElementById('mpt-card-support')){
    var s = document.createElement('div');
    s.className = 'card mt-4';
    s.id = 'mpt-card-support';
    s.innerHTML = '<div class="card-header"><h3>\uD83D\uDCAC Hilfe &amp; Support</h3></div>'+
      '<div class="card-body">'+
        '<p style="font-size:14px;color:var(--text-muted,#64748b);margin-top:0;">Brauchst du Hilfe? \u00d6ffne ein Support-Ticket oder schreibe uns direkt.</p>'+
        '<div style="display:flex;gap:8px;flex-wrap:wrap;">'+
          '<button class="btn btn-primary" id="mpt-sup-open">\uD83D\uDCAC Support-Center \u00f6ffnen</button>'+
          '<button class="btn btn-ghost" id="mpt-sup-logout">\uD83D\uDEAA Abmelden</button>'+
        '</div>'+
      '</div>';
    c.appendChild(s);
    document.getElementById('mpt-sup-open')?.addEventListener('click', function(){
      if(typeof Router !== 'undefined') Router.navigate('/support');
    });
    document.getElementById('mpt-sup-logout')?.addEventListener('click', function(){
      if(!confirm('Wirklich abmelden?')) return;
      if(typeof Auth !== 'undefined' && Auth.logout) Auth.logout();
      else if(typeof State !== 'undefined'){ try{ localStorage.removeItem('token'); }catch(e){} location.href='/login'; }
    });
  }
}

/**
 * v2.1: Eindeutige Erkennung über Form-IDs (zuverlässig).
 * Die alte Text-Match-Logik scheiterte an der Profil-Card, weil ihr
 * Heading "Mein Profil" als <h1> AUSSERHALB der Card liegt.
 */
function categorizeCard(card){
  if(card.id === 'push-settings-card') return 'notif';
  if(card.id === 'mpt-card-bookmarks') return 'bookmarks';
  if(card.id === 'mpt-card-media') return 'media';
  if(card.id === 'mpt-card-support') return 'support';
  // Profil-Card: enthält den Speichern-Button mit ID #save-profile
  if(card.querySelector('#save-profile') || card.querySelector('#p-first') || card.querySelector('#pp-av-file')) return 'profile';
  // Passwort-Card: #save-pw / #p-pw-old
  if(card.querySelector('#save-pw') || card.querySelector('#p-pw-old')) return 'security';
  // Datenschutz-Card: #export-data / #delete-data
  if(card.querySelector('#export-data') || card.querySelector('#delete-data')) return 'privacy';
  // Fallback: Text-Match (legacy)
  var txt = (card.textContent || '').slice(0, 200);
  if(txt.indexOf('Push-Benachrichtigungen') >= 0) return 'notif';
  if(txt.indexOf('Datenschutz') >= 0) return 'privacy';
  if(txt.indexOf('Passwort') >= 0) return 'security';
  return null;
}

function collectCards(){
  var container = findContainer();
  if(!container) return [];
  var cards = container.querySelectorAll('.card');
  return Array.prototype.filter.call(cards, function(c){
    if(c.closest('.mp-overlay, .mpd-overlay')) return false;
    return true;
  });
}

function getActiveTab(){ return sessionStorage.getItem(STATE_KEY) || 'profile'; }
function setActiveTab(id){
  sessionStorage.setItem(STATE_KEY, id);
  applyVisibility();
  if(id === 'bookmarks' && !_loaded.bookmarks) loadBookmarks();
  if(id === 'media' && !_loaded.media) loadMedia();
}

function applyVisibility(){
  var active = getActiveTab();
  collectCards().forEach(function(c){
    var cat = categorizeCard(c);
    if(!cat) return;
    if(cat === active) c.classList.remove('mpt-hidden');
    else c.classList.add('mpt-hidden');
  });
  document.querySelectorAll('.mpt-tab').forEach(function(b){
    if(b.dataset.tab === active) b.classList.add('active');
    else b.classList.remove('active');
  });
}

function buildTabBar(){
  if(document.getElementById('mpt-tabs')) return;
  var container = findContainer();
  if(!container) return;
  var pageTitle = container.querySelector('h1.page-title');
  var bar = document.createElement('div');
  bar.id = 'mpt-tabs';
  bar.setAttribute('role', 'tablist');
  bar.innerHTML = TABS.map(function(t){
    return '<button class="mpt-tab" data-tab="'+t.id+'" role="tab" aria-label="'+t.label+'">'+
      '<span class="mpt-tab-icon">'+t.icon+'</span>'+
      '<span class="mpt-tab-label">'+t.label+'</span>'+
    '</button>';
  }).join('');
  if(pageTitle && pageTitle.nextSibling) pageTitle.parentNode.insertBefore(bar, pageTitle.nextSibling);
  else container.insertBefore(bar, container.firstChild);
  bar.addEventListener('click', function(e){
    var btn = e.target.closest('.mpt-tab');
    if(!btn) return;
    setActiveTab(btn.dataset.tab);
    try { findContainer()?.scrollTo({top:0,behavior:'smooth'}); } catch(_){}
    window.scrollTo({top:0,behavior:'smooth'});
  });
}

/* Lazy-Loader: Bookmarks */
async function loadBookmarks(){
  var box = document.getElementById('mpt-bm-content');
  if(!box) return;
  _loaded.bookmarks = true;
  try{
    var r = await API.get('/bookmarks?limit=50');
    if(r === null){ box.innerHTML = '<div class="mpt-empty"><div class="mpt-empty-icon">\u26A0\uFE0F</div>Konnte nicht laden.</div>'; return; }
    var posts = (r && r.posts) || [];
    if(!posts.length){
      box.innerHTML = '<div class="mpt-empty"><div class="mpt-empty-icon">\uD83D\uDD16</div>'+
        '<strong>Noch nichts gemerkt</strong><br><span style="font-size:12px;">Tippe das F\u00e4hnchen bei einem Beitrag, um ihn hier zu speichern.</span></div>';
      return;
    }
    box.innerHTML = posts.map(function(p){
      var name = (p.author && p.author.name) || 'Unbekannt';
      var ini = (name[0]||'?').toUpperCase();
      var av = (p.author && p.author.avatar) ? '<img src="'+H.esc(p.author.avatar)+'" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">' : ini;
      var content = (p.content||'').slice(0,200);
      return '<div class="mpt-bm-item">'+
        '<div class="mpt-bm-av">'+av+'</div>'+
        '<div class="mpt-bm-body"><div class="mpt-bm-name">'+H.esc(name)+'</div>'+
          '<div class="mpt-bm-text">'+H.esc(content).replace(/\n/g,'<br>')+'</div></div>'+
        '<button class="mpt-bm-rm" data-id="'+p.id+'" title="Lesezeichen entfernen">\uD83D\uDD16</button>'+
      '</div>';
    }).join('');
    box.querySelectorAll('.mpt-bm-rm').forEach(function(btn){
      btn.addEventListener('click', async function(){
        try{ await API.post('/posts/'+btn.dataset.id+'/bookmark'); btn.closest('.mpt-bm-item').remove();
          if(typeof Toast !== 'undefined') Toast.success('Entfernt');
          if(!box.querySelector('.mpt-bm-item')) box.innerHTML = '<div class="mpt-empty"><div class="mpt-empty-icon">\uD83D\uDD16</div>Keine gemerkten Beitr&auml;ge mehr</div>';
        }catch(e){ if(typeof Toast !== 'undefined') Toast.error('Fehler'); }
      });
    });
  }catch(e){
    box.innerHTML = '<div class="mpt-empty"><div class="mpt-empty-icon">\u26A0\uFE0F</div>Fehler beim Laden</div>';
  }
}

/* Lazy-Loader: Medien (eigene) */
async function loadMedia(){
  var box = document.getElementById('mpt-media-content');
  if(!box) return;
  _loaded.media = true;
  try{
    var r = await API.get('/feed?limit=100');
    var posts = (r && r.posts) || [];
    var myUid = (typeof State !== 'undefined' && State.user) ? State.user.id : null;
    var media = posts.filter(function(p){
      if(!(p.media_url || p.image_url)) return false;
      return p.is_mine || (p.author && String(p.author.id) === String(myUid));
    });
    if(!media.length){
      box.innerHTML = '<div class="mpt-empty"><div class="mpt-empty-icon">\uD83D\uDCF7</div>'+
        '<strong>Keine Medien</strong><br><span style="font-size:12px;">Lade Bilder/Videos in deinen Posts hoch.</span></div>';
      return;
    }
    box.innerHTML = '<div class="mpt-media-grid">'+ media.map(function(p){
      var url = p.image_url || p.media_url;
      var isVid = p.media_type === 'video' || /\.(mp4|webm|mov)/i.test(url || '');
      var inner = isVid
        ? '<video src="'+H.esc(url)+'" preload="metadata" muted></video>'
        : '<img src="'+H.esc(url)+'" loading="lazy">';
      return '<div class="mpt-media-cell" data-url="'+H.esc(url)+'" data-type="'+(isVid?'video':'image')+'">'+inner+'</div>';
    }).join('') +'</div>';
    box.querySelectorAll('.mpt-media-cell').forEach(function(el){
      el.addEventListener('click', function(){
        var ov = document.createElement('div');
        ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.9);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px;';
        var u = el.dataset.url, t = el.dataset.type;
        ov.innerHTML = t === 'video'
          ? '<video src="'+H.esc(u)+'" controls autoplay style="max-width:95%;max-height:90vh;border-radius:8px;"></video>'
          : '<img src="'+H.esc(u)+'" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain;">';
        ov.addEventListener('click', function(e){ if(e.target === ov) ov.remove(); });
        document.body.appendChild(ov);
      });
    });
  }catch(e){
    box.innerHTML = '<div class="mpt-empty"><div class="mpt-empty-icon">\u26A0\uFE0F</div>Fehler beim Laden</div>';
  }
}

function applyAll(){
  if(!isProfilePage()) return;
  if(!findContainer()) return;
  addStyles();
  ensureExtraCards();
  buildTabBar();
  applyVisibility();
  var active = getActiveTab();
  if(active === 'bookmarks' && !_loaded.bookmarks) loadBookmarks();
  if(active === 'media' && !_loaded.media) loadMedia();
}

function cleanup(){
  var bar = document.getElementById('mpt-tabs');
  if(bar) bar.remove();
  ['mpt-card-bookmarks','mpt-card-media','mpt-card-support'].forEach(function(id){
    var el = document.getElementById(id); if(el) el.remove();
  });
  document.querySelectorAll('.mpt-hidden').forEach(function(c){ c.classList.remove('mpt-hidden'); });
  _loaded.bookmarks = false; _loaded.media = false;
}

setInterval(function(){
  if(isProfilePage()) applyAll();
  else if(document.getElementById('mpt-tabs')) cleanup();
}, 600);

if(document.readyState === 'loading'){
  document.addEventListener('DOMContentLoaded', function(){ setTimeout(applyAll, 400); });
} else {
  setTimeout(applyAll, 400);
}
})();
