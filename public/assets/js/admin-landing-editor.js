/**
 * glulando.de — Visual Landing Page Editor v2.0
 * Section-basierter Page Builder mit Inline-Editing
 * Wie Leadkoenig/Elementor-Style: Sektionen, Toolbar, Drag
 */

function openLandingPageEditor(pageId, existingPage, onSaved) {
    const isNew = !pageId;
    let page = existingPage || {};
    let sections = _lpeParseHtml(page.body_html || '');
    let activeSection = null;

    document.getElementById('lpe-overlay')?.remove();
    const ov = document.createElement('div');
    ov.id = 'lpe-overlay';
    ov.style.cssText = 'position:fixed;inset:0;z-index:9999;background:var(--bg-main,#0F172A);display:flex;flex-direction:column;color:#E2E8F0;';
    document.body.style.overflow = 'hidden';

    ov.innerHTML = `
    <div id="lpe-topbar" style="display:flex;align-items:center;justify-content:space-between;padding:8px 16px;background:#1E293B;border-bottom:1px solid #334155;flex-shrink:0;">
        <div style="display:flex;align-items:center;gap:12px;">
            <button id="lpe-close" style="background:none;border:none;color:#94A3B8;font-size:22px;cursor:pointer;">&times;</button>
            <span style="font-weight:600;font-size:15px;">${isNew ? '✨ Neue Landing Page' : '✏️ ' + H.esc(page.title || 'Bearbeiten')}</span>
        </div>
        <div id="lpe-toolbar" style="display:flex;gap:2px;background:#0F172A;border-radius:8px;padding:4px;">
            <button class="lpe-tb" onclick="_lpeCmd('bold')" title="Fett"><b>B</b></button>
            <button class="lpe-tb" onclick="_lpeCmd('italic')" title="Kursiv"><i>I</i></button>
            <button class="lpe-tb" onclick="_lpeCmd('underline')" title="Unterstrichen"><u>U</u></button>
            <span style="width:1px;background:#334155;margin:0 4px;"></span>
            <button class="lpe-tb" onclick="_lpeCmd('formatBlock','H1')" title="H1">H1</button>
            <button class="lpe-tb" onclick="_lpeCmd('formatBlock','H2')" title="H2">H2</button>
            <button class="lpe-tb" onclick="_lpeCmd('formatBlock','H3')" title="H3">H3</button>
            <button class="lpe-tb" onclick="_lpeCmd('formatBlock','P')" title="Absatz">P</button>
            <span style="width:1px;background:#334155;margin:0 4px;"></span>
            <button class="lpe-tb" onclick="_lpeCmd('insertUnorderedList')" title="Liste">☰</button>
            <button class="lpe-tb" onclick="_lpeCmdLink()" title="Link">🔗</button>
            <button class="lpe-tb" onclick="_lpeCmdImage()" title="Bild">🖼</button>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
            <select id="lpe-style-sel" style="background:#0F172A;color:#E2E8F0;border:1px solid #334155;border-radius:6px;padding:4px 8px;font-size:12px;">
                <option value="modern">🎨 Modern</option><option value="clean">☀️ Clean</option>
                <option value="bold">🔥 Bold</option><option value="soft">🍃 Soft</option>
            </select>
            <button id="lpe-preview-btn" style="background:#3B82F6;color:#fff;border:none;border-radius:6px;padding:6px 12px;cursor:pointer;font-size:12px;">👁 Vorschau</button>
            <button id="lpe-save" style="background:#EF4444;color:#fff;border:none;border-radius:8px;padding:8px 20px;cursor:pointer;font-weight:700;font-size:13px;">💾 Speichern & Zurueck</button>
        </div>
    </div>
    <div style="display:flex;flex:1;overflow:hidden;">
        <div id="lpe-sidebar" style="width:240px;background:#1E293B;border-right:1px solid #334155;overflow-y:auto;padding:12px;flex-shrink:0;">
            <div style="margin-bottom:16px;">
                <label style="font-size:11px;color:#94A3B8;text-transform:uppercase;letter-spacing:1px;">Seiten-Info</label>
                <input id="lpe-title" class="lpe-field" placeholder="Titel" value="${H.esc(page.title||'')}">
                <input id="lpe-slug" class="lpe-field" placeholder="Slug" value="${H.esc(page.slug||'')}" style="font-family:monospace;font-size:11px;">
                <select id="lpe-type" class="lpe-field"><option value="salespage" ${page.page_type==='salespage'?'selected':''}>Salespage</option><option value="optin" ${page.page_type==='optin'?'selected':''}>Opt-in</option><option value="thankyou" ${page.page_type==='thankyou'?'selected':''}>Danke</option><option value="custom" ${page.page_type==='custom'?'selected':''}>Custom</option></select>
            </div>
            <div style="margin-bottom:16px;">
                <label style="font-size:11px;color:#94A3B8;text-transform:uppercase;letter-spacing:1px;">Farben</label>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                    <div><span style="font-size:10px;color:#64748B;">Primary</span><input id="lpe-c1" type="color" value="${page.primary_color||'#1E40AF'}" class="lpe-color"></div>
                    <div><span style="font-size:10px;color:#64748B;">Hintergrund</span><input id="lpe-c2" type="color" value="${page.background_color||'#FFFFFF'}" class="lpe-color"></div>
                    <div><span style="font-size:10px;color:#64748B;">Text</span><input id="lpe-c3" type="color" value="${page.text_color||'#111111'}" class="lpe-color"></div>
                    <div><span style="font-size:10px;color:#64748B;">CTA</span><input id="lpe-c4" type="color" value="${page.cta_color||'#1E40AF'}" class="lpe-color"></div>
                </div>
            </div>
            <div style="margin-bottom:16px;">
                <label style="font-size:11px;color:#94A3B8;text-transform:uppercase;letter-spacing:1px;">SEO</label>
                <input id="lpe-meta-t" class="lpe-field" placeholder="Meta Title" value="${H.esc(page.meta_title||'')}">
                <textarea id="lpe-meta-d" class="lpe-field" placeholder="Meta Description" rows="2">${H.esc(page.meta_description||'')}</textarea>
            </div>
            <div>
                <label style="font-size:11px;color:#94A3B8;text-transform:uppercase;letter-spacing:1px;">Status</label>
                <select id="lpe-status" class="lpe-field"><option value="draft" ${page.status==='draft'?'selected':''}>📝 Entwurf</option><option value="published" ${page.status==='published'?'selected':''}>✅ Live</option></select>
            </div>
        </div>
        <div id="lpe-canvas" style="flex:1;overflow-y:auto;background:#1a1f2e;padding:20px 0;"></div>
    </div>
    <style>
        .lpe-field{width:100%;background:#0F172A;color:#E2E8F0;border:1px solid #334155;border-radius:6px;padding:6px 10px;font-size:12px;margin-top:6px;font-family:inherit;}
        .lpe-color{width:100%;height:32px;border:none;border-radius:6px;cursor:pointer;padding:0;}
        .lpe-tb{background:none;border:none;color:#94A3B8;padding:4px 8px;cursor:pointer;border-radius:4px;font-size:12px;font-family:inherit;}
        .lpe-tb:hover{background:#334155;color:#fff;}
        .lpe-section{background:#fff;max-width:780px;margin:0 auto 2px;position:relative;border:2px solid transparent;transition:border-color .15s;}
        .lpe-section:hover,.lpe-section.active{border-color:#3B82F6;}
        .lpe-section-bar{display:flex;align-items:center;justify-content:space-between;padding:4px 12px;background:#F1F5F9;border-bottom:1px solid #E2E8F0;font-size:11px;color:#64748B;}
        .lpe-section-bar button{background:none;border:none;cursor:pointer;padding:2px 6px;font-size:13px;color:#64748B;border-radius:4px;}
        .lpe-section-bar button:hover{background:#E2E8F0;color:#1E293B;}
        .lpe-section-content{padding:24px 32px;min-height:60px;outline:none;color:#1E293B;font-family:Inter,sans-serif;line-height:1.6;}
        .lpe-section-content h1,.lpe-section-content h2,.lpe-section-content h3{margin:0 0 12px;}
        .lpe-section-content p{margin:0 0 10px;}
        .lpe-section-content img{max-width:100%;border-radius:8px;}
        .lpe-add-section{display:flex;align-items:center;justify-content:center;max-width:780px;margin:0 auto;padding:8px;cursor:pointer;color:#64748B;font-size:12px;opacity:.5;transition:opacity .2s;}
        .lpe-add-section:hover{opacity:1;color:#3B82F6;}
        @media(max-width:768px){#lpe-sidebar{display:none;} #lpe-toolbar{display:none;} .lpe-section-content{padding:16px;}}
    </style>`;

    document.body.appendChild(ov);

    // Render sections
    _lpeRenderCanvas(sections);

    // Event bindings
    document.getElementById('lpe-close').onclick = () => { if (confirm('Schliessen?')) { ov.remove(); document.body.style.overflow = ''; } };
    document.getElementById('lpe-preview-btn').onclick = () => { const w = window.open('','_blank'); w.document.write(_lpeBuildHtml(sections, ov)); w.document.close(); };
    document.getElementById('lpe-save').onclick = () => _lpeSave(pageId, isNew, sections, ov, onSaved);
    ov.addEventListener('keydown', e => { if ((e.ctrlKey||e.metaKey) && e.key === 's') { e.preventDefault(); _lpeSave(pageId, isNew, sections, ov, onSaved); } });
}

// ═══ Toolbar Commands ═══
function _lpeCmd(cmd, val) { document.execCommand(cmd, false, val || null); }
function _lpeCmdLink() { const u = prompt('URL:'); if (u) document.execCommand('createLink', false, u); }
function _lpeCmdImage() { const u = prompt('Bild-URL:'); if (u) document.execCommand('insertImage', false, u); }
