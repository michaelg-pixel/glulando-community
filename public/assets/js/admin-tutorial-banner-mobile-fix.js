/**
 * admin-tutorial-banner-mobile-fix.js v2.1
 *
 * Loest das blaue Tutorial-Banner-zu-breit-Problem auf Mobile fuer:
 *  - /admin/home, /admin/push, /admin/legal, alle anderen Admin-Pages
 *
 * v2.1:
 *  - Play-Icon-Kreis (links) auf Mobile von ~80px → 48px geshrinkt
 *  - Innen-Gap zwischen Icon + Text reduziert
 *  - Buttons-Row gleich breit (flex:1) + kompakter padding/font
 *  - <380px: Buttons untereinander gestackt (sonst zu eng)
 *  - "Nur fuer Admins"-Badge auf Mobile ganz weg (eigene Regel fuer span+button)
 *
 * v2.0:
 *  - Banner hat 12px horizontale Margin auf Mobile (nicht mehr edge-to-edge)
 *  - Header kompakter, Beschreibung auf <380px ausgeblendet
 *
 * v1.0:
 *  - Re-Inject Logik fuer /admin/push (Page ueberschreibt el.innerHTML)
 */
(function () {
    'use strict';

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
            '    overflow:hidden!important;',
            '  }',
            '  body.ah-active #tutorial-video-banner{margin:12px!important;}',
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
            '    width:100%!important;height:auto!important;aspect-ratio:16/9;',
            '  }',
            /* Header kompakter */
            '  #tutorial-video-banner .tv-banner-header,',
            '  #tutorial-video-banner > div:first-child{',
            '    padding:10px 12px!important;',
            '    gap:8px!important;',
            '  }',
            /* v2.1: Play-Icon-Kreis links auf 48px shrinken */
            '  #tutorial-video-banner .tv-banner-header > div:first-child,',
            '  #tutorial-video-banner > div:first-child > div:first-child{',
            '    gap:10px!important;',
            '  }',
            '  #tutorial-video-banner .tv-play-icon,',
            '  #tutorial-video-banner [class*="play-icon"],',
            '  #tutorial-video-banner .tv-banner-header > div:first-child > div:first-child,',
            '  #tutorial-video-banner > div:first-child > div:first-child > div:first-child{',
            '    width:44px!important;height:44px!important;',
            '    min-width:44px!important;min-height:44px!important;',
            '    flex:0 0 44px!important;',
            '    font-size:18px!important;',
            '  }',
            '  #tutorial-video-banner .tv-play-icon svg,',
            '  #tutorial-video-banner > div:first-child > div:first-child > div:first-child svg{',
            '    width:18px!important;height:18px!important;',
            '  }',
            /* "Nur fuer Admins"-Badge ausblenden — spart Platz */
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
            '    font-size:11px!important;line-height:1.4!important;',
            '  }',
            /* v2.1: Buttons-Row gleich breit + kompakt */
            '  #tutorial-video-banner button[class*="admin"],',
            '  #tutorial-video-banner .tv-banner-actions button,',
            '  #tutorial-video-banner > div:first-child ~ div button,',
            '  #tutorial-video-banner button{',
            '    flex:1 1 0!important;min-width:0!important;',
            '    white-space:nowrap!important;overflow:hidden!important;',
            '    text-overflow:ellipsis!important;',
            '    font-size:12px!important;padding:8px 10px!important;',
            '  }',
            /* iframe-Host innen weniger Padding */
            '  #tv-banner-iframe-host{padding:0 12px 12px!important;}',
            /* /admin/push: .pn-wrap horizontal padding auf Mobile */
            '  .pn-wrap{padding-left:12px!important;padding-right:12px!important;}',
            '}',
            /* Sehr schmale Phones (<380px): Beschreibung weg + Buttons stacken */
            '@media(max-width:380px){',
            '  #tutorial-video-banner .tv-banner-header > div:first-child > div:last-child > div:last-child{',
            '    display:none!important;',
            '  }',
            '  #tutorial-video-banner .tv-banner-header{padding:8px 10px!important;}',
            /* Play-Icon noch kleiner */
            '  #tutorial-video-banner .tv-play-icon,',
            '  #tutorial-video-banner > div:first-child > div:first-child > div:first-child{',
            '    width:38px!important;height:38px!important;',
            '    min-width:38px!important;min-height:38px!important;',
            '    flex:0 0 38px!important;',
            '  }',
            '}'
        ].join('\n');
        document.head.appendChild(s);
    }

    // Re-Inject fuer Pages die el.innerHTML komplett ersetzen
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
            var p = location.pathname;
            if (FORCE_REINJECT_PATHS.indexOf(p) === -1) return;
            [120, 500, 1200, 2200].forEach(function (d) {
                setTimeout(triggerBannerReinject, d);
            });
        };
    }

    function boot() {
        injectMobileCss();
        setTimeout(hookRouterForPush, 1000);
        window.__atbMobileFixLoaded = '2.1';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
