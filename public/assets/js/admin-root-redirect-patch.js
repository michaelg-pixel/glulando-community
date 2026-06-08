/**
 * admin-root-redirect-patch.js v1.1
 *
 * BUG: Nach Login eines Admins erschien kurzzeitig (bis manuellem Refresh) die
 *      ALTE PageAdmin aus app.js — "Admin Dashboard" mit Credits-KPIs,
 *      KI-Telefonie, Custom Domains usw. (Route /admin). Diese alte Seite
 *      passt weder zum Lite-Geschaeftsmodell (keine Credits) noch ist sie
 *      gewollt. Korrekt ist /admin/home (admin-home.js).
 *
 * Ursachen:
 *  - Beim initialen Login-Resolve rendert die alte /admin-Route (PageAdmin)
 *    bevor admin-home-redirect.js zuverlaessig greift (Race Condition,
 *    asynchroner Auth.init / Token-Pickup).
 *  - boot-final-resolve.js erkennt die alte PageAdmin nur auf /admin/home,
 *    NICHT auf /admin -> kein Re-Resolve.
 *
 * Fix (analog onboarding-to-dashboard-redirect.js + boot-final-resolve.js):
 *  1) Route /admin -> harter Redirect auf /admin/home (ueberschreibt evtl.
 *     alte PageAdmin-Registrierung; admin-home-redirect.js macht dasselbe,
 *     hier nur als robustes Sicherheitsnetz).
 *  2) Initialer Pfad /admin -> sofort umleiten.
 *  3) Erkennt die alte PageAdmin (#admin-area bzw. .kpi-grid ohne #ah-wrap)
 *     auf JEDEM Pfad und re-resolved nach /admin/home.
 *
 * v1.1 08.06.2026: FIX Fehlausloesung auf /superadmin/*-Seiten.
 *      Die SuperAdmin-Finance-Seite (superadmin-finance-tabs.js v2.0) rendert
 *      eine .kpi-grid (MRR/ARR/Umsatz/Kunden) OHNE #ah-wrap. Der Watchdog in
 *      isOldPageAdmin() interpretierte das faelschlich als "alte PageAdmin"
 *      und navigierte beim Reload nach /admin/home -> man landete statt auf
 *      /superadmin/finance im Admin-Dashboard. Jetzt: Watchdog feuert nur noch
 *      auf echten Admin-Pfaden; /superadmin/* (und alle Nicht-/admin-Pfade)
 *      sind ausgenommen. Die .kpi-grid-Heuristik gilt nur noch fuer /admin*.
 *
 * MUSS NACH boot-final-resolve.js geladen werden (letztes Script), damit der
 * dortige Router.navigate-Hook bereits aktiv ist.
 */
(function(){
    'use strict';
    if (typeof Router === 'undefined' || !Router.add) return;

    function go(){
        try { Router.navigate('/admin/home', true); }
        catch(e){
            try { history.replaceState(null, '', '/admin/home'); } catch(e2){}
            if (Router.resolve) Router.resolve();
        }
    }

    // 1) Route /admin -> harter Redirect (Sicherheitsnetz neben admin-home-redirect.js)
    Router.add('/admin', function(){ go(); }, { auth: true, admin: true });

    // 2) Initialer Pfad ist /admin -> sofort umleiten, bevor PageAdmin rendert.
    if (location.pathname === '/admin' || location.pathname === '/admin/') {
        go();
    }

    /* v1.1: Watchdog NUR auf echten Admin-Pfaden. Auf /superadmin/* und allen
       anderen Pfaden ist die alte PageAdmin nie das Ziel -> nicht eingreifen.
       Verhindert die Fehlausloesung durch legitime .kpi-grids (z.B. Finance). */
    function pathAllowsWatchdog(){
        var p = location.pathname || '';
        // /superadmin* explizit ausschliessen.
        if (p.indexOf('/superadmin') === 0) return false;
        // Nur auf /admin* ueberhaupt nach der alten PageAdmin suchen.
        return p.indexOf('/admin') === 0;
    }

    // 3) Erkennt die alte PageAdmin (Credits-Dashboard) — aber nur auf /admin*.
    //    Alt: #admin-area ODER (.kpi-grid ohne #ah-wrap). Neu: #ah-wrap.
    function isOldPageAdmin(){
        if (!pathAllowsWatchdog()) return false;
        var pc = document.getElementById('page-content');
        if (!pc) return false;
        var hasNew = pc.querySelector('#ah-wrap') !== null;
        if (hasNew) return false;
        return pc.querySelector('#admin-area') !== null
            || pc.querySelector('.kpi-grid') !== null;
    }

    function hasToken(){
        if (typeof State !== 'undefined' && State.token) return true;
        try {
            var t = localStorage.getItem('gl_token');
            return !!(t && t.length > 20);
        } catch(e){ return false; }
    }

    var fixed = false;
    function checkAndFix(){
        if (fixed) return;
        if (!isOldPageAdmin()) return;
        if (!hasToken()) return;
        fixed = true;
        go();
        // Reset nach kurzer Zeit erlauben, falls erneut noetig (kein Loop-Risiko,
        // da nach /admin/home #ah-wrap existiert -> isOldPageAdmin() false).
        setTimeout(function(){ fixed = false; }, 2000);
    }

    // Initial + nach window.load + kurzes Polling fuer asynchronen Auth.init.
    checkAndFix();
    window.addEventListener('load', checkAndFix);

    var tries = 0;
    var iv = setInterval(function(){
        tries++;
        checkAndFix();
        if (tries >= 25) clearInterval(iv); // ~5s (25 x 200ms)
    }, 200);

    console.log('[AdminRootRedirect] v1.1 geladen');
})();
