/**
 * glulando — Sidebar Bubble Patch v4
 * v4: Robuste Referenz-Suche (multiple Fallbacks)
 * v3: + Autopilot Link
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
    function autopilotIcon() {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
            '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>';
    }

    function addLink(sidebar, href, icon, label, afterHref) {
        if (sidebar.querySelector('a[href="' + href + '"]')) return;
        const ref = sidebar.querySelector('a[href="' + afterHref + '"]');
        if (!ref) return;
        const a = document.createElement('a');
        a.href = href;
        a.setAttribute('data-link', '');
        a.innerHTML = '<span class="icon">' + icon + '</span> ' + label;
        if (location.pathname === href) a.classList.add('active');
        ref.parentNode.insertBefore(a, ref.nextSibling);
    }

    function findBestRef(sidebar) {
        // Mehrere Fallbacks - erste gefundene gewinnt
        var selectors = [
            'a[href="/admin/behavioral"]',
            'a[href="/admin/rag"]',
            'a[href="/admin/agent-tools"]',
            'a[href="/admin/integrations"]',
            'a[href="/admin/skills"]',
            'a[href="/admin/credits"]',
            'a[href="/admin/analytics"]',
            'a[href="/admin/support"]',
            'a[href="/admin/settings"]',
            'a[href="/admin/members"]',
            'a[href="/admin"]'
        ];
        for (var i = 0; i < selectors.length; i++) {
            var el = sidebar.querySelector(selectors[i]);
            if (el) return el.getAttribute('href');
        }
        return null;
    }

    const iv = setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
        if (!isAdmin) return;
        if (sidebar.querySelector('a[href="/admin/bubble-settings"]')) return;

        var refHref = findBestRef(sidebar);
        if (!refHref) return;

        addLink(sidebar, '/admin/bubble-settings', bubbleIcon(), 'KI-Bubble', refHref);
        addLink(sidebar, '/admin/bubble-revenue', revenueIcon(), 'Bubble Revenue', '/admin/bubble-settings');
        addLink(sidebar, '/admin/autopilot', autopilotIcon(), 'Autopilot', '/admin/bubble-revenue');
    }, 800);
})();
