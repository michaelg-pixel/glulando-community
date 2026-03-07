/**
 * glulando.de — Visual Page Builder v3.0
 * Drag & Drop Section Editor wie Leadkoenig
 */

function openLandingPageEditor(pageId, existingPage, onSaved) {
    const isNew = !pageId;
    let page = existingPage || {};
    let sections = _lpeParseHtml(page.body_html || '');

    document.getElementById('lpe-overlay')?.remove();
    const ov = document.createElement('div');
    ov.id = 'lpe-overlay';
    ov.style.cssText = 'position:fixed;inset:0;z-index:9999;background:#0F172A;display:flex;flex-direction:column;color:#E2E8F0;font-family:Inter,sans-serif;';
    document.body.style.overflow = 'hidden';

    ov.innerHTML = `
    <div id="lpe-top" style="display:flex;align-items:center;justify-content:space-between;padding:8px 16px;background:#1E293B;border-bottom:1px solid #334155;flex-shrink:0;gap:8px;">
        <div style="display:flex;align-items:center;gap:10px;min-width:0;">
            <button id="lpe-close" class="lpe-icon-btn">&times;</button>
            <span style="font-weight:600;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">✏️ ${H.esc(page.title || 'Neue Seite')}</span>
        </div>
        <div id="lpe-toolbar" style="display:flex;gap:1px;background:#0F172A;border-radius:8px;padding:3px;flex-shrink:0;">
            <button class="lpe-tb" onclick="_lpeExec('bold')"><b>B</b></button>
            <button class="lpe-tb" onclick="_lpeExec('italic')"><i>I</i></button>
            <button class="lpe-tb" onclick="_lpeExec('underline')"><u>U</u></button>
            <span class="lpe-tb-sep"></span>
            <button class="lpe-tb" onclick="_lpeExec('formatBlock','H1')">H1</button>
            <button class="lpe-tb" onclick="_lpeExec('formatBlock','H2')">H2</button>
            <button class="lpe-tb" onclick="_lpeExec('formatBlock','H3')">H3</button>
            <button class="lpe-tb" onclick="_lpeExec('formatBlock','P')">P</button>
            <span class="lpe-tb-sep"></span>
            <button class="lpe-tb" onclick="_lpeExec('insertUnorderedList')">☰</button>
            <button class="lpe-tb" onclick="var u=prompt('URL:');if(u)_lpeExec('createLink',u)">🔗</button>
            <button class="lpe-tb" onclick="var u=prompt('Bild-URL:');if(u)_lpeExec('insertImage',u)">🖼</button>
        </div>
        <div style="display:flex;gap:8px;align-items:center;flex-shrink:0;">
            <select id="lpe-style" class="lpe-sel"><option value="modern">🎨 Modern</option><option value="clean">☀️ Clean</option><option value="bold">🔥 Bold</option></select>
            <button onclick="_lpePreview()" class="lpe-btn-blue">👁 Vorschau</button>
            <button id="lpe-save" class="lpe-btn-red">💾 Speichern & Zurueck</button>
        </div>
    </div>
    <div style="display:flex;flex:1;overflow:hidden;">
        <div id="lpe-side" style="width:220px;background:#1E293B;border-right:1px solid #334155;overflow-y:auto;padding:12px;flex-shrink:0;">
            <div class="lpe-side-group"><label class="lpe-side-label">SEITEN-INFO</label>
                <input id="lpe-title" class="lpe-inp" placeholder="Titel" value="${H.esc(page.title||'')}">
                <input id="lpe-slug" class="lpe-inp lpe-mono" placeholder="slug" value="${H.esc(page.slug||'')}">
                <select id="lpe-type" class="lpe-inp"><option value="salespage" ${page.page_type==='salespage'?'selected':''}>Salespage</option><option value="optin" ${page.page_type==='optin'?'selected':''}>Opt-in</option><option value="thankyou" ${page.page_type==='thankyou'?'selected':''}>Danke</option><option value="custom" ${page.page_type==='custom'?'selected':''}>Custom</option></select>
            </div>
            <div class="lpe-side-group"><label class="lpe-side-label">FARBEN</label>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;">
                    <div><span class="lpe-clbl">Primary</span><input id="lpe-c1" type="color" value="${page.primary_color||'#1E40AF'}" class="lpe-cinp"></div>
                    <div><span class="lpe-clbl">Hintergrund</span><input id="lpe-c2" type="color" value="${page.background_color||'#FFFFFF'}" class="lpe-cinp"></div>
                    <div><span class="lpe-clbl">Text</span><input id="lpe-c3" type="color" value="${page.text_color||'#111111'}" class="lpe-cinp"></div>
                    <div><span class="lpe-clbl">CTA</span><input id="lpe-c4" type="color" value="${page.cta_color||'#1E40AF'}" class="lpe-cinp"></div>
                </div>
            </div>
            <div class="lpe-side-group"><label class="lpe-side-label">SEO</label>
                <input id="lpe-mt" class="lpe-inp" placeholder="Meta Title" value="${H.esc(page.meta_title||'')}">
                <textarea id="lpe-md" class="lpe-inp" placeholder="Meta Description" rows="2">${H.esc(page.meta_description||'')}</textarea>
            </div>
            <div class="lpe-side-group"><label class="lpe-side-label">STATUS</label>
                <select id="lpe-status" class="lpe-inp"><option value="draft" ${page.status==='draft'?'selected':''}>📝 Entwurf</option><option value="published" ${page.status==='published'?'selected':''}>✅ Live</option></select>
            </div>
        </div>
        <div id="lpe-canvas" style="flex:1;overflow-y:auto;background:#1a1f2e;padding:20px 0;"></div>
    </div>
    <style>
    .lpe-icon-btn{background:none;border:none;color:#94A3B8;font-size:22px;cursor:pointer;padding:0 4px;line-height:1;}
    .lpe-icon-btn:hover{color:#fff;}
    .lpe-tb{background:none;border:none;color:#94A3B8;padding:4px 7px;cursor:pointer;border-radius:4px;font-size:12px;}
    .lpe-tb:hover{background:#334155;color:#fff;}
    .lpe-tb-sep{width:1px;background:#334155;margin:0 3px;}
    .lpe-btn-blue{background:#3B82F6;color:#fff;border:none;border-radius:6px;padding:6px 14px;cursor:pointer;font-size:12px;font-weight:600;}
    .lpe-btn-red{background:#EF4444;color:#fff;border:none;border-radius:8px;padding:8px 20px;cursor:pointer;font-weight:700;font-size:13px;}
    .lpe-sel{background:#0F172A;color:#E2E8F0;border:1px solid #334155;border-radius:6px;padding:4px 8px;font-size:12px;}
    .lpe-side-group{margin-bottom:16px;}
    .lpe-side-label{font-size:10px;color:#64748B;text-transform:uppercase;letter-spacing:1.2px;font-weight:700;display:block;margin-bottom:6px;}
    .lpe-inp{width:100%;background:#0F172A;color:#E2E8F0;border:1px solid #334155;border-radius:6px;padding:7px 10px;font-size:12px;margin-top:5px;font-family:inherit;}
    .lpe-mono{font-family:monospace;font-size:11px;}
    .lpe-cinp{width:100%;height:30px;border:1px solid #334155;border-radius:6px;cursor:pointer;padding:1px;background:#0F172A;}
    .lpe-clbl{font-size:10px;color:#64748B;}
    /* SECTIONS */
    .lpe-sec{background:#fff;max-width:780px;margin:0 auto;position:relative;border:2px solid transparent;transition:all .15s;border-radius:0;}
    .lpe-sec:hover{border-color:#3B82F6;}
    .lpe-sec.active{border-color:#3B82F6;box-shadow:0 0 0 3px rgba(59,130,246,.15);}
    .lpe-sec.dragging{opacity:.4;border-color:#F59E0B;border-style:dashed;}
    .lpe-sec-bar{display:flex;align-items:center;justify-content:space-between;padding:4px 10px;background:#F1F5F9;border-bottom:1px solid #E2E8F0;font-size:11px;color:#64748B;user-select:none;}
    .lpe-sec-bar .lpe-drag{cursor:grab;font-size:14px;padding:0 4px;color:#94A3B8;}
    .lpe-sec-bar .lpe-drag:active{cursor:grabbing;}
    .lpe-bar-r button{background:none;border:none;cursor:pointer;padding:2px 5px;font-size:13px;color:#94A3B8;border-radius:4px;}
    .lpe-bar-r button:hover{background:#E2E8F0;color:#1E293B;}
    .lpe-sec-body{padding:24px 32px;min-height:60px;outline:none;color:#1E293B;font-family:Inter,sans-serif;line-height:1.65;font-size:15px;}
    .lpe-sec-body:focus{background:#FEFCE8;}
    .lpe-sec-body h1,.lpe-sec-body h2,.lpe-sec-body h3{margin:0 0 10px;color:#0F172A;}
    .lpe-sec-body p{margin:0 0 8px;}
    .lpe-sec-body ul{margin:0 0 8px 20px;}
    .lpe-sec-body img{max-width:100%;border-radius:8px;}
    .lpe-sec-body blockquote{border-left:4px solid #3B82F6;padding:12px 16px;margin:8px 0;background:#F8FAFC;border-radius:0 8px 8px 0;font-style:italic;}
    .lpe-sec-ft{padding:3px 10px;border-top:1px solid #E2E8F0;text-align:center;}
    .lpe-sec-ft button{background:none;border:none;color:#94A3B8;font-size:11px;cursor:pointer;}
    .lpe-sec-ft button:hover{color:#3B82F6;}
    .lpe-add{display:flex;align-items:center;justify-content:center;max-width:780px;margin:0 auto;padding:6px;cursor:pointer;color:#475569;font-size:12px;opacity:.3;transition:opacity .2s;}
    .lpe-add:hover{opacity:1;color:#3B82F6;}
    .lpe-drop-zone{height:4px;max-width:780px;margin:0 auto;transition:height .15s,background .15s;border-radius:4px;}
    .lpe-drop-zone.over{height:48px;background:rgba(59,130,246,.15);border:2px dashed #3B82F6;display:flex;align-items:center;justify-content:center;}
    .lpe-drop-zone.over::after{content:'Hier ablegen';color:#3B82F6;font-size:12px;font-weight:600;}
    @media(max-width:768px){
        #lpe-side{display:none!important;}
        #lpe-toolbar{display:none!important;}
        .lpe-sec-body{padding:14px 16px;font-size:14px;}
        .lpe-sec{margin:0 8px;}
    }
    </style>`;

    document.body.appendChild(ov);
    _lpeRenderCanvas(sections);

    ov.querySelector('#lpe-close').onclick = () => { if(confirm('Editor schliessen?')){ov.remove();document.body.style.overflow='';} };
    ov.querySelector('#lpe-save').onclick = () => _lpeSave(pageId, isNew, sections, ov, onSaved);
    ov.addEventListener('keydown', e => { if((e.ctrlKey||e.metaKey)&&e.key==='s'){e.preventDefault();_lpeSave(pageId,isNew,sections,ov,onSaved);} });
}

function _lpeExec(cmd, val) { document.execCommand(cmd, false, val || null); }

function _lpePreview() {
    const ov = document.getElementById('lpe-overlay'); if(!ov) return;
    const sections = document.getElementById('lpe-canvas')._sections;
    const w = window.open('','_blank');
    w.document.write(_lpeBuildHtml(sections, ov));
    w.document.close();
}
