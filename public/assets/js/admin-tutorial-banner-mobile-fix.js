/**
 * admin-tutorial-banner-mobile-fix.js v2.4
 *
 * v2.4: FIX Mobile-Aufklappen zeigt kein Video
 *   - v2.3 setzte iframe auf height:auto + aspect-ratio:16/9 !important
 *     -> iframe ist absolut positioniert in 16:9-padding-bottom-Wrapper
 *     -> height:auto kollabierte iframe auf intrinsic 0
 *     -> Video unsichtbar, Banner-Inhalt leer
 *   - Jetzt: iframe behaelt position:absolute;width:100%;height:100%
 *   - 16:9-Wrapper-Div (#tv-banner-iframe-host > div) explizit abgesichert
 *   - Sicherheits-Reflow nach Toggle (force re-measure scrollHeight)
 *
 * v2.3: Page-Level overflow-x:hidden, Banner-Container Mobile-sicher
 * v2.2: JS brute-force (zu aggressiv)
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
            /* ── Page-Level: kein horizontaler Scroll ── */
            '@media(max-width:768px){',
            '  html,body{overflow-x:hidden!important;max-width:100vw!important;}',
            '  .main-content,#page-content,.page-content{',
            '    max-width:100vw!important;overflow-x:hidden!important;box-sizing:border-box!important;',
            '  }',
            '  .topbar{max-width:100vw!important;overflow:hidden!important;box-sizing:border-box!important;}',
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
            /* Banner-Inner: Wrap + Box-Sizing - aber NICHT iframe-Wrapper-Div anfassen */
            '  #tutorial-video-banner .tv-banner-header,',
            '  #tutorial-video-banner .tv-banner-header *{',
            '    box-sizing:border-box!important;',
            '    word-wrap:break-word!important;',
            '    overflow-wrap:anywhere!important;',
            '  }',
            /* Header-Row: flex-wrap erlauben */
            '  #tutorial-video-banner .tv-banner-header{',
            '    flex-wrap:wrap!important;',
            '    gap:10px!important;',
            '    padding:12px!important;',
            '    max-width:100%!important;',
            '  }',
            /* Play-Icon shrinken */
            '  #tutorial-video-banner .tv-banner-header > div:first-child > div:first-child{',
            '    width:42px!important;height:42px!important;',
            '    min-width:42px!important;min-height:42px!important;',
            '    max-width:42px!important;max-height:42px!important;',
            '    flex:0 0 42px!important;font-size:16px!important;',
            '  }',
            /* Buttons im Banner kompakt */
            '  #tutorial-video-banner .tv-banner-header span{',
            '    white-space:nowrap!important;',
            '    overflow:hidden!important;',
            '    text-overflow:ellipsis!important;',
            '  }',
            /* ── KRITISCH: Iframe-Wrapper voll responsive ── */
            '  #tv-banner-video-wrap{',
            '    max-width:100%!important;',
            '    width:100%!important;',
            '    box-sizing:border-box!important;',
            '  }',
            '  #tv-banner-iframe-host{',
            '    padding:0 12px 12px!important;',
            '    width:100%!important;',
            '    max-width:100%!important;',
            '    box-sizing:border-box!important;',
            '  }',
            /* 16:9-Aspect-Ratio-Wrapper-Div (direktes Child von iframe-host) */
            '  #tv-banner-iframe-host > div{',
            '    position:relative!important;',
            '    padding-bottom:56.25%!important;',
            '    height:0!important;',
            '    width:100%!important;',
            '    max-width:100%!important;',
            '    overflow:hidden!important;',
            '    border-radius:8px!important;',
            '    background:#000!important;',
            '    box-sizing:border-box!important;',
            '  }',
            /* iframe MUSS absolut positioniert + 100% fuellen (override v2.3 bug) */
            '  #tutorial-video-banner iframe,',
            '  #tv-banner-iframe-host iframe{',
            '    position:absolute!important;',
            '    top:0!important;left:0!important;',
            '    width:100%!important;',
            '    height:100%!important;',
            '    aspect-ratio:auto!important;',
            '    border:0!important;',
            '    max-width:100%!important;',
            '  }',
            /* /admin/push: pn-wrap */
            '  .pn-wrap{padding-left:12px!important;padding-right:12px!important;}',
            '}',
            /* <380px: Play-Icon noch kleiner */
            '@media(max-width:380px){',
            '  #tutorial-video-banner .tv-banner-header > div:first-child > div:first-child{',
            '    width:36px!important;height:36px!important;',
            '    min-width:36px!important;min-height:36px!important;',
            '    max-width:36px!important;max-height:36px!important;',
            '    flex:0 0 36px!important;',
            '  }',
            '  #tutorial-video-banner .tv-banner-header{padding:10px!important;gap:8px!important;}',
            '  #tv-banner-iframe-host{padding:0 10px 10px!important;}',
            '}'
        ].join('\n');
        document.head.appendChild(s);
    }

    /* Sicherheits-Reflow: bei Toggle-Klick scrollHeight neu messen
       (falls iframe gerade erst injiziert wurde). */
    function attachToggleSafeguard() {
        document.addEventListener('click', function (e) {
            var header = e.target.closest('#tutorial-video-banner .tv-banner-header');
            if (!header) return;
            var wrap = document.getElementById('tv-banner-video-wrap');
            if (!wrap) return;
            /* Nach 50ms / 200ms / 500ms erneut die korrekte Hoehe setzen,
               falls iframe erst nach Reflow seine Hoehe bekommt. */
            [50, 200, 500].forEach(function (delay) {
                setTimeout(function () {
                    /* Nur wenn Banner offen (height != 0) */
                    var h = wrap.style.height;
                    if (h === '0' || h === '0px' || h === '') return;
                    /* Auf 'auto' setzen damit Inhalt frei flowt */
                    wrap.style.height = 'auto';
                }, delay);
            });
        }, true);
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
        attachToggleSafeguard();
        setTimeout(hookRouterForPush, 1000);
        window.__atbMobileFixLoaded = '2.4';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
