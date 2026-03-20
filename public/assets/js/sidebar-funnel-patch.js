/**
 * sidebar-funnel-patch.js v1.0
 * Fuegt "Funnels" Link in Admin-Sidebar ein
 */
(function () {
    const _funnelIcon = () => {
        const d = '<path d="M22 4H2l8 9v5l4 2v-7l8-9z"/>';
        return `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">${d}</svg>`;
    };

    const iv = setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        if (!isAdmin) return;
        if (sidebar.querySelector('a[href="/admin/funnels"]')) return;

        // Nach Landing Pages oder Webinars einfuegen
        const anchor = sidebar.querySelector('a[href="/admin/landing-pages"]')
            || sidebar.querySelector('a[href="/admin/webinars"]')
            || sidebar.querySelector('a[href="/admin/courses"]')
            || sidebar.querySelector('a[href="/admin"]');

        if (!anchor) return;

        const a = document.createElement('a');
        a.href = '/admin/funnels';
        a.setAttribute('data-link', '');
        a.innerHTML = `<span class="icon">${_funnelIcon()}</span> Funnels`;
        if (location.pathname.startsWith('/admin/funnels')) a.classList.add('active');
        anchor.parentNode.insertBefore(a, anchor.nextSibling);
    }, 600);
})();
