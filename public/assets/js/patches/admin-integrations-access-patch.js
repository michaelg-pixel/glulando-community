/**
 * admin-integrations-access-patch.js v1.0
 * Fix: /admin/integrations war nur für SuperAdmin zugänglich (v10 Regression).
 * Registriert die Route erneut für admin-Rolle.
 */
(function(){
    var _b = setInterval(function(){
        if (typeof Router === 'undefined' || typeof PageAdminIntegrations === 'undefined') return;
        clearInterval(_b);
        Router.add('/admin/integrations', PageAdminIntegrations, { auth: true, admin: true });
    }, 100);
})();
