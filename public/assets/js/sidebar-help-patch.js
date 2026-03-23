/**
 * glulando — Sidebar Help Center Link v1.0
 * Fuegt Help-Center-Link in Admin-Sidebar ein
 */
(function() {
    function helpIcon() {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
            '<circle cx="12" cy="12" r="10"/>' +
            '<path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/>' +
            '<line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
    }

    const _helpLinkInterval = setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;

        const isAdmin = typeof State !== 'undefined' &&
            (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        if (!isAdmin) return;

        // Skip if already added
        if (sidebar.querySelector('a[href="/admin/help"]')) return;

        // Find anchor point — after support or at end of admin links
        const anchor = sidebar.querySelector('a[href="/admin/support"]') ||
                       sidebar.querySelector('a[href="/admin/settings"]') ||
                       sidebar.querySelector('a[href="/admin/tools"]');

        if (anchor) {
            const a = document.createElement('a');
            a.href = '/admin/help';
            a.setAttribute('data-link', '');
            a.innerHTML = '<span class="icon">' + helpIcon() + '</span> Hilfe & Docs';
            if (location.pathname === '/admin/help') a.classList.add('active');
            anchor.parentNode.insertBefore(a, anchor.nextSibling);
        }
    }, 600);
})();
