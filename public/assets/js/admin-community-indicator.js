/**
 * admin-community-indicator.js v1.0
 * Zeigt in der Topbar welche Community aktiv ist.
 * Warnung (orange) wenn Admin in fremder Community arbeitet.
 * Schnellwechsel + Reset-Button.
 */
(function(){
'use strict';
if(typeof Router==='undefined'||typeof API==='undefined') return;

var PLATFORM_ID = 1;
var currentWid = null;
var currentName = '';
var communities = [];
var badgeEl = null;

// CSS injizieren
var css = document.createElement('style');
css.textContent = [
  '.ci-badge{display:flex;align-items:center;gap:6px;padding:4px 10px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;transition:all .2s;position:relative;max-width:200px;user-select:none}',
  '.ci-badge--home{background:rgba(100,116,139,.12);color:#64748b}',
  '.ci-badge--foreign{background:#fef3c7;color:#92400e;border:1px solid #fbbf24;animation:ci-pulse 2s ease-in-out 3}',
  '@keyframes ci-pulse{0%,100%{box-shadow:none}50%{box-shadow:0 0 0 3px rgba(251,191,36,.3)}}',
  '.ci-badge:hover{filter:brightness(.95)}',
  '.ci-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:120px}',
  '.ci-reset{background:#ef4444;color:#fff;border:none;border-radius:4px;font-size:10px;font-weight:700;padding:2px 6px;cursor:pointer;flex-shrink:0}',
  '.ci-reset:hover{background:#dc2626}',
  '.ci-dd{position:absolute;top:calc(100% + 6px);right:0;background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.15);min-width:220px;max-height:280px;overflow-y:auto;z-index:999;display:none}',
  '.ci-dd.open{display:block}',
  '.ci-dd-item{padding:10px 14px;font-size:13px;cursor:pointer;display:flex;align-items:center;gap:8px;transition:background .15s;border-bottom:1px solid var(--border,#f1f5f9)}',
  '.ci-dd-item:last-child{border:none}',
  '.ci-dd-item:hover{background:var(--bg-active,#f1f5f9)}',
  '.ci-dd-item.active{color:var(--primary,#3b82f6);font-weight:600}',
  '.ci-dd-item .ci-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}',
  'body.dark .ci-badge--home{background:rgba(148,163,184,.12);color:#94a3b8}',
  'body.dark .ci-badge--foreign{background:#78350f;color:#fde68a;border-color:#b45309}',
  'body.dark .ci-dd{background:#1e293b;border-color:#334155}',
  'body.dark .ci-dd-item:hover{background:#334155}',
  '@media(max-width:640px){.ci-name{max-width:60px;font-size:11px}.ci-badge{padding:4px 8px}}'
].join('\n');
document.head.appendChild(css);

function isAdmin(){
  return State.user && (State.user.role==='admin'||State.user.role==='superadmin');
}

async function loadCommunities(){
  if(!isAdmin()) return;
  try {
    var data = await API.get('/admin/communities');
    if(data && Array.isArray(data.communities)){
      communities = data.communities;
    } else if(data && Array.isArray(data)){
      communities = data;
    }
  } catch(e){}
  // Aktive WebApp ermitteln
  try {
    var wa = await API.get('/webapp');
    if(wa){
      currentWid = wa.id || PLATFORM_ID;
      currentName = wa.name || 'Glulando';
    }
  } catch(e){}
}

async function switchCommunity(wid){
  try {
    if(wid === PLATFORM_ID || wid === null){
      await API.patch('/users/me', {active_webapp_id: null});
      currentWid = PLATFORM_ID;
      currentName = 'Glulando AI Community';
    } else {
      await API.patch('/users/me', {active_webapp_id: wid});
      var c = communities.find(function(x){ return x.id===wid || x.webapp_id===wid; });
      currentWid = wid;
      currentName = c ? (c.name||c.webapp_name||'Community') : 'Community';
    }
    renderBadge();
    Router.navigate(location.pathname, true);
  } catch(e){
    if(typeof Toast!=='undefined') Toast.error('Wechsel fehlgeschlagen');
  }
}

function renderBadge(){
  if(!isAdmin()) { if(badgeEl) badgeEl.style.display='none'; return; }
  var topbarRight = document.querySelector('.topbar-right');
  if(!topbarRight) return;

  if(!badgeEl){
    badgeEl = document.createElement('div');
    badgeEl.id = 'ci-badge';
    topbarRight.insertBefore(badgeEl, topbarRight.firstChild);
  }

  var isForeign = currentWid && currentWid !== PLATFORM_ID;
  var shortName = (currentName||'Glulando').length > 18
    ? (currentName||'Glulando').substring(0,16)+'\u2026'
    : (currentName||'Glulando');

  badgeEl.className = 'ci-badge ' + (isForeign ? 'ci-badge--foreign' : 'ci-badge--home');
  badgeEl.innerHTML = (isForeign ? '\u26a0\ufe0f' : '\ud83d\udccd') +
    ' <span class="ci-name">' + _esc(shortName) + '</span>' +
    (communities.length > 1 ? ' \u25be' : '') +
    (isForeign ? ' <button class="ci-reset" title="Zur\u00fcck zur Hauptcommunity">\u2715</button>' : '') +
    '<div class="ci-dd" id="ci-dropdown"></div>';

  badgeEl.style.display = 'flex';

  // Reset-Button
  var resetBtn = badgeEl.querySelector('.ci-reset');
  if(resetBtn){
    resetBtn.addEventListener('click', function(e){
      e.stopPropagation();
      switchCommunity(PLATFORM_ID);
    });
  }

  // Dropdown toggle
  badgeEl.addEventListener('click', function(e){
    if(e.target.closest('.ci-reset')) return;
    var dd = document.getElementById('ci-dropdown');
    if(!dd) return;
    if(dd.classList.contains('open')){ dd.classList.remove('open'); return; }
    renderDropdown(dd);
    dd.classList.add('open');
  });

  // Click-outside schließt Dropdown
  document.addEventListener('click', function(e){
    if(!e.target.closest('#ci-badge')){
      var dd = document.getElementById('ci-dropdown');
      if(dd) dd.classList.remove('open');
    }
  });
}

function renderDropdown(dd){
  var items = '';
  // Platform immer oben
  var isPlat = !currentWid || currentWid === PLATFORM_ID;
  items += '<div class="ci-dd-item'+(isPlat?' active':'')+'" data-wid="'+PLATFORM_ID+'">' +
    '<span class="ci-dot" style="background:'+(isPlat?'#22c55e':'#94a3b8')+'"></span>' +
    'Glulando AI Community</div>';

  communities.forEach(function(c){
    var cid = c.webapp_id || c.id;
    if(cid === PLATFORM_ID) return;
    var isActive = currentWid === cid;
    items += '<div class="ci-dd-item'+(isActive?' active':'')+'" data-wid="'+cid+'">' +
      '<span class="ci-dot" style="background:'+(isActive?'#22c55e':'#94a3b8')+'"></span>' +
      _esc(c.name||c.webapp_name||'Community #'+cid) + '</div>';
  });

  dd.innerHTML = items;
  dd.querySelectorAll('.ci-dd-item').forEach(function(item){
    item.addEventListener('click', function(e){
      e.stopPropagation();
      dd.classList.remove('open');
      switchCommunity(parseInt(item.dataset.wid));
    });
  });
}

function _esc(s){
  var d=document.createElement('div');d.textContent=s||'';return d.innerHTML;
}

// Nach jedem Seitenwechsel Badge aktualisieren
var origResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
  var result = await origResolve();
  setTimeout(function(){
    if(isAdmin() && !badgeEl){
      loadCommunities().then(renderBadge);
    } else if(isAdmin()){
      renderBadge();
    }
  }, 200);
  return result;
};

// Initial laden
setTimeout(function(){
  if(isAdmin()){
    loadCommunities().then(renderBadge);
  }
}, 1000);

})();
