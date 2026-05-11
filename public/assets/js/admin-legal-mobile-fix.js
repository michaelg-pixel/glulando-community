/**
 * admin-legal-mobile-fix.js v1.1
 *
 * Mobile-Anpassung fuer /admin/legal:
 *  - Tutorial-Banner-Buttons gleich breit, kompakter
 *  - KI-Assistent-Button: nicht edge-to-edge, kompakt
 *  - Page-Title (h1) kompakter auf Mobile
 *  - Erklaerungs-Card (Verantwortlicher-Hinweis): word-wrap + overflow fix
 *    → behebt rechts-abgeschnittenen Text
 *  - Legal-Cards-Grid: 1fr auf <480px (statt minmax(280px,1fr))
 *  - Disclaimer-Texte: overflow-wrap:anywhere
 *  - Cards-Container: padding nach links/rechts
 *
 * Scope: NUR aktiv auf Pfad /admin/legal (per body-Attribut + JS-Check).
 */
(function () {
    'use strict';

    function isLegalPage() {
        return location.pathname === '/admin/legal' ||
               location.pathname.indexOf('/admin/legal') === 0;
    }

    function injectCss() {
        if (document.getElementById('alm-mobile-fix-css')) return;
        var s = document.createElement('style');
        s.id = 'alm-mobile-fix-css';
        s.textContent = [
            /* ===== Allgemeines Mobile (<=768px) ===== */
            '@media(max-width:768px){',
            /* Tutorial-Banner: Buttons-Row gleich breit */
            '  #tutorial-video-banner button,',
            '  .tutorial-video-banner button{',
            '    flex:1 1 0!important;',
            '    min-width:0!important;',
            '    white-space:nowrap!important;',
            '    overflow:hidden!important;',
            '    text-overflow:ellipsis!important;',
            '    font-size:12px!important;',
            '    padding:7px 10px!important;',
            '  }',
            /* KI-Assistent-Button: kompakt, eigene Zeile rechts */
            '  body[data-page="legal"] #legal-wizard-btn,',
            '  #legal-wizard-btn{',
            '    width:auto!important;',
            '    flex:0 0 auto!important;',
            '    align-self:flex-start!important;',
            '    font-size:13px!important;',
            '    padding:8px 14px!important;',
            '    margin-left:0!important;',
            '  }',
            /* Page-Header: Title + KI-Button kompakt anordnen */
            '  body[data-page="legal"] .page-title,',
            '  body[data-page="legal"] h1.page-title{',
            '    font-size:22px!important;',
            '    line-height:1.25!important;',
            '    margin:0!important;',
            '  }',
            /* Erklaerungs-Card (Verantwortlicher-Hinweis): overflow fix */
            '  body[data-page="legal"] .card,',
            '  body[data-page="legal"] .card .card-body{',
            '    max-width:100%!important;',
            '    box-sizing:border-box!important;',
            '    overflow-wrap:anywhere!important;',
            '    word-wrap:break-word!important;',
            '    word-break:break-word!important;',
            '  }',
            '  body[data-page="legal"] .card .card-body{',
            '    padding:14px 14px!important;',
            '    font-size:13px!important;',
            '    line-height:1.55!important;',
            '  }',
            /* Legal-Cards-Grid: 1 Spalte auf Mobile statt minmax(280px,1fr) */
            '  body[data-page="legal"] #legal-cards{',
            '    grid-template-columns:1fr!important;',
            '    gap:12px!important;',
            '    margin-bottom:18px!important;',
            '  }',
            /* Legal-Cards: inner buttons row breakpoints */
            '  body[data-page="legal"] #legal-cards .card .flex.gap-2{',
            '    flex-wrap:wrap!important;',
            '  }',
            '  body[data-page="legal"] #legal-cards .edit-legal{',
            '    flex:1 1 100%!important;',
            '    min-width:0!important;',
            '  }',
            /* Page-Content Padding (verhindert edge-to-edge) */
            '  body[data-page="legal"] #page-content{',
            '    padding-left:12px!important;',
            '    padding-right:12px!important;',
            '    overflow-x:hidden!important;',
            '  }',
            /* Tabellen-Wrap nicht ueberlaufen lassen */
            '  body[data-page="legal"] .table-wrap{',
            '    overflow-x:auto!important;',
            '    -webkit-overflow-scrolling:touch;',
            '  }',
            '}',
            /* ===== Sehr schmal (<=420px) ===== */
            '@media(max-width:420px){',
            '  #legal-wizard-btn{',
            '    font-size:12px!important;',
            '    padding:7px 12px!important;',
            '  }',
            '  body[data-page="legal"] .page-title{',
            '    font-size:20px!important;',
            '  }',
            '  body[data-page="legal"] .card .card-body{',
            '    font-size:12.5px!important;',
            '    padding:12px!important;',
            '  }',
            '}'
        ].join('\n');
        document.head.appendChild(s);
    }

    /**
     * Markiert body mit data-page="legal" wenn auf Legal-Page.
     * So greifen die CSS-Regeln scoped, nicht global.
     */
    function markBody() {
        if (isLegalPage()) {
            document.body.setAttribute('data-page', 'legal');
        } else if (document.body.getAttribute('data-page') === 'legal') {
            document.body.removeAttribute('data-page');
        }
    }

    /**
     * Auf <420px Phones Banner-Button-Texte kuerzen.
     * Wird periodisch geprueft, da Banner asynchron injiziert werden kann.
     */
    function shortenBannerTexts() {
        if (window.innerWidth > 420) return;
        var banner = document.getElementById('tutorial-video-banner');
        if (!banner) return;
        var btns = banner.querySelectorAll('button');
        btns.forEach(function (b) {
            if (b.dataset.almShortened === '1') return;
            var t = (b.textContent || '').trim();
            // "Nur fuer Admins" -> "Admin"
            if (t.indexOf('Nur f') !== -1 && t.indexOf('Admins') !== -1) {
                b.dataset.almOrig = b.innerHTML;
                b.innerHTML = '\u{1F512} Admin';
                b.dataset.almShortened = '1';
                return;
            }
            // "Erklaervideo ansehen" -> "Video ansehen"
            if (t.indexOf('rvideo') !== -1 || t.indexOf('Erkl') !== -1) {
                b.dataset.almOrig = b.innerHTML;
                var prefix = (t.charAt(0) === '\u25BC') ? '\u25BC ' :
                             (t.charAt(0) === '\u25B6') ? '\u25B6 ' : '';
                b.innerHTML = prefix + 'Video ansehen';
                b.dataset.almShortened = '1';
            }
        });
    }

    /**
     * Bei Resize: ggf. Originaltexte wiederherstellen wenn jetzt >420px
     */
    function restoreOnResize() {
        if (window.innerWidth <= 420) return;
        var banner = document.getElementById('tutorial-video-banner');
        if (!banner) return;
        banner.querySelectorAll('button[data-alm-shortened="1"]').forEach(function (b) {
            if (b.dataset.almOrig) {
                b.innerHTML = b.dataset.almOrig;
                delete b.dataset.almShortened;
                delete b.dataset.almOrig;
            }
        });
    }

    /**
     * Hook in Router um body-Markierung bei jedem Route-Wechsel zu aktualisieren.
     */
    function hookRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(hookRouter, 300);
            return;
        }
        if (Router._almLegalHooked) return;
        Router._almLegalHooked = true;
        var base = Router.resolve.bind(Router);
        Router.resolve = async function () {
            await base();
            markBody();
            // Nach Route-Wechsel: Card-Inhalte ggf. neu rendern → re-check
            setTimeout(markBody, 200);
            setTimeout(shortenBannerTexts, 400);
        };
    }

    function boot() {
        injectCss();
        markBody();
        // Initial + periodisch (Banner wird asynchron injiziert)
        shortenBannerTexts();
        var iv = setInterval(function () {
            markBody();
            shortenBannerTexts();
        }, 800);
        // Nach 30s aufhoeren
        setTimeout(function () { clearInterval(iv); }, 30000);
        // Bei Resize: Originaltexte zurueck / neu shorten
        window.addEventListener('resize', function () {
            restoreOnResize();
            shortenBannerTexts();
        });
        // Router-Hook fuer SPA-Navigation
        setTimeout(hookRouter, 800);
        window.__almLegalMobileFixLoaded = '1.1';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
