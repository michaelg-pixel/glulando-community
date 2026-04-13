/**
 * boot-final-resolve.js v1.0
 * MUSS das LETZTE Script in scripts.json sein!
 * Re-resolved die Route falls der Boot eine 404-Seite gezeigt hat,
 * weil Routes noch nicht registriert waren (Race Condition).
 */
(function(){
    function is404(){
        var pc = document.getElementById('page-content');
        var app = document.getElementById('app');
        var html = (pc ? pc.innerHTML : '') + (app ? app.innerHTML : '');
        return html.indexOf('nicht gefunden') !== -1;
    }

    // Sofort pruefen — alle Scripts sind jetzt geladen
    if (is404() && State.token) {
        Router.resolve();
    }

    // Safety: nochmal nach window.load (alle Ressourcen fertig)
    window.addEventListener('load', function(){
        if (is404() && State.token) {
            Router.resolve();
        }
    });
})();
