/**
 * admin-tutorial-banner-mobile-fix.js v2.2
 *
 * v2.2: JS-Brute-Force statt nur CSS — wendet inline-styles per JS direkt
 *       auf das Banner an. Funktioniert unabhaengig von Klassen/Struktur.
 *       Auf Mobile (<768px):
 *         - Banner: max-width:calc(100vw - 24px), 12px margin, overflow:hidden
 *         - Erstes child-DIV (header-row): flex-direction:column, gap:8px
 *         - Play-Icon-Kreis (jedes child mit fester Pixelbreite >50px): 40px
 *         - Buttons im Banner: flex:1, kleiner padding+font
 *
 * v2.1: CSS-Versuch mit positionalen Selektoren (greift nicht zuverlaessig)
 * v2.0: Banner 12px Margin, Header kompakt
 * v1.0: Re-Inject Logik fuer /admin/push
 */
(function () {
    'use strict';

    var MOBILE_BREAK = 768;
    var STYLED = 'data-atbStyled';

    function isMobile() { return window.innerWidth <= MOBILE_BREAK; }

    function injectMobileCss() {
        if (document.getElementById('atb-mobile-css')) return;
        var s = document.createElement('style');
        s.id = 'atb-mobile-css';
        s.textContent = [
            '@media(max-width:768px){',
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
            '  #tutorial-video-banner *,',
            '  .tutorial-video-banner *{',
            '    box-sizing:border-box!important;',
            '    word-wrap:break-word!important;',
            '    overflow-wrap:anywhere!important;',
            '    max-width:100%!important;',
            '  }',
            '  #tutorial-video-banner iframe,',
            '  .tutorial-video-banner iframe{',
            '    width:100%!important;height:auto!important;aspect-ratio:16/9;',
            '  }',
            '  #tv-banner-iframe-host{padding:0 12px 12px!important;}',
            '  .pn-wrap{padding-left:12px!important;padding-right:12px!important;}',
            '}'
        ].join('\n');
        document.head.appendChild(s);
    }

    /**
     * Brute-Force per JS: setzt inline-styles direkt am Banner und
     * Strukturelementen. Unabhaengig von Klassen.
     */
    function styleBanner() {
        if (!isMobile()) {
            // Desktop: vorher gesetzte Styles zuruecknehmen
            document.querySelectorAll('#tutorial-video-banner[' + STYLED + ']').forEach(function (b) {
                clearInlineStyles(b);
            });
            return;
        }
        var banner = document.getElementById('tutorial-video-banner');
        if (!banner) return;
        if (banner.getAttribute(STYLED) === '1') return;
        banner.setAttribute(STYLED, '1');

        // 1) Banner-Container selbst
        applyStyle(banner, {
            margin: '12px',
            maxWidth: 'calc(100vw - 24px)',
            width: 'auto',
            boxSizing: 'border-box',
            borderRadius: '10px',
            overflow: 'hidden'
        });

        // 2) Header-Row (erster direkter Child-DIV) → column layout
        var header = banner.querySelector(':scope > div');
        if (header) {
            applyStyle(header, {
                display: 'flex',
                flexDirection: 'column',
                alignItems: 'stretch',
                gap: '10px',
                padding: '12px',
                maxWidth: '100%'
            });
        }

        // 3) Play-Icon: jedes direkte Kind mit width/height >=50px shrinken
        if (header) {
            var directKids = header.querySelectorAll(':scope > *');
            directKids.forEach(function (k) {
                var r = k.getBoundingClientRect();
                // Play-Icon-Kreis erkennen: ~quadratisch und gross
                if (r.width >= 50 && r.height >= 50 && Math.abs(r.width - r.height) < 20) {
                    applyStyle(k, {
                        width: '40px',
                        height: '40px',
                        minWidth: '40px',
                        minHeight: '40px',
                        maxWidth: '40px',
                        flex: '0 0 40px',
                        alignSelf: 'flex-start'
                    });
                    // SVG/Icon innen
                    var inner = k.querySelector('svg, img');
                    if (inner) applyStyle(inner, { width: '18px', height: '18px' });
                }
            });
        }

        // 4) Buttons im Banner: flex:1, kompakt
        banner.querySelectorAll('button').forEach(function (btn) {
            applyStyle(btn, {
                flex: '1 1 0',
                minWidth: '0',
                whiteSpace: 'nowrap',
                overflow: 'hidden',
                textOverflow: 'ellipsis',
                fontSize: '12px',
                padding: '8px 10px'
            });
        });

        // 5) Button-Rows → flex mit gap
        banner.querySelectorAll(':scope > div > div').forEach(function (div) {
            var btns = div.querySelectorAll(':scope > button');
            if (btns.length >= 2) {
                applyStyle(div, {
                    display: 'flex',
                    gap: '8px',
                    width: '100%',
                    flexWrap: 'wrap'
                });
            }
        });

        // 6) "Nur fuer Admins"-Badge ausblenden (Text-Check)
        banner.querySelectorAll('span').forEach(function (s) {
            var t = (s.textContent || '').trim();
            if (/Nur f[uü]r Admins/i.test(t) || /^Admins?$/i.test(t)) {
                s.style.display = 'none';
            }
        });
    }

    function applyStyle(el, styles) {
        Object.keys(styles).forEach(function (k) {
            try { el.style.setProperty(camelToKebab(k), styles[k], 'important'); }
            catch (e) { el.style[k] = styles[k]; }
        });
    }

    function camelToKebab(s) {
        return s.replace(/[A-Z]/g, function (m) { return '-' + m.toLowerCase(); });
    }

    function clearInlineStyles(banner) {
        banner.removeAttribute(STYLED);
        // Lassen wir die inline-styles drin, da sie nur auf Mobile aktiv sind
        // (Desktop hat eigene Layouts vom Banner-Code).
    }

    // Watch loop: Banner kann nach Page-Wechsel re-injected werden
    function watchBanner() {
        styleBanner();
        var observer = new MutationObserver(function () {
            // Debounce
            clearTimeout(window.__atbStyleDebounce);
            window.__atbStyleDebounce = setTimeout(styleBanner, 100);
        });
        observer.observe(document.body, { childList: true, subtree: true });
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
            // Bei jeder Route neu stylen (Banner kann re-injected sein)
            [200, 800, 2000].forEach(function (d) {
                setTimeout(function () {
                    var b = document.getElementById('tutorial-video-banner');
                    if (b) b.removeAttribute(STYLED);
                    styleBanner();
                }, d);
            });
        };
    }

    function boot() {
        injectMobileCss();
        watchBanner();
        setTimeout(hookRouterForPush, 1000);
        // Bei Resize neu evaluieren
        window.addEventListener('resize', function () {
            var b = document.getElementById('tutorial-video-banner');
            if (b) b.removeAttribute(STYLED);
            styleBanner();
        });
        window.__atbMobileFixLoaded = '2.2';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
