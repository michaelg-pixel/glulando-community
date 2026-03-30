/**
 * glulando — SuperAdmin Sidebar Integrations Patch v1.0
 * Ersetzt den /admin/integrations-Link in der SuperAdmin-Sidebar
 * durch /superadmin/integrations via Layout.shell-Wrapper.
 * Lädt nach app.js — überschreibt nur den betroffenen nav-Link.
 */
(function patchSAIntegrationsSidebar() {
    const _origShell = Layout.shell.bind(Layout);
    Layout.shell = function () {
        let html = _origShell.call(this);
        // Tausche den Link nur im SuperAdmin-Kontext (kein Admin-spezifischer Sidebar-Eintrag berührt)
        html = html.replace(
            'href="/admin/integrations" data-link',
            'href="/superadmin/integrations" data-link'
        );
        return html;
    };
})();
