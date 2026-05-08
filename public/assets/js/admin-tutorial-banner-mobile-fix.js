/**
 * admin-tutorial-banner-mobile-fix.js v2.0
 *
 * Loest das blaue Tutorial-Banner-zu-breit-Problem auf Mobile fuer:
 *  - /admin/home  (el hat padding:0 -> Banner ging edge-to-edge)
 *  - /admin/push  (auch beim ersten Navigieren, nicht erst nach Refresh)
 *  - /admin/legal
 *  - alle anderen Admin-Pages
 *
 * v2.0:
 *  - Banner hat 12px horizontale Margin auf Mobile (nicht mehr edge-to-edge)
 *  - Header kompakter: Admin-Badge ausgeblendet, Toggle-Button kleiner
 *  - Beschreibung auf <380px Phones ausgeblendet
 *  - /admin/home Sonderfall (body.ah-active oder pathname-Match)
 *  - /admin/push: zusaetzlich .pn-wrap horizontal padding auf Mobile
 *
 * v1.0:
 *  - Re-Inject Logik fuer /admin/push (Page ueberschreibt el.innerHTML)
 *  - Mobile-CSS Basisversion
 */
(function () {
    'use strict';

    // ────────────────────────────────────────────────
    // Mobile-CSS — strenge Begrenzung & kompakter Header
    // ────────────────────────────────────────────────
    function injectMobileCss() {
        if (document.getElementById('atb-mobile-css')) return;
        var s = document.createElement('style');
        s.id = 'atb-mobile-css';
        s.textContent = [
            '@media(max-width:768px){',
            /* Banner: nie edge-to-edge, immer 12px Luft */
            '  #tutorial-video-banner,',
            '  [id$="tutorial-banner"],',
            '  .tutorial-video-banner,',
            '  .admin-tutorial-banner{',
            '    margin:0 12px 16px 12px!important;',
            '    max-width:calc(100vw - 24px)!important;',
            '    width:auto!important;',
            '    box-sizing:border-box!important;',
            '    border-radius:10px!important;',
            '  }',
            /* /admin/home: el hat padding:0 -> Banner braucht oben + unten Luft */
            '  body.ah-active #tutorial-video-banner{',
            '    margin:12px!important;',
            '  }',
            /* Inhalt: kein Element ueberbreit */
            '  #tutorial-video-banner *,',
            '  .tutorial-video-banner *{',
            '    box-sizing:border-box!important;',
            '    word-wrap:break-word!important;',
            '    overflow-wrap:anywhere!important;',
            '    max-width:100%!important;',
            '  }',
            /* iframe responsive */
            '  #tutorial-video-banner iframe,',
            '  .tutorial-video-banner iframe{',
            '    width:100%!important;height:auto!important;',
            '    aspect-ratio:16/9;',
            '  }',
            /* Header kompakter */
            '  #tutorial-video-banner .tv-banner-header,',
            '  #tutorial-video-banner > div:first-child{',
            '    padding:10px 12px!important;',
            '    gap:8px!important;',
            '  }',
            /* "Nur fuer Admins"-Badge auf Mobile ausblenden — spart Platz */
            '  #tutorial-video-banner .tv-banner-header span[style*="Nur"],',
            '  #tutorial-video-banner .tv-banner-header span[style*="Admins"]{',
            '    display:none!important;',
            '  }',
            /* Toggle-Button kompakter */
            '  #tutorial-video-banner #tv-toggle-btn{',
            '    font-size:12px!important;',
            '    padding:4px 8px!important;',
            '  }',
            /* Titel + Beschreibung kleiner */
            '  #tutorial-video-banner .tv-banner-header > div:first-child > div:last-child > div:first-child{',
            '    font-size:13px!important;',
            '  }',
            '  #tutorial-video-banner .tv-banner-header > div:first-child > div:last-child > div:last-child{',
            '    font-size:11px!important;',
            '  }',
            /* iframe-Host innen weniger Padding */
            '  #tv-banner-iframe-host{',
            '    padding:0 12px 12px!important;',
            '  }',

            /* /admin/push: .pn-wrap horizontal padding auf Mobile */
            '  .pn-wrap{',
            '    padding-left:12px!important;',
            '    padding-right:12px!important;',
            '  }',
            '}',
            /* Sehr schmale Phones (<380px): Beschreibung ganz weg */
            '@media(max-width:380px){',
            '  #tutorial-video-banner .tv-banner-header > div:first-child > div:last-child > div:last-child{',
            '    display:none!important;',
            '  }',
            '  #tutorial-video-banner .tv-banner-header{',
            '    padding:8px 10px!important;',
            '  }',
            '}'
        ].join('\n');
        document.head.appendChild(s);
    }

    // ────────────────────────────────────────────────
    // Re-Inject fuer Pages die el.innerHTML komplett ersetzen
    // (insbesondere /admin/push, /admin/notifications)
    // ────────────────────────────────────────────────
    var FORCE_REINJECT_PATHS = ['/admin/push', '/admin/notifications'];

    function triggerBannerReinject() {
        var pc = document.getElementById('page-content');
        if (!pc) return;
        // Flag zuruecksetzen, damit der Observer im all-pages-patch sich neu binden kann.
        delete pc.dataset.tvObserverAttached;
        // No-op DOM-Mutation -> MutationObserver feuert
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
        setTimeout(hookRouterForPush, 1000);
        window.__atbMobileFixLoaded = '2.0';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
