/**
 * glulando — Legal Footer Tenant Patch v1.1
 * v1.1: Nutzt p.url aus API-Response wenn vorhanden (Branding-Override mit
 *       externen URLs aus webapps.footer_links). Fallback /legal/{type}.
 * v1.0: Initial: tenant-spezifische Pages aus /api/v1/legal.
 *
 * Macht legal-footer.js multi-tenant-sicher: ueberschreibt die hardcoded
 * DEFAULT_LINKS (Impressum/Datenschutz/AGB) durch dynamisch geladene Pages
 * der aktuellen webapp_id aus /api/v1/legal.
 *
 * Verhalten:
 *   keine Pages → Footer wird komplett ausgeblendet (layout='hidden')
 *   1+ Pages    → Footer zeigt EXAKT diese Links (URL aus API oder /legal/{type})
 *
 * Wirkungsbereich: legal-footer.js's PUBLIC_ROUTES (/login, /register,
 * /signup, /p/, /legal/, /webinars/, /vsl/, /guest).
 */
(function() {
    var CACHE_KEY = 'gl_legal_pages_v1';
    var CACHE_TTL = 5 * 60 * 1000;

    // SOFORT synchron: Footer initial verstecken → kein Flash der Default-Links
    // bevor /api/v1/legal geantwortet hat.
    window.__GL_FOOTER_CONFIG__ = window.__GL_FOOTER_CONFIG__ || {};
    if (!window.__GL_FOOTER_CONFIG__._tenantOverride) {
        window.__GL_FOOTER_CONFIG__.layout = 'hidden';
        window.__GL_FOOTER_CONFIG__._tenantOverride = true;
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

    function applyConfig(pages) {
        var cfg = window.__GL_FOOTER_CONFIG__ || {};
        if (!pages || !pages.length) {
            cfg.layout = 'hidden';
            cfg.links = [];
        } else {
            // Layout zuruecksetzen: was vorher gesetzt war (z.B. 'columns' auf
            // glulando.de) ggf. wiederherstellen, sonst Default 'inline'.
            if (cfg.layout === 'hidden') cfg.layout = cfg._prevLayout || 'inline';
            // v1.1: p.url aus API nutzen wenn vorhanden (Branding-Override
            // mit externen URLs), sonst Fallback auf interne /legal/{type}.
            cfg.links = pages.map(function(p) {
                return {
                    label: p.title || p.type,
                    url: p.url || ('/legal/' + p.type)
                };
            });
            // White-Label: 'Powered by glulando' nur auf Hauptdomain zeigen
            var host = (location.hostname || '').toLowerCase();
            if (host !== 'glulando.de' && host !== 'www.glulando.de') {
                cfg.showPowered = false;
            }
        }
        window.__GL_FOOTER_CONFIG__ = cfg;
        if (window.GLFooter && typeof window.GLFooter.setConfig === 'function') {
            window.GLFooter.setConfig(cfg);
        } else if (window.GLFooter && typeof window.GLFooter.refresh === 'function') {
            window.GLFooter.refresh();
        }
    }

    loadPages().then(applyConfig);
})();
