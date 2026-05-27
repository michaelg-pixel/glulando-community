/**
 * member-points-redeem-refresh-patch.js v1.0
 *
 * Bug: Nach Reward-Einlösung zeigt der Punkte-Chip (#m-rew-bal) im Header
 *      noch die alten Punkte, bis das 20s-Polling im
 *      member-wa-mobile-rewards-chip.js zuschlägt.
 *
 * Ursache: Beim Redeem aus dem Detail-View (member-wa-gamification.js) wird
 *          nur loadRewards() aufgerufen — der globale Chip refresht nicht.
 *          gamification-post-refresh-patch.js schließt /redeem explizit aus
 *          und ist obendrein nicht in scripts.json registriert.
 *
 * Fix: API.post hooken. Bei /gamification/redeem das vorhandene Event
 *      'gulu:points-changed' feuern → der Chip hört darauf und refresht
 *      seine Balance sofort über updateBalance().
 *
 * Vorsichtig: kein Eingriff in Hauptdateien, eigenes Hook, doppel-Hook-Schutz.
 */
(function () {
    'use strict';

    var MAX_WAIT = 10000;
    var booted = false;

    function patchApi() {
        if (booted) return;
        if (typeof window.API === 'undefined' || typeof window.API.post !== 'function') return;
        if (window.API.__redeemRefreshPatched) { booted = true; return; }

        booted = true;
        window.API.__redeemRefreshPatched = true;

        var orig = window.API.post.bind(window.API);
        window.API.post = function (url, data, opts) {
            var p = orig(url, data, opts);
            try {
                var u = String(url || '');
                if (u.indexOf('/gamification/redeem') !== -1) {
                    Promise.resolve(p).then(function () {
                        // Kleiner Delay damit Backend-Transaktion sicher committed ist
                        setTimeout(function () {
                            try {
                                window.dispatchEvent(new CustomEvent('gulu:points-changed'));
                            } catch (e) {}
                        }, 400);
                    }).catch(function () {});
                }
            } catch (e) {}
            return p;
        };
    }

    var iv = setInterval(function () {
        if (typeof window.API !== 'undefined' && typeof window.API.post === 'function') {
            clearInterval(iv);
            patchApi();
        }
    }, 200);
    setTimeout(function () { clearInterval(iv); }, MAX_WAIT);
})();
