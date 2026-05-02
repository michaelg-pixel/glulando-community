/**
 * glulando — Admin Support: Platform-CTA Patch v1.0
 *
 * Blendet einen prominenten Banner auf /admin/support ein, der zur
 * Platform-Support-Seite (/admin/platform-support) verlinkt — damit
 * der Admin-Käufer auch ein Ticket an das Glulando-Team öffnen kann.
 *
 * Non-invasiv: kein Eingriff in admin-support.js. Erkennt Page-Ready
 * via MutationObserver auf #support-root und injiziert den Banner.
 */
(function () {
    'use strict';
    const BANNER_ID = 'admin-platform-cta-banner';

    function buildBanner() {
        const el = document.createElement('div');
        el.id = BANNER_ID;
        el.className = 'card mb-3';
        el.style.cssText = 'padding:14px 16px;background:linear-gradient(135deg,rgba(99,102,241,.08),rgba(139,92,246,.08));border-left:3px solid #6366f1;cursor:pointer;transition:transform .12s;';
        el.innerHTML = `
            <div class="flex justify-between items-center gap-3 flex-wrap">
                <div style="min-width:0;flex:1;">
                    <div class="font-semibold" style="font-size:14px;margin-bottom:2px;">📨 Frage an das Glulando-Team?</div>
                    <div class="text-sm text-muted" style="line-height:1.5;">
                        Bug, Plan, Abrechnung, AI-Key, Affiliate-Pool — schreib uns direkt. KI antwortet sofort, knifflige Fälle gehen an Michael.
                    </div>
                </div>
                <button class="btn btn-primary" id="${BANNER_ID}-btn" style="white-space:nowrap;flex-shrink:0;">Plattform-Support öffnen →</button>
            </div>`;
        el.addEventListener('mouseenter', () => { el.style.transform = 'translateY(-1px)'; });
        el.addEventListener('mouseleave', () => { el.style.transform = 'translateY(0)'; });
        const go = (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (window.Router && typeof Router.navigate === 'function') {
                Router.navigate('/admin/platform-support');
            } else {
                location.hash = '#/admin/platform-support';
            }
        };
        el.addEventListener('click', go);
        return el;
    }

    function inject() {
        const root = document.getElementById('support-root');
        if (!root) return false;
        if (document.getElementById(BANNER_ID)) return true;
        // Skeleton noch da → später erneut versuchen
        if (root.querySelector('.skeleton')) return false;
        const banner = buildBanner();
        root.insertBefore(banner, root.firstChild);
        return true;
    }

    function isSupportRoute() {
        const h = (location.hash || '').replace(/^#/, '');
        return h === '/admin/support' || h.startsWith('/admin/support?');
    }

    function tryInject(retries) {
        if (!isSupportRoute()) return;
        if (inject()) return;
        if (retries > 0) setTimeout(() => tryInject(retries - 1), 250);
    }

    // Initial + bei jedem Hash-Change
    window.addEventListener('hashchange', () => tryInject(20));
    document.addEventListener('DOMContentLoaded', () => tryInject(20));
    if (document.readyState !== 'loading') tryInject(20);
})();
