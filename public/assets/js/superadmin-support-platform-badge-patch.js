/**
 * glulando — SuperAdmin Support: Platform-Badge Patch v1.1
 *
 * Markiert Plattform-Anfragen (Admin-Käufer → SuperAdmin Michael) im
 * SuperAdmin Support-Center mit "🏢 Plattform-Anfrage" Badge.
 *
 * v1.1 FIX: Vorheriger MutationObserver lief auf #app mit subtree:true und
 *   rief bei JEDER DOM-Mutation injectBadges() auf. injectBadges() fügt aber
 *   selbst DOM-Elemente in die .ticket-card ein → Observer feuert erneut →
 *   Endlosschleife → Main-Thread blockiert → Ticket-Karten "nicht klickbar".
 *   Jetzt: scoped Observer NUR auf #ticket-list, debounced, mit __busy-Guard
 *   gegen Selbst-Retrigger. Klick-Handler werden nicht mehr blockiert.
 *
 * Heuristik: webapp_id == 1 UND user_role in ['admin','superadmin']
 */
(function () {
    'use strict';
    const BADGE_CLASS = 'platform-request-badge';
    const platformIds = new Set();
    let busy = false;          // Selbst-Retrigger-Guard
    let debounceTimer = null;

    function isSARoute() {
        return (location.pathname || '').startsWith('/superadmin/support');
    }

    function injectBadges() {
        if (!isSARoute()) return;
        busy = true; // verhindert, dass unser eigenes DOM-Einfügen den Observer erneut triggert
        try {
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
                card.style.borderLeft = '4px solid #6366f1';
            });
        } finally {
            // erst im nächsten Tick freigeben, damit unsere eigenen Mutationen
            // nicht sofort einen neuen Lauf auslösen
            setTimeout(() => { busy = false; }, 0);
        }
    }

    function scheduleInject() {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(injectBadges, 120);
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
                scheduleInject();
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

    // Scoped Observer NUR auf #ticket-list. Re-installiert sich, falls die
    // Liste durch Navigation neu erzeugt wird. Mit busy-Guard kein Self-Loop.
    function installObserver() {
        if (!isSARoute()) { setTimeout(installObserver, 500); return; }
        const list = document.getElementById('ticket-list');
        if (!list) { setTimeout(installObserver, 300); return; }
        if (list.__badgeObserved) return;
        list.__badgeObserved = true;
        new MutationObserver(() => {
            if (busy) return;            // eigene Einfügung ignorieren
            if (isSARoute()) scheduleInject();
        }).observe(list, { childList: true });  // KEIN subtree → kein Self-Retrigger
        scheduleInject();
    }

    // Bei SPA-Navigation erneut versuchen, den Observer zu setzen
    function watchRoute() {
        let last = location.pathname;
        setInterval(() => {
            if (location.pathname !== last) {
                last = location.pathname;
                if (isSARoute()) {
                    setTimeout(installObserver, 300);
                }
            }
        }, 600);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => { waitForApi(30); installObserver(); watchRoute(); });
    } else {
        waitForApi(30);
        installObserver();
        watchRoute();
    }
})();
