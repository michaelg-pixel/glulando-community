/**
 * glulando.de — Landing Page Editor v1.0
 * Split-View: Einstellungen + Code-Editor + Live-Preview
 * Oeffnet als Fullscreen-Overlay
 */

function openLandingPageEditor(pageId, existingPage, onSaved) {
    const isNew = !pageId;
    let page = existingPage || {};

    // Overlay erstellen
    document.getElementById('lpe-overlay')?.remove();
    const ov = document.createElement('div');
    ov.id = 'lpe-overlay';
    ov.style.cssText = 'position:fixed;inset:0;z-index:9999;background:#fff;display:flex;flex-direction:column;';
    document.body.style.overflow = 'hidden';

    ov.innerHTML = `
    <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 16px;background:#1E293B;color:#fff;flex-shrink:0;">
        <div style="display:flex;align-items:center;gap:12px;">
            <button id="lpe-close" style="background:none;border:none;color:#fff;font-size:22px;cursor:pointer;">&times;</button>
            <span style="font-weight:600;">${isNew ? 'Neue Landing Page' : 'Landing Page bearbeiten'}</span>
        </div>
        <div style="display:flex;gap:8px;">
            <button class="lpe-tab active" data-tab="settings">⚙️ Einstellungen</button>
            <button class="lpe-tab" data-tab="code">💻 HTML-Code</button>
            <button class="lpe-tab" data-tab="split">📐 Split-View</button>
        </div>
        <div style="display:flex;gap:8px;">
            <button id="lpe-preview-btn" style="background:#3B82F6;color:#fff;border:none;border-radius:6px;padding:6px 14px;cursor:pointer;font-size:13px;">👁 Vorschau</button>
            <button id="lpe-save" style="background:#10B981;color:#fff;border:none;border-radius:6px;padding:6px 14px;cursor:pointer;font-weight:600;font-size:13px;">💾 Speichern</button>
        </div>
    </div>
    <div id="lpe-body" style="flex:1;overflow:hidden;display:flex;">
        <!-- Settings Panel -->
        <div id="lpe-settings" style="width:100%;overflow-y:auto;padding:20px;max-width:720px;margin:0 auto;">
            <div style="display:grid;gap:16px;">
                <div><label class="form-label">Titel</label><input id="lpe-title" class="form-input" value="${H.esc(page.title||'')}"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div><label class="form-label">Slug</label><input id="lpe-slug" class="form-input" value="${H.esc(page.slug||'')}" style="font-family:monospace;"></div>
                    <div><label class="form-label">Typ</label><select id="lpe-type" class="form-select">
                        <option value="salespage" ${page.page_type==='salespage'?'selected':''}>💰 Salespage</option>
                        <option value="optin" ${page.page_type==='optin'?'selected':''}>📧 Opt-in</option>
                        <option value="thankyou" ${page.page_type==='thankyou'?'selected':''}>🙏 Danke</option>
                        <option value="custom" ${page.page_type==='custom'?'selected':''}>✏️ Custom</option>
                    </select></div>
                </div>
                <div><label class="form-label">Headline</label><input id="lpe-headline" class="form-input" value="${H.esc(page.headline||'')}"></div>
                <div><label class="form-label">Subheadline</label><input id="lpe-subheadline" class="form-input" value="${H.esc(page.subheadline||'')}"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:12px;">
                    <div><label class="form-label">Primary</label><input id="lpe-primary" type="color" value="${page.primary_color||'#1E40AF'}" style="width:100%;height:40px;border:none;cursor:pointer;"></div>
                    <div><label class="form-label">Hintergrund</label><input id="lpe-bg" type="color" value="${page.background_color||'#FFFFFF'}" style="width:100%;height:40px;border:none;cursor:pointer;"></div>
                    <div><label class="form-label">Text</label><input id="lpe-textc" type="color" value="${page.text_color||'#111111'}" style="width:100%;height:40px;border:none;cursor:pointer;"></div>
                    <div><label class="form-label">CTA</label><input id="lpe-ctac" type="color" value="${page.cta_color||'#1E40AF'}" style="width:100%;height:40px;border:none;cursor:pointer;"></div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div><label class="form-label">CTA Text</label><input id="lpe-cta" class="form-input" value="${H.esc(page.cta_text||'')}"></div>
                    <div><label class="form-label">CTA URL</label><input id="lpe-ctaurl" class="form-input" value="${H.esc(page.cta_url||'')}"></div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div><label class="form-label">Font</label><input id="lpe-font" class="form-input" value="${H.esc(page.font_family||'Inter')}"></div>
                    <div><label class="form-label">Status</label><select id="lpe-status" class="form-select">
                        <option value="draft" ${page.status==='draft'?'selected':''}>📝 Entwurf</option>
                        <option value="published" ${page.status==='published'?'selected':''}>✅ Live</option>
                    </select></div>
                </div>
                <div><label class="form-label">Meta Title (SEO)</label><input id="lpe-meta-title" class="form-input" value="${H.esc(page.meta_title||'')}"></div>
                <div><label class="form-label">Meta Description</label><textarea id="lpe-meta-desc" class="form-input" rows="2">${H.esc(page.meta_description||'')}</textarea></div>
                <div><label class="form-label">Custom CSS</label><textarea id="lpe-css" class="form-input" rows="3" style="font-family:monospace;font-size:12px;">${H.esc(page.custom_css||'')}</textarea></div>
            </div>
        </div>
        <!-- Code Editor -->
        <div id="lpe-code-panel" style="display:none;width:100%;overflow:hidden;display:none;flex-direction:column;">
            <textarea id="lpe-html" style="flex:1;width:100%;border:none;padding:16px;font-family:'Fira Code',monospace;font-size:13px;line-height:1.6;background:#0F172A;color:#E2E8F0;resize:none;tab-size:2;">${H.esc(page.body_html||'')}</textarea>
        </div>
        <!-- Split View -->
        <div id="lpe-split-panel" style="display:none;width:100%;overflow:hidden;flex-direction:row;">
            <textarea id="lpe-html-split" style="width:50%;border:none;border-right:2px solid #334155;padding:16px;font-family:'Fira Code',monospace;font-size:12px;line-height:1.5;background:#0F172A;color:#E2E8F0;resize:none;tab-size:2;">${H.esc(page.body_html||'')}</textarea>
            <iframe id="lpe-iframe-split" style="width:50%;border:none;background:#fff;"></iframe>
        </div>
    </div>`;

    document.body.appendChild(ov);

    // Tab-Switching
    const tabs = ov.querySelectorAll('.lpe-tab');
    tabs.forEach(t => t.addEventListener('click', () => {
        tabs.forEach(x => x.classList.remove('active'));
        t.classList.add('active');
        const tab = t.dataset.tab;
        document.getElementById('lpe-settings').style.display = tab === 'settings' ? 'block' : 'none';
        document.getElementById('lpe-code-panel').style.display = tab === 'code' ? 'flex' : 'none';
        document.getElementById('lpe-split-panel').style.display = tab === 'split' ? 'flex' : 'none';
        // Sync HTML between editors
        if (tab === 'code') document.getElementById('lpe-html').value = _lpeGetHtml();
        if (tab === 'split') { document.getElementById('lpe-html-split').value = _lpeGetHtml(); _lpeUpdatePreview(); }
    }));

    // Tab-Styles
    const tabStyle = document.createElement('style');
    tabStyle.textContent = `.lpe-tab{background:none;border:1px solid #475569;color:#94A3B8;border-radius:6px;padding:4px 12px;cursor:pointer;font-size:12px;}.lpe-tab.active{background:#3B82F6;border-color:#3B82F6;color:#fff;}`;
    ov.appendChild(tabStyle);

    // Live-Preview im Split
    let previewTimer;
    const splitHtml = document.getElementById('lpe-html-split');
    if (splitHtml) splitHtml.addEventListener('input', () => { clearTimeout(previewTimer); previewTimer = setTimeout(_lpeUpdatePreview, 500); });

    function _lpeUpdatePreview() {
        const iframe = document.getElementById('lpe-iframe-split');
        if (!iframe) return;
        const html = document.getElementById('lpe-html-split')?.value || '';
        const doc = iframe.contentDocument || iframe.contentWindow.document;
        doc.open(); doc.write(html); doc.close();
    }

    function _lpeGetHtml() {
        // Priorität: Split > Code > original
        const split = document.getElementById('lpe-html-split');
        const code = document.getElementById('lpe-html');
        if (document.getElementById('lpe-split-panel')?.style.display === 'flex') return split?.value || '';
        if (document.getElementById('lpe-code-panel')?.style.display === 'flex') return code?.value || '';
        return page.body_html || '';
    }

    // Preview Button
    document.getElementById('lpe-preview-btn').addEventListener('click', () => {
        const html = _lpeGetHtml();
        const w = window.open('', '_blank');
        w.document.write(html); w.document.close();
    });

    // Close
    document.getElementById('lpe-close').addEventListener('click', () => {
        if (!confirm('Editor schliessen? Ungespeicherte Aenderungen gehen verloren.')) return;
        ov.remove(); document.body.style.overflow = '';
    });

    // Save
    document.getElementById('lpe-save').addEventListener('click', async () => {
        const btn = document.getElementById('lpe-save');
        btn.disabled = true; btn.textContent = '⏳ Speichern...';
        const payload = {
            title: document.getElementById('lpe-title').value,
            slug: document.getElementById('lpe-slug').value,
            page_type: document.getElementById('lpe-type').value,
            headline: document.getElementById('lpe-headline').value,
            subheadline: document.getElementById('lpe-subheadline').value,
            primary_color: document.getElementById('lpe-primary').value,
            background_color: document.getElementById('lpe-bg').value,
            text_color: document.getElementById('lpe-textc').value,
            cta_color: document.getElementById('lpe-ctac').value,
            cta_text: document.getElementById('lpe-cta').value,
            cta_url: document.getElementById('lpe-ctaurl').value,
            font_family: document.getElementById('lpe-font').value,
            status: document.getElementById('lpe-status').value,
            meta_title: document.getElementById('lpe-meta-title').value,
            meta_description: document.getElementById('lpe-meta-desc').value,
            custom_css: document.getElementById('lpe-css').value,
            body_html: _lpeGetHtml(),
        };

        try {
            if (isNew) {
                await API.post('/admin/landing-pages', payload);
                Toast.success('Landing Page erstellt!');
            } else {
                await API.patch(`/admin/landing-pages/${pageId}`, payload);
                Toast.success('Gespeichert!');
            }
            ov.remove(); document.body.style.overflow = '';
            if (onSaved) onSaved();
        } catch (e) {
            Toast.error(e.message || 'Fehler beim Speichern');
        } finally { btn.disabled = false; btn.textContent = '💾 Speichern'; }
    });

    // Keyboard shortcut
    ov.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); document.getElementById('lpe-save').click(); }
    });
}
