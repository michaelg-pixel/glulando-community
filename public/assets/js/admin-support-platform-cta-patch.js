/**
 * glulando — Admin Support: Platform-CTA Patch v1.1
 * v1.1: FIX — History-API-Router (location.pathname). Hook in Router.resolve()
 *       statt hashchange. + MutationObserver Fallback fuer dynamische Renderings.
 *
 * Blendet einen prominenten Banner auf /admin/support ein, der zur
 * Platform-Support-Seite (/admin/platform-support) verlinkt.
 * Non-invasiv: kein Eingriff in admin-support.js.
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
                location.assign('/admin/platform-support');
            }
        };
        el.addEventListener('click', go);
        return el;
    }

    function inject() {
        const root = document.getElementById('support-root');
        if (!root) return false;
        if (document.getElementById(BANNER_ID)) return true;
        if (root.querySelector('.skeleton')) return false;
        const banner = buildBanner();
        root.insertBefore(banner, root.firstChild);
        return true;
    }

    function isSupportRoute() {
        const p = location.pathname || '';
        return p === '/admin/support' || p.startsWith('/admin/support?');
    }

    function tryInject(retries) {
        if (!isSupportRoute()) return;
        if (inject()) return;
        if (retries > 0) setTimeout(() => tryInject(retries - 1), 250);
    }

    // 1) Hook in Router.resolve — fires after every navigation
    function installRouterHook() {
        if (!window.Router || typeof Router.resolve !== 'function') return false;
        if (Router.__platformCtaHooked) return true;
        const orig = Router.resolve.bind(Router);
        Router.resolve = async function (...args) {
            const result = await orig(...args);
            queueMicrotask(() => tryInject(20));
            return result;
        };
        Router.__platformCtaHooked = true;
        return true;
    }

    function waitForRouter(retries) {
        if (installRouterHook()) { tryInject(20); return; }
        if (retries > 0) setTimeout(() => waitForRouter(retries - 1), 200);
    }

    // 2) MutationObserver Fallback — watches #page-content for re-renders
    function installObserver() {
        const target = document.getElementById('page-content') || document.getElementById('app');
        if (!target) return;
        const obs = new MutationObserver(() => {
            if (isSupportRoute()) tryInject(5);
        });
        obs.observe(target, { childList: true, subtree: true });
    }

    // 3) popstate (Back/Forward buttons)
    window.addEventListener('popstate', () => tryInject(20));

    // Boot
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            waitForRouter(30);
            setTimeout(installObserver, 500);
        });
    } else {
        waitForRouter(30);
        setTimeout(installObserver, 500);
    }
})();
