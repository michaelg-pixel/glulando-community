/**
 * glulando — Admin Home Communities Panel v1.5
 * v1.5: Setzt width auf #ah-wrap direkt im JS (CSS kann inline !important nicht ueberschreiben)
 */
(function() {
'use strict';

var _communities = [];
var _active = null;
var PANEL_W = 260;

var _obs = new MutationObserver(function() {
    if (!document.getElementById('ah-wrap')) return;
    if (document.getElementById('ah-community-panel')) return;
    if (location.pathname !== '/admin/home') return;
    init();
});
_obs.observe(document.body, { childList: true, subtree: true });

var _lastPath = '';
setInterval(function() {
    if (location.pathname === _lastPath) return;
    _lastPath = location.pathname;
    if (location.pathname === '/admin/home') {
        setTimeout(function() {
            if (!document.getElementById('ah-community-panel') && document.getElementById('ah-wrap')) init();
        }, 300);
    } else {
        cleanup();
    }
}, 300);

function init() {
    injectPanel();
    adjustLayout();
    loadCommunities();
}

function cleanup() {
    var p = document.getElementById('ah-community-panel');
    if (p) p.remove();
    // Layout zuruecksetzen
    var wrap = document.getElementById('ah-wrap');
    if (wrap) { wrap.style.width = ''; wrap.style.maxWidth = ''; }
}

function adjustLayout() {
    // KRITISCH: admin-home.js setzt padding:0!important inline
    // Deshalb setzen wir die Breite direkt auf #ah-wrap
    var wrap = document.getElementById('ah-wrap');
    if (wrap) {
        wrap.style.width = 'calc(100% - ' + PANEL_W + 'px)';
        wrap.style.maxWidth = 'calc(100% - ' + PANEL_W + 'px)';
    }
}

// Wiederhole adjustLayout, weil admin-home.js async rendert
var _layoutTries = 0;
var _layoutTimer = setInterval(function() {
    if (location.pathname !== '/admin/home') return;
    var wrap = document.getElementById('ah-wrap');
    var panel = document.getElementById('ah-community-panel');
    if (!wrap || !panel) return;
    // Prüfe ob width schon gesetzt
    if (!wrap.style.width || !wrap.style.width.includes('calc')) {
        adjustLayout();
    }
    _layoutTries++;
    if (_layoutTries > 20) clearInterval(_layoutTimer);
}, 200);

function injectPanel() {
    if (document.getElementById('ah-community-panel')) return;
    var panel = document.createElement('div');
    panel.id = 'ah-community-panel';
    panel.innerHTML =
        '<div class="ahc-header">' +
            '<span class="ahc-title">Communities</span>' +
            '<button class="ahc-add-btn" id="ahc-add" title="Neue Community">+</button>' +
        '</div>' +
        '<div class="ahc-list" id="ahc-list"></div>' +
        '<div class="ahc-footer" id="ahc-footer"></div>';
    document.body.appendChild(panel);
    document.getElementById('ahc-add')?.addEventListener('click', function() {
        if (typeof window.__ahcOpenCreate === 'function') window.__ahcOpenCreate(function() { loadCommunities(); });
    });
}

async function loadCommunities() {
    try {
        var data = await API.get('/admin/communities');
        _communities = data?.communities || [];
        if (!_active && _communities.length) {
            var cw = (typeof State !== 'undefined' && State.webapp) ? State.webapp.id : null;
            _active = _communities.find(function(c) { return c.id == cw; }) || _communities[0];
        }
        renderList();
        renderFooter();
        injectContextBadge();
        setGlobalContext();
    } catch(e) {
        var el = document.getElementById('ahc-list');
        if (el) el.innerHTML = '<div class="ahc-error">' + (e.message || 'Fehler') + '</div>';
    }
}

function renderList() {
    var el = document.getElementById('ahc-list');
    if (!el) return;
    if (!_communities.length) {
        el.innerHTML = '<div style="padding:24px 12px;text-align:center"><div style="font-size:32px;margin-bottom:6px">&#x1F680;</div><div style="font-size:13px;font-weight:600">Keine Communities</div><div style="font-size:11px;opacity:.5">Klicke +</div></div>';
        return;
    }
    el.innerHTML = _communities.map(function(c) {
        var on = _active && _active.id === c.id;
        var color = c.primary_color || '#6b7280';
        var av = c.logo_url ? '<img src="' + H.esc(c.logo_url) + '">' : (c.emoji || c.name.charAt(0));
        return '<div class="ahc-item' + (on ? ' active' : '') + '" data-id="' + c.id + '" style="--ahc-color:' + color + '44;--ahc-bg:' + color + (on ? '18' : '08') + '">' +
            '<button class="ahc-edit-btn" data-edit="' + c.id + '" title="Bearbeiten">&#x270F;&#xFE0F;</button>' +
            '<div class="ahc-avatar" style="background:' + color + (on ? '30' : '15') + '">' + av + '</div>' +
            '<div style="flex:1;min-width:0"><div class="ahc-name">' + H.esc(c.name) + '</div>' +
            '<div class="ahc-meta">' + (c.member_count||0) + ' Members &middot; ' + H.esc(c.subdomain||'') + '</div>' +
            '<div class="ahc-colors"><div class="ahc-dot" style="background:' + (c.primary_color||'#6b7280') + '"></div><div class="ahc-dot" style="background:' + (c.secondary_color||'#6b7280') + '"></div><div class="ahc-dot" style="background:' + (c.accent_color||'#f59e0b') + '"></div></div></div>' +
            (on ? '<div class="ahc-active-dot" style="background:' + color + '"></div>' : '') + '</div>';
    }).join('');

    el.querySelectorAll('.ahc-item').forEach(function(item) {
        item.addEventListener('click', function(e) {
            if (e.target.closest('.ahc-edit-btn')) return;
            var c = _communities.find(function(x) { return x.id === parseInt(item.dataset.id); });
            if (c) switchCommunity(c);
        });
    });
    el.querySelectorAll('.ahc-edit-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var c = _communities.find(function(x) { return x.id === parseInt(btn.dataset.edit); });
            if (c) { switchCommunity(c); if (typeof Router !== 'undefined') Router.navigate('/admin/branding'); }
        });
    });
}

