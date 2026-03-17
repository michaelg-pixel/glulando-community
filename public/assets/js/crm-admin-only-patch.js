/**
 * CRM Admin-Only Patch v1
 * Blendet SmartCRM fuer Members aus — nur Admin + SuperAdmin
 */
(function() {
    // 1) Route-Schutz: /crm nur fuer Admin+
    if (typeof Router !== 'undefined' && Router.routes['/crm']) {
        Router.routes['/crm'].admin = true;
    }

    // 2) Sidebar: CRM-Link bei Members entfernen
    const _crmPatchInterval = setInterval(() => {
        if (typeof State === 'undefined' || !State.user) return;
        const role = State.user.role;
        if (role === 'admin' || role === 'superadmin') return;

        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;

        const crmLink = sidebar.querySelector('a[href="/crm"]');
        if (crmLink) crmLink.remove();
    }, 500);

    // Aufraemen nach 10s
    setTimeout(() => clearInterval(_crmPatchInterval), 10000);
})();
