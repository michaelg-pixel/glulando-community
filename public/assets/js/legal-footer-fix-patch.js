/**
 * glulando — Legal Footer Fix Patch v1.2 (15.05.2026)
 *
 * v1.2: Auth-Footer-Pill ENTFERNT — Doppelung mit legal-footer.js. Backend
 *       liefert seit routes-public.php v6.19 globale Pflichttexte als Fallback,
 *       daher rendert legal-footer.js den Footer auf Login/Register sauber
 *       unten als Inline-Bar. Die Pill ueberlappte den Card-Inhalt.
 *       Mid-Footer-Kill (community-footer.js) bleibt aktiv.
 * v1.1: CACHE_KEY auf v2 gebumpt.
 * v1.0: Initial — Auth-Footer-Pill + Mid-Footer-Kill.
 *
 * Aktuelle Aufgabe:
 *    Verhindert dass community-footer.js den Mid-Footer
 *    (<footer id="gl-community-footer">) in .main-content rendert. Das wuerde
 *    auf Admin-Dashboard und Community-Feed eine zusaetzliche Footer-Doppelung
 *    zur RECHTLICHES-Section in sidebar-lite-patch.js erzeugen.
 */
(function () {
    'use strict';

    var MID_ID = 'gl-community-footer';

    function killMidFooter() {
        var el = document.getElementById(MID_ID);
        if (el && el.parentNode) el.parentNode.removeChild(el);
    }

    function neutralizeCommunityFooter() {
        try {
            // v1.1 → v1.2: alten v1-Cache mitkillen (vorheriger Patch)
            sessionStorage.removeItem('gl_legal_pages_v1');
            sessionStorage.removeItem('gl_legal_pages_v2');
        } catch (e) {}
        if (window.GLCommunityFooter) {
            window.GLCommunityFooter.refresh = killMidFooter;
            window.GLCommunityFooter.invalidate = killMidFooter;
        }
    }

    // v1.2: Falls eine alte Auth-Pill aus v1.0/v1.1 im DOM haengt (Service-Worker-
    // Cache, alter Tab), explizit entfernen.
    function killStaleAuthPill() {
        var el = document.getElementById('gl-auth-footer');
        if (el && el.parentNode) el.parentNode.removeChild(el);
    }

    function tick() {
        killMidFooter();
        killStaleAuthPill();
    }

    var obs = new MutationObserver(function (muts) {
        for (var i = 0; i < muts.length; i++) {
            var added = muts[i].addedNodes;
            for (var j = 0; j < added.length; j++) {
                var n = added[j];
                if (!n || n.nodeType !== 1) continue;
                if (n.id === MID_ID || n.id === 'gl-auth-footer') {
                    if (n.parentNode) n.parentNode.removeChild(n);
                } else if (n.querySelector) {
                    var inner = n.querySelector('#' + MID_ID) || n.querySelector('#gl-auth-footer');
                    if (inner && inner.parentNode) inner.parentNode.removeChild(inner);
                }
            }
        }
    });

    function init() {
        neutralizeCommunityFooter();
        try { obs.observe(document.body, { childList: true, subtree: true }); } catch (e) {}
        tick();
        window.addEventListener('popstate', function () { setTimeout(tick, 80); });
        if (window.Router && typeof Router.afterEach === 'function') {
            Router.afterEach(function () { setTimeout(tick, 80); });
        }
        setInterval(tick, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
