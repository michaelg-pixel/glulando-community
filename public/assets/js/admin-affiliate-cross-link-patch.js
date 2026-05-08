/**
 * glulando — Admin Affiliate Cross-Link Patch v1.0
 *
 * Fuegt auf der Seite /admin/affiliate-products einen Header-Link zu
 * /admin/own-offers (Eigene Angebote) ein. Symmetrisches Gegenstueck zum
 * "Affiliate-Produkte"-Link auf der Eigene-Angebote-Seite.
 *
 * Pattern: separates Patch-File (kein Eingriff in admin-affiliate-products.js).
 */

(function () {
    const TARGET_PATH = '/admin/affiliate-products';
    const ADD_BTN_ID  = 'ap-add-btn';
    const LINK_ID     = 'ap-cross-own-offers';

    function isOnPage() {
        return location.pathname === TARGET_PATH;
    }

    function inject() {
        if (!isOnPage()) return;
        if (document.getElementById(LINK_ID)) return;
        const addBtn = document.getElementById(ADD_BTN_ID);
        if (!addBtn || !addBtn.parentNode) return;

        const link = document.createElement('a');
        link.id = LINK_ID;
        link.href = '/admin/own-offers';
        link.className = 'btn btn-ghost';
        link.style.cssText = 'font-size:13px;padding:8px 12px;margin-right:8px;text-decoration:none;';
        link.textContent = '💼 Eigene Angebote';

        const parent = addBtn.parentNode;
        // Wrapper falls Parent nur ein Element hat — wir wollen Spacing flexibel
        if (parent.style.display !== 'flex') {
            parent.style.display = parent.style.display || 'flex';
            parent.style.gap = parent.style.gap || '8px';
            parent.style.flexWrap = parent.style.flexWrap || 'wrap';
            parent.style.alignItems = parent.style.alignItems || 'center';
        }
        parent.insertBefore(link, addBtn);
    }

    // Initial-Versuch mit kurzer Wiederholung (Page-Render kann verzoegert sein)
    let attempts = 0;
    const tryInject = () => {
        if (!isOnPage()) return;
        inject();
        attempts++;
        if (!document.getElementById(LINK_ID) && attempts < 20) {
            setTimeout(tryInject, 150);
        }
    };

    // Bei jedem Page-Load + bei SPA-Navigation
    tryInject();

    window.addEventListener('popstate', () => { attempts = 0; setTimeout(tryInject, 150); });

    // Hook fuer Router.navigate (SPA-Wechsel ohne popstate)
    if (typeof Router !== 'undefined' && typeof Router.navigate === 'function') {
        const origNav = Router.navigate.bind(Router);
        Router.navigate = function () {
            const r = origNav.apply(this, arguments);
            attempts = 0;
            setTimeout(tryInject, 200);
            return r;
        };
    }
})();
