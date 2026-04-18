/**
 * glulando — SuperAdmin Sidebar v2.0 (Consolidated)
 * Ersetzt 3 alte Patches: features-sidebar, integrations-sidebar-patch, routing-sidebar-patch.
 * Saubere 3-Sektionen-Struktur: BUSINESS / PLATTFORM / SYSTEM.
 * Greift nur bei role=superadmin, andere Rollen unveraendert.
 */
(function () {
    if (typeof Layout === 'undefined' || !Layout.shell) {
        console.warn('[sa-sidebar-v2] Layout.shell nicht gefunden, abort');
        return;
    }

    const _origShell = Layout.shell.bind(Layout);

    function buildSANav() {
        const cur = (typeof Router !== 'undefined' && Router.current) || '';
        const I = (typeof Icons !== 'undefined') ? Icons : {};
        const ico = (name) => '<span class="icon">' + (I[name] || '') + '</span>';
        const item = (href, iconName, label) => {
            const active = cur === href ? 'active' : '';
            return '<a href="' + href + '" data-link class="' + active + '">'
                + ico(iconName) + ' ' + label + '</a>';
        };

        return ''
            + '<div class="sidebar-section"><span>' + ico('chart') + ' BUSINESS</span></div>'
            + item('/superadmin',            'chart',   'Dashboard')
            + item('/superadmin/tenants',    'users',   'Kunden')
            + item('/superadmin/contracts',  'file',    'Vertraege')
            + item('/superadmin/revenue',    'dollar',  'Revenue')
            + item('/superadmin/credits',    'credit',  'Credits')
            + item('/superadmin/support',    'headset', 'Support')

            + '<div class="sidebar-section"><span>' + ico('zap') + ' PLATTFORM</span></div>'
            + item('/superadmin/features',         'zap',  'Features')
            + item('/admin/integrations',          'plug', 'Integrationen')
            + item('/superadmin/providers',        'plug', 'Provider-Katalog')
            + item('/superadmin/provider-routing', 'zap',  'Provider-Routing')

            + '<div class="sidebar-section"><span>' + ico('settings') + ' SYSTEM</span></div>'
            + item('/superadmin/settings',         'settings', 'Einstellungen')
            + item('/superadmin/audit',            'list',     'Audit-Log')
            + item('/superadmin/tutorial-videos',  'video',    'Tutorials');
    }

    Layout.shell = function () {
        const html = _origShell();

        // Nur bei SuperAdmin eingreifen — Admin/Member unveraendert lassen
        if (!window.State || !State.user || State.user.role !== 'superadmin') {
            return html;
        }

        // Ersetze den KOMPLETTEN Inhalt von <div class="sidebar-nav"> ... </div>
        // (nicht-greedy + Anker auf sidebar-footer = matcht das richtige </div>)
        return html.replace(
            /(<div class="sidebar-nav">)[\s\S]*?(<\/div>\s*<div class="sidebar-footer")/,
            '$1' + buildSANav() + '</div>$2'
        );
    };
})();
