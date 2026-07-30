/**
 * gl-rewards-instant-refresh.js v1.0
 *
 * Zentraler Event-Bus fuer Belohnungs-Einloesungen.
 *
 * Problem: Nach dem Einloesen einer Belohnung (2x-Punkte, Referral-Boost,
 * Super-Reaktion-Voucher, Boost-Voucher, ...) mussten Teile der UI erst
 * per Seiten-Reload aktualisiert werden. Die bisherige Loesung haengt an
 * mehreren, unabhaengig voneinander installierten API.post-Wrappern —
 * je nach Boot-Reihenfolge geht ein Hook verloren.
 *
 * Loesung: EIN Wrapper (idempotent per Guard-Flag), der nach erfolgreichem
 * Redeem zwei Events feuert:
 *   - 'gl:reward-redeemed'  -> Perks/Pills/Buttons neu laden
 *   - 'glPointsRefresh'     -> Punkte-Chip aktualisieren (Punkte wurden
 *                              beim Einloesen abgezogen)
 *
 * WICHTIG: Diese Datei manipuliert bewusst KEIN DOM und injiziert KEIN CSS.
 * Sie ruft ausschliesslich vorhandene, oeffentliche Refresh-Funktionen auf.
 * Dadurch kann sie kein Layout beeinflussen.
 *
 * Laedt NACH member-perks-active.js / member-post-boost-cf-patch.js.
 */
(function () {
    'use strict';

    var DISPATCH_DELAYS = [400, 1600];   // Backend-Commit kann kurz nachlaufen
    var lastFire = 0;

    function isRedeemUrl(url) {
        if (!url) return false;
        var u = String(url);
        if (u.indexOf('/admin') !== -1 || u.indexOf('/superadmin') !== -1) return false;
        return u.indexOf('redeem') !== -1;
    }

    function callSafe(fn) {
        try { if (typeof fn === 'function') fn(); } catch (e) { /* silent */ }
    }

    function fireRefresh() {
        // Perks-Layer (Pills, Super-Reaktion-Buttons)
        try {
            if (window.GLPerks && typeof window.GLPerks.refresh === 'function') {
                window.GLPerks.refresh();
            } else {
                callSafe(window._renderActivePerks);
            }
        } catch (e) { /* silent */ }

        // Generisches Event fuer alle Listener
        try {
            document.dispatchEvent(new CustomEvent('gl:reward-redeemed'));
        } catch (e) { /* silent */ }

        // Punkte-Chip (member-wa-mobile-rewards-chip via gamification-post-refresh-patch)
        try {
            document.dispatchEvent(new CustomEvent('glPointsRefresh'));
        } catch (e) { /* silent */ }

        // Punkte-Widget in der Sidebar
        try {
            window.dispatchEvent(new CustomEvent('gulu:points-changed'));
        } catch (e) { /* silent */ }
    }

    function scheduleRefresh() {
        var now = Date.now();
        if (now - lastFire < 600) return;   // Doppelklick-Schutz
        lastFire = now;
        DISPATCH_DELAYS.forEach(function (t) {
            setTimeout(fireRefresh, t);
        });
    }

    function hook() {
        if (typeof window.API === 'undefined' || typeof window.API.post !== 'function') return false;
        if (window.API.__glRedeemBusHook) return true;
        window.API.__glRedeemBusHook = true;

        var origPost = window.API.post;
        window.API.post = function () {
            var args = arguments;
            var p = origPost.apply(this, args);
            try {
                if (isRedeemUrl(args[0])) {
                    Promise.resolve(p).then(function (res) {
                        if (res !== false && res !== null) scheduleRefresh();
                    }).catch(function () { /* Fehler -> kein Refresh */ });
                }
            } catch (e) { /* silent */ }
            return p;
        };
        return true;
    }

    if (!hook()) {
        var tries = 0;
        var iv = setInterval(function () {
            tries++;
            if (hook() || tries > 40) clearInterval(iv);
        }, 300);
    }
})();
