/**
 * glulando.de — Visual Page Builder Core v3.1
 * v3.1: Footer-Defaults werden bei load() initialisiert + renderPreviewHtml() rendert Footer IMMER
 * v3.0: Defensive Array-Checks in render() + renderPreviewHtml()
 * v2.9: load() aktualisiert .b-title nach Laden
 * v2.8: expose markDirty for footer/plugin saves
 * v2.7: Footer preview on stage + in preview HTML
 */
window.LPBuilder = (function() {
    var pageId = 0;
    var pageSlug = '';
    var data = { sections: [], globalStyles: {} };
    var hist = [];
    var histIdx = -1;
    var dirty = false;
    var autoSaveTimer = null;
    var selectedEl = null;
    var dragData = null;
    var _dropIdx = -1;
    var _dndInd = null;

    /* v3.1: Default Footer-Config fuer Seiten ohne footer in globalStyles */
    var DEFAULT_FOOTER = { layout:'inline', bgColor:'transparent', textColor:'#6B7280', borderTop:'1px solid #E5E7EB',
        fontSize:12, padding:12, columns:1, showPowered:true, copyrightText:'\u00a9 {year}',
        companyName:'', companyDesc:'', links:[
            {label:'Impressum',url:'/legal/impressum'},{label:'Datenschutz',url:'/legal/datenschutz'},{label:'AGB',url:'/legal/agb'}
        ], social:{}, about:{} };

    function ensureFooter() {
        if (!data.globalStyles) data.globalStyles = {};
        if (!data.globalStyles.footer) data.globalStyles.footer = JSON.parse(JSON.stringify(DEFAULT_FOOTER));
    }

    function init(id) { pageId = id; load(); initKeyboard(); window.addEventListener('beforeunload', function(e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } }); }

    function _exit() {
        if (dirty && !confirm('Ungespeicherte \u00c4nderungen verwerfen?')) return;
        if (Router._builderCleanup) { Router._builderCleanup(); Router._builderCleanup = null; }
        Router.navigate('/admin/landing-pages');
    }

    function getDndInd() { if (!_dndInd) { _dndInd = document.createElement('div'); _dndInd.className = 'b-dnd-ind'; } return _dndInd; }
    function hideDndInd() { if (_dndInd && _dndInd.parentNode) _dndInd.remove(); }
    function calcDropIdx(col, y) {
        var els = col.querySelectorAll(':scope > .b-element');
        for (var i = 0; i < els.length; i++) { var r = els[i].getBoundingClientRect(); if (y < r.top + r.height / 2) return i; }
        return els.length;
    }
    function showDndInd(col, idx) {
        if (_dndInd && _dndInd.parentNode) _dndInd.remove();
        var ind = getDndInd(); var els = col.querySelectorAll(':scope > .b-element');
        if (idx < els.length) col.insertBefore(ind, els[idx]);
        else { var btn = col.querySelector('.b-add-el'); btn ? col.insertBefore(ind, btn) : col.appendChild(ind); }
    }

    function openPreview() {
        if (!data.sections.length) { Toast.info('F\u00fcge zuerst Inhalte hinzu'); return; }
        var html = renderPreviewHtml();
        var overlay = document.getElementById('builder-preview-overlay');
        var frame = document.getElementById('builder-preview-frame');
        if (!overlay || !frame) return;
        overlay.style.display = 'block';
        var doc = frame.contentDocument || frame.contentWindow.document;
        doc.open(); doc.write(html); doc.close();
        var onKey = function(e) { if (e.key === 'Escape') { overlay.style.display = 'none'; document.removeEventListener('keydown', onKey); } };
        document.addEventListener('keydown', onKey);
    }

    function renderPreviewHtml() {
        var gs = data.globalStyles || {};
        var font = gs.fontFamily || 'Inter';
        var primary = gs.primaryColor || '#8b5cf6';
        var bg = gs.bgColor || '#ffffff';
        var text = gs.textColor || '#1f2937';
        var h = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            + '<link href="https://fonts.googleapis.com/css2?family=' + encodeURIComponent(font) + ':wght@400;600;700;800&display=swap" rel="stylesheet">'
            + '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">'
            + '<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:"' + font + '",system-ui,sans-serif;color:' + text + ';background:' + bg + ';line-height:1.6}'
            + 'img{max-width:100%;height:auto}a{color:inherit}details summary{cursor:pointer}</style></head><body>';
        data.sections.forEach(function(sec) {
            var sBg = sec.bg || bg;
            var sPad = typeof sec.padding === 'string' ? sec.padding : '60px 0';
            var bgImg = sec.bgImage ? 'background-image:url(\'' + sec.bgImage + '\');background-size:cover;background-position:center;' : '';
            h += '<section style="background:' + sBg + ';padding:' + sPad + ';' + bgImg + '">';
            h += '<div style="max-width:1200px;margin:0 auto;padding:0 24px">';
            var cols = Array.isArray(sec.columns) ? sec.columns : [];
            if (cols.length > 1) {
                h += '<div style="display:grid;grid-template-columns:' + cols.map(function(c) { return widthToFr(c.width); }).join(' ') + ';gap:24px;align-items:start">';
                cols.forEach(function(col) { h += '<div>'; (col.elements || []).forEach(function(el) { h += renderElHtml(el, primary); }); h += '</div>'; });
                h += '</div>';
            } else { cols.forEach(function(col) { (col.elements || []).forEach(function(el) { h += renderElHtml(el, primary); }); }); }
            h += '</div></section>';
        });
        /* v3.1 FIX: Footer IMMER rendern — ohne if(fc) Guard. renderHtml() nutzt Defaults intern */
        if (window.LPBuilderFooter) {
            h += LPBuilderFooter.renderHtml();
        }
        h += '</body></html>';
        return h;
    }

    function renderElHtml(el, primary) {
        var t = el.type || ''; var c = el.content || {}; var s = el.styles || {};
        var st = stylesToCss(s);
        switch(t) {
            case 'headline': return '<' + (c.tag||'h2') + ' style="' + st + '">' + (c.html || esc(c.text||'\u00dcberschrift')) + '</' + (c.tag||'h2') + '>';
            case 'text': return '<div style="' + st + '">' + (c.html || esc(c.text||'')) + '</div>';
            case 'image':
                var src = c.src||c.url||''; if (!src) return '';
                var mw = s.maxWidth || '100%'; var ih = s.height || ''; var fit = s.objectFit || 'cover';
                var align = s.textAlign || 'center';
                var justify = align === 'left' ? 'flex-start' : align === 'right' ? 'flex-end' : 'center';
                var imgSt = 'max-width:' + mw + ';width:100%;display:block;border-radius:' + (c.borderRadius||'8px');
                if (ih && ih !== 'auto') imgSt += ';height:' + ih + ';object-fit:' + fit;
                return '<div style="display:flex;justify-content:' + justify + '"><img src="' + esc(src) + '" alt="' + esc(c.alt||'') + '" style="' + imgSt + '" loading="lazy"></div>';
            case 'button':
                var bAlign = s.textAlign || 'center';
                var bBg = s.bgColor || primary;
                var bW = s.btnWidth === '100%' ? 'display:block;width:100%' : 'display:inline-block';
                var bOutline = (bBg === 'transparent') ? ';border:2px solid ' + (s.color||primary) : '';
                return '<div style="text-align:' + bAlign + '">'
                    + '<a href="' + esc(c.url||'#') + '" style="' + bW + ';background:' + bBg + ';color:' + (s.color||'#fff') + ';padding:' + (s.padding||'14px 32px') + ';border-radius:' + (s.borderRadius||'12px') + ';font-size:' + (s.fontSize||'18px') + ';font-weight:700;text-decoration:none;text-align:center' + bOutline + '">' + esc(c.text||'Button') + '</a>'
                    + '</div>';
            case 'video': var url = c.embedUrl||''; return url ? '<div style="position:relative;padding-bottom:56.25%;height:0;border-radius:12px;overflow:hidden"><iframe src="' + esc(url) + '" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" allowfullscreen></iframe></div>' : '';
            case 'divider': return '<hr style="border:none;border-top:' + (s.thickness||'1') + 'px solid ' + (s.color||'#e2e8f0') + ';margin:' + (s.margin||'24px 0') + '">';
            case 'spacer': return '<div style="height:' + (c.height||'40px') + '"></div>';
            case 'list': var items = c.items||[]; var icon = c.icon||'\u2713'; var li = ''; items.forEach(function(i) { var txt = typeof i === 'string' ? i : (i.text||''); li += '<li style="display:flex;gap:8px;margin-bottom:8px"><span style="color:' + primary + ';font-weight:700">' + icon + '</span><span>' + esc(txt) + '</span></li>'; }); return '<ul style="list-style:none;padding:0;' + st + '">' + li + '</ul>';
            case 'testimonial': var stars = ''; for(var i=0;i<(c.rating||5);i++) stars+='\u2605'; return '<div style="background:#f8fafc;border-radius:16px;padding:24px;' + st + '"><div style="color:#f59e0b;margin-bottom:8px">' + stars + '</div><p style="font-style:italic;margin-bottom:12px">"' + esc(c.quote||c.text||'') + '"</p><div style="font-weight:600">' + esc(c.author||'') + '</div></div>';
            case 'faq': var fh = ''; (c.items||[]).forEach(function(f) { fh += '<details style="background:#f8fafc;border-radius:12px;padding:16px;margin-bottom:8px"><summary style="font-weight:600">' + esc(f.question||f.q||'') + '</summary><p style="margin-top:12px;opacity:.8">' + esc(f.answer||f.a||'') + '</p></details>'; }); return fh;
            case 'price_box': var ph = '<div style="background:#fff;border:2px solid #e2e8f0;border-radius:16px;padding:32px;text-align:center"><h3>' + esc(c.title||'') + '</h3><div style="font-size:36px;font-weight:800;color:' + primary + ';margin:8px 0 16px">' + esc(c.price||'') + '</div><ul style="list-style:none;padding:0;margin-bottom:24px">'; (c.features||[]).forEach(function(f) { ph += '<li style="padding:6px 0;border-bottom:1px solid #f3f4f6">\u2713 ' + esc(typeof f==='string'?f:(f.text||'')) + '</li>'; }); return ph + '</ul><a href="' + esc(c.buttonUrl||'#') + '" style="display:inline-block;background:' + primary + ';color:#fff;padding:12px 28px;border-radius:10px;font-weight:700;text-decoration:none">' + esc(c.buttonText||'Kaufen') + '</a></div>';
            case 'icon': return '<div style="text-align:center;font-size:' + (s.fontSize||'48px') + ';' + st + '">' + (c.icon||'\u2B50') + '</div>';
            case 'html': return c.html || '';
            case 'countdown': return '<div style="text-align:center;padding:20px;background:#f3f4f6;border-radius:12px;font-size:24px;font-weight:700">[Countdown]</div>';
            case 'star_rating':
                var r = parseFloat(c.rating)||4.5, cnt = parseInt(c.count)||0, lb = c.label||'';
                var sr = ''; for(var j=1;j<=5;j++) sr += j<=Math.floor(r)?'\u2605':'\u2606';
                var sub = ''; if(cnt||lb) sub = '<div style="font-size:15px;color:#475569;margin-top:4px;font-weight:600">' + r.toFixed(1) + '/5' + (cnt ? ' \u2014 ' + cnt + (lb ? ' ' + esc(lb) : '') : '') + '</div>';
                return '<div style="text-align:center;padding:16px"><div style="font-size:28px;color:#f59e0b;letter-spacing:4px">' + sr + '</div>' + sub + '</div>';
            case 'counter':
                var col = c.color || primary;
                var ch = '<div style="display:flex;justify-content:center;gap:40px;flex-wrap:wrap;padding:20px 0">';
                (c.items||[]).forEach(function(it) {
                    ch += '<div style="text-align:center">';
                    if (it.icon) ch += '<i class="fas ' + esc(it.icon) + '" style="color:' + col + ';font-size:20px;margin-bottom:6px;display:block"></i>';
                    ch += '<div style="font-size:36px;font-weight:800;color:' + col + '">' + esc(it.number||'0') + esc(it.suffix||'') + '</div>';
                    ch += '<div style="font-size:13px;color:#64748b">' + esc(it.label||'') + '</div></div>';
                });
                return ch + '</div>';
            default: return '';
        }
    }

    function stylesToCss(s) {
        var map = {fontSize:'font-size',color:'color',textAlign:'text-align',fontWeight:'font-weight',lineHeight:'line-height',margin:'margin',padding:'padding',borderRadius:'border-radius',bgColor:'background',maxWidth:'max-width'};
        var css = ''; for (var k in s) { if (map[k] && s[k] !== '') css += map[k] + ':' + s[k] + ';'; } return css;
    }
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    async function load() {
        try {
            var r = await API.get('/admin/lp-builder/' + pageId);
            if (r && r.success !== false) {
                data = r.pageData || { sections: [], globalStyles: {} };
                if (r.page && r.page.slug) pageSlug = r.page.slug;
                if (r.page && r.page.title) { var tEl = document.querySelector('.b-title'); if (tEl) tEl.textContent = r.page.title; }
                /* v3.1 FIX: Footer-Defaults initialisieren wenn nicht in DB vorhanden */
                ensureFooter();
                pushHistory(); render();
            } else { render(); }
        } catch (e) { Toast.error('Laden fehlgeschlagen'); render(); }
    }

    async function save(silent) {
        if (!data.sections.length && pageId === 'new') { if (!silent) Toast.info('F\u00fcge zuerst Inhalte hinzu'); return; }
        try {
            var r = await API.post('/admin/lp-builder/' + pageId + '/save', { pageData: data });
            if (r && r.saved) {
                dirty = false; if (!silent) Toast.success('Gespeichert'); updateStatus('Gespeichert');
                if (r.isNew && r.id) { pageId = r.id; if (r.slug) pageSlug = r.slug; window.history.replaceState(null, '', '/admin/page-builder/' + r.id); }
            }
        } catch (e) { Toast.error('Speichern fehlgeschlagen'); }
    }

    async function publish() {
        if (pageId === 'new') { await save(true); if (pageId === 'new') { Toast.error('Erst speichern'); return; } } else { await save(true); }
        try {
            var r = await API.post('/admin/lp-builder/' + pageId + '/publish');
            if (r && r.published) { Toast.success('Ver\u00f6ffentlicht!'); if (r.slug) pageSlug = r.slug; }
            else { Toast.error(r && r.message || 'Fehler'); }
        } catch (e) { Toast.error('Publish fehlgeschlagen'); }
    }

    function autoSave() {
        if (pageId === 'new') { updateStatus('Nicht gespeichert'); return; }
        if (autoSaveTimer) clearTimeout(autoSaveTimer);
        autoSaveTimer = setTimeout(function() { save(true); }, 3000);
        updateStatus('Ungespeichert...');
    }
    function updateStatus(t) { var el = document.getElementById('b-save-status'); if (el) el.textContent = t; }

    function render() {
        var canvas = document.getElementById('builder-canvas');
        if (!canvas) return;
        canvas.innerHTML = '';
        if (!data.sections.length) {
            canvas.innerHTML = '<div class="builder-empty" onclick="LPBuilder.addSection()"><i class="fas fa-plus-circle"></i><p>Klicke hier um eine Section hinzuzuf\u00fcgen</p></div>';
            return;
        }
        data.sections.forEach(function(sec, si) {
            var secEl = document.createElement('div'); secEl.className = 'b-section'; secEl.dataset.idx = si;
            if (sec.bg) secEl.style.background = sec.bg;
            if (typeof sec.padding === 'string') secEl.style.padding = sec.padding;
            secEl.innerHTML = '<div class="b-sec-bar"><span class="b-sec-drag" title="Verschieben"><i class="fas fa-grip-vertical"></i></span><span class="b-sec-label">Section ' + (si+1) + '</span><div class="b-sec-actions"><button onclick="LPBuilder.editSection(' + si + ')" title="Einstellungen"><i class="fas fa-cog"></i></button><button onclick="LPBuilder.changeLayout(' + si + ')" title="Layout"><i class="fas fa-columns"></i></button><button onclick="LPBuilder.addSection(' + (si+1) + ')" title="Section danach"><i class="fas fa-plus"></i></button><button onclick="LPBuilder.removeSection(' + si + ')" title="L\u00f6schen"><i class="fas fa-trash"></i></button></div></div>';
            var grid = document.createElement('div'); grid.className = 'b-columns';
            var cols = Array.isArray(sec.columns) ? sec.columns : [];
            if (cols.length > 1) { grid.style.gridTemplateColumns = cols.map(function(c) { return widthToFr(c.width); }).join(' '); }
            cols.forEach(function(col, ci) {
                var colEl = document.createElement('div'); colEl.className = 'b-column'; colEl.dataset.sec = si; colEl.dataset.col = ci;
                (col.elements || []).forEach(function(el, ei) {
                    var w = document.createElement('div'); w.className = 'b-element' + (selectedEl === el.id ? ' b-el-selected' : '');
                    w.dataset.sec = si; w.dataset.col = ci; w.dataset.el = ei; w.dataset.elId = el.id;
                    w.draggable = true;
                    w.addEventListener('dragstart', onElDragStart);
                    w.addEventListener('dragend', onElDragEnd);
                    w.addEventListener('click', function(e) { e.stopPropagation(); selectElement(si, ci, ei); });
                    var ct = document.createElement('div'); ct.className = 'b-el-content';
                    ct.innerHTML = window.LPBuilderElements ? LPBuilderElements.render(el) : '<div>' + el.type + '</div>';
                    ct.querySelectorAll('a,img').forEach(function(n) { n.draggable = false; });
                    ct.querySelectorAll('[contenteditable]').forEach(function(n) { n.draggable = false; });
                    w.appendChild(ct);
                    var bar = document.createElement('div'); bar.className = 'b-el-bar';
                    bar.innerHTML = '<span class="b-el-drag"><i class="fas fa-grip-vertical"></i></span><span class="b-el-type">' + el.type + '</span><button onclick="event.stopPropagation();LPBuilder.moveEl('+si+','+ci+','+ei+',-1)"><i class="fas fa-arrow-up"></i></button><button onclick="event.stopPropagation();LPBuilder.moveEl('+si+','+ci+','+ei+',1)"><i class="fas fa-arrow-down"></i></button><button onclick="event.stopPropagation();LPBuilder.duplicateEl('+si+','+ci+','+ei+')"><i class="fas fa-copy"></i></button><button onclick="event.stopPropagation();LPBuilder.removeEl('+si+','+ci+','+ei+')"><i class="fas fa-trash"></i></button>';
                    w.appendChild(bar);
                    colEl.appendChild(w);
                });
                colEl.addEventListener('dragover', onColDragOver);
                colEl.addEventListener('dragleave', onColDragLeave);
                colEl.addEventListener('drop', onColDrop);
                var ab = document.createElement('div'); ab.className = 'b-add-el'; ab.innerHTML = '<i class="fas fa-plus"></i> Element';
                ab.onclick = function() { if (window.LPBuilderSidebar) LPBuilderSidebar.showFor(si, ci); }; colEl.appendChild(ab); grid.appendChild(colEl);
            });
            secEl.appendChild(grid); canvas.appendChild(secEl);
        });
        if (window.LPBuilderFooter) {
            var fHtml = LPBuilderFooter.renderHtml();
            if (fHtml) {
                var ftr = document.createElement('div');
                ftr.className = 'b-footer-preview';
                ftr.style.cssText = 'cursor:pointer;opacity:.92;border:2px dashed #cbd5e1;border-radius:8px;margin:8px 0;position:relative;overflow:hidden';
                ftr.innerHTML = '<div style="position:absolute;top:6px;right:8px;background:#8b5cf6;color:#fff;font-size:10px;padding:2px 8px;border-radius:4px;z-index:2;pointer-events:none"><i class="fas fa-shoe-prints" style="margin-right:3px"></i>Footer</div>' + fHtml;
                ftr.onclick = function() { LPBuilderFooter.showPanel(); };
                canvas.appendChild(ftr);
            }
        }
        var as = document.createElement('div'); as.className = 'b-add-section'; as.innerHTML = '<i class="fas fa-plus-circle"></i> Section hinzuf\u00fcgen';
        as.onclick = function() { addSection(); }; canvas.appendChild(as); initSectionDnD();
    }

    function addSection(afterIdx) {
        var idx = (afterIdx !== undefined) ? afterIdx : data.sections.length;
        data.sections.splice(idx, 0, { id: 's_' + rnd(), bg: '#ffffff', padding: '60px 0', bgImage: '', columns: [{ id: 'c_' + rnd(), width: '1', elements: [] }] });
        changed(); render(); if (window.LPBuilderSidebar) LPBuilderSidebar.showLayoutPicker(idx);
    }
    function removeSection(i) { if (!confirm('Section l\u00f6schen?')) return; data.sections.splice(i, 1); changed(); render(); }
    function editSection(i) { selectedEl = null; if (window.LPBuilderSettings && LPBuilderSettings.showSection) LPBuilderSettings.showSection(data.sections[i], i); }
    function changeLayout(i) { if (window.LPBuilderSidebar) LPBuilderSidebar.showLayoutPicker(i); }
    function setLayout(si, layout) {
        var sec = data.sections[si]; if (!sec) return; var w = layout.split(' '); var old = sec.columns || [];
        sec.columns = w.map(function(v, i) { return old[i] ? Object.assign({}, old[i], { width: v }) : { id: 'c_' + rnd(), width: v, elements: [] }; });
        if (old.length > w.length) { var last = sec.columns[sec.columns.length-1]; for (var i=w.length;i<old.length;i++) last.elements = last.elements.concat(old[i].elements||[]); }
        changed(); render();
    }
    function addElement(si, ci, type) {
        var el = window.LPBuilderElements ? LPBuilderElements.create(type) : { id: 'e_' + rnd(), type: type, content: {}, styles: {} };
        data.sections[si].columns[ci].elements.push(el); changed(); render(); selectElement(si, ci, data.sections[si].columns[ci].elements.length - 1);
    }
    function removeEl(si, ci, ei) { data.sections[si].columns[ci].elements.splice(ei, 1); selectedEl = null; changed(); render(); }
    function moveEl(si, ci, ei, dir) { var els = data.sections[si].columns[ci].elements; var ni = ei + dir; if (ni < 0 || ni >= els.length) return; var tmp = els[ei]; els[ei] = els[ni]; els[ni] = tmp; changed(); render(); }
    function duplicateEl(si, ci, ei) { var cp = JSON.parse(JSON.stringify(data.sections[si].columns[ci].elements[ei])); cp.id = 'e_' + rnd(); data.sections[si].columns[ci].elements.splice(ei + 1, 0, cp); changed(); render(); }

    function selectElement(si, ci, ei) {
        var el = data.sections[si] && data.sections[si].columns[ci] && data.sections[si].columns[ci].elements[ei]; if (!el) return;
        var alreadySelected = (selectedEl === el.id);
        if (!alreadySelected) { selectedEl = el.id; render(); }
        if (window.LPBuilderSettings && LPBuilderSettings.showElement) LPBuilderSettings.showElement(el, si, ci, ei);
        if (window.innerWidth < 768) { var s = document.getElementById('builder-settings'); if (s) s.classList.add('open'); }
    }

    function updateElement(si, ci, ei, u) {
        var el = data.sections[si] && data.sections[si].columns[ci] && data.sections[si].columns[ci].elements[ei]; if (!el) return;
        if (u.content) el.content = Object.assign({}, el.content, u.content);
        if (u.styles) el.styles = Object.assign({}, el.styles, u.styles);
        changed(); render();
    }

    function updateElementSilent(si, ci, ei, u) {
        var el = data.sections[si] && data.sections[si].columns[ci] && data.sections[si].columns[ci].elements[ei]; if (!el) return;
        if (u.content) el.content = Object.assign({}, el.content, u.content);
        if (u.styles) el.styles = Object.assign({}, el.styles, u.styles);
        changed();
    }

    function onElDragStart(e) {
        if (e.target.closest && e.target.closest('[contenteditable=true]')) { e.preventDefault(); return; }
        var w = e.target.closest('.b-element'); if (!w) return;
        e.stopPropagation();
        dragData = { type: 'move', sec: +w.dataset.sec, col: +w.dataset.col, el: +w.dataset.el };
        e.dataTransfer.effectAllowed = 'copyMove'; e.dataTransfer.setData('text/plain', 'move');
        w.style.opacity = '0.35';
    }
    function onElDragEnd(e) { var w = e.target.closest('.b-element'); if (w) w.style.opacity = ''; hideDndInd(); dragData = null; _dropIdx = -1; }
    function onColDragOver(e) { e.preventDefault(); var col = e.currentTarget; col.classList.add('b-col-over'); _dropIdx = calcDropIdx(col, e.clientY); showDndInd(col, _dropIdx); }
    function onColDragLeave(e) { var col = e.currentTarget; var rel = e.relatedTarget; if (rel && col.contains(rel)) return; col.classList.remove('b-col-over'); hideDndInd(); _dropIdx = -1; }
    function onColDrop(e) {
        e.preventDefault(); e.stopPropagation();
        var col = e.currentTarget; col.classList.remove('b-col-over');
        var tS = +col.dataset.sec, tC = +col.dataset.col;
        var idx = (_dropIdx >= 0) ? _dropIdx : calcDropIdx(col, e.clientY);
        hideDndInd(); _dropIdx = -1;
        var nt = e.dataTransfer.getData('element-type');
        if (nt) {
            var ne = window.LPBuilderElements ? LPBuilderElements.create(nt) : { id: 'e_' + rnd(), type: nt, content: {}, styles: {} };
            data.sections[tS].columns[tC].elements.splice(idx, 0, ne);
            changed(); render(); selectElement(tS, tC, idx); dragData = null; return;
        }
        if (dragData && dragData.type === 'move') {
            var srcEls = data.sections[dragData.sec].columns[dragData.col].elements;
            var mv = srcEls.splice(dragData.el, 1)[0];
            if (mv) {
                if (dragData.sec === tS && dragData.col === tC && dragData.el < idx) idx--;
                data.sections[tS].columns[tC].elements.splice(idx, 0, mv); changed(); render();
            }
        }
        dragData = null;
    }

    function initSectionDnD() {
        document.querySelectorAll('.b-section').forEach(function(sec) {
            var h = sec.querySelector('.b-sec-drag'); if (!h) return;
            h.addEventListener('mousedown', function() { sec.draggable = true; });
            sec.addEventListener('dragend', function() { sec.draggable = false; sec.classList.remove('b-dragging'); });
            sec.addEventListener('dragstart', function(e) { dragData = { type: 'section', idx: +sec.dataset.idx }; sec.classList.add('b-dragging'); });
            sec.addEventListener('dragover', function(e) { if (dragData && dragData.type === 'section') { e.preventDefault(); sec.classList.add('b-sec-over'); } });
            sec.addEventListener('dragleave', function() { sec.classList.remove('b-sec-over'); });
            sec.addEventListener('drop', function(e) {
                sec.classList.remove('b-sec-over');
                if (!dragData || dragData.type !== 'section') return;
                e.stopPropagation(); var f = dragData.idx, t = +sec.dataset.idx;
                if (f === t) return;
                var m = data.sections.splice(f, 1)[0]; data.sections.splice(t, 0, m);
                changed(); render(); dragData = null;
            });
        });
    }

    function pushHistory() { hist = hist.slice(0, histIdx + 1); hist.push(JSON.stringify(data)); if (hist.length > 50) hist.shift(); histIdx = hist.length - 1; }
    function undo() { if (histIdx > 0) { histIdx--; data = JSON.parse(hist[histIdx]); dirty = true; render(); } }
    function redo() { if (histIdx < hist.length - 1) { histIdx++; data = JSON.parse(hist[histIdx]); dirty = true; render(); } }
    function changed() { dirty = true; pushHistory(); autoSave(); }
    function markDirty() { changed(); }
    function initKeyboard() { document.addEventListener('keydown', function(e) { if ((e.ctrlKey||e.metaKey)&&e.key==='z'&&!e.shiftKey){e.preventDefault();undo();} if ((e.ctrlKey||e.metaKey)&&(e.key==='y'||(e.key==='z'&&e.shiftKey))){e.preventDefault();redo();} if ((e.ctrlKey||e.metaKey)&&e.key==='s'){e.preventDefault();save();} }); }
    function setPreview(mode) { var c = document.getElementById('builder-canvas'); if (!c) return; c.style.maxWidth = mode==='mobile'?'375px':mode==='tablet'?'768px':'100%'; c.style.margin = mode==='desktop'?'0':'0 auto'; document.querySelectorAll('.b-preview-btn').forEach(function(b) { b.classList.toggle('active', b.dataset.mode === mode); }); }
    function rnd() { return Math.random().toString(36).substr(2, 6); }
    function widthToFr(w) { return ({ '1/4':'1fr','1/3':'1fr','1/2':'1fr','2/3':'2fr','3/4':'3fr','2/4':'2fr','1':'1fr' })[w] || '1fr'; }

    return {
        init:init, save:save, publish:publish, render:render, load:load, openPreview:openPreview,
        getData:function(){return data;}, setData:function(d){data=d;changed();render();},
        markDirty:markDirty,
        addSection:addSection, removeSection:removeSection, editSection:editSection, changeLayout:changeLayout, setLayout:setLayout,
        addElement:addElement, removeEl:removeEl, moveEl:moveEl, duplicateEl:duplicateEl, selectElement:selectElement,
        updateElement:updateElement, updateElementSilent:updateElementSilent,
        setPreview:setPreview, undo:undo, redo:redo, _exit:_exit, getSlug:function(){return pageSlug;}, getPageId:function(){return pageId;}
    };
})();
