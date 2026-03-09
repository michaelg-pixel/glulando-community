/**
 * glulando.de — Visual Page Builder Entry Page v1.3
 * FIX: Vorschau-Link, Fullscreen
 */
(function() {
    if (typeof Router === 'undefined') return;

    Router.add('/admin/page-builder/:id', async function(params, el) {
        var id = params.id;
        Layout.setTitle('Page Builder');

        if (!document.querySelector('link[href*="font-awesome"]')) {
            var fa = document.createElement('link');
            fa.rel = 'stylesheet';
            fa.href = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css';
            document.head.appendChild(fa);
        }
        if (!document.querySelector('link[href*="lp-builder"]')) {
            var css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = '/assets/css/lp-builder.css?v=20260309-v99';
            document.head.appendChild(css);
        }

        // Fullscreen
        var sidebar = document.querySelector('.sidebar');
        var topbar = document.querySelector('.topbar');
        var mainContent = document.querySelector('.main-content');
        var pageContent = document.querySelector('.page-content');
        if (sidebar) sidebar.style.display = 'none';
        if (topbar) topbar.style.display = 'none';
        if (mainContent) { mainContent.style.marginLeft = '0'; mainContent.style.width = '100%'; }
        if (pageContent) { pageContent.style.padding = '0'; pageContent.style.maxWidth = 'none'; }

        var cleanup = function() {
            if (sidebar) sidebar.style.display = '';
            if (topbar) topbar.style.display = '';
            if (mainContent) { mainContent.style.marginLeft = ''; mainContent.style.width = ''; }
            if (pageContent) { pageContent.style.padding = ''; pageContent.style.maxWidth = ''; }
        };
        if (Router._builderCleanup) Router._builderCleanup();
        Router._builderCleanup = cleanup;
        window.addEventListener('popstate', function onPop() {
            cleanup();
            window.removeEventListener('popstate', onPop);
            Router._builderCleanup = null;
        }, { once: true });

        var pageName = 'Neue Seite';
        var pageSlug = '';
        try {
            var info = await API.get('/admin/lp-builder/' + id);
            if (info && info.page) {
                if (info.page.title) pageName = info.page.title;
                if (info.page.slug) pageSlug = info.page.slug;
            }
        } catch(e) {}

        var showPreview = (pageSlug && id !== 'new');

        el.innerHTML = '<div class="builder-toolbar">'
            + '<button onclick="LPBuilder._exit()" title="Zurueck"><i class="fas fa-arrow-left"></i> <span>Zurueck</span></button>'
            + '<span class="b-title">' + H.esc(pageName) + '</span>'
            + '<span class="b-status" id="b-save-status"></span>'
            + '<div class="btn-group">'
            + '<button class="b-preview-btn active" data-mode="desktop" onclick="LPBuilder.setPreview(\'desktop\')"><i class="fas fa-desktop"></i></button>'
            + '<button class="b-preview-btn" data-mode="tablet" onclick="LPBuilder.setPreview(\'tablet\')"><i class="fas fa-tablet-alt"></i></button>'
            + '<button class="b-preview-btn" data-mode="mobile" onclick="LPBuilder.setPreview(\'mobile\')"><i class="fas fa-mobile-alt"></i></button>'
            + '</div>'
            + '<button onclick="LPBuilder.undo()" title="Rueckgaengig"><i class="fas fa-undo"></i></button>'
            + '<button onclick="LPBuilder.redo()" title="Wiederholen"><i class="fas fa-redo"></i></button>'
            + '<a id="b-preview-link" href="/p/' + H.esc(pageSlug) + '" target="_blank" style="display:' + (showPreview ? 'flex' : 'none') + ';align-items:center;gap:4px;padding:5px 10px;border:1px solid #d1d5db;border-radius:6px;background:#fff;font-size:13px;text-decoration:none;color:#374151" title="Vorschau"><i class="fas fa-external-link-alt"></i> <span>Vorschau</span></a>'
            + '<button onclick="LPBuilder.save()" title="Speichern"><i class="fas fa-save"></i> <span>Speichern</span></button>'
            + '<button onclick="LPBuilder.publish()" style="background:#10b981;color:#fff;border-color:#10b981"><i class="fas fa-rocket"></i> <span>Live</span></button>'
            + '</div>'
            + '<div class="builder-wrap">'
            + '<div id="builder-sidebar"></div>'
            + '<div id="builder-canvas"><div style="display:flex;align-items:center;justify-content:center;height:300px;color:#9ca3af"><p>Wird geladen...</p></div></div>'
            + '<div id="builder-settings"><div class="b-set-header">Einstellungen <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button></div><div class="b-set-body"><p style="color:#9ca3af;font-size:13px;">Waehle ein Element aus.</p></div></div>'
            + '</div>'
            + '<div id="builder-layout-modal" class="hidden"><div class="b-modal-body"><h3 style="margin-bottom:12px;font-size:16px;">Layout waehlen</h3></div></div>'
            + '<div id="builder-mobile-sheet"><div class="b-sheet-handle"></div><div class="b-sheet-body"></div></div>';

        if (window.LPBuilderSidebar) LPBuilderSidebar.init();
        if (window.LPBuilderSettings && LPBuilderSettings.init) LPBuilderSettings.init();
        LPBuilder.init(id);

        if (window.innerWidth < 768) {
            var fab = document.createElement('button');
            fab.className = 'btn btn-primary';
            fab.style.cssText = 'position:fixed;bottom:16px;right:16px;z-index:30;width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(0,0,0,.2)';
            fab.innerHTML = '<i class="fas fa-plus" style="font-size:20px"></i>';
            fab.onclick = function() { if (window.LPBuilderSidebar) LPBuilderSidebar.showMobileSheet(); };
            el.appendChild(fab);
        }
    }, { auth: true, role: 'admin' });

    window.openPageBuilder = function(pageId) {
        Router.navigate('/admin/page-builder/' + pageId);
    };
})();