function renderFooter() {
    var el = document.getElementById('ahc-footer');
    if (!el || !_active) { if(el) el.innerHTML=''; return; }
    var bal = parseInt(_active.credit_balance)||0;
    var bs = bal >= 1000 ? (bal/1000).toFixed(1)+'K' : String(bal);
    el.innerHTML = '<div class="ahc-stats-card"><div class="ahc-stats-label">' + H.esc((_active.emoji||'')+' '+_active.name) + '</div><div class="ahc-stats-grid"><div><div class="ahc-stat-val">' + (_active.member_count||0) + '</div><div class="ahc-stat-lbl">Members</div></div><div><div class="ahc-stat-val" style="color:#22c55e">' + bs + '</div><div class="ahc-stat-lbl">Credits</div></div></div></div>';
}

function injectContextBadge() {
    if (!_active) return;
    var msgs = document.getElementById('ah-msgs'); if (!msgs) return;
    var ex = document.getElementById('ahc-badge'); if (ex) ex.remove();
    var color = _active.primary_color || '#6b7280';
    var b = document.createElement('div'); b.id = 'ahc-badge'; b.className = 'ahc-context-badge';
    b.style.cssText = 'background:'+color+'18;border:1px solid '+color+'44;color:'+color;
    b.textContent = (_active.emoji||'')+' Kontext: '+_active.name;
    msgs.insertBefore(b, msgs.firstChild);
}

function switchCommunity(c) {
    _active = c; renderList(); renderFooter(); injectContextBadge(); setGlobalContext();
    window.dispatchEvent(new CustomEvent('community-switch', { detail: { webapp_id: c.id, community: c } }));
}

function setGlobalContext() {
    if (!_active) return;
    window.__activeWebappId = _active.id;
    window.__activeCommunity = _active;
    var t = document.getElementById('ah-title');
    if (t) { var base = (typeof BubbleAgent!=='undefined' && BubbleAgent.coach?.name) || 'KI-Assistent'; t.innerHTML = H.esc(base)+' <span style="font-weight:400;font-size:12px;opacity:.5">&middot; '+H.esc(_active.name)+'</span>'; }
}

window.__ahcReload = loadCommunities;
window.__ahcGetActive = function() { return _active; };
})();
