/**
 * glulando SPA — Sidebar Patches
 * Fuegt fehlende Navigation-Links dynamisch hinzu.
 * Laedt NACH app.js.
 * 
 * REGEL: < 80 Zeilen!
 */

// Nach jedem Navigation-Event: Sidebar pruefen und Links einfuegen
const _sidebarPatchInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar) return;

    // ContentFlow Link fuer Admin + SuperAdmin
    if (!sidebar.querySelector('a[href="/admin/content"]')) {
        // Suche den Analytics-Link und fuege ContentFlow davor ein
        const analyticsLink = sidebar.querySelector('a[href="/admin/analytics"]');
        if (analyticsLink) {
            const cfLink = document.createElement('a');
            cfLink.href = '/admin/content';
            cfLink.setAttribute('data-link', '');
            cfLink.innerHTML = `<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></span> ContentFlow`;
            analyticsLink.parentNode.insertBefore(cfLink, analyticsLink);
        }
    }

    // SmartCRM Link fuer Admin (falls nicht da)
    if (!sidebar.querySelector('a[href="/admin/crm"]')) {
        const bookingLink = sidebar.querySelector('a[href="/admin/booking"]');
        if (bookingLink) {
            const crmLink = document.createElement('a');
            crmLink.href = '/crm';
            crmLink.setAttribute('data-link', '');
            crmLink.innerHTML = `<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg></span> SmartCRM`;
            bookingLink.parentNode.insertBefore(crmLink, bookingLink);
        }
    }

    // Active-State aktualisieren
    const cur = location.pathname;
    sidebar.querySelectorAll('a[data-link]').forEach(a => {
        const href = a.getAttribute('href');
        if (href === cur || (href.length > 1 && cur.startsWith(href))) {
            a.classList.add('active');
        }
    });
}, 500);

// Route: Admin CRM (nutzt gleiche Member-Seite)
if (typeof Router !== 'undefined') {
    Router.add('/admin/crm', async (p, el) => {
        Layout.setTitle('SmartCRM');
        // Lade die Member CRM-Seite
        if (typeof PageCRM === 'function') await PageCRM(p, el);
        else el.innerHTML = '<div class="empty-state"><div class="icon">🎯</div><h3>SmartCRM</h3><p>CRM-Seite wird geladen...</p></div>';
    }, { auth: true, admin: true });
}
