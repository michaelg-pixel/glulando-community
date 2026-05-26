/**
 * glulando — Member Sidebar Minimal v2.8
 * v2.8: /feed, /support, /rewards in alwaysShow — bei Push-Deeplink (/posts/:id)
 *       ist State.features noch nicht geladen, dadurch wurden die Lite-Core-Links
 *       faelschlich versteckt → leerer Burger-Drawer. Lite-Core ist immer sichtbar.
 * v2.7: /my-plugins immer sichtbar (Meine Plugins — WP-Plugin-Downloads)
 * v2.6: /credits entfernt — Members kaufen keine Credits mehr
 * v2.5: /profile immer sichtbar (Member-Profil)
 * v2.4: /challenges, /community-faq, /peer-reviews (Community Intelligence)
 * v2.3: /member/habits immer sichtbar (Accountability Tracker)
 * v2.2: /spaces immer sichtbar (Community Spaces)
 * v2.1: /messages (Chat Rooms) immer sichtbar
 * v2.0: KI-Agent-First — Member sieht nur freigeschaltete Features
 */

const _memberMinInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar) return;

    const role = typeof State !== 'undefined' && State.user?.role;
    if (!role || role === 'admin' || role === 'superadmin') return;

    // Immer sichtbar (Lite-Core + Community-Features)
    const alwaysShow = ['/dashboard', '/feed', '/chat', '/messages', '/spaces', '/support',
        '/rewards', '/member/habits', '/challenges', '/community-faq', '/peer-reviews',
        '/profile', '/my-plugins'];

    // Feature-abhaengig (Credits entfernt — Members zahlen keine Credits)
    const featureMap = {
        '/courses':        'courses',
        '/webinars':       'webinars',
        '/content':        'contentflow',
        '/crm':            'smart_crm',
        '/affiliate':      'affiliate',
        '/booking':        'smart_booking',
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
