/**
 * glulando — Admin Home (Chat-First) v1.1
 * v1.1: Patch BubbleAgent.isHomePage to include /admin/home
 * v1.0: Route registration
 * Route: /admin/home — KI-Bubble as full-page chat
 */
(function() {
    if (typeof Router === 'undefined') return;

    // Register route BEFORE boot resolves
    Router.add('/admin/home', async function(params, el) {
        Layout.setTitle('KI-Home');
        // BubbleAgent.renderHome() will fill #page-content automatically
        // We just need to make sure checkRoute sees this as a "home page"
    }, { auth: true, admin: true });

    // Patch BubbleAgent.isHomePage to include /admin/home
    var _patchInterval = setInterval(function() {
        if (typeof BubbleAgent === 'undefined') return;
        clearInterval(_patchInterval);

        var _origIsHome = BubbleAgent.isHomePage.bind(BubbleAgent);
        BubbleAgent.isHomePage = function() {
            if (location.pathname === '/admin/home') return true;
            return _origIsHome();
        };

        // If we're already on /admin/home, trigger re-render
        if (location.pathname === '/admin/home' && BubbleAgent.initialized) {
            BubbleAgent.renderHome();
        }
    }, 50);
})();
