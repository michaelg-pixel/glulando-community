/**
 * glulando SPA — Sidebar Gamification Section v1.0
 * Verschiebt Gamification aus der normalen Link-Liste
 * in eine eigene Sidebar-Kategorie mit Section-Header.
 * Läuft NACH sidebar-patches.js (600ms vs 500ms).
 */

const _gamiSectionInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar || sidebar.dataset.gamiSection) return;

    const isSuperAdmin = typeof State !== 'undefined' && State.user?.role === 'superadmin';
    const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || isSuperAdmin);
    if (!isAdmin) return;

    // Warten bis sidebar-patches gelaufen ist
    if (isSuperAdmin && !sidebar.dataset.saV25) return;
    if (!isSuperAdmin && !sidebar.querySelector('a[href="/admin/branding"]')) return;

    sidebar.dataset.gamiSection = '1';

    // Bestehenden Gamification-Link entfernen (wurde von sidebar-patches eingefügt)
    const existing = sidebar.querySelector('a[href="/admin/gamification"]');
    if (existing) existing.remove();

    const cur = location.pathname;
    const _s = (d) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">${d}</svg>`;
    const trophy = _s('<path d="M6 9H4.5a2.5 2.5 0 010-5H6"/><path d="M18 9h1.5a2.5 2.5 0 000-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20 17 22"/><path d="M18 2H6v7a6 6 0 0012 0V2z"/>');
    const star = _s('<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>');

    // Section-Header erstellen
    const section = document.createElement('div');
    section.className = 'sidebar-section';
    section.innerHTML = `<span><span class="icon">${trophy}</span> GAMIFICATION</span>`;

    // Gamification-Link erstellen
    const link = document.createElement('a');
    link.href = '/admin/gamification';
    link.setAttribute('data-link', '');
    link.className = (cur === '/admin/gamification' || cur.startsWith('/admin/gamification/')) ? 'active' : '';
    link.innerHTML = `<span class="icon">${star}</span> Rewards &amp; Punkte`;

    // Einfügepunkt finden: vor COMMUNITY-Section
    const sections = sidebar.querySelectorAll('.sidebar-section');
    let insertBefore = null;

    for (const s of sections) {
        const text = s.textContent.trim().toUpperCase();
        if (text.includes('COMMUNITY') || text.includes('MEINE WEBAPP')) {
            // Bei SuperAdmin: vor MEINE WEBAPP einfügen
            // Bei Admin: vor COMMUNITY einfügen
            if (isSuperAdmin && text.includes('MEINE WEBAPP')) { insertBefore = s; break; }
            if (!isSuperAdmin && text.includes('COMMUNITY')) { insertBefore = s; break; }
        }
    }

    if (insertBefore) {
        sidebar.insertBefore(section, insertBefore);
        sidebar.insertBefore(link, insertBefore);
    } else {
        // Fallback: ans Ende
        sidebar.appendChild(section);
        sidebar.appendChild(link);
    }
}, 600);
