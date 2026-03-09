/**
 * glulando.de — Visual Page Builder Entry Page v1.0
 * Registriert Route /admin/page-builder/:id
 * Rendert 3-Panel-Layout, lädt FontAwesome, initialisiert Builder
 */
(function() {
    if (typeof Router === 'undefined') return;

    Router.add('/admin/page-builder/:id', async ({ id }, el) => {
        Layout.setTitle('Page Builder');
        Layout.hideSidebar?.();

        // FontAwesome laden (falls nicht schon da)
        if (!document.querySelector('link[href*="font-awesome"]')) {
            const fa = document.createElement('link');
            fa.rel = 'stylesheet';
            fa.href = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css';
            document.head.appendChild(fa);
        }

        // Builder CSS laden
        if (!document.querySelector('link[href*="lp-builder"]')) {
            const css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = '/assets/css/lp-builder.css?v=20260309-v96';
            document.head.appendChild(css);
        }

        // Page-Info laden
        let pageName = 'Landing Page';
        try {
            const info = await API.get(`/admin/lp-builder/${id}`);
            if (info?.page?.title) pageName = info.page.title;
        } catch(e) {}

        // Layout rendern — Sidebar + Canvas + Settings
        el.innerHTML = `
        <div class="builder-toolbar">
            <button onclick="history.back()" title="Zurück"><i class="fas fa-arrow-left"></i> <span>Zurück</span></button>
            <span class="b-title" title="${H.esc(pageName)}">${H.esc(pageName)}</span>
            <span class="b-status" id="b-save-status"></span>
            <div class="btn-group">
                <button class="b-preview-btn active" data-mode="desktop" onclick="LPBuilder.setPreview('desktop')"><i class="fas fa-desktop"></i></button>
                <button class="b-preview-btn" data-mode="tablet" onclick="LPBuilder.setPreview('tablet')"><i class="fas fa-tablet-alt"></i></button>
                <button class="b-preview-btn" data-mode="mobile" onclick="LPBuilder.setPreview('mobile')"><i class="fas fa-mobile-alt"></i></button>
            </div>
            <button onclick="LPBuilder.undo()" title="Rückgängig"><i class="fas fa-undo"></i></button>
            <button onclick="LPBuilder.redo()" title="Wiederholen"><i class="fas fa-redo"></i></button>
            <button onclick="LPBuilder.save()" title="Speichern"><i class="fas fa-save"></i> <span>Speichern</span></button>
            <button onclick="LPBuilder.publish()" style="background:#10b981;color:#fff;border-color:#10b981" title="Veröffentlichen"><i class="fas fa-rocket"></i> <span>Live</span></button>
        </div>
        <div class="builder-wrap">
            <div id="builder-sidebar"></div>
            <div id="builder-canvas"></div>
            <div id="builder-settings"><div class="b-set-header">Einstellungen<button onclick="document.getElementById('builder-settings').classList.remove('open')"><i class="fas fa-times"></i></button></div><div class="b-set-body"><p style="color:#9ca3af;font-size:13px;">Wähle ein Element aus, um es zu bearbeiten.</p></div></div>
        </div>
        <div id="builder-layout-modal" class="hidden"><div class="b-modal-body"><h3 style="margin-bottom:12px;font-size:16px;">Layout wählen</h3></div></div>
        <div id="builder-mobile-sheet"><div class="b-sheet-handle"></div><div class="b-sheet-body"></div></div>`;

        // Module initialisieren
        LPBuilderSidebar?.init();
        LPBuilderSettings?.init?.();
        LPBuilder.init(id);

        // Mobil: FAB für Element-Palette
        if (window.innerWidth < 768) {
            const fab = document.createElement('button');
            fab.className = 'btn btn-primary';
            fab.style.cssText = 'position:fixed;bottom:16px;right:16px;z-index:30;width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(0,0,0,.2)';
            fab.innerHTML = '<i class="fas fa-plus" style="font-size:20px"></i>';
            fab.onclick = () => LPBuilderSidebar?.showMobileSheet();
            el.appendChild(fab);
        }
    }, { auth: true, role: 'admin' });

    // Globale Funktion zum Öffnen
    window.openPageBuilder = function(pageId) {
        Router.navigate('/admin/page-builder/' + pageId);
    };
})();
