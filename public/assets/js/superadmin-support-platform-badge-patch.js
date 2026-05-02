/**
 * glulando — SuperAdmin Support: Platform-Badge Patch v1.0
 *
 * Markiert Plattform-Anfragen (Admin-Käufer → SuperAdmin Michael) im
 * SuperAdmin Support-Center mit einem auffälligen "🏢 Plattform-Anfrage"
 * Badge, damit Michael sie sofort von normalen Member-Tickets unterscheidet.
 *
 * Heuristik: Ticket gilt als Plattform-Anfrage wenn
 *   webapp_id == 1 UND user_role in ['admin','superadmin']
 *
 * Non-invasiv: Monkey-patch von API.get + MutationObserver auf #ticket-list.
 */
(function () {
    'use strict';
    const BADGE_CLASS = 'platform-request-badge';
    const platformIds = new Set();

    function isSARoute() {
        return (location.pathname || '').startsWith('/superadmin/support');
    }

    function injectBadges() {
        if (!isSARoute()) return;
        const cards = document.querySelectorAll('.ticket-card[data-id]');
        cards.forEach((card) => {
            const id = parseInt(card.dataset.id, 10);
            if (!platformIds.has(id)) return;
            if (card.querySelector('.' + BADGE_CLASS)) return;
            const badge = document.createElement('span');
            badge.className = BADGE_CLASS;
            badge.style.cssText = 'display:inline-block;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:700;margin-top:4px;letter-spacing:.3px;';
            badge.textContent = '🏢 PLATTFORM-ANFRAGE';
            const meta = card.querySelector('.flex.gap-2.items-center.flex-wrap');
            if (meta) meta.parentElement.insertBefore(badge, meta);
            else card.querySelector('div[style*="padding"]')?.appendChild(badge);
            // Linke Border einfärben für extra Auffälligkeit
            card.style.borderLeft = '4px solid #6366f1';
        });
    }

    function rememberPlatformIds(tickets) {
        if (!Array.isArray(tickets)) return;
        platformIds.clear();
        tickets.forEach((t) => {
            const wid = parseInt(t.webapp_id, 10);
            const role = (t.user_role || '').toLowerCase();
            if (wid === 1 && (role === 'admin' || role === 'superadmin')) {
                platformIds.add(parseInt(t.id, 10));
            }
        });
    }

    function installApiHook() {
        if (!window.API || typeof API.get !== 'function') return false;
        if (API.__platformBadgeHooked) return true;
        const orig = API.get.bind(API);
        API.get = async function (path) {
            const res = await orig(path);
            if (typeof path === 'string' && path.startsWith('/superadmin/support/tickets') && res?.tickets) {
                rememberPlatformIds(res.tickets);
                setTimeout(injectBadges, 100);
            }
            return res;
        };
        API.__platformBadgeHooked = true;
        return true;
    }

    function waitForApi(retries) {
        if (installApiHook()) return;
        if (retries > 0) setTimeout(() => waitForApi(retries - 1), 200);
    }

    // MutationObserver auf #app — fängt re-renders der Ticket-Liste
    function installObserver() {
        const target = document.getElementById('app');
        if (!target) { setTimeout(installObserver, 200); return; }
        new MutationObserver(() => { if (isSARoute()) injectBadges(); })
            .observe(target, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => { waitForApi(30); installObserver(); });
    } else {
        waitForApi(30);
        installObserver();
    }
})();
