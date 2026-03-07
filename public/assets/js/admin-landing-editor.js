/**
 * glulando.de — Visual Page Builder v4.0
 * Leadkoenig-Style: Section Cards, Drag Handle, Inline Edit
 */

function openLandingPageEditor(pageId, existingPage, onSaved) {
    const isNew = !pageId;
    let page = existingPage || {};
    // Wenn body_html fehlt, per API nachladen
    if (pageId && !page.body_html) {
        API.get(`/admin/landing-pages/${pageId}`).then(d => {
            page = d?.page || d?.data?.page || page;
            _lpeInit(pageId, isNew, page, onSaved);
        });
        return;
    }
    _lpeInit(pageId, isNew, page, onSaved);
}

function _lpeInit(pageId, isNew, page, onSaved) {
    let sections = _lpeParseHtml(page.body_html || '');
    document.getElementById('lpe-overlay')?.remove();
    const ov = document.createElement('div');
    ov.id = 'lpe-overlay';
    ov.style.cssText = 'position:fixed;inset:0;z-index:9999;background:#0F172A;display:flex;flex-direction:column;color:#E2E8F0;font-family:Inter,sans-serif;';
    document.body.style.overflow = 'hidden';

    ov.innerHTML = `
    <div style="display:flex;align-items:center;justify-content:space-between;padding:6px 16px;background:#1E293B;border-bottom:1px solid #334155;flex-shrink:0;">
        <div style="display:flex;align-items:center;gap:10px">
            <button id="lpe-close" style="background:none;border:none;color:#94A3B8;font-size:22px;cursor:pointer">&times;</button>
            <span style="font-weight:600;font-size:14px">✏️ ${H.esc(page.title||'Neue Seite')}</span>
        </div>
        <div id="lpe-tb" style="display:flex;gap:1px;background:#0F172A;border-radius:8px;padding:3px">
            ${['bold:B','italic:I','underline:U'].map(x=>{const[c,l]=x.split(':');return`<button class="lpe-tb" onclick="_lpeX('${c}')">${l}</button>`;}).join('')}
            <span class="lpe-sep"></span>
            ${['H1','H2','H3','P'].map(t=>`<button class="lpe-tb" onclick="_lpeX('formatBlock','${t}')">${t}</button>`).join('')}
            <span class="lpe-sep"></span>
            <button class="lpe-tb" onclick="_lpeX('insertUnorderedList')">☰</button>
            <button class="lpe-tb" onclick="var u=prompt('URL:');if(u)_lpeX('createLink',u)">🔗</button>
            <button class="lpe-tb" onclick="var u=prompt('Bild-URL:');if(u)_lpeX('insertImage',u)">🖼</button>
        </div>
        <div style="display:flex;gap:8px;align-items:center">
            <select id="lpe-style" style="background:#0F172A;color:#E2E8F0;border:1px solid #334155;border-radius:6px;padding:4px 8px;font-size:12px">
                <option>🎨 Modern</option><option>☀️ Clean</option>
            </select>
            <button onclick="_lpePrev()" style="background:#3B82F6;color:#fff;border:none;border-radius:6px;padding:6px 14px;cursor:pointer;font-size:12px;font-weight:600">👁 Vorschau</button>
            <button id="lpe-save" style="background:#EF4444;color:#fff;border:none;border-radius:8px;padding:8px 20px;cursor:pointer;font-weight:700;font-size:13px">💾 Speichern & Zurueck</button>
        </div>
    </div>
    <div style="display:flex;flex:1;overflow:hidden">
        <div id="lpe-side" style="width:220px;background:#1E293B;border-right:1px solid #334155;overflow-y:auto;padding:12px;flex-shrink:0">
            <div class="lsg"><label class="lsl">SEITEN-INFO</label>
                <input id="lpe-title" class="lsi" placeholder="Titel" value="${H.esc(page.title||'')}">
                <input id="lpe-slug" class="lsi" style="font-family:monospace;font-size:11px" placeholder="slug" value="${H.esc(page.slug||'')}">
                <select id="lpe-type" class="lsi"><option value="salespage" ${page.page_type==='salespage'?'selected':''}>Salespage</option><option value="optin" ${page.page_type==='optin'?'selected':''}>Opt-in</option><option value="thankyou" ${page.page_type==='thankyou'?'selected':''}>Danke</option><option value="custom" ${page.page_type==='custom'?'selected':''}>Custom</option></select>
            </div>
            <div class="lsg"><label class="lsl">FARBEN</label>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">
                    <div><span class="lcl">Primary</span><input id="lpe-c1" type="color" value="${page.primary_color||'#1E40AF'}" class="lci"></div>
                    <div><span class="lcl">Hintergrund</span><input id="lpe-c2" type="color" value="${page.background_color||'#FFFFFF'}" class="lci"></div>
                    <div><span class="lcl">Text</span><input id="lpe-c3" type="color" value="${page.text_color||'#111111'}" class="lci"></div>
                    <div><span class="lcl">CTA</span><input id="lpe-c4" type="color" value="${page.cta_color||'#1E40AF'}" class="lci"></div>
                </div>
            </div>
            <div class="lsg"><label class="lsl">SEO</label>
                <input id="lpe-mt" class="lsi" placeholder="Meta Title" value="${H.esc(page.meta_title||'')}">
                <textarea id="lpe-md" class="lsi" placeholder="Meta Description" rows="2">${H.esc(page.meta_description||'')}</textarea>
            </div>
            <div class="lsg"><label class="lsl">STATUS</label>
                <select id="lpe-status" class="lsi"><option value="draft" ${page.status==='draft'?'selected':''}>📝 Entwurf</option><option value="published" ${page.status==='published'?'selected':''}>✅ Live</option></select>
            </div>
        </div>
        <div id="lpe-cv" style="flex:1;overflow-y:auto;background:#1a1f2e;padding:20px 0"></div>
    </div>`;

    // Styles
    const st = document.createElement('style');
    st.textContent = `
    .lpe-tb{background:none;border:none;color:#94A3B8;padding:4px 7px;cursor:pointer;border-radius:4px;font-size:12px}.lpe-tb:hover{background:#334155;color:#fff}
    .lpe-sep{width:1px;background:#334155;margin:0 3px}
    .lsg{margin-bottom:14px}.lsl{font-size:10px;color:#64748B;text-transform:uppercase;letter-spacing:1px;font-weight:700;display:block;margin-bottom:5px}
    .lsi{width:100%;background:#0F172A;color:#E2E8F0;border:1px solid #334155;border-radius:6px;padding:6px 10px;font-size:12px;margin-top:4px;font-family:inherit}
    .lci{width:100%;height:28px;border:1px solid #334155;border-radius:6px;cursor:pointer;padding:1px;background:#0F172A}.lcl{font-size:10px;color:#64748B}
    .ls{background:#fff;max-width:780px;margin:0 auto;border:2px solid transparent;transition:border-color .15s}
    .ls:hover{border-color:#3B82F6}.ls.active{border-color:#3B82F6;box-shadow:0 0 0 3px rgba(59,130,246,.12)}
    .ls.dragging{opacity:.35;border:2px dashed #F59E0B}
    .lsb{display:flex;align-items:center;justify-content:space-between;padding:5px 12px;background:#F1F5F9;border-bottom:1px solid #E2E8F0;font-size:11px;color:#475569;user-select:none}
    .lsb .ldg{cursor:grab;padding:0 6px;font-size:14px;color:#94A3B8}.lsb .ldg:active{cursor:grabbing}
    .lbr button{background:none;border:none;cursor:pointer;padding:2px 5px;font-size:13px;color:#94A3B8;border-radius:4px}.lbr button:hover{background:#E2E8F0;color:#1E293B}
    .lsc{padding:20px 28px;min-height:50px;outline:none;color:#1E293B;font-family:Inter,sans-serif;line-height:1.6;font-size:15px}
    .lsc:focus{background:#FFFBEB}.lsc h1,.lsc h2,.lsc h3{margin:0 0 10px;color:#0F172A}.lsc p{margin:0 0 8px}.lsc ul{margin:0 0 8px 20px}.lsc img{max-width:100%;border-radius:8px}
    .lsc blockquote{border-left:4px solid #3B82F6;padding:12px 16px;margin:8px 0;background:#F8FAFC;border-radius:0 8px 8px 0;font-style:italic}
    .lsf{padding:3px 12px;border-top:1px solid #E2E8F0;text-align:center}
    .lsf button{background:none;border:none;color:#94A3B8;font-size:11px;cursor:pointer}.lsf button:hover{color:#3B82F6}
    .ldz{height:4px;max-width:780px;margin:0 auto;transition:all .15s;border-radius:4px}
    .ldz.over{height:40px;background:rgba(59,130,246,.12);border:2px dashed #3B82F6;display:flex;align-items:center;justify-content:center}
    .ldz.over::after{content:'Hier ablegen';color:#3B82F6;font-size:12px;font-weight:600}
    .ladd{display:flex;align-items:center;justify-content:center;max-width:780px;margin:0 auto;padding:6px;cursor:pointer;color:#475569;font-size:12px;opacity:.3;transition:opacity .15s}.ladd:hover{opacity:1;color:#3B82F6}
    @media(max-width:768px){#lpe-side{display:none!important}#lpe-tb{display:none!important}.lsc{padding:12px 14px;font-size:14px}.ls{margin:0 6px}}
    `;
    ov.appendChild(st);
    document.body.appendChild(ov);

    _lpeRender(sections);
    ov.querySelector('#lpe-close').onclick = () => { if(confirm('Schliessen?')){ov.remove();document.body.style.overflow='';} };
    ov.querySelector('#lpe-save').onclick = () => _lpeSave(pageId,isNew,sections,ov,onSaved);
    ov.addEventListener('keydown', e => { if((e.ctrlKey||e.metaKey)&&e.key==='s'){e.preventDefault();_lpeSave(pageId,isNew,sections,ov,onSaved);} });
}

function _lpeX(cmd,val){document.execCommand(cmd,false,val||null);}
function _lpePrev(){const ov=document.getElementById('lpe-overlay');if(!ov)return;const s=document.getElementById('lpe-cv')._s;const w=window.open('','_blank');w.document.write(_lpeBuild(s,ov));w.document.close();}
