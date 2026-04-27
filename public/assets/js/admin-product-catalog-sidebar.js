/**
 * admin-product-catalog-sidebar.js v1.1
 * v1.1: Robusterer Fallback — haengt am Ende der Sidebar an wenn kein
 *        Anker-Link gefunden wird (Admin-Sidebars variieren stark).
 * v1.0: Ensures Produktkatalog link appears in sidebar.
 */
(function() {
    const ico = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>';

    function buildLink() {
        const a = document.createElement('a');
        a.href = '/admin/product-catalog';
        a.setAttribute('data-link', '');
        a.innerHTML = '<span class="icon">' + ico + '</span> Produktkatalog';
        if (location.pathname.startsWith('/admin/product-catalog')) a.classList.add('active');
        return a;
    }

    setInterval(() => {
        const sb = document.querySelector('.sidebar-nav');
        if (!sb) return;
        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        if (!isAdmin) return;
        if (sb.querySelector('a[href="/admin/product-catalog"]')) return;

        // Bevorzugt: nach einem dieser Anker einsetzen
        const ref = sb.querySelector('a[href="/admin/agent-tools"]')
            || sb.querySelector('a[href="/admin/stripe-products"]')
            || sb.querySelector('a[href="/admin/credits"]')
            || sb.querySelector('a[href="/admin/gamification"]')
            || sb.querySelector('a[href="/admin/integrations"]')
            || sb.querySelector('a[href="/admin/courses"]')
            || sb.querySelector('a[href="/admin/group-coaching"]');

        if (ref) {
            ref.parentNode.insertBefore(buildLink(), ref.nextSibling);
            return;
        }

        // Fallback: ans Ende der Sidebar anhaengen
        sb.appendChild(buildLink());
    }, 600);
})();
