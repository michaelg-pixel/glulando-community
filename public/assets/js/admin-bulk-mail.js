    // ---- Einklinken: Render-Funktion der E-Mail-Seite patchen (deterministisch) ----
    // (v1.4) Der MutationObserver allein war nicht zuverlaessig, weil die SPA
    // den Seiteninhalt teils in einem Schritt ersetzt, den der Observer nicht
    // sauber meldet — der Tab erschien erst nach manuellem Reload.
    // Loesung: Wir umschliessen die globale Render-Funktion PageAdminEmailSettings.
    // Nach JEDEM Aufruf (egal ob SPA-Navigation oder Reload) injizieren wir den
    // Tab — sobald die Tab-Leiste im DOM ist. Observer + Intervall bleiben als
    // Sicherheitsnetz.
    function tryInject() {
        var tabs = document.getElementById('email-tabs');
        if (tabs && !tabs.querySelector('[data-tab="' + TAB_KEY + '"]')) {
            injectTab();
        }
    }

    // Mehrfach kurz nacheinander versuchen (deckt async-Renderschritte ab).
    function injectBurst() {
        tryInject();
        [60, 180, 400, 800, 1500].forEach(function (ms) { setTimeout(tryInject, ms); });
    }

    // Globale Render-Funktion patchen, sobald sie existiert.
    function patchPageFn() {
        if (typeof window.PageAdminEmailSettings !== 'function') return false;
        if (window.PageAdminEmailSettings.__bmPatched) return true;
        var orig = window.PageAdminEmailSettings;
        var wrapped = function () {
            var r = orig.apply(this, arguments);
            // Nach dem Render (auch wenn es ein Promise zurueckgibt) injizieren.
            if (r && typeof r.then === 'function') { r.then(injectBurst); }
            injectBurst();
            return r;
        };
        wrapped.__bmPatched = true;
        window.PageAdminEmailSettings = wrapped;
        return true;
    }

    // Sofort patchen versuchen; falls die Funktion noch nicht geladen ist,
    // kurz pollen bis sie da ist.
    if (!patchPageFn()) {
        var tries = 0;
        var iv = setInterval(function () {
            if (patchPageFn() || ++tries > 40) clearInterval(iv);
        }, 150);
    }

    // Sicherheitsnetz: Observer + leichter Dauer-Check.
    var obs = new MutationObserver(tryInject);
    obs.observe(document.body, { childList: true, subtree: true });
    setInterval(tryInject, 800);

    // Falls die Seite beim Laden des Skripts schon offen ist.
    tryInject();
})();
