/**
 * admin-autopost-expert-guard.js v1.0
 * FIX: Auf der Autopost-Seite Experten immer fuer die aktive Community laden.
 * Verhindert, dass der globale API-Interceptor aus admin-fake-members-community-select.js
 * eine falsche webapp_id anhaengt und Experten einer anderen Community anzeigt.
 * Loads after: admin-community-autopost.js, admin-expert-team.js
 */
(function(){
'use strict';

/* Speichere Original _loadFakeMembers (evtl. schon vom community-select ueberschrieben) */
var _origFM = window._loadFakeMembers;

/* Ueberwache Route: Wenn autopost-Seite, ersetze _loadFakeMembers */
var _lastCheck = '';
setInterval(function(){
  if(location.pathname === _lastCheck) return;
  _lastCheck = location.pathname;
  if(location.pathname === '/admin/community-autopost'){
    window._loadFakeMembers = loadExpertsForActiveCommunity;
  } else if(_origFM) {
    window._loadFakeMembers = _origFM;
  }
}, 200);

/**
 * Laedt Experten direkt via fetch (umgeht API-Interceptor).
 * Nutzt immer die server-seitige active_webapp_id (= aktive Community aus /admin/home).
 */
async function loadExpertsForActiveCommunity(parentEl){
  if(!parentEl) return;

  /* Container fuer Experten */
  var wrap = document.createElement('div');
  wrap.id = 'ap-expert-section';
  wrap.style.marginTop = '20px';
  parentEl.appendChild(wrap);
  wrap.innerHTML = '<p style="padding:16px;color:var(--text-muted,#64748b);font-size:13px">Lade KI-Experten...</p>';

  try {
    /* Direkt fetch — umgeht API.get Interceptor */
    var token = (typeof State !== 'undefined' && State.token) ? State.token : localStorage.getItem('auth_token') || '';
    var res = await fetch('/api/admin/fake-members/agents', {
      headers: {'Authorization': 'Bearer ' + token, 'Accept': 'application/json'}
    });
    if(!res.ok) throw new Error('HTTP ' + res.status);
    var json = await res.json();
    var data = json.data || json;
    var agents = data.agents || [];
    var experts = agents.filter(function(a){ return a.specialty; });
    var comName = data.community_name || '';

    if(!experts.length){
      wrap.innerHTML =
        '<div class="card"><div class="card-header"><h3 style="margin:0">\uD83E\uDDD1\u200D\uD83D\uDCBB KI-Experten f\u00fcr AutoPost</h3></div>' +
        '<div class="card-body"><p style="margin:0;font-size:13px;color:var(--text-muted,#64748b)">' +
        'Keine Experten f\u00fcr <strong>' + H.esc(comName || 'diese Community') + '</strong> vorhanden. ' +
        'Erstelle zuerst Experten unter <a href="/admin/fake-members" data-link style="color:var(--primary);font-weight:600">Fake Members</a>.' +
        '</p></div></div>';
      return;
    }

    /* Experten-Karten rendern */
    var cardsHtml = experts.map(function(a){
      var kw = a.trigger_keywords || [];
      if(typeof kw === 'string') try { kw = JSON.parse(kw); } catch(e){ kw = []; }
      var active = +a.is_active;
      var col = specColor(a.specialty);
      return '<div style="border:1px solid var(--border,#e2e8f0);border-radius:10px;border-left:3px solid '+col+';padding:10px 14px;'+(active?'':'opacity:.5;')+'">' +
        '<div style="display:flex;align-items:center;gap:10px">' +
          (a.avatar_url ? '<img src="'+H.esc(a.avatar_url)+'" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display=\'none\'">' :
          '<div style="width:34px;height:34px;border-radius:50%;background:'+col+'18;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:'+col+';flex-shrink:0">'+H.esc((a.specialty||'?')[0].toUpperCase())+'</div>') +
          '<div style="flex:1;min-width:0">' +
            '<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">' +
              '<strong style="font-size:13px">'+H.esc(a.display_name)+'</strong>' +
              '<span style="background:'+col+'18;color:'+col+';font-size:10px;padding:1px 6px;border-radius:12px;font-weight:600">'+H.esc(a.specialty)+'</span>' +
            '</div>' +
            '<p style="margin:2px 0 0;font-size:12px;color:var(--text-muted,#64748b);overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+H.esc(a.bio||'')+'</p>' +
          '</div>' +
        '</div>' +
        (kw.length ? '<div style="display:flex;gap:3px;flex-wrap:wrap;margin-top:6px">'+kw.slice(0,5).map(function(k){
          return '<span style="font-size:9px;padding:1px 5px;border-radius:6px;background:'+col+'10;color:'+col+';border:1px solid '+col+'25">'+H.esc(k)+'</span>';
        }).join('')+(kw.length>5?'<span style="font-size:11px;color:#94a3b8">+'+String(kw.length-5)+'</span>':'')+'</div>' : '') +
      '</div>';
    }).join('');

    wrap.innerHTML =
      '<div class="card"><div class="card-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px">' +
        '<h3 style="margin:0">\uD83E\uDDD1\u200D\uD83D\uDCBB KI-Experten f\u00fcr AutoPost</h3>' +
        '<span style="font-size:12px;color:var(--text-muted,#64748b)">' + H.esc(comName) + ' \u00B7 ' + experts.length + ' Experte' + (experts.length > 1 ? 'n' : '') + '</span>' +
      '</div><div class="card-body">' +
        '<p style="margin:0 0 12px;font-size:12px;color:var(--text-muted,#64748b)">Diese Experten posten automatisch als Fake Members in der Community. Verwalte sie unter <a href="/admin/fake-members" data-link style="color:var(--primary)">Fake Members</a>.</p>' +
        '<div style="display:grid;gap:8px">' + cardsHtml + '</div>' +
      '</div></div>';

  } catch(e) {
    wrap.innerHTML =
      '<div class="card"><div class="card-body"><p style="color:#ef4444;font-size:13px">Fehler beim Laden der Experten: ' + H.esc(e.message) + '</p></div></div>';
  }
}

/* Farbe aus Specialty-String (identisch mit admin-expert-team.js) */
var COLORS=['#22c55e','#8b5cf6','#ef4444','#3b82f6','#f59e0b','#ec4899','#06b6d4','#a855f7','#f97316','#14b8a6','#6366f1','#84cc16','#e11d48','#0891b2','#7c3aed','#059669'];
function specColor(s){if(!s)return'#6366f1';var h=0;for(var i=0;i<s.length;i++)h=s.charCodeAt(i)+((h<<5)-h);return COLORS[Math.abs(h)%COLORS.length];}

})();
