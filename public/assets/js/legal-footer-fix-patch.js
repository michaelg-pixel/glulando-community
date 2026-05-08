/**
 * glulando — Legal Footer Fix Patch v1.0 (08.05.2026)
 *
 * Zwei Probleme gleichzeitig gefixt:
 *
 * 1) MID-FOOTER WEG (community-footer.js)
 *    - community-footer.js injiziert <footer id="gl-community-footer"> in
 *      .main-content auf ALLEN eingeloggten Pfaden. Erscheint im Admin-
 *      Dashboard und in der Mitte unter dem Community-Feed (Doppelung
 *      zur RECHTLICHES-Section in sidebar-lite-patch.js).
 *    - Nach Refresh teils verschwunden = Race-Condition.
 *    - Fix: Element wird permanent entfernt und Re-Inject blockiert.
 *
 * 2) AUTH-FOOTER REIN (Login/Register/Reset)
 *    - .ap-page ist position:fixed;inset:0 → überdeckt den legal-footer.js,
 *      der an body angehaengt wird. Daher kein Legal sichtbar auf Auth.
 *    - Fix: Legal-Links werden direkt UNTERHALB der .ap-card im Auth-Page-
 *      Wrapper gerendert (innerhalb .ap-page, nach .ap-card).
 *
 * Quelle: /api/v1/legal (gleicher Cache-Key wie community-footer.js).
 * Auf Tenant-Subdomains liefert API die published Pages der Webapp.
 */
