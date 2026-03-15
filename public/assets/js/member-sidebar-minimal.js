/**
 * glulando — Member Sidebar Minimal v1.0
 * 
 * Reduziert die Member-Sidebar auf 4 Basis-Items:
 *   Dashboard, KI-Coach, Community, Kurse
 * 
 * Weitere Items werden nur angezeigt wenn:
 *   - Das Feature vom Admin aktiviert ist (State.features)
 *   - Oder der Member das Feature bereits nutzt
 * 
 * Läuft NACH sidebar-patches.js (höhere Priorität)
 */

const _memberSidebarInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar) return;

    // Nur für Members — Admin/SuperAdmin nicht anfassen
    const role = typeof State !== 'undefined' && State.user?.role;
    if (!role || role === 'admin' || role === 'superadmin') return;

    // Einmal-Flag: Nicht bei jedem Tick neu prüfen wenn schon aufgeräumt
    if (sidebar.dataset.memberMinimal === '1') return;
    sidebar.dataset.memberMinimal = '1';

    const feat = (typeof State !== 'undefined' && State.features) || {};

    // Items die IMMER sichtbar bleiben
    const alwaysShow = ['/dashboard', '/chat', '/feed', '/courses'];

    // Items die nur bei aktivem Feature sichtbar sind
    const featureMap = {
        '/webinars':       'webinars',
        '/content':        'contentflow',
        '/crm':            'smart_crm',
        '/affiliate':      'affiliate',
        '/booking':        'smart_booking',
        '/credits':        'credits',
        '/support':        'support',
        '/rewards':        'gamification',
        '/coaching':       'coaching_1on1',
        '/group-coaching': 'group_coaching',
    };

    sidebar.querySelectorAll('a[data-link]').forEach(a => {
        const href = a.getAttribute('href');
        if (!href) return;

        // Basis-Items: immer zeigen
        if (alwaysShow.includes(href)) return;

        // Section-Header nicht anfassen
        if (a.classList.contains('sidebar-section')) return;

        // Feature-abhängige Items prüfen
        const featureKey = featureMap[href];
        if (featureKey) {
            // Zeige nur wenn Feature explizit aktiviert
            if (!feat[featureKey]) {
                a.style.display = 'none';
            }
        } else {
            // Unbekannte Member-Links: verstecken
            // (z.B. zukünftige Patches die Items hinzufügen)
            if (!href.startsWith('/admin') && !href.startsWith('/superadmin')) {
                a.style.display = 'none';
            }
        }
    });

    // Section-Header ohne sichtbare Kinder auch verstecken
    sidebar.querySelectorAll('.sidebar-section').forEach(sec => {
        let next = sec.nextElementSibling;
        let hasVisible = false;
        while (next && !next.classList.contains('sidebar-section')) {
            if (next.style.display !== 'none') hasVisible = true;
            next = next.nextElementSibling;
        }
        if (!hasVisible) sec.style.display = 'none';
    });

}, 600); // 600ms — läuft nach sidebar-patches.js (500ms)

// Re-Check wenn Features sich ändern (z.B. nach API-Call)
if (typeof State !== 'undefined') {
    const _origFeatures = State.features;
    Object.defineProperty(State, '_featuresProxy', {
        get() { return _origFeatures; },
        set(v) {
            Object.assign(_origFeatures, v);
            // Reset damit beim nächsten Tick neu geprüft wird
            const sidebar = document.querySelector('.sidebar-nav');
            if (sidebar) delete sidebar.dataset.memberMinimal;
        }
    });
}
