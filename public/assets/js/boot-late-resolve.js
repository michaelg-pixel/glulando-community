/**
 * boot-late-resolve.js v1.0
 * FIX: Race Condition — Router.resolve() laeuft bevor spaete Scripts
 * (z.B. admin-home.js) ihre Routen registriert haben.
 * Dieses Script laeuft als LETZTES und re-resolved bei 404.
 */
(function(){
    var pc = document.getElementById('page-content');
    var app = document.getElementById('app');
    var target = pc || app;
    if (!target) return;

    var shows404 = target.innerHTML.indexOf('nicht gefunden') !== -1;
    if (shows404 && State.token) {
        Router.resolve();
    }
})();
