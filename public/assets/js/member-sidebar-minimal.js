/**
 * glulando — Member Sidebar Minimal v1.1
 * 
 * Reduziert die Member-Sidebar auf 4 Basis-Items:
 *   Dashboard, KI-Coach, Community, Kurse
 * 
 * Läuft NACH sidebar-patches.js als Endlos-Interval,
 * damit nachträglich eingefügte Items auch versteckt werden.
 */

const _memberMinInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar) return;

    // Nur für Members
    const role = typeof State !== 'undefined' && State.user?.role;
    if (!role || role === 'admin' || role === 'superadmin') return;

    // Basis-Items die IMMER sichtbar bleiben
    const alwaysShow = ['/dashboard', '/chat', '/feed', '/courses'];

    // Feature-Map: href → State.features key
    const featureMap = {
        '/webinars':       'webinars',
        '/content':        'contentflow',
        '/crm':            'smart_crm',
        '/affiliate':      'affiliate',
        '/booking':        'smart_booking',
        '/credits':        'member_credits',
        '/support':        'member_support',
        '/rewards':        'gamification',
        '/coaching':       'coaching_1on1',
        '/group-coaching': 'group_coaching',
    };

    const feat = (typeof State !== 'undefined' && State.features) || {};

    sidebar.querySelectorAll('a[data-link]').forEach(a => {
        const href = a.getAttribute('href');
        if (!href) return;

        // Admin/SuperAdmin links: nicht anfassen
        if (href.startsWith('/admin') || href.startsWith('/superadmin')) return;

        // Basis-Items: immer zeigen
        if (alwaysShow.includes(href)) {
            a.style.display = '';
            return;
        }

        // Feature-abhängig: nur zeigen wenn explizit true
        const key = featureMap[href];
        if (key && feat[key] === true) {
            a.style.display = '';
        } else {
            a.style.display = 'none';
        }
    });
}, 700);
