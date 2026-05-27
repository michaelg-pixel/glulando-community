/**
 * member-free-role-alias-patch.js v1.0 (2026-05-27)
 *
 * Behebt UI-Inkonsistenz: Neue Member werden vom Signup als role='free'
 * angelegt, aber viele Frontend-Files pruefen role==='member'
 * (Rewards-Chip, Perks-Vault, Coach-DM, Post-Boost, Punkte-Toast,
 * Gamification-Sheet...). Dadurch konnten 'free'-User ihre Punkte
 * nirgends einloesen, obwohl Backend + Rewards komplett funktionieren.
 *
 * Loesung: Im State-Objekt 'free' -> 'member' aliasen, BEVOR die
 * abhaengigen Files booten (sie warten alle mit setInterval 500ms
 * auf State.user — dieser Patch tickt schneller, 100ms).
 *
 * Unkritisch fuer Paywalls: paid-Spaces / paid-Communities checken
 * serverseitig via access_type (HTTP 402), nicht via role.
 */
(function () {
    'use strict';

    function aliasRole() {
        try {
            if (typeof State !== 'undefined' && State.user && State.user.role === 'free') {
                State.user.role = 'member';
            }
        } catch (e) { /* noop */ }
    }

    // Sofort einmal versuchen (falls State bereits da)
    aliasRole();

    // Bis State.user gesetzt ist, schnell pollen (vor allen 500ms-Boots)
    var iv = setInterval(function () {
        aliasRole();
        if (typeof State !== 'undefined' && State.user && State.user.role === 'member') {
            clearInterval(iv);
        }
    }, 100);

    // Safety-Stop: nach 30s aufhoeren falls nie eingeloggt
    setTimeout(function () { clearInterval(iv); }, 30000);
})();
