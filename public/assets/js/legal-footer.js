/**
 * glulando — Legal Footer Injector v1.1
 * v1.1 — respects sticky CTA bar: shifts up if CTA at bottom
 */
(function() {
    const LEGAL_FOOTER_ID = 'gl-legal-footer';
    const LEGAL_LINKS = [
        { href: '/legal/impressum', label: 'Impressum' },
        { href: '/legal/datenschutz', label: 'Datenschutz' },
        { href: '/legal/agb', label: 'AGB' },
    ];

    const PUBLIC_ROUTES = ['/p/', '/legal/', '/login', '/register', '/signup', '/webinars/', '/vsl/', '/guest'];

    function shouldInject() {
        const path = location.pathname;
        return PUBLIC_ROUTES.some(r => path.startsWith(r) || path === r.replace(/\/$/, ''));
    }

    function getStickyCtaHeight() {
        const cta = document.querySelector('[id^="scta_"]');
        if (!cta) return 0;
        const style = window.getComputedStyle(cta);
        if (style.position === 'fixed' && parseInt(style.bottom) < 50) return cta.offsetHeight || 48;
        return 0;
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
        adjustForStickyCta();
    }

    function adjustForStickyCta() {
        const footer = document.getElementById(LEGAL_FOOTER_ID);
        if (!footer) return;
        const ctaH = getStickyCtaHeight();
        if (ctaH > 0) {
            /* CTA exists at bottom — footer sits above it */
            footer.style.bottom = ctaH + 'px';
            document.body.style.paddingBottom = (36 + ctaH) + 'px';
        } else {
            footer.style.bottom = '0';
            document.body.style.paddingBottom = '36px';
        }
    }

    function removeFooter() {
        const f = document.getElementById(LEGAL_FOOTER_ID);
        if (f) { f.remove(); document.body.style.paddingBottom = ''; }
    }

    if (window.Router && Router.afterEach) {
        Router.afterEach(() => setTimeout(injectFooter, 50));
    }

    let lastPath = location.pathname;
    const obs = new MutationObserver(() => {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            setTimeout(injectFooter, 100);
        }
        /* Re-check if CTA was added/removed */
        adjustForStickyCta();
    });
    obs.observe(document.body, { childList: true, subtree: true });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(injectFooter, 200));
    } else {
        setTimeout(injectFooter, 200);
    }

    window.addEventListener('popstate', () => setTimeout(injectFooter, 100));
})();