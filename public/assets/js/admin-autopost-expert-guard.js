/**
 * admin-autopost-expert-guard.js v2.0
 * v2.0: REWRITE - Arbeitet MIT der Tab-Struktur aus admin-autopost-restructure.js.
 *       Ueberschreibt NICHT _loadFakeMembers (Fake-Members-Tab bleibt intakt).
 *       Stattdessen: Ueberschreibt _loadExpertTeam auf der Autopost-Seite,
 *       damit der Experten-Tab immer die aktive Community nutzt (via direct fetch,
 *       umgeht den globalen API-Interceptor aus admin-fake-members-community-select.js).
 * Loads after: admin-expert-team.js, admin-fake-members-community-select.js
 */
(function(){
'use strict';

var COLORS=['#22c55e','#8b5cf6','#ef4444','#3b82f6','#f59e0b','#ec4899','#06b6d4','#a855f7','#f97316','#14b8a6','#6366f1','#84cc16','#e11d48','#0891b2','#7c3aed','#059669'];
function specColor(s){if(!s)return'#6366f1';var h=0;for(var i=0;i<s.length;i++)h=s.charCodeAt(i)+((h<<5)-h);return COLORS[Math.abs(h)%COLORS.length];}

var _origLoadExpert = window._loadExpertTeam;
var _lastPath = '';

setInterval(function(){
  if(location.pathname === _lastPath) return;
  _lastPath = location.pathname;
  if(location.pathname === '/admin/community-autopost'){
    window._loadExpertTeam = loadExpertsClean;
  } else if(_origLoadExpert){
    window._loadExpertTeam = _origLoadExpert;
  }
}, 200);

/**
 * Ersetzt _loadExpertTeam NUR auf der Autopost-Seite.
 * Nutzt direct fetch (umgeht API-Interceptor), laed immer die server-seitige active Community.
 */
async function loadExpertsClean(parentEl){
  if(!parentEl) return;
  parentEl.innerHTML = '<p style="padding:16px;color:#64748b;font-size:13px">Lade KI-Experten...</p>';

  try {
    var token = (typeof State !== 'undefined' && State.token) ? State.token : '';
    if(!token) try { token = localStorage.getItem('auth_token') || ''; } catch(e){}
    var res = await fetch('/api/admin/fake-members/agents', {
      headers: {'Authorization': 'Bearer ' + token, 'Accept': 'application/json'}
    });
    if(!res.ok) throw new Error('HTTP ' + res.status);
    var json = await res.json();
    var data = json.data || json;
    var agents = data.agents || [];
    var experts = agents.filter(function(a){ return a.specialty; });
    var nonExperts = agents.filter(function(a){ return !a.specialty; });
    var comName = data.community_name || '';

    if(!experts.length && !nonExperts.length){
      parentEl.innerHTML =
        '<div class="card mt-3"><div class="card-body">' +
        '<p style="margin:0;font-size:13px;color:#64748b">' +
        'Keine Fake Members f\u00fcr <strong>' + H.esc(comName) + '</strong>. ' +
        'Erstelle zuerst Fake Members im Tab "Fake Members".</p>' +
        '</div></div>';
      return;
    }

    /* Delegate to original if available — but inject correct data */
    if(_origLoadExpert && typeof _origLoadExpert === 'function'){
      /* Temporarily bypass API interceptor by injecting data directly */
      var _tmpGet = API.get;
      API.get = function(url){
        if(typeof url === 'string' && url.indexOf('/fake-members/agents') !== -1){
          API.get = _tmpGet;
          return Promise.resolve(data);
        }
        return _tmpGet.apply(this, arguments);
      };
      try {
        _origLoadExpert(parentEl);
      } catch(e){
        API.get = _tmpGet;
        renderSimple(parentEl, experts, comName);
      }
      /* Restore after a tick (in case original is async) */
      setTimeout(function(){ API.get = _tmpGet; }, 500);
      return;
    }

    renderSimple(parentEl, experts, comName);
  } catch(e){
    parentEl.innerHTML =
      '<div class="card mt-3"><div class="card-body">' +
      '<p style="color:#ef4444;font-size:13px">Fehler: ' + H.esc(e.message) + '</p>' +
      '</div></div>';
  }
}

function renderSimple(root, experts, comName){
  if(!experts.length){
    root.innerHTML =
      '<div class="card mt-3"><div class="card-body">' +
      '<p style="margin:0;font-size:13px;color:#64748b">' +
      'Keine Experten f\u00fcr <strong>' + H.esc(comName) + '</strong>. ' +
      'Weise Fake Members ein Fachgebiet zu, um sie zu Experten zu machen.</p>' +
      '</div></div>';
    return;
  }

  var cardsHtml = experts.map(function(a){
    var kw = a.trigger_keywords || [];
    if(typeof kw === 'string') try { kw = JSON.parse(kw); } catch(e){ kw = []; }
    var col = specColor(a.specialty);
    var active = +a.is_active;
    return '<div style="border:1px solid #e2e8f0;border-radius:10px;border-left:3px solid ' + col + ';padding:10px 14px;' + (active ? '' : 'opacity:.5;') + '">' +
      '<div style="display:flex;align-items:center;gap:10px">' +
        (a.avatar_url ? '<img src="' + H.esc(a.avatar_url) + '" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display=\'none\'">' :
        '<div style="width:34px;height:34px;border-radius:50%;background:' + col + '18;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:' + col + ';flex-shrink:0">' + H.esc((a.specialty||'?')[0].toUpperCase()) + '</div>') +
        '<div style="flex:1;min-width:0">' +
          '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">' +
            '<strong style="font-size:13px;color:#1e293b">' + H.esc(a.display_name) + '</strong>' +
            '<span style="background:' + col + '18;color:' + col + ';font-size:10px;padding:1px 6px;border-radius:12px;font-weight:600">' + H.esc(a.specialty) + '</span>' +
          '</div>' +
          '<p style="margin:2px 0 0;font-size:12px;color:#64748b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + H.esc(a.bio || '') + '</p>' +
        '</div>' +
      '</div>' +
      (kw.length ? '<div style="display:flex;gap:3px;flex-wrap:wrap;margin-top:6px">' + kw.slice(0,5).map(function(k){
        return '<span style="font-size:9px;padding:1px 5px;border-radius:6px;background:' + col + '10;color:' + col + ';border:1px solid ' + col + '25">' + H.esc(k) + '</span>';
      }).join('') + (kw.length > 5 ? '<span style="font-size:11px;color:#94a3b8">+' + String(kw.length - 5) + '</span>' : '') + '</div>' : '') +
    '</div>';
  }).join('');

  root.innerHTML =
    '<div class="card mt-3"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">' +
      '<h3 style="margin:0;color:#1e293b">\uD83E\uDDD1\u200D\uD83D\uDCBB KI-Experten</h3>' +
      '<span style="font-size:12px;color:#64748b">' + H.esc(comName) + ' \u00B7 ' + experts.length + ' Experte' + (experts.length > 1 ? 'n' : '') + '</span>' +
    '</div><div class="card-body">' +
      '<p style="margin:0 0 12px;font-size:12px;color:#64748b">Verwalte Experten im Tab "Fake Members" oder unter <a href="/admin/fake-members" data-link style="color:var(--primary)">Fake Members</a>.</p>' +
      '<div style="display:grid;gap:8px">' + cardsHtml + '</div>' +
    '</div></div>';
}

})();
