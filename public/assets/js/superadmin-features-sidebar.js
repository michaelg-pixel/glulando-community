/**
 * glulando — SuperAdmin Features Sidebar Patch v1.0
 *
 * Fuegt den "Features"-Eintrag in die SuperAdmin-Sidebar ein.
 * Funktioniert durch DOM-Observation — modifiziert Sidebar nachtraeglich,
 * ohne an app.js zu ruehren.
 */

(function() {
    const HREF = '/superadmin/features';
    const LABEL = 'Features';

    function injectFeaturesLink() {
        if (State?.user?.role !== 'superadmin') return;
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        if (sidebar.querySelector(`a[href="${HREF}"]`)) return;

        const tenantsLink = sidebar.querySelector('a[href="/superadmin/tenants"]');
        if (!tenantsLink) return;

        const ico = (typeof Icons !== 'undefined' && Icons.zap)
            ? `<span class="icon">${Icons.zap}</span>`
            : '🎛️ ';
        const cur = Router?.current || '';
        const isActive = cur === HREF;
        const linkHtml = `<a href="${HREF}" data-link class="${isActive?'active':''}" data-feat-patch="1">${ico} ${LABEL}</a>`;
        tenantsLink.insertAdjacentHTML('afterend', linkHtml);
    }

    function bootInject() {
        injectFeaturesLink();
        const observer = new MutationObserver(() => injectFeaturesLink());
        observer.observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootInject);
    } else {
        setTimeout(bootInject, 500);
    }
})();
