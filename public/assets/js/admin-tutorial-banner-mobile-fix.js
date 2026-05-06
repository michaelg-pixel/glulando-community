/**
 * admin-tutorial-banner-mobile-fix.js v1.0
 *
 * Loest zwei Probleme mit dem blauen Tutorial-Video-Banner auf Admin-Seiten:
 *
 * 1) MOBILE OVERFLOW: Das Banner war auf /admin/home, /admin/legal etc.
 *    in der mobilen Ansicht zu breit (overflow horizontal). Wir injizieren
 *    globales CSS das ALLE bekannten Banner-IDs/Klassen mobil clean macht.
 *
 * 2) /admin/push erst nach Refresh: PageAdminPush ueberschreibt el.innerHTML
 *    nachdem der MutationObserver des Patches schon getriggert hat -> Banner
 *    weg. Wir hooken Router.resolve speziell fuer /admin/push und triggern
 *    den Banner-Patch noch einmal nachdem die Page gerendert ist.
 */
(function () {
    'use strict';

    // ────────────────────────────────────────────────
    // 1) Mobile-CSS injizieren (wirkt auf alle bekannten Banner-Patterns)
    // ────────────────────────────────────────────────
    function injectMobileCss() {
        if (document.getElementById('atb-mobile-css')) return;
        var s = document.createElement('style');
        s.id = 'atb-mobile-css';
        s.textContent = [
            '@media(max-width:768px){',
            '  #tutorial-video-banner,',
            '  #mtv-dashboard-banner,',
            '  [id$="tutorial-banner"],',
            '  .tutorial-video-banner,',
            '  .admin-tutorial-banner{',
            '    margin-left:0!important;margin-right:0!important;',
            '    max-width:100%!important;width:auto!important;',
            '    box-sizing:border-box!important;',
            '    border-radius:10px!important;',
            '  }',
            '  #tutorial-video-banner *,',
            '  #mtv-dashboard-banner *,',
            '  .tutorial-video-banner *,',
            '  .admin-tutorial-banner *{',
            '    box-sizing:border-box!important;',
            '    word-wrap:break-word!important;',
            '    overflow-wrap:anywhere!important;',
            '    max-width:100%!important;',
            '  }',
            '  #tutorial-video-banner iframe,',
            '  #mtv-dashboard-banner iframe,',
            '  .tutorial-video-banner iframe,',
            '  .admin-tutorial-banner iframe{',
            '    width:100%!important;height:auto!important;',
            '    aspect-ratio:16/9;',
            '  }',
            '  #tutorial-video-banner > div,',
            '  .tutorial-video-banner > div{',
            '    padding:10px 12px!important;',
            '  }',
            '  #tutorial-video-banner button,',
            '  .tutorial-video-banner button{',
            '    flex-shrink:0;font-size:12px!important;',
            '  }',
            '}'
        ].join('\n');
        document.head.appendChild(s);
    }

    // ────────────────────────────────────────────────
    // 2) Re-Inject fuer Pages die el.innerHTML komplett ersetzen
    //    (insbesondere /admin/push)
    // ────────────────────────────────────────────────
    var FORCE_REINJECT_PATHS = ['/admin/push', '/admin/notifications'];

    function triggerBannerReinject() {
        var pc = document.getElementById('page-content');
        if (!pc) return;
        // Bestehender Observer-Patch (admin-tutorial-video-all-pages-patch.js v2.2)
        // setzt das Flag tvObserverAttached. Wenn das Element neu ist (nach
        // innerHTML-Ueberschreibung durch PageAdminPush), Flag zuruecksetzen
        // damit der Patch sich neu binden kann.
        delete pc.dataset.tvObserverAttached;
        // Wir koennen den Observer nicht direkt aufrufen — stattdessen
        // ein no-op DOM-Mutation ausloesen, das den MutationObserver
        // im all-pages-patch wieder anwirft.
        var ping = document.createElement('span');
        ping.style.display = 'none';
        ping.dataset.tvPing = '1';
        pc.appendChild(ping);
        setTimeout(function () { try { ping.remove(); } catch (e) {} }, 50);
    }

    function hookRouterForPush() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(hookRouterForPush, 300);
            return;
        }
        if (Router._atbHooked) return;
        Router._atbHooked = true;

        var base = Router.resolve.bind(Router);
        Router.resolve = async function () {
            await base();
            var p = location.pathname;
            if (FORCE_REINJECT_PATHS.indexOf(p) === -1) return;
            // Gestaffelte Reinject-Versuche: Page rendert evtl. asynchron
            [120, 500, 1200, 2200].forEach(function (d) {
                setTimeout(triggerBannerReinject, d);
            });
        };
    }

    // ────────────────────────────────────────────────
    // Boot
    // ────────────────────────────────────────────────
    function boot() {
        injectMobileCss();
        // Router-Hook etwas spaeter, damit andere Patches zuerst hooken koennen
        setTimeout(hookRouterForPush, 1000);
        window.__atbMobileFixLoaded = '1.0';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
