/**
 * admin-product-catalog-sidebar.js v1.0
 * Ensures Produktkatalog link appears in sidebar for both SuperAdmin and Admin.
 * Runs AFTER sidebar-patches.js to avoid race conditions.
 */
(function() {
    const ico = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>';

    setInterval(() => {
        const sb = document.querySelector('.sidebar-nav');
        if (!sb) return;
        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        if (!isAdmin) return;
        if (sb.querySelector('a[href="/admin/product-catalog"]')) return;

        // Find anchor point — works for both SuperAdmin rebuilt sidebar and Admin patched sidebar
        const ref = sb.querySelector('a[href="/admin/agent-tools"]')
            || sb.querySelector('a[href="/admin/stripe-products"]')
            || sb.querySelector('a[href="/admin/credits"]')
            || sb.querySelector('a[href="/admin/gamification"]');
        if (!ref) return;

        const a = document.createElement('a');
        a.href = '/admin/product-catalog';
        a.setAttribute('data-link', '');
        a.innerHTML = '<span class="icon">' + ico + '</span> Produktkatalog';
        if (location.pathname.startsWith('/admin/product-catalog')) a.classList.add('active');
        ref.parentNode.insertBefore(a, ref.nextSibling);
    }, 600);
})();
