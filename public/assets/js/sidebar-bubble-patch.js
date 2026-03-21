/**
 * glulando — Sidebar Bubble Patch v2
 * v2: + Revenue Dashboard Link
 * v1: KI-Bubble Einstellungen
 */

(function() {
    function bubbleIcon() {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
            '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/>' +
            '<path d="M12 2v2M12 20v2M2 12h2M20 12h2"/></svg>';
    }
    function revenueIcon() {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
            '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/>' +
            '<line x1="6" y1="20" x2="6" y2="14"/></svg>';
    }

    const iv = setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        if (!isAdmin) return;

        const cur = location.pathname;

        // KI-Bubble Settings
        if (!sidebar.querySelector('a[href="/admin/bubble-settings"]')) {
            const ref = sidebar.querySelector('a[href="/admin/behavioral"]')
                || sidebar.querySelector('a[href="/admin/rag"]')
                || sidebar.querySelector('a[href="/admin/agent-tools"]');
            if (ref) {
                const a = document.createElement('a');
                a.href = '/admin/bubble-settings';
                a.setAttribute('data-link', '');
                a.innerHTML = '<span class="icon">' + bubbleIcon() + '</span> KI-Bubble';
                if (cur === '/admin/bubble-settings') a.classList.add('active');
                ref.parentNode.insertBefore(a, ref.nextSibling);
            }
        }

        // Bubble Revenue
        if (!sidebar.querySelector('a[href="/admin/bubble-revenue"]')) {
            const ref2 = sidebar.querySelector('a[href="/admin/bubble-settings"]');
            if (ref2) {
                const a2 = document.createElement('a');
                a2.href = '/admin/bubble-revenue';
                a2.setAttribute('data-link', '');
                a2.innerHTML = '<span class="icon">' + revenueIcon() + '</span> Bubble Revenue';
                if (cur === '/admin/bubble-revenue') a2.classList.add('active');
                ref2.parentNode.insertBefore(a2, ref2.nextSibling);
            }
        }
    }, 600);
})();
