/**
 * glulando — Admin Home Communities Panel v1.0
 * Rechtes Panel auf /admin/home — Community-Switcher + Create
 * Max 280 Zeilen. Abhaengig von: admin-home.js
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
    injectMobileBar();
    loadCommunities();
});
_obs.observe(document.body, { childList: true, subtree: true });

// Auch bei Navigation
var _lastPath = '';
setInterval(function() {
    if (location.pathname === _lastPath) return;
    _lastPath = location.pathname;
    if (location.pathname === '/admin/home') {
        setTimeout(function() {
            if (!document.getElementById('ah-community-panel') && document.getElementById('ah-wrap')) {
                injectPanel();
                injectMobileBar();
                loadCommunities();
            }
        }, 200);
    }
}, 300);

// ══ Panel injizieren ══
function injectPanel() {
    var wrap = document.getElementById('ah-wrap');
    if (!wrap || document.getElementById('ah-community-panel')) return;

    // ah-wrap muss flex-row werden (Patch fuer admin-home.js)
    var parent = wrap.parentElement;
    if (parent && parent.id === 'page-content') {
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
        '<div class="ahc-list" id="ahc-list"></div>' +
        '<div class="ahc-footer" id="ahc-footer"></div>';
    wrap.after(panel);

    document.getElementById('ahc-add')?.addEventListener('click', openCreateModal);
}

// ══ Mobile Bar injizieren ══
function injectMobileBar() {
    if (document.getElementById('ahc-mobile')) return;
    var wrap = document.getElementById('ah-wrap');
    if (!wrap) return;
    var bar = document.createElement('div');
    bar.id = 'ahc-mobile';
    bar.className = 'ahc-mobile-bar';
    wrap.insertBefore(bar, wrap.firstChild);
}

// ══ Communities laden ══
async function loadCommunities() {
    try {
        var data = await API.get('/admin/communities');
        _communities = data?.communities || [];
        if (!_active && _communities.length) {
            // Aktive = aktuelle webapp_id oder erste
            var currentWid = typeof State !== 'undefined' ? State.webapp?.id : null;
            _active = _communities.find(function(c) { return c.id == currentWid; }) || _communities[0];
        }
        renderList();
        renderMobileBar();
        renderFooter();
        injectContextBadge();
        setGlobalContext();
    } catch(e) {
        console.warn('[communities] load error:', e);
    }
}

// ══ Liste rendern ══
function renderList() {
    var el = document.getElementById('ahc-list');
    if (!el) return;
    el.innerHTML = _communities.map(function(c) {
        var on = _active && _active.id === c.id;
        var color = c.primary_color || '#6b7280';
        var bg = color + (on ? '18' : '0a');
        var borderC = on ? color + '44' : 'transparent';
        var avatar = c.logo_url
            ? '<img src="' + H.esc(c.logo_url) + '">'
            : (c.emoji || c.name.charAt(0));
        var ago = c.last_activity_at ? H.ago(c.last_activity_at) : 'Keine';
        return '<div class="ahc-item' + (on ? ' active' : '') + '" data-id="' + c.id + '" ' +
            'style="--ahc-color:' + color + '44;--ahc-bg:' + bg + ';border-color:' + borderC + '">' +
            '<div class="ahc-avatar" style="background:' + color + (on ? '30' : '15') + '">' + avatar + '</div>' +
            '<div style="flex:1;min-width:0;">' +
                '<div class="ahc-name">' + H.esc(c.name) + '</div>' +
                '<div class="ahc-meta">\uD83D\uDC65 ' + (c.member_count || 0) + ' &middot; ' + ago + '</div>' +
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

// ══ Mobile Bar rendern ══
function renderMobileBar() {
    var bar = document.getElementById('ahc-mobile');
    if (!bar) return;
    bar.innerHTML = _communities.map(function(c) {
        var on = _active && _active.id === c.id;
        var color = c.primary_color || '#6b7280';
        var avatar = c.logo_url
            ? '<img src="' + H.esc(c.logo_url) + '" style="width:100%;height:100%;border-radius:inherit;object-fit:cover">'
            : (c.emoji || '?');
        var shortName = c.name.split(' ')[0];
        return '<div class="ahc-mobile-item' + (on ? ' active' : '') + '" data-id="' + c.id + '">' +
            '<div class="ahc-mobile-avatar" style="background:' + color + '22;' +
                (on ? 'border:2px solid ' + color + ';border-radius:12px;' : 'border:2px solid transparent;') + '">' +
                avatar +
            '</div>' +
            '<div class="ahc-mobile-name">' + H.esc(shortName) + '</div>' +
        '</div>';
    }).join('') +
    '<div class="ahc-mobile-item" id="ahc-mobile-add">' +
        '<div class="ahc-mobile-avatar" style="background:rgba(255,255,255,0.08);color:#22c55e;font-size:20px;">+</div>' +
        '<div class="ahc-mobile-name">Neu</div>' +
    '</div>';

    bar.querySelectorAll('.ahc-mobile-item[data-id]').forEach(function(item) {
        item.addEventListener('click', function() {
            var id = parseInt(item.dataset.id);
            var c = _communities.find(function(x) { return x.id === id; });
            if (c) switchCommunity(c);
        });
    });
    document.getElementById('ahc-mobile-add')?.addEventListener('click', openCreateModal);
}

// ══ Footer Stats rendern ══
function renderFooter() {
    var el = document.getElementById('ahc-footer');
    if (!el || !_active) return;
    var bal = _active.credit_balance || 0;
    var balStr = bal >= 1000 ? (bal / 1000).toFixed(1) + 'K' : String(bal);
    el.innerHTML = '<div class="ahc-stats-card">' +
        '<div class="ahc-stats-label">Aktiv: ' + H.esc(_active.name.split(' ')[0]) + '</div>' +
        '<div class="ahc-stats-grid">' +
            '<div><div class="ahc-stat-val">' + (_active.member_count || 0) + '</div><div class="ahc-stat-lbl">Members</div></div>' +
            '<div><div class="ahc-stat-val" style="color:#22c55e">' + balStr + '</div><div class="ahc-stat-lbl">Credits</div></div>' +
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
    renderMobileBar();
    renderFooter();
    injectContextBadge();
    setGlobalContext();
    // Event dispatchen fuer admin-home.js + Bubble
    window.dispatchEvent(new CustomEvent('community-switch', { detail: { webapp_id: c.id, community: c } }));
}

// ══ Globalen Kontext setzen ══
function setGlobalContext() {
    if (!_active) return;
    window.__activeWebappId = _active.id;
    window.__activeCommunity = _active;
    // KI-Home Title aktualisieren
    var title = document.getElementById('ah-title');
    if (title) {
        var coachName = title.textContent.split(' \u00B7')[0]; // vor dem Dot
        title.innerHTML = coachName + ' <span style="font-weight:400;font-size:12px;opacity:.5">&middot; ' + H.esc(_active.name) + '</span>';
    }
}

// ══ Create Modal ══
function openCreateModal() {
    if (document.getElementById('ahc-create-modal')) return;
    var ov = document.createElement('div');
    ov.id = 'ahc-create-modal';
    ov.className = 'modal-overlay';
    ov.innerHTML = '<div class="modal" style="max-width:480px;">' +
        '<div class="modal-header"><h3>Neue Community</h3>' +
            '<button class="btn btn-ghost btn-sm" onclick="document.getElementById(\'ahc-create-modal\')?.remove()">&#10005;</button></div>' +
        '<div class="modal-body">' +
            '<div class="form-group"><label class="form-label">Name</label>' +
                '<input class="form-input" id="ahc-c-name" placeholder="z.B. Yoga Circle" maxlength="100"></div>' +
            '<div class="form-group"><label class="form-label">Emoji</label>' +
                '<div id="ahc-c-emojis" style="display:flex;gap:6px;flex-wrap:wrap;">' +
                    ['\uD83C\uDFCB\uFE0F','\uD83E\uDDE0','\uD83D\uDE80','\uD83E\uDDD8','\uD83D\uDCA1','\uD83D\uDCDA','\uD83C\uDFAF','\uD83D\uDC8E','\uD83D\uDD25','\uD83C\uDFA4','\uD83D\uDCAA','\uD83C\uDF1F'].map(function(e){
                        return '<button class="btn btn-secondary btn-sm ahc-em" data-e="' + e + '" style="font-size:18px;padding:6px 10px">' + e + '</button>';
                    }).join('') +
                '</div></div>' +
            '<div class="form-group"><label class="form-label">Subdomain</label>' +
                '<div style="display:flex"><input class="form-input" id="ahc-c-sub" placeholder="yoga-circle" style="border-radius:8px 0 0 8px">' +
                '<span style="padding:8px 12px;background:var(--bg-hover);border:1px solid var(--border);border-left:0;border-radius:0 8px 8px 0;font-size:13px;color:var(--text-muted);white-space:nowrap">.glulando.de</span></div></div>' +
            '<div class="form-group"><label class="form-label">Farbschema</label>' +
                '<div id="ahc-c-colors" style="display:flex;gap:6px;flex-wrap:wrap;">' +
                    [['#0d9488','#164e63','#f59e0b'],['#ef4444','#7c2d12','#f59e0b'],['#10b981','#064e3b','#fbbf24'],['#8b5cf6','#4c1d95','#ec4899'],['#3b82f6','#1e3a5f','#f59e0b'],['#ec4899','#831843','#fbbf24']].map(function(s,i){
                        return '<div class="ahc-scheme" data-i="' + i + '" style="display:flex;gap:3px;padding:8px 12px;border-radius:10px;cursor:pointer;border:1px solid var(--border)">' +
                            s.map(function(c){ return '<div style="width:16px;height:16px;border-radius:8px;background:' + c + '"></div>'; }).join('') +
                        '</div>';
                    }).join('') +
                '</div></div>' +
        '</div>' +
        '<div class="modal-footer"><button class="btn btn-secondary" onclick="document.getElementById(\'ahc-create-modal\')?.remove()">Abbrechen</button>' +
            '<button class="btn btn-primary" id="ahc-c-submit">Erstellen</button></div>' +
    '</div>';
    document.body.appendChild(ov);

    var selEmoji = null, selScheme = null;
    var schemes = [['#0d9488','#164e63','#f59e0b'],['#ef4444','#7c2d12','#f59e0b'],['#10b981','#064e3b','#fbbf24'],['#8b5cf6','#4c1d95','#ec4899'],['#3b82f6','#1e3a5f','#f59e0b'],['#ec4899','#831843','#fbbf24']];

    ov.querySelectorAll('.ahc-em').forEach(function(b) {
        b.addEventListener('click', function() {
            ov.querySelectorAll('.ahc-em').forEach(function(x) { x.style.outline = 'none'; });
            b.style.outline = '2px solid var(--primary)';
            selEmoji = b.dataset.e;
        });
    });
    ov.querySelectorAll('.ahc-scheme').forEach(function(b) {
        b.addEventListener('click', function() {
            ov.querySelectorAll('.ahc-scheme').forEach(function(x) { x.style.outline = 'none'; });
            b.style.outline = '2px solid var(--primary)';
            selScheme = parseInt(b.dataset.i);
        });
    });

    document.getElementById('ahc-c-submit')?.addEventListener('click', async function() {
        var name = document.getElementById('ahc-c-name')?.value?.trim();
        var sub = document.getElementById('ahc-c-sub')?.value?.trim();
        if (!name) { Toast.error('Name eingeben'); return; }
        if (!sub) { Toast.error('Subdomain eingeben'); return; }
        var btn = document.getElementById('ahc-c-submit');
        btn.disabled = true; btn.textContent = 'Wird erstellt...';
        var colors = selScheme !== null ? schemes[selScheme] : ['#0d9488','#64748b','#f59e0b'];
        var res = await API.post('/admin/communities', {
            name: name, subdomain: sub, emoji: selEmoji || '',
            primary_color: colors[0], secondary_color: colors[1], accent_color: colors[2]
        });
        if (res?.webapp_id) {
            ov.remove();
            Toast.success('Community erstellt! ' + (res.subdomain || ''));
            loadCommunities();
        } else {
            btn.disabled = false; btn.textContent = 'Erstellen';
        }
    });
}

// ══ Expose ══
window.__ahcReload = loadCommunities;
})();
