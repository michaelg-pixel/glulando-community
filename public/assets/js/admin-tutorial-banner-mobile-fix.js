/**
 * admin-tutorial-banner-mobile-fix.js v2.3
 *
 * v2.3: KOMPLETT NEU GEDACHT
 *   - Page-Level overflow-x:hidden auf html/body/main-content/page-content
 *     → kein horizontaler Scroll mehr, Logout-Button wieder sichtbar
 *   - Banner: alles per CSS, max-width via 100% vom Container (statt 100vw)
 *   - Header-Row: flex-wrap auf Mobile, Play-Icon via Attribut-Selektor klein
 *   - Buttons: alle button-Elemente im Banner kompakt
 *   - JS-DOM-Manipulation aus v2.2 entfernt (war Ursache fuer Layout-Bruch)
 *
 * v2.2: JS brute-force (zu aggressiv, hat Topbar-Layout gebrochen)
 * v2.0: 12px Margin Banner
 */
(function () {
    'use strict';

    function injectMobileCss() {
        if (document.getElementById('atb-mobile-css')) {
            document.getElementById('atb-mobile-css').remove();
        }
        var s = document.createElement('style');
        s.id = 'atb-mobile-css';
        s.textContent = [
            /* ── Page-Level: kein horizontaler Scroll auf Mobile ── */
            '@media(max-width:768px){',
            '  html,body{',
            '    overflow-x:hidden!important;',
            '    max-width:100vw!important;',
            '  }',
            '  .main-content,#page-content,.page-content{',
            '    max-width:100vw!important;',
            '    overflow-x:hidden!important;',
            '    box-sizing:border-box!important;',
            '  }',
            /* Topbar darf nicht ueber Viewport hinaus */
            '  .topbar{',
            '    max-width:100vw!important;',
            '    overflow:hidden!important;',
            '    box-sizing:border-box!important;',
            '  }',
            /* ── Tutorial-Banner: Container ── */
            '  #tutorial-video-banner,',
            '  [id$="tutorial-banner"],',
            '  .tutorial-video-banner,',
            '  .admin-tutorial-banner{',
            '    margin:12px!important;',
            '    max-width:calc(100% - 24px)!important;',
            '    width:auto!important;',
            '    box-sizing:border-box!important;',
            '    border-radius:10px!important;',
            '    overflow:hidden!important;',
            '  }',
            /* Banner-Inner: nichts darf rausragen */
            '  #tutorial-video-banner *,',
            '  .tutorial-video-banner *{',
            '    box-sizing:border-box!important;',
            '    max-width:100%!important;',
            '    word-wrap:break-word!important;',
            '    overflow-wrap:anywhere!important;',
            '  }',
            /* Direct-Child-Row: flex-wrap erlauben */
            '  #tutorial-video-banner > div,',
            '  .tutorial-video-banner > div{',
            '    flex-wrap:wrap!important;',
            '    gap:10px!important;',
            '    padding:12px!important;',
            '    max-width:100%!important;',
            '  }',
            /* Play-Icon shrinken (mehrere Selektor-Fallbacks) */
            '  #tutorial-video-banner [class*="play"],',
            '  #tutorial-video-banner [class*="Play"],',
            '  #tutorial-video-banner [class*="icon"],',
            '  #tutorial-video-banner [aria-label*="Play"],',
            '  #tutorial-video-banner > div > div:first-child,',
            '  #tutorial-video-banner > div > button:first-child{',
            '    width:42px!important;',
            '    height:42px!important;',
            '    min-width:42px!important;',
            '    min-height:42px!important;',
            '    max-width:42px!important;',
            '    max-height:42px!important;',
            '    flex:0 0 42px!important;',
            '    font-size:16px!important;',
            '  }',
            /* SVG/IMG im Play-Icon */
            '  #tutorial-video-banner > div > div:first-child svg,',
            '  #tutorial-video-banner > div > div:first-child img{',
            '    width:18px!important;height:18px!important;',
            '  }',
            /* Buttons im Banner kompakt */
            '  #tutorial-video-banner button{',
            '    flex:1 1 0!important;',
            '    min-width:0!important;',
            '    white-space:nowrap!important;',
            '    overflow:hidden!important;',
            '    text-overflow:ellipsis!important;',
            '    font-size:12px!important;',
            '    padding:8px 10px!important;',
            '  }',
            /* iframe responsive */
            '  #tutorial-video-banner iframe{',
            '    width:100%!important;height:auto!important;aspect-ratio:16/9;',
            '  }',
            '  #tv-banner-iframe-host{padding:0 12px 12px!important;}',
            /* /admin/push: pn-wrap */
            '  .pn-wrap{padding-left:12px!important;padding-right:12px!important;}',
            '}',
            /* <380px: Play-Icon noch kleiner */
            '@media(max-width:380px){',
            '  #tutorial-video-banner > div > div:first-child,',
            '  #tutorial-video-banner [class*="play"]{',
            '    width:36px!important;height:36px!important;',
            '    min-width:36px!important;min-height:36px!important;',
            '    max-width:36px!important;max-height:36px!important;',
            '    flex:0 0 36px!important;',
            '  }',
            '  #tutorial-video-banner > div{padding:10px!important;gap:8px!important;}',
            '  #tutorial-video-banner button{font-size:11px!important;padding:7px 8px!important;}',
            '}'
        ].join('\n');
        document.head.appendChild(s);
    }

    /* Re-Inject fuer /admin/push, /admin/notifications */
    var FORCE_REINJECT_PATHS = ['/admin/push', '/admin/notifications'];

    function triggerBannerReinject() {
        var pc = document.getElementById('page-content');
        if (!pc) return;
        delete pc.dataset.tvObserverAttached;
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
            if (FORCE_REINJECT_PATHS.indexOf(location.pathname) === -1) return;
            [120, 500, 1200, 2200].forEach(function (d) {
                setTimeout(triggerBannerReinject, d);
            });
        };
    }

    function boot() {
        injectMobileCss();
        setTimeout(hookRouterForPush, 1000);
        window.__atbMobileFixLoaded = '2.3';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
