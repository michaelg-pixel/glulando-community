/**
 * glulando — SuperAdmin Features Sidebar Patch v1.1
 * v1.1: Defensiv gewrappt - keine Top-Level Errors mehr die App brechen
 */

(function() {
    try {
        const HREF = '/superadmin/features';
        const LABEL = 'Features';

        function injectFeaturesLink() {
            try {
                if (typeof State === 'undefined') return;
                if (!State || !State.user || State.user.role !== 'superadmin') return;
                const sidebar = document.querySelector('.sidebar-nav');
                if (!sidebar) return;
                if (sidebar.querySelector('a[href="' + HREF + '"]')) return;

                const tenantsLink = sidebar.querySelector('a[href="/superadmin/tenants"]');
                if (!tenantsLink) return;

                const ico = (typeof Icons !== 'undefined' && Icons.zap)
                    ? '<span class="icon">' + Icons.zap + '</span>'
                    : '🎛️ ';
                const cur = (typeof Router !== 'undefined' && Router.current) ? Router.current : '';
                const isActive = cur === HREF;
                const linkHtml = '<a href="' + HREF + '" data-link class="' + (isActive?'active':'') + '" data-feat-patch="1">' + ico + ' ' + LABEL + '</a>';
                tenantsLink.insertAdjacentHTML('afterend', linkHtml);
            } catch (e) {
                console.warn('[feat-sidebar] inject fehler:', e);
            }
        }

        function bootInject() {
            try {
                injectFeaturesLink();
                if (typeof MutationObserver === 'undefined') return;
                const observer = new MutationObserver(function() { injectFeaturesLink(); });
                observer.observe(document.body, { childList: true, subtree: true });
            } catch (e) {
                console.warn('[feat-sidebar] boot fehler:', e);
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bootInject);
        } else {
            setTimeout(bootInject, 500);
        }
    } catch (e) {
        console.warn('[feat-sidebar] toplevel fehler:', e);
    }
})();
