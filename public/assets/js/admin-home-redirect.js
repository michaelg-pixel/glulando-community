/**
 * admin-home-redirect.js v1.0
 * Redirects /admin → /admin/home for admin users
 * Patches Router.homeForRole() to return /admin/home
 */
(function(){
    // 1) Patch homeForRole — admin lands on /admin/home
    const origHome = Router.homeForRole.bind(Router);
    Router.homeForRole = function(){
        if(State.user?.role === 'admin') return '/admin/home';
        // superadmin keeps /superadmin
        return origHome();
    };

    // 2) Route /admin → redirect to /admin/home
    Router.add('/admin', async function(){
        Router.navigate('/admin/home', true);
    }, { auth: true, admin: true });
})();
