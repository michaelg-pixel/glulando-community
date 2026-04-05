/**
 * glulando — Admin Home Communities Panel v1.9
 * v1.9: + KI Bulk-Generator Button (🤖) neben + direkt in injectPanel()
 * v1.8: MOBILE FIX — Panel + adjustLayout nur auf Desktop (>768px)
 * v1.7: switchCommunity ruft POST /admin/switch-context auf (server-seitig!)
 */
(function() {
'use strict';

var _communities = [];
var _active = null;
var PANEL_W = 260;

function isMobile(){ return window.innerWidth <= 768; }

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
    } else { cleanup(); }
}, 300);

function init() { injectPanel(); adjustLayout(); loadCommunities(); }

function cleanup() {
    var p = document.getElementById('ah-community-panel'); if (p) p.remove();
    var b = document.getElementById('ahc-badge'); if (b) b.remove();
    var wrap = document.getElementById('ah-wrap');
    if (wrap) { wrap.style.width = ''; wrap.style.maxWidth = ''; }
}

function adjustLayout() {
    var wrap = document.getElementById('ah-wrap');
    if (!wrap) return;
    if (isMobile()) { wrap.style.width = ''; wrap.style.maxWidth = ''; return; }
    wrap.style.width = 'calc(100% - '+PANEL_W+'px)';
    wrap.style.maxWidth = 'calc(100% - '+PANEL_W+'px)';
}

var _lt = 0;
var _li = setInterval(function() {
    if (location.pathname !== '/admin/home') return;
    if (isMobile()) {
        var w2 = document.getElementById('ah-wrap');
        if (w2 && w2.style.width) { w2.style.width = ''; w2.style.maxWidth = ''; }
        if (++_lt > 20) clearInterval(_li);
        return;
    }
    var w = document.getElementById('ah-wrap');
    if (w && (!w.style.width || !w.style.width.includes('calc'))) adjustLayout();
    if (++_lt > 20) clearInterval(_li);
}, 200);

window.addEventListener('resize', function(){
    if (location.pathname !== '/admin/home') return;
    adjustLayout();
    var panel = document.getElementById('ah-community-panel');
    if (panel) panel.style.display = isMobile() ? 'none' : '';
});

var KI_BTN_STYLE = [
    'width:22px;height:22px;border-radius:50%;border:none',
    'background:#8b5cf6;color:#fff;font-size:12px;line-height:1',
    'cursor:pointer;display:inline-flex;align-items:center;justify-content:center',
    'transition:transform .15s;margin-right:4px;flex-shrink:0',
    '-webkit-tap-highlight-color:transparent;vertical-align:middle'
].join(';');

function injectPanel() {
    if (document.getElementById('ah-community-panel')) return;
    var panel = document.createElement('div');
    panel.id = 'ah-community-panel';
    if (isMobile()) panel.style.display = 'none';
    // v1.9: KI-Button (🤖) direkt neben + eingefügt
    panel.innerHTML = '<div class="ahc-header">' +
        '<span class="ahc-title">Communities</span>' +
        '<button id="ahcb-ki-open" title="KI Community-Generator" style="' + KI_BTN_STYLE + '">\uD83E\uDD16</button>' +
        '<button class="ahc-add-btn" id="ahc-add" title="Neue Community">+</button>' +
        '</div>' +
        '<div class="ahc-list" id="ahc-list"></div>' +
        '<div class="ahc-footer" id="ahc-footer"></div>';
    document.body.appendChild(panel);

    document.getElementById('ahc-add')?.addEventListener('click', function() {
        if (typeof window.__ahcOpenCreate === 'function') window.__ahcOpenCreate(function() { loadCommunities(); });
    });

    // v1.9: KI-Button öffnet Bulk-Generator
    var kiBtn = document.getElementById('ahcb-ki-open');
    if (kiBtn) {
        kiBtn.addEventListener('mouseenter', function(){ kiBtn.style.transform='scale(1.15)'; });
        kiBtn.addEventListener('mouseleave', function(){ kiBtn.style.transform='scale(1)'; });
        kiBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            if (typeof window.__ahcOpenBulk === 'function') {
                window.__ahcOpenBulk();
            } else {
                if (typeof Toast !== 'undefined') Toast.info('KI-Generator wird geladen...');
                setTimeout(function(){
                    if (typeof window.__ahcOpenBulk === 'function') window.__ahcOpenBulk();
                }, 800);
            }
        });
    }
}

async function loadCommunities() {
    try {
        var data = await API.get('/admin/communities');
        _communities = data?.communities || [];
        var activeWid = data?.active_webapp_id;

        if (_communities.length) {
            if (activeWid) {
                _active = _communities.find(function(c) { return c.id == activeWid; });
            }
            if (!_active) {
                var cw = (typeof State !== 'undefined' && State.webapp) ? State.webapp.id : null;
                _active = _communities.find(function(c) { return c.id == cw; }) || _communities[0];
            }
        }
        renderList(); renderFooter(); injectContextBadge(); setGlobalContext();
    } catch(e) {
        var el = document.getElementById('ahc-list');
        if (el) el.innerHTML = '<div class="ahc-error">' + (e.message || 'Fehler') + '</div>';
    }
}

