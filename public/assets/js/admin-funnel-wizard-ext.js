/**
 * admin-funnel-wizard-ext.js v1.0
 * Erweitert den Wizard um Challenge + Tripwire Templates.
 * Patcht den create-Flow: wenn selectedTpl von der Galerie kommt, wird es uebergeben.
 */
(function () {
    // Patch: "Erstellen"-Button im Modal liest Template aus Galerie
    document.addEventListener('click', e => {
        const btn = e.target.closest('#btn-create-funnel');
        if (!btn) return;
        const form = btn.closest('#tpl-form');
        if (form?.dataset.selectedTpl) {
            // Override: Template-Type ins API-Request einschleusen
            const origPost = API.post.bind(API);
            const tpl = form.dataset.selectedTpl;
            API.post = async function (url, body, opts) {
                if (url.endsWith('/admin/funnels') && body) {
                    body.template_type = tpl;
                }
                const res = await origPost(url, body, opts);
                API.post = origPost; // Restore
                return res;
            };
        }
    });
})();
