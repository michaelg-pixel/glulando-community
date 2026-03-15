/**
 * glulando — Member Sidebar Minimal v2.0
 * v2.0: KI-Agent-First — Member sieht nur freigeschaltete Features
 *       Dashboard + KI-Coach immer sichtbar, alles andere feature-abhängig
 * v1.1: Basis 4 Items
 */

const _memberMinInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar) return;

    const role = typeof State !== 'undefined' && State.user?.role;
    if (!role || role === 'admin' || role === 'superadmin') return;

    // Nur Dashboard + KI-Coach sind IMMER sichtbar
    const alwaysShow = ['/dashboard', '/chat'];

    // Alles andere ist feature-abhängig
    const featureMap = {
        '/feed':           'community',
        '/courses':        'courses',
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
        if (href.startsWith('/admin') || href.startsWith('/superadmin')) return;

        if (alwaysShow.includes(href)) {
            a.style.display = '';
            return;
        }

        const key = featureMap[href];
        if (key && feat[key] === true) {
            a.style.display = '';
        } else {
            a.style.display = 'none';
        }
    });
}, 700);
