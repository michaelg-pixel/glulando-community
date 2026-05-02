/**
 * glulando — Admin Support: Platform-CTA Patch v1.2
 * v1.2: Robustes setInterval-Polling (600ms). Banner kommt zuverlässig zurück
 *       auch nach renderList()/renderDetail()/Filter-Reloads, die innerHTML
 *       überschreiben ohne Router.navigate auszulösen.
 * v1.1: History-API-Router (location.pathname) + Router.resolve hook
 *
 * Blendet einen prominenten Banner auf /admin/support ein, der zur
 * Platform-Support-Seite (/admin/platform-support) verlinkt.
 * Non-invasiv: kein Eingriff in admin-support.js.
 */
(function () {
    'use strict';
    const BANNER_ID = 'admin-platform-cta-banner';
    const POLL_MS = 600;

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
                <button class="btn btn-primary" style="white-space:nowrap;flex-shrink:0;">Plattform-Support öffnen →</button>
            </div>`;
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

    function isSupportRoute() {
        const p = location.pathname || '';
        return p === '/admin/support' || p.startsWith('/admin/support?') || p.startsWith('/admin/support/');
    }

    function inject() {
        if (!isSupportRoute()) return;
        if (document.getElementById(BANNER_ID)) return;
        const root = document.getElementById('support-root');
        if (!root) return;
        // Skeleton noch da → warten bis renderList/renderDetail Content gesetzt hat
        if (root.querySelector('.skeleton') && root.children.length === 1) return;
        const banner = buildBanner();
        root.insertBefore(banner, root.firstChild);
    }

    // Sofort + alle POLL_MS prüfen. Sehr leichtgewichtig: bei Off-Route nur 1 if-Check.
    function startPolling() {
        inject();
        setInterval(inject, POLL_MS);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startPolling);
    } else {
        startPolling();
    }

    // popstate (Back/Forward) für sofortiges Reagieren ohne 600ms Wartezeit
    window.addEventListener('popstate', () => setTimeout(inject, 50));
})();
