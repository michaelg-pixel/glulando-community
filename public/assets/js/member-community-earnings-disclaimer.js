/**
 * glulando — Community Earnings Disclaimer v1.6
 * v1.6: + Gesundheits-Hinweis (Tipps ersetzen keine aerztliche Beratung)
 * v1.5: Touch-Target Close-Button 24x24 -> 32x32 (Mobile UX)
 *       Padding-right 32 -> 40 fuer ausreichend Sicherheitsabstand
 * v1.4: + Schliessen-Kreuz oben rechts (Session-Dismiss)
 *       Hinweis erscheint nach Tab-Reload / neuer Session erneut (Pflichthinweis)
 * v1.3: BUGFIX Auth — window.API.get() statt nacktem fetch (AuthMiddleware blockt sonst mit 401)
 *       sessionStorage-Cache nur bei positivem Treffer (negative Antwort soll erneut prüfen)
 * v1.2: + /dashboard Route + .wa-ct als Container fuer WA-Shell-Layout
 * v1.1: + Konditional: nur anzeigen wenn KI-Experten/Coach aktiv
 * v1.0: Initial — dezenter Disclaimer am Ende des Member-Feeds
 */
(function () {
    'use strict';

    var ID = 'gl-earnings-disclaimer';
    var ROUTES = ['/feed', '/community', '/c/', '/dashboard'];
    var CACHE_KEY = 'gl_ai_active';
    var DISMISS_KEY = 'gl_earn_dismissed';
    var CACHE_MS = 15 * 60 * 1000;
    var FAKE_THRESHOLD = 900000;

    var aiActive = null;

    function isDismissed() {
        try { return sessionStorage.getItem(DISMISS_KEY) === '1'; }
        catch (e) { return false; }
    }

    function markDismissed() {
        try { sessionStorage.setItem(DISMISS_KEY, '1'); } catch (e) {}
    }

    function shouldRouteShow() {
        var role = (window.State && State.user && State.user.role) ||
                   (window.GL_USER && GL_USER.role) || '';
        if (role === 'superadmin') return false;
        var p = location.pathname;
        return ROUTES.some(function (r) { return p === r || p.indexOf(r + '/') === 0 || p.indexOf(r) === 0; });
    }

    function readCache() {
        try {
            var raw = sessionStorage.getItem(CACHE_KEY);
            if (!raw) return null;
            var o = JSON.parse(raw);
            if (!o || (Date.now() - o.t) > CACHE_MS) return null;
            return !!o.v;
        } catch (e) { return null; }
    }

    function writeCache(v) {
        try { sessionStorage.setItem(CACHE_KEY, JSON.stringify({ v: !!v, t: Date.now() })); }
        catch (e) {}
    }

    function domHasAi() {
        var nodes = document.querySelectorAll('[data-author-id]');
        for (var i = 0; i < nodes.length; i++) {
            var aid = parseInt(nodes[i].getAttribute('data-author-id') || '0', 10);
            if (aid >= FAKE_THRESHOLD) return true;
        }
        if (document.querySelector('.gl-ai-badge,.ai-generated-badge,[data-ai-generated="1"]')) return true;
        return false;
    }

    async function checkAiStatus() {
        var cached = readCache();
        if (cached === true) { aiActive = true; return true; }

        try {
            if (window.API && typeof window.API.get === 'function') {
                var d = await window.API.get('/community/ai-labels');
                var ids = (d && d.aiPostIds) || [];
                var cids = (d && d.aiCommentIds) || [];
                var lbls = (d && d.labels) || {};
                if (ids.length > 0 || cids.length > 0 || Object.keys(lbls).length > 0) {
                    aiActive = true; writeCache(true); return true;
                }
            }
        } catch (e) { /* still */ }

        if (domHasAi()) { aiActive = true; writeCache(true); return true; }
        aiActive = false;
        return false;
    }

    function injectStyles() {
        if (document.getElementById('gl-earn-css')) return;
        var s = document.createElement('style');
        s.id = 'gl-earn-css';
        s.textContent =
            '#' + ID + '{position:relative;margin:18px 12px 96px;padding:11px 40px 11px 14px;border-radius:10px;' +
            'background:rgba(148,163,184,.08);border:1px solid rgba(148,163,184,.18);' +
            'font-size:11.5px;line-height:1.5;color:var(--text-muted,#94a3b8);' +
            'display:flex;gap:9px;align-items:flex-start}' +
            '#' + ID + ' .ed-ic{flex-shrink:0;font-size:14px;opacity:.8;margin-top:1px}' +
            '#' + ID + ' strong{color:var(--text,#cbd5e1);font-weight:600}' +
            '#' + ID + ' .ed-close{position:absolute;top:4px;right:4px;width:32px;height:32px;' +
            'display:flex;align-items:center;justify-content:center;background:none;border:none;' +
            'border-radius:8px;cursor:pointer;color:var(--text-muted,#94a3b8);font-size:18px;' +
            'line-height:1;opacity:.6;transition:opacity .15s,background .15s;padding:0;' +
            '-webkit-tap-highlight-color:transparent}' +
            '#' + ID + ' .ed-close:hover,#' + ID + ' .ed-close:active{opacity:1;background:rgba(148,163,184,.15)}' +
            '.wa-shell #' + ID + '{margin:16px 12px 24px;background:rgba(0,0,0,.04);' +
            'border-color:rgba(0,0,0,.1);color:#64748b;}' +
            '.wa-shell #' + ID + ' strong{color:#334155;}' +
            '.wa-shell #' + ID + ' .ed-close{color:#64748b}' +
            '.wa-shell #' + ID + ' .ed-close:hover,.wa-shell #' + ID + ' .ed-close:active{background:rgba(0,0,0,.06)}' +
            '@media(min-width:768px){#' + ID + '{margin:20px 24px 40px;font-size:12px}}';
        document.head.appendChild(s);
    }

    function build() {
        var d = document.createElement('div');
        d.id = ID;
        d.innerHTML =
            '<span class="ed-ic">\u26A0\uFE0F</span>' +
            '<span><strong>Hinweis:</strong> Beitr\u00e4ge, Strategien und Empfehlungen ' +
            'unserer KI-Experten und des KI-Coaches dienen ausschlie\u00dflich zu Informations- ' +
            'und Bildungszwecken. Sie stellen <strong>keine Garantie f\u00fcr Einkommen, ' +
            'Erfolg oder bestimmte Ergebnisse</strong> dar. Individuelle Resultate h\u00e4ngen ' +
            'von Umsetzung, Markt und weiteren Faktoren ab. Gesundheits-, Ern\u00e4hrungs- ' +
            'und Fitness-Tipps ersetzen <strong>keine \u00e4rztliche Beratung, Diagnose oder ' +
            'Behandlung</strong> \u2013 bei Beschwerden bitte \u00e4rztlichen Rat einholen. ' +
            'Keine medizinische, Anlage-, Steuer- oder Rechtsberatung.</span>' +
            '<button type="button" class="ed-close" aria-label="Hinweis ausblenden" title="Ausblenden">\u00d7</button>';
        var btn = d.querySelector('.ed-close');
        if (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                markDismissed();
                d.remove();
            });
        }
        return d;
    }

    function findContainer() {
        return document.querySelector('.wa-ct .wa-comm-feed') ||
               document.querySelector('.wa-ct') ||
               document.querySelector('.wa-feed') ||
               document.querySelector('.community-feed') ||
               document.querySelector('#feed-list') ||
               document.querySelector('#app-content') ||
               document.querySelector('main');
    }

    function attach() {
        if (isDismissed()) return;
        if (document.getElementById(ID)) return;
        var feed = findContainer();
        if (!feed) return;
        injectStyles();
        var sentinel = feed.querySelector('#wa-sentinel') || feed.querySelector('#wa-loader');
        var d = build();
        if (sentinel && sentinel.parentNode === feed) feed.insertBefore(d, sentinel);
        else feed.appendChild(d);
    }

    function remove() {
        var e = document.getElementById(ID);
        if (e) e.remove();
    }

    async function inject() {
        if (!shouldRouteShow()) { remove(); return; }
        if (isDismissed()) { remove(); return; }
        var ok = await checkAiStatus();
        if (ok) attach(); else remove();
    }

    function run() { setTimeout(inject, 600); }

    if (window.Router && Router.afterEach) {
        Router.afterEach(function () { run(); });
    }

    var lastPath = location.pathname;
    new MutationObserver(function () {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            run();
            return;
        }
        if (isDismissed()) return;
        if (aiActive !== true && shouldRouteShow() && domHasAi()) {
            aiActive = true; writeCache(true); attach();
        }
        if (aiActive === true && shouldRouteShow() && !document.getElementById(ID)) {
            attach();
        }
    }).observe(document.body, { childList: true, subtree: true });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }
    window.addEventListener('popstate', run);

    try {
        var raw = sessionStorage.getItem(CACHE_KEY);
        if (raw) { var o = JSON.parse(raw); if (o && o.v === false) sessionStorage.removeItem(CACHE_KEY); }
    } catch (e) {}
})();
