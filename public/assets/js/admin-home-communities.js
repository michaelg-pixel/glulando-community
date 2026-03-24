/**
 * glulando — Admin Home Communities Panel v1.1
 * v1.1: Create-Modal ausgelagert in admin-home-community-create.js
 *       Panel ganz rechts, volle Hoehe, kein #ah-wrap Nesting
 * Abhaengig von: admin-home.js
 */
(function() {
'use strict';

var _communities = [];
var _active = null;

// ══ Init: Warte bis admin-home gerendert hat ══
var _obs = new MutationObserver(function() {
    if (!document.getElementById('ah-wrap')) return;
    if (document.getElementById('ah-community-panel')) return;
    if (location.pathname !== '/admin/home') return;
    injectPanel();
    loadCommunities();
});
_obs.observe(document.body, { childList: true, subtree: true });

var _lastPath = '';
setInterval(function() {
    if (location.pathname === _lastPath) return;
    _lastPath = location.pathname;
    if (location.pathname === '/admin/home') {
        setTimeout(function() {
            if (!document.getElementById('ah-community-panel') && document.getElementById('ah-wrap')) {
                injectPanel();
                loadCommunities();
            }
        }, 200);
    } else {
        // Cleanup wenn weg navigiert
        var p = document.getElementById('ah-community-panel');
        if (p) p.remove();
        var pc = document.getElementById('page-content');
        if (pc) { pc.style.flexDirection = ''; }
    }
}, 300);

// ══ Panel injizieren — ganz rechts neben ah-wrap ══
function injectPanel() {
    var wrap = document.getElementById('ah-wrap');
    if (!wrap || document.getElementById('ah-community-panel')) return;

    // page-content als flex-row
    var parent = wrap.parentElement;
    if (parent) {
        parent.style.display = 'flex';
        parent.style.flexDirection = 'row';
        parent.style.overflow = 'hidden';
    }

    var panel = document.createElement('div');
    panel.id = 'ah-community-panel';
    panel.innerHTML =
        '<div class="ahc-header">' +
            '<span class="ahc-title">Communities</span>' +
            '<button class="ahc-add-btn" id="ahc-add" title="Neue Community">+</button>' +
        '</div>' +
        '<div class="ahc-list" id="ahc-list"><div style="padding:20px;text-align:center;opacity:.4;font-size:13px">Lade...</div></div>' +
        '<div class="ahc-footer" id="ahc-footer"></div>';

    // Nach ah-wrap einfuegen (ganz rechts)
    wrap.after(panel);

    document.getElementById('ahc-add')?.addEventListener('click', function() {
        // Delegiert an admin-home-community-create.js
        if (typeof window.__ahcOpenCreate === 'function') {
            window.__ahcOpenCreate(function() { loadCommunities(); });
        } else {
            Toast.error('Create-Modul nicht geladen');
        }
    });
}

// ══ Communities laden ══
async function loadCommunities() {
    try {
        var data = await API.get('/admin/communities');
        _communities = data?.communities || [];
        if (!_active && _communities.length) {
            var currentWid = typeof State !== 'undefined' ? (State.webapp?.id || null) : null;
            _active = _communities.find(function(c) { return c.id == currentWid; }) || _communities[0];
        }
        renderList();
        renderFooter();
        injectContextBadge();
        setGlobalContext();
    } catch(e) {
        var el = document.getElementById('ahc-list');
        if (el) el.innerHTML = '<div style="padding:20px;text-align:center;opacity:.4;font-size:13px">Fehler beim Laden</div>';
    }
}

// ══ Liste rendern ══
function renderList() {
    var el = document.getElementById('ahc-list');
    if (!el) return;
    if (!_communities.length) {
        el.innerHTML = '<div style="padding:30px 16px;text-align:center;">' +
            '<div style="font-size:36px;margin-bottom:8px">&#x1F680;</div>' +
            '<div style="font-size:14px;font-weight:600;margin-bottom:4px">Keine Communities</div>' +
            '<div style="font-size:12px;opacity:.5">Klicke + um deine erste zu erstellen</div></div>';
        return;
    }
    el.innerHTML = _communities.map(function(c) {
        var on = _active && _active.id === c.id;
        var color = c.primary_color || '#6b7280';
        var avatar = c.logo_url
            ? '<img src="' + H.esc(c.logo_url) + '">'
            : (c.emoji || c.name.charAt(0));
        var ago = c.last_activity_at ? H.ago(c.last_activity_at) : '';
        return '<div class="ahc-item' + (on ? ' active' : '') + '" data-id="' + c.id + '" ' +
            'style="--ahc-color:' + color + '44;--ahc-bg:' + color + (on ? '18' : '08') + '">' +
            '<div class="ahc-avatar" style="background:' + color + (on ? '30' : '15') + '">' + avatar + '</div>' +
            '<div style="flex:1;min-width:0;">' +
                '<div class="ahc-name">' + H.esc(c.name) + '</div>' +
                '<div class="ahc-meta">' + (c.member_count || 0) + ' Members' + (ago ? ' &middot; ' + ago : '') + '</div>' +
                '<div class="ahc-colors">' +
                    '<div class="ahc-dot" style="background:' + (c.primary_color || '#6b7280') + '"></div>' +
                    '<div class="ahc-dot" style="background:' + (c.secondary_color || '#6b7280') + '"></div>' +
                    '<div class="ahc-dot" style="background:' + (c.accent_color || '#f59e0b') + '"></div>' +
                '</div>' +
            '</div>' +
            (on ? '<div class="ahc-active-dot" style="background:' + color + '"></div>' : '') +
        '</div>';
    }).join('');

    el.querySelectorAll('.ahc-item').forEach(function(item) {
        item.addEventListener('click', function() {
            var id = parseInt(item.dataset.id);
            var c = _communities.find(function(x) { return x.id === id; });
            if (c) switchCommunity(c);
        });
    });
}

// ══ Footer Stats ══
function renderFooter() {
    var el = document.getElementById('ahc-footer');
    if (!el || !_active) return;
    var bal = _active.credit_balance || 0;
    var balStr = bal >= 1000 ? (bal / 1000).toFixed(1) + 'K' : String(bal);
    el.innerHTML = '<div class="ahc-stats-card">' +
        '<div class="ahc-stats-label">' + H.esc(_active.emoji || '') + ' ' + H.esc(_active.name) + '</div>' +
        '<div class="ahc-stats-grid">' +
            '<div><div class="ahc-stat-val">' + (_active.member_count || 0) + '</div><div class="ahc-stat-lbl">Members</div></div>' +
            '<div><div class="ahc-stat-val" style="color:#22c55e">' + balStr + '</div><div class="ahc-stat-lbl">Credits</div></div>' +
            '<div><div class="ahc-stat-val">' + H.esc(_active.subdomain || '') + '</div><div class="ahc-stat-lbl">.glulando.de</div></div>' +
        '</div>' +
    '</div>';
}

// ══ Kontext-Badge im Chat ══
function injectContextBadge() {
    if (!_active) return;
    var msgs = document.getElementById('ah-msgs');
    if (!msgs) return;
    var existing = document.getElementById('ahc-badge');
    if (existing) existing.remove();
    var color = _active.primary_color || '#6b7280';
    var badge = document.createElement('div');
    badge.id = 'ahc-badge';
    badge.className = 'ahc-context-badge';
    badge.style.cssText = 'background:' + color + '18;border:1px solid ' + color + '44;color:' + color;
    badge.textContent = (_active.emoji || '') + ' Kontext: ' + _active.name;
    msgs.insertBefore(badge, msgs.firstChild);
}

// ══ Community wechseln ══
function switchCommunity(c) {
    _active = c;
    renderList();
    renderFooter();
    injectContextBadge();
    setGlobalContext();
    window.dispatchEvent(new CustomEvent('community-switch', { detail: { webapp_id: c.id, community: c } }));
}

// ══ Globalen Kontext setzen ══
function setGlobalContext() {
    if (!_active) return;
    window.__activeWebappId = _active.id;
    window.__activeCommunity = _active;
    var title = document.getElementById('ah-title');
    if (title) {
        var base = (typeof BubbleAgent !== 'undefined' && BubbleAgent.coach?.name) || 'KI-Assistent';
        title.innerHTML = H.esc(base) + ' <span style="font-weight:400;font-size:12px;opacity:.5">&middot; ' + H.esc(_active.name) + '</span>';
    }
}

// ══ Expose ══
window.__ahcReload = loadCommunities;
window.__ahcGetActive = function() { return _active; };
})();
