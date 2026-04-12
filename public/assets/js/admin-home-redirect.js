/**
 * admin-home-redirect.js v1.1
 * Redirects /admin → /admin/home for admin AND superadmin users
 * SuperAdmin-Dashboard bleibt ueber Sidebar erreichbar
 */
(function(){
    // 1) Patch homeForRole — admin + superadmin landen auf /admin/home
    const origHome = Router.homeForRole.bind(Router);
    Router.homeForRole = function(){
        if(State.user?.role === 'superadmin') return '/admin/home';
        if(State.user?.role === 'admin') return '/admin/home';
        return origHome();
    };

    // 2) Route /admin → redirect to /admin/home
    Router.add('/admin', async function(){
        Router.navigate('/admin/home', true);
    }, { auth: true, admin: true });
})();
