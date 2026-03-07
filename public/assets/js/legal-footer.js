/**
 * glulando — Legal Footer Injector v1.0
 * Injiziert automatisch Legal-Links (Impressum, Datenschutz, AGB)
 * in alle öffentlichen Seiten: Landing Pages, Webinar-Player,
 * Registration, Login, VSL-Seiten.
 */
(function() {
    const LEGAL_FOOTER_ID = 'gl-legal-footer';
    const LEGAL_LINKS = [
        { href: '/legal/impressum', label: 'Impressum' },
        { href: '/legal/datenschutz', label: 'Datenschutz' },
        { href: '/legal/agb', label: 'AGB' },
    ];

    // Seiten die einen Legal-Footer brauchen
    const PUBLIC_ROUTES = ['/p/', '/legal/', '/login', '/register', '/signup', '/webinars/', '/vsl/', '/guest'];

    function shouldInject() {
        const path = location.pathname;
        return PUBLIC_ROUTES.some(r => path.startsWith(r) || path === r.replace(/\/$/, ''));
    }

    function injectFooter() {
        if (!shouldInject()) { removeFooter(); return; }
        if (document.getElementById(LEGAL_FOOTER_ID)) return;

        const footer = document.createElement('div');
        footer.id = LEGAL_FOOTER_ID;
        footer.style.cssText = 'position:fixed;bottom:0;left:0;right:0;z-index:9998;background:rgba(255,255,255,0.95);backdrop-filter:blur(8px);border-top:1px solid #E5E7EB;padding:8px 16px;text-align:center;font-size:12px;color:#6B7280;';
        footer.innerHTML = LEGAL_LINKS.map(l =>
            `<a href="${l.href}" data-link style="color:#6B7280;text-decoration:none;margin:0 8px;transition:color .15s;" onmouseover="this.style.color='#1E40AF'" onmouseout="this.style.color='#6B7280'">${l.label}</a>`
        ).join('<span style="color:#D1D5DB;">|</span>');

        document.body.appendChild(footer);

        // Body-Padding damit Content nicht hinter Footer verschwindet
        document.body.style.paddingBottom = '36px';
    }

    function removeFooter() {
        const f = document.getElementById(LEGAL_FOOTER_ID);
        if (f) { f.remove(); document.body.style.paddingBottom = ''; }
    }

    // Bei jedem Routenwechsel prüfen
    if (window.Router && Router.afterEach) {
        Router.afterEach(() => setTimeout(injectFooter, 50));
    }

    // Fallback: MutationObserver auf URL-Änderungen
    let lastPath = location.pathname;
    const obs = new MutationObserver(() => {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            setTimeout(injectFooter, 100);
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    // Initial
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(injectFooter, 200));
    } else {
        setTimeout(injectFooter, 200);
    }

    // Auch auf popstate (Browser-Navigation)
    window.addEventListener('popstate', () => setTimeout(injectFooter, 100));
})();
