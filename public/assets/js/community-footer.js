/**
 * glulando — Community Legal Footer v2.0 (08.05.2026)
 *
 * NEUTRALISIERT.
 *
 * Bisher injizierte dieses Modul einen Footer mit Legal-Links unter
 * dem Community-Feed (.main-content). Das ist Doppelung zur RECHTLICHES-
 * Section in der Sidebar (sidebar-lite-patch.js v2.4) und fuehrte zu
 * einer Race-Condition mit anderen Patches, sodass die Links mal
 * sichtbar, mal verschwunden waren ("flackert nach Refresh").
 *
 * Loesung: Modul injiziert nichts mehr. Legal-Links erscheinen nur
 * EINMAL in der linken Sidebar. Public API bleibt erhalten als
 * No-Op + Cleanup, falls Drittpatches sie aufrufen.
 */
(function () {
    'use strict';

    var FOOTER_ID = 'gl-community-footer';

    function removeFooter() {
        var el = document.getElementById(FOOTER_ID);
        if (el && el.parentNode) el.parentNode.removeChild(el);
    }

    // Initial allfaellige Reste aus Browser-Cache/anderen Patches entfernen
    function init() {
        removeFooter();
        // MutationObserver gegen Re-Inject durch fremde, gecachte Skripte
        try {
            var obs = new MutationObserver(function (muts) {
                for (var i = 0; i < muts.length; i++) {
                    var added = muts[i].addedNodes;
                    for (var j = 0; j < added.length; j++) {
                        var n = added[j];
                        if (!n || n.nodeType !== 1) continue;
                        if (n.id === FOOTER_ID) {
                            if (n.parentNode) n.parentNode.removeChild(n);
                        } else if (n.querySelector) {
                            var inner = n.querySelector('#' + FOOTER_ID);
                            if (inner && inner.parentNode) inner.parentNode.removeChild(inner);
                        }
                    }
                }
            });
            obs.observe(document.body, { childList: true, subtree: true });
        } catch (e) {}
    }

    // Public API: No-Ops + Cleanup
    window.GLCommunityFooter = {
        refresh: removeFooter,
        invalidate: removeFooter,
        remove: removeFooter
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
