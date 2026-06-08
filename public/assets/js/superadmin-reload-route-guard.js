/**
 * superadmin-reload-route-guard.js v1.0 (08.06.2026)
 *
 * BUG: Reload (F5) auf einer /superadmin/*-Seite (z.B. /superadmin/finance)
 *      landete als SuperAdmin faelschlich auf /admin/home — eingeloggt, aber
 *      falsche Ansicht (alle Communities statt Finance).
 *
 * Ursache (reines Timing, KEIN Auth-Problem):
 *  - app.js (Script #2) ruft im Boot sofort Router.resolve() auf der aktuellen
 *    URL auf. Die /superadmin/*-Routen werden aber erst SPAETER registriert
 *    (superadmin-finance.js u.a. laden weit hinten in scripts.json).
 *  - Beim ersten resolve() ist /superadmin/finance also noch nicht bekannt
 *    -> matched = /404. Anschliessend schiebt admin-root-redirect-patch.js
 *    (Polling auf .kpi-grid ohne #ah-wrap) die Ansicht nach /admin/home,
 *    OHNE zu pruefen, ob die Adressleiste ueberhaupt eine Admin-URL ist.
 *  - boot-final-resolve.js re-resolved nur bei echtem 404-DOM, nicht wenn
 *    bereits /admin/home gerendert wurde -> der Fehlzustand bleibt.
 *
 * Fix (additiv, keine bestehende Datei geaendert):
 *  - Merkt sich beim Boot den urspruenglich angefragten Pfad (location.pathname).
 *  - War das ein /superadmin/*-Pfad und der User ist SuperAdmin, pollt das
 *    Script kurz (bis ~5s), bis die passende Route registriert ist, und
 *    resolved dann GENAU EINMAL zurueck auf den Originalpfad — sofern die
 *    Ansicht zwischenzeitlich woanders hin abgewichen ist.
 *  - Greift nur bei Reload/Direktaufruf, nicht bei normaler In-App-Navigation
 *    (one-shot via Flag). Kein Endlos-Loop: nach erfolgreichem Resolve passt
 *    location.pathname zur registrierten Route -> Bedingung false.
 *
 * MUSS NACH admin-root-redirect-patch.js (letztes Script) geladen werden,
 * damit dieser Guard das letzte Wort hat.
 */
(function(){
    'use strict';

    if (typeof Router === 'undefined' || typeof State === 'undefined' || !Router.resolve) {
        return;
    }

    // Originalpfad beim allerersten Laden (vor evtl. Redirects).
    var ORIGINAL_PATH = location.pathname;

    // Nur relevant, wenn der Direktaufruf/Reload eine /superadmin/*-Seite war.
    if (ORIGINAL_PATH.indexOf('/superadmin') !== 0) {
        return;
    }

    var done = false;
    var tries = 0;
    var MAX = 25;          // 25 x 200ms = ~5s
    var INTERVAL = 200;

    function hasToken(){
        if (State.token) return true;
        try {
            var t = localStorage.getItem('gl_token');
            return !!(t && t.length > 20);
        } catch(e){ return false; }
    }

    // Ist der Originalpfad inzwischen als Route registriert?
    function routeRegistered(){
        if (!Router.routes) return false;
        // Exakter Match ODER Pattern-Match (fuer :id-Routen).
        for (var pattern in Router.routes) {
            if (!Object.prototype.hasOwnProperty.call(Router.routes, pattern)) continue;
            if (pattern === ORIGINAL_PATH) return true;
            try {
                var rx = new RegExp('^' + pattern.replace(/:(\w+)/g, '([^/]+)') + '$');
                if (rx.test(ORIGINAL_PATH)) return true;
            } catch(e){}
        }
        return false;
    }

    // Weicht die aktuelle Ansicht vom gewuenschten /superadmin-Pfad ab?
    function isOffTarget(){
        return location.pathname !== ORIGINAL_PATH;
    }

    function fix(){
        if (done) return;
        if (!hasToken()) return;
        // User muss SuperAdmin sein (sonst ist /superadmin ohnehin gesperrt).
        if (State.user && State.user.role !== 'superadmin') { done = true; return; }
        if (!State.user) return;           // Auth.init noch nicht durch -> warten
        if (!routeRegistered()) return;     // Route noch nicht da -> warten

        // Route ist registriert. Wenn die Ansicht abgewichen ist (z.B. nach
        // /admin/home), URL zuruecksetzen und einmal sauber resolven.
        done = true;
        if (isOffTarget()) {
            try { history.replaceState(null, '', ORIGINAL_PATH); } catch(e){}
        }
        Router.resolve();
    }

    (function poll(){
        if (done) return;
        fix();
        if (done) return;
        if (++tries >= MAX) return;
        setTimeout(poll, INTERVAL);
    })();

    window.addEventListener('load', fix);

    console.log('[SuperAdminReloadGuard] v1.0 aktiv fuer', ORIGINAL_PATH);
})();
