/**
 * admin-legal-mobile-fix.js v1.0
 *
 * Mobile-Anpassung fuer /admin/legal:
 *  - Tutorial-Banner: "Nur fuer Admins" + "Erklaervideo ansehen"
 *    werden gleich breit (flex:1) und kompakter
 *  - Auf <420px Phones: Texte gekuerzt ("Admin" / "Video ansehen")
 *  - "KI-Assistent"-Button im Page-Header: nicht mehr edge-to-edge,
 *    kompakter auf Mobile, eigene Zeile rechts ausgerichtet
 *
 * Globaler CSS-Scope: Tutorial-Banner-Buttons greifen ueberall (alle
 * Admin-Pages haben dieses Banner). KI-Assistent-Regel ist per ID
 * auf Legal-Page beschraenkt.
 */
(function () {
    'use strict';

    function injectCss() {
        if (document.getElementById('alm-mobile-fix-css')) return;
        var s = document.createElement('style');
        s.id = 'alm-mobile-fix-css';
        s.textContent = [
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
            /* KI-Assistent (Legal-Page-Header): kompakt, nicht voll breit */
            '  #legal-wizard-btn{',
            '    width:auto!important;',
            '    flex:0 0 auto!important;',
            '    align-self:flex-start!important;',
            '    font-size:13px!important;',
            '    padding:8px 14px!important;',
            '    margin-left:0!important;',
            '  }',
            '}',
            /* Sehr schmal: KI-Assistent noch kompakter */
            '@media(max-width:420px){',
            '  #legal-wizard-btn{',
            '    font-size:12px!important;',
            '    padding:7px 12px!important;',
            '  }',
            '}'
        ].join('\n');
        document.head.appendChild(s);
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

    function boot() {
        injectCss();
        // Initial + periodisch (Banner wird asynchron injiziert)
        shortenBannerTexts();
        var iv = setInterval(shortenBannerTexts, 800);
        // Nach 30s aufhoeren (Banner sollte laengst da sein)
        setTimeout(function () { clearInterval(iv); }, 30000);
        // Bei Resize ueber 420px: Originaltexte zurueck
        window.addEventListener('resize', function () {
            restoreOnResize();
            shortenBannerTexts();
        });
        window.__almLegalMobileFixLoaded = '1.0';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
