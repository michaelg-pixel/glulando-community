/**
 * member-rewards-redeem-fix.js v1.0
 *
 * FIX: Im Rewards-Einlösen-Modal (member-wa-mobile-rewards-chip.js) hängt
 * der Button auf "..." wenn API.post() bei Server-Fehlern null statt throw
 * zurückgibt (api-resilience-patch.js Verhalten). Der Original-Handler hat
 * kein else für if(res) und keinen finally-Block.
 *
 * Strategie: Watchdog auf Click-Capture. Nach 4 Sek. Loading-State prüfen
 * und Button zurücksetzen, wenn er noch hängt und das Modal noch offen ist.
 *
 * Tut nichts wenn alles funktioniert (Modal schließt vorher).
 */
(function () {
    'use strict';

    var WATCHDOG_MS = 4000;
    var LOADING = '\u2026'; // …

    document.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest
            && e.target.closest('.m-rew-card-btn[data-redeem]');
        if (!btn || btn.disabled) return;

        var cost = parseInt(btn.getAttribute('data-cost'), 10) || 0;

        setTimeout(function () {
            // Button noch im DOM, noch disabled, noch im Loading-State?
            if (!document.body.contains(btn)) return;
            if (!btn.disabled) return;
            var txt = (btn.textContent || '').trim();
            if (txt !== LOADING && txt !== '...') return;

            btn.disabled = false;
            btn.textContent = cost + ' P einlösen';
        }, WATCHDOG_MS);
    }, true); // capture phase
})();
