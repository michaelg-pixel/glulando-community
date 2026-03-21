/**
 * boot-stubs.js v1.0
 * Sichere No-Op Stubs fuer Funktionen, die in spaeter ladenden Scripts definiert werden.
 * Verhindert ReferenceError wenn Boot-IIFE vor allen Scripts resolved (Mobile Chrome).
 * Wird von den echten Implementierungen ueberschrieben sobald geladen.
 */
if (typeof initAdminTutorialBanner === 'undefined') {
    window.initAdminTutorialBanner = async function() {};
}

// Re-resolve Mechanismus: Wenn die Seite mit Stubs gerendert wurde,
// nach Script-Laden erneut rendern fuer volle Funktionalitaet
(function() {
    var _stubsUsed = false;
    var _origBanner = window.initAdminTutorialBanner;

    // Markiere wenn der Stub benutzt wurde
    window.initAdminTutorialBanner = async function(container) {
        if (typeof _origBanner.__real === 'undefined') {
            _stubsUsed = true;
            return;
        }
        return _origBanner(container);
    };

    // Pruefe periodisch ob echte Funktion geladen + re-rendere Banner
    var checks = 0;
    var timer = setInterval(function() {
        checks++;
        if (checks > 40) { clearInterval(timer); return; } // max 4s warten
        // Wenn initAdminTutorialBanner ueberschrieben wurde (nicht mehr unser Stub)
        if (_stubsUsed && typeof window._realInitAdminTutorialBanner === 'function') {
            clearInterval(timer);
            var banner = document.getElementById('tutorial-video-banner');
            if (!banner) {
                var content = document.getElementById('page-content');
                if (content && location.pathname.startsWith('/admin')) {
                    window._realInitAdminTutorialBanner(content);
                }
            }
        }
    }, 100);
})();
