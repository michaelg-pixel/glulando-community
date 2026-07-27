/**
 * community-wa-sw-open-url-patch.js v1.1 (2026-07-27)
 *
 * PROBLEM: Push-Klick "tut nichts", wenn die Community bereits in einem Tab
 * offen ist. Der Service Worker rief client.navigate('/dashboard?openPost=NN')
 * auf — Chrome behandelt das bei gleichem Pfad als reine Query-Aenderung,
 * loest also KEIN Reload und KEIN 'load'-Event aus.
 * community-wa-open-post-from-url.js haengt aber genau am 'load'-Event und
 * lief deshalb nie. Der Beitrag wurde nie geoeffnet.
 *
 * LOESUNG: sw.js v2.7 sendet zusaetzlich postMessage({type:'gl-open-url'}).
 * Dieser Patch empfaengt sie, setzt den Query-Param in die URL und triggert
 * die vorhandenen Deep-Link-Handler manuell erneut — ohne Full-Reload.
 *
 * v1.1 (27.07.2026): FIX — der Patch feuerte auch, wenn der offene Tab auf
 *   einem ANDEREN Pfad stand (z.B. Admin auf /admin/home). Dann schrieb
 *   setParam() '?openPost=NN' in die Admin-URL, und der nachgeladene Handler
 *   stieg wegen seines eigenen Guards (pathname !== '/dashboard') sofort
 *   wieder aus — Ergebnis: verschmutzte URL, kein geoeffneter Post.
 *   Jetzt greift der Patch nur noch, wenn der Tab BEREITS auf /dashboard
 *   steht. In allen anderen Faellen erledigt client.navigate() im Service
 *   Worker die echte Navigation (dort feuert 'load' regulaer).
 *
 * Fail-silent: wirft nie, blockiert nichts.
 */
(function () {
    'use strict';

    if (!('serviceWorker' in navigator)) return;

    var LAST = { url: '', at: 0 };

    function parseTarget(href) {
        try {
            var u = new URL(href, location.origin);
            var post = u.searchParams.get('openPost');
            var space = u.searchParams.get('openSpace');
            return {
                path: u.pathname,
                post: post && /^\d+$/.test(post) ? post : null,
                space: space && /^\d+$/.test(space) ? space : null
            };
        } catch (e) { return null; }
    }

    /* Schreibt den Deep-Link-Param in die aktuelle URL, damit die
       bestehenden Handler ihn per URLSearchParams finden. */
    function setParam(key, val) {
        try {
            var u = new URL(location.href);
            u.searchParams.set(key, val);
            history.replaceState({}, '', u.pathname + u.search + (u.hash || ''));
        } catch (e) {}
    }

    /* Die vorhandenen Handler sind IIFEs ohne globale API. Statt sie
       nachzubauen, laden wir sie erneut als <script> — sie lesen dann die
       frisch gesetzte URL und arbeiten wie beim normalen Seitenaufruf. */
    function rerunHandler(file) {
        try {
            var s = document.createElement('script');
            s.src = '/assets/js/' + file + '?t=' + Date.now();
            s.async = false;
            s.onload = function () { try { s.remove(); } catch (e) {} };
            s.onerror = function () { try { s.remove(); } catch (e) {} };
            document.body.appendChild(s);
        } catch (e) {}
    }

    function handle(href) {
        var t = parseTarget(href);
        if (!t) return;

        // Anderer Ziel-Pfad als /dashboard -> normale Navigation dem Browser
        // ueberlassen (sw.js navigate() erledigt das dort korrekt).
        if (t.path !== '/dashboard') return;
        if (!t.post && !t.space) return;

        // v1.1: Nur eingreifen, wenn dieser Tab SCHON auf /dashboard steht.
        // Sonst wuerde der Param in einer fremden URL landen und der
        // nachgeladene Handler sofort aussteigen. client.navigate() im SW
        // uebernimmt diesen Fall zuverlaessig (echter Pfadwechsel -> 'load').
        if (location.pathname !== '/dashboard') return;

        // Doppel-Trigger vermeiden (navigate + postMessage koennen beide feuern)
        var now = Date.now();
        if (LAST.url === href && (now - LAST.at) < 3000) return;
        LAST.url = href;
        LAST.at = now;

        if (t.post) {
            setParam('openPost', t.post);
            rerunHandler('community-wa-open-post-from-url.js');
        } else if (t.space) {
            setParam('openSpace', t.space);
            rerunHandler('community-wa-open-space-from-url.js');
        }
    }

    navigator.serviceWorker.addEventListener('message', function (e) {
        try {
            var d = e && e.data;
            if (!d || d.type !== 'gl-open-url' || !d.url) return;
            handle(d.url);
        } catch (err) {}
    });
})();
