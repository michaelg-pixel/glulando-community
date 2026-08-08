/**
 * superadmin-home-route-patch.js v1.0 (08.08.2026)
 *
 * BUG: Der SuperAdmin landete nach dem Passwort-Login (und nach jedem
 *      Aufruf von Router.homeForRole()) auf /admin bzw. /admin/home — also
 *      im Admin-Dashboard EINER Community statt in der Plattform-Verwaltung.
 *
 * Ursache: admin-home-redirect.js v1.0 patcht homeForRole() nur fuer
 *      role === 'admin'. Fuer 'superadmin' greift der Original-Default
 *      (/admin), und admin-root-redirect-patch.js schiebt von dort weiter
 *      nach /admin/home. AuthController::login() liefert kein redirect_to,
 *      der Weg laeuft also komplett ueber homeForRole().
 *
 * Fix (additiv, keine bestehende Datei geaendert):
 *      homeForRole() liefert fuer 'superadmin' /superadmin — aber NUR, wenn
 *      diese Route zur Laufzeit tatsaechlich registriert ist. Ist sie es
 *      nicht (Script noch nicht geladen), bleibt das bisherige Verhalten
 *      unveraendert; so kann der Patch nie in einen 404 fuehren.
 *
 * MUSS NACH admin-home-redirect.js geladen werden — sonst ueberschreibt
 * jene Datei diesen Patch wieder.
 */
(function(){
    'use strict';

    if (typeof Router === 'undefined' || typeof Router.homeForRole !== 'function') return;

    var TARGET = '/superadmin';

    function routeExists(path){
        if (!Router.routes) return false;
        if (Object.prototype.hasOwnProperty.call(Router.routes, path)) return true;
        for (var pattern in Router.routes) {
            if (!Object.prototype.hasOwnProperty.call(Router.routes, pattern)) continue;
            try {
                var rx = new RegExp('^' + pattern.replace(/:(\w+)/g, '([^/]+)') + '$');
                if (rx.test(path)) return true;
            } catch(e){}
        }
        return false;
    }

    function isSuperAdmin(){
        try { return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin'; }
        catch(e){ return false; }
    }

    var orig = Router.homeForRole.bind(Router);
    Router.homeForRole = function(){
        if (isSuperAdmin() && routeExists(TARGET)) return TARGET;
        return orig();
    };

    console.log('[SuperAdminHomeRoute] v1.0 geladen');
})();
