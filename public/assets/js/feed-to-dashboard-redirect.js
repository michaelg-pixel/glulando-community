/**
 * feed-to-dashboard-redirect.js v1.0
 * /feed leitet auf /dashboard weiter — die echte Community mit Kommentaren.
 * PageFeed (app.js) rendert nur ein Skeleton ohne WaContent/Kommentar-Logik.
 */
(function(){
    if (typeof Router === 'undefined') return;
    Router.add('/feed', function() {
        Router.navigate('/dashboard', true);
    }, { auth: true });
})();