function renderList() {
    var el = document.getElementById('ahc-list'); if (!el) return;
    if (!_communities.length) {
        el.innerHTML = '<div style="padding:24px 12px;text-align:center"><div style="font-size:32px;margin-bottom:6px">&#x1F680;</div><div style="font-size:13px;font-weight:600">Keine Communities</div><div style="font-size:11px;opacity:.5">Klicke +</div></div>';
        return;
    }
    el.innerHTML = _communities.map(function(c) {
        var on = _active && _active.id === c.id, color = c.primary_color || '#6b7280';
        var av = c.logo_url ? '<img src="'+H.esc(c.logo_url)+'">' : (c.emoji || c.name.charAt(0));
        return '<div class="ahc-item'+(on?' active':'')+'" data-id="'+c.id+'" style="--ahc-color:'+color+'44;--ahc-bg:'+color+(on?'18':'08')+'">' +
            '<button class="ahc-edit-btn" data-edit="'+c.id+'" title="Bearbeiten">&#x270F;&#xFE0F;</button>' +
            '<div class="ahc-avatar" style="background:'+color+(on?'30':'15')+'">'+av+'</div>' +
            '<div style="flex:1;min-width:0"><div class="ahc-name">'+H.esc(c.name)+'</div>' +
            '<div class="ahc-meta">'+(c.member_count||0)+' Members &middot; '+H.esc(c.subdomain||'')+'</div>' +
            '<div class="ahc-colors"><div class="ahc-dot" style="background:'+(c.primary_color||'#6b7280')+'"></div><div class="ahc-dot" style="background:'+(c.secondary_color||'#6b7280')+'"></div><div class="ahc-dot" style="background:'+(c.accent_color||'#f59e0b')+'"></div></div></div>' +
            (on?'<div class="ahc-active-dot" style="background:'+color+'"></div>':'')+'</div>';
    }).join('');
    el.querySelectorAll('.ahc-item').forEach(function(item) {
        item.addEventListener('click', function(e) {
            if (e.target.closest('.ahc-edit-btn')) return;
            var c = _communities.find(function(x){return x.id===parseInt(item.dataset.id);});
            if (c && (!_active || _active.id !== c.id)) switchCommunity(c);
        });
    });
    el.querySelectorAll('.ahc-edit-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var c = _communities.find(function(x){return x.id===parseInt(btn.dataset.edit);});
            if (c) {
                var doNav = function() { if(typeof Router!=='undefined') Router.navigate('/admin/branding'); };
                if (!_active || _active.id !== c.id) { switchCommunity(c).then(doNav); } else { doNav(); }
            }
        });
    });
}

function renderFooter() {
    var el = document.getElementById('ahc-footer');
    if (!el||!_active) { if(el) el.innerHTML=''; return; }
    var bal = parseInt(_active.credit_balance)||0;
    var bs = bal>=1000?(bal/1000).toFixed(1)+'K':String(bal);
    el.innerHTML = '<div class="ahc-stats-card"><div class="ahc-stats-label">'+H.esc((_active.emoji||'')+' '+_active.name)+'</div><div class="ahc-stats-grid"><div><div class="ahc-stat-val">'+(_active.member_count||0)+'</div><div class="ahc-stat-lbl">Members</div></div><div><div class="ahc-stat-val" style="color:#22c55e">'+bs+'</div><div class="ahc-stat-lbl">Credits</div></div></div></div>';
}

function injectContextBadge() {
    if (!_active) return;
    var msgs = document.getElementById('ah-msgs'); if (!msgs) return;
    var ex = document.getElementById('ahc-badge'); if (ex) ex.remove();
    var color = _active.primary_color || '#6b7280';
    var b = document.createElement('div'); b.id = 'ahc-badge'; b.className = 'ahc-context-badge';
    var m = isMobile() ? '6px 10px 0' : '8px 20px 0';
    b.style.cssText = 'background:'+color+'18;border:1px solid '+color+'44;color:'+color+';margin:'+m+';font-size:12px;padding:4px 10px;border-radius:8px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis';
    b.textContent = (_active.emoji||'')+' Kontext: '+_active.name;
    msgs.parentNode.insertBefore(b, msgs);
}

async function switchCommunity(c) {
    try {
        await API.post('/admin/switch-context', { webapp_id: c.id });
    } catch(e) {
        console.error('[switch] API error:', e);
        if (typeof Toast !== 'undefined') Toast.error('Switch fehlgeschlagen');
        return;
    }
    _active = c;
    window.__activeWebappId = c.id;
    window.__activeCommunity = c;
    if (typeof State !== 'undefined' && State.webapp) State.webapp.id = c.id;
    renderList(); renderFooter(); injectContextBadge(); setGlobalContext();
    updateSidebarStats(c);
    window.dispatchEvent(new CustomEvent('community-switch', { detail: { webapp_id: c.id, community: c } }));
    return Promise.resolve();
}

function setGlobalContext() {
    if (!_active) return;
    var t = document.getElementById('ah-title');
    if (t) {
        var base = (typeof BubbleAgent!=='undefined'&&BubbleAgent.coach?.name)||'KI-Assistent';
        t.innerHTML = H.esc(base)+' <span style="font-weight:400;font-size:12px;opacity:.5">&middot; '+H.esc(_active.name)+'</span>';
    }
}

function updateSidebarStats(c) {
    var membersEl = document.getElementById('ah-stat-members');
    if (membersEl) membersEl.textContent = c.member_count || 0;
}

window.__ahcReload = loadCommunities;
window.__ahcGetActive = function(){return _active;};
window.__ahcSwitch = switchCommunity;
})();
