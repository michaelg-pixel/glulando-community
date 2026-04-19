/**
 * glulando — SuperAdmin Features Menu Patch v1.0
 *
 * Der bestehende DOM-Observer (superadmin-features-sidebar.js) verpasst
 * manchmal das Re-Render nach Login. Dieser Patch hookt statt dessen
 * direkt in Layout.shell() und injiziert den "Features"-Link auf
 * String-Ebene — laeuft synchron bei JEDEM Rendering, kein Timing-Problem.
 *
 * Position: direkt nach "Kunden" (/superadmin/tenants).
 */
(function () {
    'use strict';

    const ICON_ZAP =
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">'
        + '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>'
        + '</svg>';

    function patch() {
        if (typeof Layout === 'undefined' || !Layout.shell) {
            setTimeout(patch, 150);
            return;
        }

        const _orig = Layout.shell.bind(Layout);

        Layout.shell = function () {
            let html = _orig();

            // Nur fuer SuperAdmin
            if (!window.State || !State.user || State.user.role !== 'superadmin') {
                return html;
            }

            // Schon drin? Nichts tun (Doppelte Links vermeiden)
            if (html.indexOf('href="/superadmin/features"') !== -1) {
                return html;
            }

            const cur = (typeof Router !== 'undefined' && Router.current) ? Router.current : '';
            const activeClass = cur === '/superadmin/features' ? 'active' : '';
            const featLink =
                '<a href="/superadmin/features" data-link class="' + activeClass + '">'
                + '<span class="icon">' + ICON_ZAP + '</span> Features'
                + '</a>';

            // Regex-Anker: <a href="/superadmin/tenants" ...>Kunden</a>
            // Greedy fuer den Inhalt (kann SVG-Icon enthalten), bis zum ersten </a>
            const re = /(<a href="\/superadmin\/tenants"[^>]*>[\s\S]*?<\/a>)/;
            if (!re.test(html)) {
                // Fallback: wenn Kunden-Link nicht gefunden, vor Support-Section einfuegen
                return html.replace(
                    /(<div class="sidebar-section"><span>[^<]*SUPPORT<\/span><\/div>)/,
                    featLink + '$1'
                );
            }

            return html.replace(re, '$1' + featLink);
        };
    }

    patch();
})();
