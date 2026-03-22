/**
 * glulando — Admin Home (Chat-First) v1.2
 * v1.2: Handler calls BubbleAgent.renderHome() directly — no hook dependency
 * v1.1: Patch isHomePage
 * Route: /admin/home — KI-Bubble as full-page chat
 */
(function() {
    if (typeof Router === 'undefined') return;

    Router.add('/admin/home', async function(params, el) {
        Layout.setTitle('KI-Home');
        // Direct render — don't rely on checkRoute hook timing
        if (typeof BubbleAgent !== 'undefined') {
            if (!BubbleAgent.initialized) {
                await BubbleAgent.loadCoach();
                BubbleAgent.initialized = true;
            }
            // Remove feature-wrap if exists (from previous page)
            document.getElementById('ba-feature-wrap')?.remove();
            BubbleAgent.panelOpen = false;
            BubbleAgent.renderHome();
        }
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

        // If we're already on /admin/home on first load, trigger render
        if (location.pathname === '/admin/home' && BubbleAgent.initialized) {
            BubbleAgent.renderHome();
        }
    }, 50);
})();
