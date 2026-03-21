/**
 * glulando — Sidebar Bubble Patch v1
 * Fuegt KI-Bubble Einstellungen in die Admin-Sidebar ein
 */

(function() {
    function bubbleIcon() {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
            '<circle cx="12" cy="12" r="8"/>' +
            '<circle cx="12" cy="12" r="3"/>' +
            '<path d="M12 2v2M12 20v2M2 12h2M20 12h2"/>' +
            '</svg>';
    }

    const iv = setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        if (!isAdmin) return;
        if (sidebar.querySelector('a[href="/admin/bubble-settings"]')) return;

        // Einfuegen nach KI-Verhalten oder nach RAG
        const ref = sidebar.querySelector('a[href="/admin/behavioral"]')
            || sidebar.querySelector('a[href="/admin/rag"]')
            || sidebar.querySelector('a[href="/admin/agent-tools"]');
        if (!ref) return;

        const a = document.createElement('a');
        a.href = '/admin/bubble-settings';
        a.setAttribute('data-link', '');
        a.innerHTML = '<span class="icon">' + bubbleIcon() + '</span> KI-Bubble';
        if (location.pathname === '/admin/bubble-settings') a.classList.add('active');
        ref.parentNode.insertBefore(a, ref.nextSibling);
    }, 600);
})();
