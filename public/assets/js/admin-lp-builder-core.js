/**
 * glulando.de — Visual Page Builder Core v1.3
 * FIX: id=new handling, Vorschau-Link, kein AutoSave bei neuen Seiten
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

    function init(id) {
        pageId = id;
        load();
        initKeyboard();
        window.addEventListener('beforeunload', function(e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    }

    function _exit() {
        if (dirty && !confirm('Ungespeicherte Aenderungen verwerfen?')) return;
        if (Router._builderCleanup) { Router._builderCleanup(); Router._builderCleanup = null; }
        Router.navigate('/admin/landing-pages');
    }

    function getSlug() { return pageSlug; }
    function getPageId() { return pageId; }

    async function load() {
        try {
            var r = await API.get('/admin/lp-builder/' + pageId);
            if (r && r.success !== false) {
                data = r.pageData || { sections: [], globalStyles: {} };
                if (r.page && r.page.slug) pageSlug = r.page.slug;
                pushHistory();
                render();
                updatePreviewBtn();
            } else { render(); }
        } catch (e) { Toast.error('Laden fehlgeschlagen'); render(); }
    }

    async function save(silent) {
        if (!data.sections.length && pageId === 'new') {
            if (!silent) Toast.info('Fuege zuerst Inhalte hinzu');
            return;
        }
        try {
            var r = await API.post('/admin/lp-builder/' + pageId + '/save', { pageData: data });
            if (r && r.saved) {
                dirty = false;
                if (!silent) Toast.success('Gespeichert');
                updateStatus('Gespeichert');
                // Neue Seite: ID+URL aktualisieren
                if (r.isNew && r.id) {
                    pageId = r.id;
                    if (r.slug) pageSlug = r.slug;
                    window.history.replaceState(null, '', '/admin/page-builder/' + r.id);
                    updatePreviewBtn();
                }
            }
        } catch (e) { Toast.error('Speichern fehlgeschlagen'); }
    }

    async function publish() {
        if (pageId === 'new') {
            await save(true);
            if (pageId === 'new') { Toast.error('Erst speichern'); return; }
        } else {
            await save(true);
        }
        try {
            var r = await API.post('/admin/lp-builder/' + pageId + '/publish');
            if (r && r.published) {
                Toast.success('Veroeffentlicht!');
                if (r.slug) pageSlug = r.slug;
                updatePreviewBtn();
            } else { Toast.error(r && r.message || 'Fehler'); }
        } catch (e) { Toast.error('Publish fehlgeschlagen'); }
    }

    function updatePreviewBtn() {
        var btn = document.getElementById('b-preview-link');
        if (!btn) return;
        if (pageSlug && pageId !== 'new') {
            btn.href = '/p/' + pageSlug;
            btn.style.display = 'flex';
        } else {
            btn.style.display = 'none';
        }
    }

    function autoSave() {
        // Kein AutoSave bei neuen Seiten — nur manuell speichern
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
            canvas.innerHTML = '<div class="builder-empty" onclick="LPBuilder.addSection()">'
                + '<i class="fas fa-plus-circle"></i><p>Klicke hier um eine Section hinzuzufuegen</p></div>';
            return;
        }

        data.sections.forEach(function(sec, si) {
            var secEl = document.createElement('div');
            secEl.className = 'b-section';
            secEl.dataset.idx = si;
            if (sec.bg) secEl.style.background = sec.bg;
            if (sec.padding) secEl.style.padding = sec.padding;

            secEl.innerHTML = '<div class="b-sec-bar">'
                + '<span class="b-sec-drag" title="Verschieben"><i class="fas fa-grip-vertical"></i></span>'
                + '<span class="b-sec-label">Section ' + (si+1) + '</span>'
                + '<div class="b-sec-actions">'
                + '<button onclick="LPBuilder.editSection(' + si + ')" title="Einstellungen"><i class="fas fa-cog"></i></button>'
                + '<button onclick="LPBuilder.changeLayout(' + si + ')" title="Layout aendern"><i class="fas fa-columns"></i></button>'
                + '<button onclick="LPBuilder.addSection(' + (si+1) + ')" title="Section danach"><i class="fas fa-plus"></i></button>'
                + '<button onclick="LPBuilder.removeSection(' + si + ')" title="Loeschen"><i class="fas fa-trash"></i></button>'
                + '</div></div>';

            var grid = document.createElement('div');
            grid.className = 'b-columns';
            var cols = sec.columns || [];
            if (cols.length > 1) {
                grid.style.gridTemplateColumns = cols.map(function(c) { return widthToFr(c.width); }).join(' ');
            }

            cols.forEach(function(col, ci) {
                var colEl = document.createElement('div');
                colEl.className = 'b-column';
                colEl.dataset.sec = si;
                colEl.dataset.col = ci;

                (col.elements || []).forEach(function(el, ei) {
                    var elWrap = document.createElement('div');
                    elWrap.className = 'b-element' + (selectedEl === el.id ? ' b-el-selected' : '');
                    elWrap.dataset.sec = si;
                    elWrap.dataset.col = ci;
                    elWrap.dataset.el = ei;
                    elWrap.dataset.elId = el.id;
                    elWrap.draggable = true;
                    elWrap.addEventListener('dragstart', onElDragStart);
                    elWrap.addEventListener('click', function(e) { e.stopPropagation(); selectElement(si, ci, ei); });

                    var content = document.createElement('div');
                    content.className = 'b-el-content';
                    content.innerHTML = window.LPBuilderElements ? LPBuilderElements.render(el) : '<div>' + el.type + '</div>';
                    elWrap.appendChild(content);

                    var bar = document.createElement('div');
                    bar.className = 'b-el-bar';
                    bar.innerHTML = '<span class="b-el-drag"><i class="fas fa-grip-vertical"></i></span>'
                        + '<span class="b-el-type">' + el.type + '</span>'
                        + '<button onclick="event.stopPropagation();LPBuilder.moveEl(' + si + ',' + ci + ',' + ei + ',-1)"><i class="fas fa-arrow-up"></i></button>'
                        + '<button onclick="event.stopPropagation();LPBuilder.moveEl(' + si + ',' + ci + ',' + ei + ',1)"><i class="fas fa-arrow-down"></i></button>'
                        + '<button onclick="event.stopPropagation();LPBuilder.duplicateEl(' + si + ',' + ci + ',' + ei + ')"><i class="fas fa-copy"></i></button>'
                        + '<button onclick="event.stopPropagation();LPBuilder.removeEl(' + si + ',' + ci + ',' + ei + ')"><i class="fas fa-trash"></i></button>';
                    elWrap.appendChild(bar);
                    colEl.appendChild(elWrap);
                });

                colEl.addEventListener('dragover', onColDragOver);
                colEl.addEventListener('dragleave', onColDragLeave);
                colEl.addEventListener('drop', onColDrop);

                var addBtn = document.createElement('div');
                addBtn.className = 'b-add-el';
                addBtn.innerHTML = '<i class="fas fa-plus"></i> Element';
                addBtn.onclick = function() { if (window.LPBuilderSidebar) LPBuilderSidebar.showFor(si, ci); };
                colEl.appendChild(addBtn);
                grid.appendChild(colEl);
            });

            secEl.appendChild(grid);
            canvas.appendChild(secEl);
        });

        var addSec = document.createElement('div');
        addSec.className = 'b-add-section';
        addSec.innerHTML = '<i class="fas fa-plus-circle"></i> Section hinzufuegen';
        addSec.onclick = function() { addSection(); };
        canvas.appendChild(addSec);
        initSectionDnD();
    }

    function addSection(afterIdx) {
        var idx = (afterIdx !== undefined) ? afterIdx : data.sections.length;
        data.sections.splice(idx, 0, {
            id: 's_' + rnd(), bg: '#ffffff', padding: '60px 0', bgImage: '',
            columns: [{ id: 'c_' + rnd(), width: '1', elements: [] }]
        });
        changed(); render();
        if (window.LPBuilderSidebar) LPBuilderSidebar.showLayoutPicker(idx);
    }

    function removeSection(idx) { if (!confirm('Section loeschen?')) return; data.sections.splice(idx, 1); changed(); render(); }
    function editSection(idx) { selectedEl = null; if (window.LPBuilderSettings && LPBuilderSettings.showSection) LPBuilderSettings.showSection(data.sections[idx], idx); }
    function changeLayout(si) { if (window.LPBuilderSidebar) LPBuilderSidebar.showLayoutPicker(si); }

    function setLayout(si, layout) {
        var sec = data.sections[si]; if (!sec) return;
        var widths = layout.split(' ');
        var oldCols = sec.columns || [];
        sec.columns = widths.map(function(w, i) {
            return oldCols[i] ? Object.assign({}, oldCols[i], { width: w }) : { id: 'c_' + rnd(), width: w, elements: [] };
        });
        if (oldCols.length > widths.length) {
            var last = sec.columns[sec.columns.length - 1];
            for (var i = widths.length; i < oldCols.length; i++) {
                last.elements = last.elements.concat(oldCols[i].elements || []);
            }
        }
        changed(); render();
    }

    function addElement(si, ci, type) {
        var el = window.LPBuilderElements ? LPBuilderElements.create(type) : { id: 'e_' + rnd(), type: type, content: {}, styles: {} };
        data.sections[si].columns[ci].elements.push(el);
        changed(); render();
        selectElement(si, ci, data.sections[si].columns[ci].elements.length - 1);
    }

    function removeEl(si, ci, ei) { data.sections[si].columns[ci].elements.splice(ei, 1); selectedEl = null; changed(); render(); }

    function moveEl(si, ci, ei, dir) {
        var els = data.sections[si].columns[ci].elements;
        var ni = ei + dir;
        if (ni < 0 || ni >= els.length) return;
        var tmp = els[ei]; els[ei] = els[ni]; els[ni] = tmp;
        changed(); render();
    }

    function duplicateEl(si, ci, ei) {
        var copy = JSON.parse(JSON.stringify(data.sections[si].columns[ci].elements[ei]));
        copy.id = 'e_' + rnd();
        data.sections[si].columns[ci].elements.splice(ei + 1, 0, copy);
        changed(); render();
    }

    function selectElement(si, ci, ei) {
        var el = data.sections[si] && data.sections[si].columns[ci] && data.sections[si].columns[ci].elements[ei];
        if (!el) return;
        selectedEl = el.id;
        render();
        if (window.LPBuilderSettings && LPBuilderSettings.showElement) LPBuilderSettings.showElement(el, si, ci, ei);
        if (window.innerWidth < 768) { var s = document.getElementById('builder-settings'); if (s) s.classList.add('open'); }
    }

    function updateElement(si, ci, ei, updates) {
        var el = data.sections[si] && data.sections[si].columns[ci] && data.sections[si].columns[ci].elements[ei];
        if (!el) return;
        if (updates.content) el.content = Object.assign({}, el.content, updates.content);
        if (updates.styles) el.styles = Object.assign({}, el.styles, updates.styles);
        changed(); render();
    }

    function onElDragStart(e) {
        var w = e.target.closest('.b-element'); if (!w) return;
        dragData = { type: 'move', sec: +w.dataset.sec, col: +w.dataset.col, el: +w.dataset.el };
        e.dataTransfer.effectAllowed = 'move';
        w.classList.add('b-dragging');
    }
    function onColDragOver(e) { e.preventDefault(); e.currentTarget.classList.add('b-col-over'); }
    function onColDragLeave(e) { e.currentTarget.classList.remove('b-col-over'); }
    function onColDrop(e) {
        e.preventDefault();
        var col = e.currentTarget; col.classList.remove('b-col-over');
        var tSec = +col.dataset.sec, tCol = +col.dataset.col;
        var newType = e.dataTransfer.getData('element-type');
        if (newType) { addElement(tSec, tCol, newType); dragData = null; return; }
        if (dragData && dragData.type === 'move') {
            var els = data.sections[dragData.sec].columns[dragData.col].elements;
            var moved = els.splice(dragData.el, 1)[0];
            data.sections[tSec].columns[tCol].elements.push(moved);
            changed(); render();
        }
        dragData = null;
    }

    function initSectionDnD() {
        document.querySelectorAll('.b-section').forEach(function(sec) {
            var handle = sec.querySelector('.b-sec-drag'); if (!handle) return;
            handle.addEventListener('mousedown', function() { sec.draggable = true; });
            sec.addEventListener('dragend', function() { sec.draggable = false; sec.classList.remove('b-dragging'); });
            sec.addEventListener('dragstart', function() { dragData = { type: 'section', idx: +sec.dataset.idx }; sec.classList.add('b-dragging'); });
            sec.addEventListener('dragover', function(e) { if (dragData && dragData.type === 'section') { e.preventDefault(); sec.classList.add('b-sec-over'); } });
            sec.addEventListener('dragleave', function() { sec.classList.remove('b-sec-over'); });
            sec.addEventListener('drop', function() {
                sec.classList.remove('b-sec-over');
                if (!dragData || dragData.type !== 'section') return;
                var from = dragData.idx, to = +sec.dataset.idx;
                if (from === to) return;
                var m = data.sections.splice(from, 1)[0];
                data.sections.splice(to, 0, m);
                changed(); render(); dragData = null;
            });
        });
    }

    function pushHistory() {
        hist = hist.slice(0, histIdx + 1);
        hist.push(JSON.stringify(data));
        if (hist.length > 50) hist.shift();
        histIdx = hist.length - 1;
    }
    function undo() { if (histIdx > 0) { histIdx--; data = JSON.parse(hist[histIdx]); dirty = true; render(); } }
    function redo() { if (histIdx < hist.length - 1) { histIdx++; data = JSON.parse(hist[histIdx]); dirty = true; render(); } }
    function changed() { dirty = true; pushHistory(); autoSave(); }

    function initKeyboard() {
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'z' && !e.shiftKey) { e.preventDefault(); undo(); }
            if ((e.ctrlKey || e.metaKey) && (e.key === 'y' || (e.key === 'z' && e.shiftKey))) { e.preventDefault(); redo(); }
            if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); save(); }
        });
    }

    function setPreview(mode) {
        var c = document.getElementById('builder-canvas'); if (!c) return;
        c.style.maxWidth = mode === 'mobile' ? '375px' : mode === 'tablet' ? '768px' : '100%';
        c.style.margin = mode === 'desktop' ? '0' : '0 auto';
        document.querySelectorAll('.b-preview-btn').forEach(function(b) { b.classList.toggle('active', b.dataset.mode === mode); });
    }

    function rnd() { return Math.random().toString(36).substr(2, 6); }
    function widthToFr(w) { return ({ '1/4': '1fr', '1/3': '1fr', '1/2': '1fr', '2/3': '2fr', '3/4': '3fr', '2/4': '2fr', '1': '1fr' })[w] || '1fr'; }

    return {
        init: init, save: save, publish: publish, render: render, load: load,
        getData: function() { return data; }, setData: function(d) { data = d; changed(); render(); },
        addSection: addSection, removeSection: removeSection, editSection: editSection,
        changeLayout: changeLayout, setLayout: setLayout,
        addElement: addElement, removeEl: removeEl, moveEl: moveEl, duplicateEl: duplicateEl,
        selectElement: selectElement, updateElement: updateElement,
        setPreview: setPreview, undo: undo, redo: redo, _exit: _exit,
        getSlug: getSlug, getPageId: getPageId
    };
})();
