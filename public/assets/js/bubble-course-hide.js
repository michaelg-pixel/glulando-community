/**
 * bubble-course-hide.js v1.0
 * Bubble auf Kurs-Detailseiten ausblenden (eigener Kurs-Chat vorhanden)
 */
(function(){
if(typeof AgentBubble==='undefined') return;

var _origResolve2 = Router.resolve.bind(Router);
Router.resolve = async function() {
    await _origResolve2();
    var path = location.pathname;
    // Kurs-Detailseiten: /courses/123 — Bubble ausblenden
    if (path.match(/^\/courses\/\d+/)) {
        AgentBubble.destroy();
    }
};
})();
