/**
 * admin-root-redirect-patch.js v1.2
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
 *     auf den betroffenen Pfaden und re-resolved nach /admin/home.
 *
 * v1.2 15.08.2026: URSACHE der Fehlausloesung endgueltig behoben.
 *      Der Watchdog lief auf JEDEM /admin*-Pfad und stufte dort jede
 *      Seite mit einer .kpi-grid (ohne #ah-wrap) als "alte PageAdmin" ein.
 *      Folge: /admin/referral (KPI-Leiste "Aktive Werber / Klicks / Punkte")
 *      wurde beim Aufruf sofort nach /admin/home umgeleitet — die Seite war
 *      nicht erreichbar. Jede kuenftige Admin-Seite mit KPI-Karten haette
 *      denselben Effekt gehabt.
 *      v1.1 hatte davon nur den Symptomfall /superadmin/* ausgenommen.
 *      Jetzt: Der Watchdog laeuft NUR noch auf /admin, /admin/ und
 *      /admin/home — genau dort kann die alte PageAdmin ueberhaupt
 *      gerendert werden. Punkt 1 und 2 (Redirect der Route /admin)
 *      bleiben unveraendert, der eigentliche Schutz ist damit intakt.
 *      Gleiche Pfad-Logik wie boot-final-resolve.js isOldAdminHome().
 *
 * v1.1 08.06.2026: FIX Fehlausloesung auf /superadmin/*-Seiten.
 *      Die SuperAdmin-Finance-Seite (superadmin-finance-tabs.js v2.0) rendert
 *      eine .kpi-grid (MRR/ARR/Umsatz/Kunden) OHNE #ah-wrap. Der Watchdog in
 *      isOldPageAdmin() interpretierte das faelschlich als "alte PageAdmin"
 *      und navigierte beim Reload nach /admin/home -> man landete statt auf
 *      /superadmin/finance im Admin-Dashboard.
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

    /* v1.2: Watchdog NUR auf den Pfaden, auf denen die alte PageAdmin
       ueberhaupt gerendert werden kann: /admin, /admin/ und /admin/home.
       Auf allen anderen Admin-Unterseiten ist eine .kpi-grid voellig
       legitim (z.B. /admin/referral) und darf keinen Redirect ausloesen. */
    function pathAllowsWatchdog(){
        var p = location.pathname || '';
        return p === '/admin' || p === '/admin/' || p === '/admin/home';
    }

    // 3) Erkennt die alte PageAdmin (Credits-Dashboard) — nur auf obigen Pfaden.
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

    console.log('[AdminRootRedirect] v1.2 geladen');
})();
