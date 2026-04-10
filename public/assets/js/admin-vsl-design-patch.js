/**
 * glulando.de — VSL Design Editor Patch v1.0
 * Erweitert den VSL-Editor um:
 * - Button-Design (Farbe, Radius, Schriftgroesse, Verzoegerung)
 * - Footer (Text, Links, Farben)
 * - Share-Link zum Kopieren
 * - PPTX-Upload Button auf VSL-Seite
 */
(function() {

    // ─── 1) PPTX Button auf VSL-Seite ───
    const origVslPage = window.PageAdminVsls;
    if (origVslPage) {
        window.PageAdminVsls = async function(p, el) {
            await origVslPage(p, el);
            const btnRow = el.querySelector('[style*="display:flex"][style*="gap:8px"]');
            if (!btnRow) return;
            const pptxBtn = document.createElement('button');
            pptxBtn.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
            pptxBtn.innerHTML = '\uD83D\uDCCA PowerPoint';
            pptxBtn.addEventListener('click', function() {
                if (window.PptxVslWizard) PptxVslWizard.open();
                else if (window.PptxCourseWizard) {
                    // Reuse PPTX wizard with VSL mode
                    PptxCourseWizard.vslMode = true;
                    PptxCourseWizard.open();
                } else if (window.showToast) showToast('PPTX-Wizard nicht geladen', 'error');
            });
            btnRow.insertBefore(pptxBtn, btnRow.firstChild);
        };
        if (typeof Router !== 'undefined') Router.add('/admin/vsls', window.PageAdminVsls, { auth: true, admin: true });
    }

    // ─── 2) Design-Sections in VSL-Editor injizieren ───
    const origOpenVslEditor = window.openVslEditor;
    if (typeof origOpenVslEditor === 'function') {
        window.openVslEditor = function(id, data, onSave) {
            origOpenVslEditor(id, data, onSave);
            // Wait for editor to render, then inject design sections
            setTimeout(function() { injectDesignSections(id, data); }, 300);
        };
    }

    function injectDesignSections(vslId, data) {
        const modal = document.querySelector('.modal-body, .vsl-editor-body, #vsl-editor-body');
        if (!modal) return;

        const vsl = data?.vsl || data || {};
        const cta = data?.cta || {};
        const footer = data?.footer || {};
        const shareUrl = data?.share_url || '';
        const slug = data?.slug || vsl?.slug || '';

        // Check if already injected
        if (document.getElementById('vsl-design-section')) return;

        const section = document.createElement('div');
        section.id = 'vsl-design-section';
        section.innerHTML = `
        <div style="border-top:1px solid var(--border,#e5e7eb);margin-top:16px;padding-top:16px">
            <h4 style="font-size:14px;font-weight:600;margin:0 0 12px">\uD83C\uDFA8 Button-Design</h4>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <label style="font-size:12px;font-weight:500">
                    Button-Farbe
                    <input type="color" id="vsl-cta-bg" value="${esc(cta.bg_color || '#FF6600')}" style="width:100%;height:32px;border:none;cursor:pointer;border-radius:6px;margin-top:4px">
                </label>
                <label style="font-size:12px;font-weight:500">
                    Text-Farbe
                    <input type="color" id="vsl-cta-textc" value="${esc(cta.text_color || '#FFFFFF')}" style="width:100%;height:32px;border:none;cursor:pointer;border-radius:6px;margin-top:4px">
                </label>
                <label style="font-size:12px;font-weight:500">
                    Ecken-Radius (px)
                    <input type="number" id="vsl-cta-radius" value="${cta.border_radius || 8}" min="0" max="50" class="form-input" style="margin-top:4px">
                </label>
                <label style="font-size:12px;font-weight:500">
                    Schriftgr&ouml;&szlig;e (px)
                    <input type="number" id="vsl-cta-fontsize" value="${cta.font_size || 16}" min="10" max="32" class="form-input" style="margin-top:4px">
                </label>
            </div>
            <label style="font-size:12px;font-weight:500;display:block;margin-top:10px">
                Button einblenden nach (Sekunden)
                <input type="number" id="vsl-cta-delay" value="${cta.timestamp || vsl.cta_timestamp || 0}" min="0" class="form-input" style="margin-top:4px" placeholder="0 = sofort sichtbar">
            </label>
            <p style="font-size:11px;color:var(--text-tertiary,#9ca3af);margin:4px 0 0">0 = sofort sichtbar. Z.B. 300 = nach 5 Minuten.</p>
        </div>

        <div style="border-top:1px solid var(--border,#e5e7eb);margin-top:16px;padding-top:16px">
            <h4 style="font-size:14px;font-weight:600;margin:0 0 12px">\uD83D\uDCCB Footer</h4>
            <label style="display:flex;align-items:center;gap:8px;font-size:13px;margin-bottom:10px;cursor:pointer">
                <input type="checkbox" id="vsl-footer-on" ${footer.enabled ? 'checked' : ''} style="accent-color:var(--primary)">
                Footer anzeigen
            </label>
            <div id="vsl-footer-fields" style="display:${footer.enabled ? 'block' : 'none'}">
                <label style="font-size:12px;font-weight:500;display:block;margin-bottom:8px">
                    Footer-Text
                    <input type="text" id="vsl-footer-text" value="${esc(footer.text || '')}" class="form-input" style="margin-top:4px" placeholder="z.B. &copy; 2026 Dein Unternehmen">
                </label>
                <label style="font-size:12px;font-weight:500;display:block;margin-bottom:8px">
                    Footer-Links (JSON)
                    <textarea id="vsl-footer-links" class="form-input" rows="2" style="margin-top:4px;font-size:12px" placeholder='[{"label":"Impressum","url":"/impressum"},{"label":"Datenschutz","url":"/datenschutz"}]'>${esc(JSON.stringify(footer.links || []))}</textarea>
                </label>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                    <label style="font-size:12px;font-weight:500">
                        Hintergrund
                        <input type="color" id="vsl-footer-bg" value="${esc(footer.bg_color || '#111111')}" style="width:100%;height:32px;border:none;cursor:pointer;border-radius:6px;margin-top:4px">
                    </label>
                    <label style="font-size:12px;font-weight:500">
                        Textfarbe
                        <input type="color" id="vsl-footer-textc" value="${esc(footer.text_color || '#999999')}" style="width:100%;height:32px;border:none;cursor:pointer;border-radius:6px;margin-top:4px">
                    </label>
                </div>
            </div>
        </div>

        <div style="border-top:1px solid var(--border,#e5e7eb);margin-top:16px;padding-top:16px">
            <h4 style="font-size:14px;font-weight:600;margin:0 0 8px">\uD83D\uDD17 Share-Link</h4>
            ${shareUrl ? `
            <div style="display:flex;gap:8px;align-items:center">
                <input type="text" id="vsl-share-url" value="${esc(shareUrl)}" class="form-input" style="flex:1;font-size:12px" readonly>
                <button id="vsl-copy-link" style="padding:8px 14px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap">\uD83D\uDCCB Kopieren</button>
            </div>` : `<p style="font-size:12px;color:var(--text-tertiary,#9ca3af)">Link wird nach Ver&ouml;ffentlichung generiert.</p>`}
        </div>`;

        modal.appendChild(section);

        // Toggle footer fields
        document.getElementById('vsl-footer-on')?.addEventListener('change', function() {
            document.getElementById('vsl-footer-fields').style.display = this.checked ? 'block' : 'none';
        });

        // Copy link
        document.getElementById('vsl-copy-link')?.addEventListener('click', function() {
            var url = document.getElementById('vsl-share-url')?.value;
            if (url) { navigator.clipboard.writeText(url); this.textContent = '\u2705 Kopiert!'; setTimeout(() => this.textContent = '\uD83D\uDCCB Kopieren', 2000); }
        });

        // Hook into save — intercept the existing save function
        hookSaveButton(vslId);
    }

    function hookSaveButton(vslId) {
        // Find save/submit button and add our data
        const saveBtn = document.querySelector('#vsl-save, .vsl-save-btn, .modal-footer .btn-primary');
        if (!saveBtn) return;
        const origClick = saveBtn.onclick;
        saveBtn.onclick = async function(e) {
            // Collect design data and save via API
            const designData = {
                cta_bg_color: document.getElementById('vsl-cta-bg')?.value || '#FF6600',
                cta_text_color: document.getElementById('vsl-cta-textc')?.value || '#FFFFFF',
                cta_border_radius: parseInt(document.getElementById('vsl-cta-radius')?.value || 8),
                cta_font_size: parseInt(document.getElementById('vsl-cta-fontsize')?.value || 16),
                cta_timestamp: parseInt(document.getElementById('vsl-cta-delay')?.value || 0),
                footer_enabled: document.getElementById('vsl-footer-on')?.checked ? 1 : 0,
                footer_text: document.getElementById('vsl-footer-text')?.value || '',
                footer_bg_color: document.getElementById('vsl-footer-bg')?.value || '#111111',
                footer_text_color: document.getElementById('vsl-footer-textc')?.value || '#999999',
            };
            // Parse footer links
            try {
                var linksVal = document.getElementById('vsl-footer-links')?.value || '[]';
                designData.footer_links = JSON.parse(linksVal);
            } catch(err) { designData.footer_links = []; }

            // Save design fields
            if (vslId) {
                try {
                    await fetch('/api/v1/admin/vsls/' + vslId, {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
                        body: JSON.stringify(designData)
                    });
                } catch(err) { console.error('VSL design save error:', err); }
            }

            // Call original save
            if (origClick) origClick.call(saveBtn, e);
        };
    }

    function esc(s) { return (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
})();
