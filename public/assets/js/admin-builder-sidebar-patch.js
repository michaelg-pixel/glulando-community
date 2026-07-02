/**
 * glulando SPA — Sidebar Builder Link v1.0 (02.07.2026)
 * Fügt "Funnels & Seiten" in die Admin-Sidebar ein (vor COMMUNITY-Section).
 * Läuft NACH sidebar-patches.js (Pattern wie sidebar-gamification-section.js).
 * Nur Admin/SuperAdmin.
 */

const _bldSidebarInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar || sidebar.dataset.bldLink) return;

    const isSuperAdmin = typeof State !== 'undefined' && State.user?.role === 'superadmin';
    const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || isSuperAdmin);
    if (!isAdmin) return;

    // Warten bis sidebar-patches gelaufen ist
    if (isSuperAdmin && !sidebar.dataset.saV25) return;
    if (!isSuperAdmin && !sidebar.querySelector('a[href="/admin/branding"]')) return;

    sidebar.dataset.bldLink = '1';

    const cur = location.pathname;
    const icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="7" rx="1"/><rect x="3" y="14" width="8" height="7" rx="1"/><rect x="15" y="14" width="6" height="7" rx="1"/></svg>';

    const link = document.createElement('a');
    link.href = '/admin/builder';
    link.setAttribute('data-link', '');
    link.className = (cur === '/admin/builder' || cur.startsWith('/admin/builder')) ? 'active' : '';
    link.innerHTML = `<span class="icon">${icon}</span> Funnels &amp; Seiten`;

    // Einfügepunkt: vor COMMUNITY-Section (Admin) bzw. MEINE WEBAPP (SuperAdmin)
    const sections = sidebar.querySelectorAll('.sidebar-section');
    let insertBefore = null;
    for (const s of sections) {
        const text = s.textContent.trim().toUpperCase();
        if (isSuperAdmin && text.includes('MEINE WEBAPP')) { insertBefore = s; break; }
        if (!isSuperAdmin && text.includes('COMMUNITY')) { insertBefore = s; break; }
    }

    if (insertBefore) sidebar.insertBefore(link, insertBefore);
    else sidebar.appendChild(link);
}, 700);