(function () {
    'use strict';

    var MID_ID = 'gl-community-footer';
    var AUTH_ID = 'gl-auth-footer';
    var CACHE_KEY = 'gl_legal_pages_v1';
    var CACHE_TTL = 5 * 60 * 1000;

    var AUTH_PATHS = ['/login', '/register', '/forgot-password', '/reset-password', '/signup'];

    function isAuthPath() {
        var p = location.pathname || '/';
        for (var i = 0; i < AUTH_PATHS.length; i++) {
            if (p === AUTH_PATHS[i] || p.indexOf(AUTH_PATHS[i] + '/') === 0) return true;
        }
        return false;
    }

    // ═══════════════════════════════════════════════════════════
    // 1) MID-FOOTER WEG
    // ═══════════════════════════════════════════════════════════

    function killMidFooter() {
        var el = document.getElementById(MID_ID);
        if (el && el.parentNode) el.parentNode.removeChild(el);
    }

    // Permanent killen + GLCommunityFooter API neutralisieren
    function neutralizeCommunityFooter() {
        try {
            sessionStorage.removeItem(CACHE_KEY); // optional, klein halten
        } catch (e) {}
        if (window.GLCommunityFooter) {
            window.GLCommunityFooter.refresh = killMidFooter;
            window.GLCommunityFooter.invalidate = killMidFooter;
        }
    }

    // ═══════════════════════════════════════════════════════════
    // 2) AUTH-FOOTER REIN
    // ═══════════════════════════════════════════════════════════

    function loadPages() {
        try {
            var cached = sessionStorage.getItem(CACHE_KEY);
            if (cached) {
                var c = JSON.parse(cached);
                if (c && c.t && (Date.now() - c.t) < CACHE_TTL) return Promise.resolve(c.d || []);
            }
        } catch (e) {}
        return fetch('/api/v1/legal', { credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : { data: { pages: [] } }; })
            .then(function (j) {
                var pages = (j && j.data && j.data.pages) ? j.data.pages : [];
                try { sessionStorage.setItem(CACHE_KEY, JSON.stringify({ t: Date.now(), d: pages })); } catch (e) {}
                return pages;
            })
            .catch(function () { return []; });
    }

    function esc(s) {
        var d = document.createElement('span');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function buildAuthFooter(pages) {
        if (!pages || !pages.length) return '';
        var year = new Date().getFullYear();
        var sep = '<span style="color:rgba(0,0,0,0.18);margin:0 8px">·</span>';
        var links = pages.map(function (p) {
            var url = p.url || ('/legal/' + (p.type || ''));
            return '<a href="' + esc(url) + '" '
                + 'style="color:#6b6b6b;text-decoration:none;font-size:12px;transition:color .15s" '
                + 'onmouseover="this.style.color=\'#0a0a0a\'" onmouseout="this.style.color=\'#6b6b6b\'">'
                + esc(p.title || p.type) + '</a>';
        }).join(sep);
        return '<div id="' + AUTH_ID + '" '
            + 'style="position:absolute;bottom:0;left:0;right:0;padding:14px 20px;'
            + 'text-align:center;background:transparent;pointer-events:none;z-index:2">'
            +   '<div style="display:inline-flex;flex-wrap:wrap;justify-content:center;'
            +       'align-items:center;line-height:1.6;pointer-events:auto;'
            +       'background:rgba(255,255,255,0.92);backdrop-filter:blur(8px);'
            +       '-webkit-backdrop-filter:blur(8px);padding:6px 14px;border-radius:999px;'
            +       'box-shadow:0 1px 3px rgba(0,0,0,0.04)">'
            +     links
            +   '</div>'
            +   '<div style="margin-top:6px;font-size:10px;color:#9ca3af;pointer-events:auto">'
            +     '© ' + year + ' · Powered by glulando'
            +   '</div>'
            + '</div>';
    }

    // Mobile-Variante: bei < 640px wird das Pill innerhalb der Card unten sichtbar gemacht.
    // Da .ap-page bereits scrollbar ist (overflow-y:auto), positionieren wir den Footer
    // als block-Element NACH .ap-card statt absolute, damit er auf Mobile mitscrollt.
    function buildAuthFooterMobile(pages) {
        if (!pages || !pages.length) return '';
        var year = new Date().getFullYear();
        var sep = '<span style="color:rgba(0,0,0,0.18);margin:0 6px">·</span>';
        var links = pages.map(function (p) {
            var url = p.url || ('/legal/' + (p.type || ''));
            return '<a href="' + esc(url) + '" '
                + 'style="color:#6b6b6b;text-decoration:none;font-size:12px">'
                + esc(p.title || p.type) + '</a>';
        }).join(sep);
        return '<div id="' + AUTH_ID + '" '
            + 'style="padding:18px 16px 24px;text-align:center;width:100%">'
            +   '<div style="display:flex;flex-wrap:wrap;justify-content:center;'
            +       'align-items:center;line-height:1.7">' + links + '</div>'
            +   '<div style="margin-top:6px;font-size:10px;color:#9ca3af">'
            +     '© ' + year + ' · Powered by glulando'
            +   '</div>'
            + '</div>';
    }

    function injectAuthFooter(pages) {
        // Existing entfernen
        var ex = document.getElementById(AUTH_ID);
        if (ex && ex.parentNode) ex.parentNode.removeChild(ex);
        if (!isAuthPath()) return;
        if (!pages || !pages.length) return;

        var page = document.querySelector('.ap-page');
        // member-register-consent.js benutzt eigenes Layout; wir stützen uns auf
        // den ersten Container nach body fallback.
        if (!page) page = document.querySelector('.auth-page') || document.querySelector('main') || document.body;
        if (!page) return;

        var isMobile = window.innerWidth < 640;
        var html = isMobile ? buildAuthFooterMobile(pages) : buildAuthFooter(pages);
        if (!html) return;

        // .ap-page wird auf Mobile zu flex-column → Footer als letztes Element rein.
        var wrap = document.createElement('div');
        wrap.innerHTML = html;
        var footer = wrap.firstChild;
        if (footer) page.appendChild(footer);
    }

    function refreshAuthFooter() {
        loadPages().then(injectAuthFooter);
    }

    // ═══════════════════════════════════════════════════════════
    // INIT
    // ═══════════════════════════════════════════════════════════

    function tick() {
        killMidFooter();
        // Auth-Footer bei jeder Tick refreshen falls er fehlt
        if (isAuthPath() && !document.getElementById(AUTH_ID)) {
            refreshAuthFooter();
        } else if (!isAuthPath()) {
            var ex = document.getElementById(AUTH_ID);
            if (ex && ex.parentNode) ex.parentNode.removeChild(ex);
        }
    }

    // MutationObserver: gegen Re-Inject von community-footer.js
    var obs = new MutationObserver(function (muts) {
        for (var i = 0; i < muts.length; i++) {
            var added = muts[i].addedNodes;
            for (var j = 0; j < added.length; j++) {
                var n = added[j];
                if (!n || n.nodeType !== 1) continue;
                if (n.id === MID_ID) {
                    if (n.parentNode) n.parentNode.removeChild(n);
                } else if (n.querySelector && n.querySelector('#' + MID_ID)) {
                    var inner = n.querySelector('#' + MID_ID);
                    if (inner && inner.parentNode) inner.parentNode.removeChild(inner);
                }
            }
        }
    });

    function init() {
        neutralizeCommunityFooter();
        try { obs.observe(document.body, { childList: true, subtree: true }); } catch (e) {}
        tick();
        // Bei Auth-Page beim Resize neu rendern (Mobile/Desktop-Layout)
        window.addEventListener('resize', function () {
            if (isAuthPath()) refreshAuthFooter();
        });
        // Bei SPA-Navigation
        window.addEventListener('popstate', function () { setTimeout(tick, 80); });
        if (window.Router && typeof Router.afterEach === 'function') {
            Router.afterEach(function () { setTimeout(tick, 80); });
        }
        // Periodischer Sicherheits-Tick gegen alte Patches
        setInterval(tick, 1000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
