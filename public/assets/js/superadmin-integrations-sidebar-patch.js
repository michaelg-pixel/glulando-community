/**
 * glulando — SuperAdmin Sidebar Integrations Patch v2.0
 * Verschiebt "Integrationen" von API & KOSTEN nach direkt unter Vertraege
 * im PLATTFORM-Bereich. Zeigt auf /superadmin/integrations.
 */
(function patchSAIntegrationsSidebar() {
    const _origShell = Layout.shell.bind(Layout);
    Layout.shell = function () {
        let html = _origShell.call(this);

        // 1) Entferne den alten Integrationen-Link (egal ob /admin/ oder /superadmin/)
        html = html.replace(
            /\s*<a href="\/(?:admin|superadmin)\/integrations"[^>]*>[\s\S]*?Integrationen<\/a>/,
            ''
        );

        // 2) F\u00fcge ihn direkt nach Vertraege ein
        const cur = Router.current || '';
        const isActive = cur === '/superadmin/integrations' ? ' active' : '';
        const intLink = `\n                <a href="/superadmin/integrations" data-link class="${isActive}"><span class="icon ">${Icons.plug || ''}</span> Integrationen</a>`;

        html = html.replace(
            /(Vertraege<\/a>)/,
            '$1' + intLink
        );

        return html;
    };
})();
