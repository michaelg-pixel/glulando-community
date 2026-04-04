/**
 * glulando — SuperAdmin Sidebar Provider-Routing Patch v1.0
 * Fügt "Provider Routing" in die SA-Sidebar ein (nach Provider-Katalog)
 */
(function patchSARoutingSidebar() {
    const _origShell = Layout.shell.bind(Layout);
    Layout.shell = function () {
        let html = _origShell.call(this);
        // Nach "Provider-Katalog" Eintrag einfügen
        html = html.replace(
            `Provider-Katalog</a>`,
            `Provider-Katalog</a>` +
            `\n                <a href="/superadmin/provider-routing" data-link class="${
                (Router.current||'') === '/superadmin/provider-routing' ? 'active' : ''
            }"><span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg></span> Provider Routing</a>`
        );
        return html;
    };
})();
