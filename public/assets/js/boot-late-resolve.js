/**
 * boot-late-resolve.js v1.1
 * v1.1: Prueft auch #app fuer auth-page 404, wiederholter Retry
 * v1.0: Re-resolve bei 404 nach allen Scripts geladen
 */
(function(){
    function check404(){
        var pc = document.getElementById('page-content');
        var app = document.getElementById('app');
        var html = (pc ? pc.innerHTML : '') + (app ? app.innerHTML : '');
        return html.indexOf('nicht gefunden') !== -1;
    }

    if (check404() && State.token) {
        Router.resolve();
    }

    /* Fallback: nochmal nach 600ms pruefen (fuer async Boot-IIFE) */
    setTimeout(function(){
        if (check404() && State.token) {
            Router.resolve();
        }
    }, 600);
})();
