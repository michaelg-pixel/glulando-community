/**
 * glulando — Community Legal Footer v1.0
 *
 * Erscheint im Community-/Member-/Admin-Bereich (nach Login).
 * Komplementaer zu legal-footer.js: dort werden Public-Routes (login, register,
 * /p/, /legal/, /w/, /vsl/, /guest) bedient. Hier alles dahinter.
 *
 * Quelle der Wahrheit: GET /api/v1/legal liefert die published Pages der
 * aktuellen webapp_id. Was unter /admin/legal veroeffentlicht ist, erscheint
 * automatisch hier im Footer. Wenn nichts published ist, wird kein Footer
 * gerendert (kein Risiko von 404-Links).
 *
 * Idempotent. Mobile-optimiert. Cached pro Tab in sessionStorage.
 */
(function() {
    var FOOTER_ID = 'gl-community-footer';
    var CACHE_KEY = 'gl_legal_pages_v1';
    var CACHE_TTL = 5 * 60 * 1000; // 5 Minuten

    // Pfade auf denen der Footer NICHT injiziert wird:
    // - Public-Routes -> dort uebernimmt legal-footer.js
    // - Auth/Setup-Flows -> kein Footer noetig
    // - /legal/* -> volle Legal-Page selbst
    var BLOCK = [
        '/login', '/register', '/signup', '/setup',
        '/legal/', '/p/', '/w/', '/vsl/', '/webinars/', '/guest',
        '/verify-email', '/reset-password', '/forgot-password'
    ];

    function shouldInject() {
        var p = location.pathname || '/';
        for (var i = 0; i < BLOCK.length; i++) {
            if (p === BLOCK[i].replace(/\/$/, '') || p.indexOf(BLOCK[i]) === 0) return false;
        }
        // Wenn legal-footer.js schon einen Footer gesetzt hat, nicht doppeln
        if (document.getElementById('gl-legal-footer')) return false;
        return true;
    }

    function loadPages() {
        try {
            var cached = sessionStorage.getItem(CACHE_KEY);
            if (cached) {
                var c = JSON.parse(cached);
                if (c && c.t && (Date.now() - c.t) < CACHE_TTL) return Promise.resolve(c.d || []);
            }
        } catch (e) {}
        return fetch('/api/v1/legal', { credentials: 'same-origin' })
            .then(function(r) { return r.ok ? r.json() : { data: { pages: [] } }; })
            .then(function(j) {
                var pages = (j && j.data && j.data.pages) ? j.data.pages : [];
                try { sessionStorage.setItem(CACHE_KEY, JSON.stringify({ t: Date.now(), d: pages })); } catch (e) {}
                return pages;
            })
            .catch(function() { return []; });
    }

    function esc(s) {
        var d = document.createElement('span');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function buildHtml(pages) {
        if (!pages || !pages.length) return '';
        var year = new Date().getFullYear();
        var links = pages.map(function(p) {
            return '<a href="/legal/' + esc(p.type) + '" data-link '
                + 'style="color:#6B7280;text-decoration:none;font-size:12px;padding:2px 0;transition:color .15s" '
                + 'onmouseover="this.style.color=\'#1E40AF\'" onmouseout="this.style.color=\'#6B7280\'">'
                + esc(p.title || p.type) + '</a>';
        });
        var sep = '<span style="color:#D1D5DB;margin:0 8px">·</span>';
        return ''
            + '<div style="text-align:center;padding:14px 16px 18px;background:transparent;border-top:1px solid #E5E7EB;'
            +     'display:flex;flex-direction:column;align-items:center;gap:6px;flex-wrap:wrap">'
            +   '<div style="display:flex;flex-wrap:wrap;justify-content:center;align-items:center;line-height:1.8">'
            +     links.join(sep)
            +   '</div>'
            +   '<div style="font-size:10px;color:#9CA3AF;margin-top:2px">© ' + year + ' · Powered by glulando</div>'
            + '</div>';
    }

    function removeFooter() {
        var f = document.getElementById(FOOTER_ID);
        if (f) f.remove();
    }

    function inject(pages) {
        removeFooter();
        if (!shouldInject()) return;
        var html = buildHtml(pages);
        if (!html) return; // keine published Pages → kein Footer

        var wrap = document.createElement('footer');
        wrap.id = FOOTER_ID;
        wrap.style.cssText = 'width:100%;margin-top:auto;position:relative;z-index:5';
        wrap.innerHTML = html;

        // Bevorzugt an Main-Content / App-Root anhaengen, sonst body
        var host = document.querySelector('.main-content')
                || document.getElementById('main-content')
                || document.getElementById('app')
                || document.body;
        host.appendChild(wrap);
    }

    var refreshTimer = null;
    function refresh() {
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(function() {
            loadPages().then(inject);
        }, 120);
    }

    // Initial
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refresh);
    } else {
        refresh();
    }

    // Bei SPA-Navigation
    window.addEventListener('popstate', refresh);
    if (window.Router && typeof Router.afterEach === 'function') {
        Router.afterEach(function() { refresh(); });
    }

    // Pfad-Wechsel ohne popstate (pushState) abfangen
    var lastPath = location.pathname;
    var obs = new MutationObserver(function() {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            refresh();
        }
    });
    try { obs.observe(document.body, { childList: true, subtree: true }); } catch (e) {}

    // Public API: nach Aenderungen unter /admin/legal kann das Frontend
    // window.GLCommunityFooter.invalidate() aufrufen, um Cache zu leeren.
    window.GLCommunityFooter = {
        refresh: refresh,
        invalidate: function() {
            try { sessionStorage.removeItem(CACHE_KEY); } catch (e) {}
            refresh();
        },
        remove: removeFooter
    };
})();
