/**
 * glulando.de — Visual Page Builder Core v1.1
 * FIX: API-Pfade /api/v1/, Toast-Integration, Canvas Empty-State
 * Canvas, Drag & Drop Engine, Save/Load, Undo/Redo
 */
window.LPBuilder = (function() {
    let pageId = 0;
    let data = { sections: [], globalStyles: {} };
    let history = [];
    let historyIdx = -1;
    let dirty = false;
    let autoSaveTimer = null;
    let selectedEl = null;

    function init(id) {
        pageId = id;
        load();
        initKeyboard();
        window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    }

    // ─── API ───
    async function load() {
        try {
            const r = await API.get(`/admin/lp-builder/${pageId}`);
            if (r && r.success !== false) {
                data = r.pageData || { sections: [], globalStyles: {} };
                pushHistory();
                render();
                LPBuilderSettings?.loadGlobal?.(data.globalStyles);
            } else {
                render(); // show empty state
            }
        } catch (e) { Toast.error('Laden fehlgeschlagen'); render(); }
    }

    async function save(silent) {
        try {
            const r = await API.post(`/admin/lp-builder/${pageId}/save`, { pageData: data });
            if (r?.saved) { dirty = false; if (!silent) Toast.success('Gespeichert ✓'); updateStatus('Gespeichert'); }
        } catch (e) { Toast.error('Speichern fehlgeschlagen'); }
    }

    async function publish() {
        await save(true);
        try {
            const r = await API.post(`/admin/lp-builder/${pageId}/publish`);
            if (r?.published) Toast.success('🚀 Veröffentlicht!');
            else Toast.error(r?.message || 'Fehler');
        } catch (e) { Toast.error('Publish fehlgeschlagen'); }
    }

    function autoSave() {
        if (autoSaveTimer) clearTimeout(autoSaveTimer);
        autoSaveTimer = setTimeout(() => { save(true); }, 3000);
        updateStatus('Ungespeichert...');
    }

    function updateStatus(text) {
        const el = document.getElementById('b-save-status');
        if (el) el.textContent = text;
    }

    // ─── Render Canvas ───
    function render() {
        const canvas = document.getElementById('builder-canvas');
        if (!canvas) return;
        canvas.innerHTML = '';

        if (!data.sections.length) {
            canvas.innerHTML = `<div class="builder-empty" onclick="LPBuilder.addSection()">
                <i class="fas fa-plus-circle"></i><p>Klicke hier um eine Section hinzuzufügen</p></div>`;
            return;
        }

        data.sections.forEach((sec, si) => {
            const secEl = document.createElement('div');
            secEl.className = 'b-section';
            secEl.dataset.idx = si;
            secEl.style.background = sec.bg || '';
            secEl.style.padding = sec.padding || '40px 0';
            if (sec.bgImage) secEl.style.backgroundImage = `url('${sec.bgImage}')`;

            secEl.innerHTML = `<div class="b-sec-bar">
                <span class="b-sec-drag" title="Verschieben"><i class="fas fa-grip-vertical"></i></span>
                <span class="b-sec-label">Section ${si+1}</span>
                <div class="b-sec-actions">
                    <button onclick="LPBuilder.editSection(${si})" title="Einstellungen"><i class="fas fa-cog"></i></button>
                    <button onclick="LPBuilder.changeLayout(${si})" title="Layout"><i class="fas fa-columns"></i></button>
                    <button onclick="LPBuilder.addSection(${si+1})" title="Section danach"><i class="fas fa-plus"></i></button>
                    <button onclick="LPBuilder.removeSection(${si})" title="Löschen"><i class="fas fa-trash"></i></button>
                </div>
            </div>`;

            // Columns grid
            const grid = document.createElement('div');
            grid.className = 'b-columns';
            const cols = sec.columns || [];
            if (cols.length > 1) {
                grid.style.gridTemplateColumns = cols.map(c => widthToFr(c.width)).join(' ');
            }

            cols.forEach((col, ci) => {
                const colEl = document.createElement('div');
                colEl.className = 'b-column';
                colEl.dataset.sec = si;
                colEl.dataset.col = ci;

                // Render elements in this column
                (col.elements || []).forEach((el, ei) => {
                    const elWrap = document.createElement('div');
                    elWrap.className = 'b-element' + (selectedEl === el.id ? ' b-el-selected' : '');
                    elWrap.dataset.sec = si;
                    elWrap.dataset.col = ci;
                    elWrap.dataset.el = ei;
                    elWrap.dataset.elId = el.id;
                    elWrap.draggable = true;
                    elWrap.addEventListener('dragstart', onElDragStart);
                    elWrap.addEventListener('click', e => { e.stopPropagation(); selectElement(si, ci, ei); });

                    const content = document.createElement('div');
                    content.className = 'b-el-content';
                    content.innerHTML = LPBuilderElements ? LPBuilderElements.render(el) : `<div>${el.type}</div>`;
                    elWrap.appendChild(content);

                    elWrap.innerHTML += `<div class="b-el-bar">
                        <span class="b-el-drag"><i class="fas fa-grip-vertical"></i></span>
                        <span class="b-el-type">${el.type}</span>
                        <button onclick="event.stopPropagation();LPBuilder.moveEl(${si},${ci},${ei},-1)"><i class="fas fa-arrow-up"></i></button>
                        <button onclick="event.stopPropagation();LPBuilder.moveEl(${si},${ci},${ei},1)"><i class="fas fa-arrow-down"></i></button>
                        <button onclick="event.stopPropagation();LPBuilder.duplicateEl(${si},${ci},${ei})"><i class="fas fa-copy"></i></button>
                        <button onclick="event.stopPropagation();LPBuilder.removeEl(${si},${ci},${ei})"><i class="fas fa-trash"></i></button>
                    </div>`;
                    colEl.appendChild(elWrap);
                });

                // Drop zone + add button
                colEl.addEventListener('dragover', onColDragOver);
                colEl.addEventListener('dragleave', onColDragLeave);
                colEl.addEventListener('drop', onColDrop);
                const addBtn = document.createElement('div');
                addBtn.className = 'b-add-el';
                addBtn.innerHTML = '<i class="fas fa-plus"></i> Element';
                addBtn.onclick = () => LPBuilderSidebar?.showFor(si, ci);
                colEl.appendChild(addBtn);
                grid.appendChild(colEl);
            });

            secEl.appendChild(grid);
            canvas.appendChild(secEl);
        });

        // Add section at end
        const addSec = document.createElement('div');
        addSec.className = 'b-add-section';
        addSec.innerHTML = '<i class="fas fa-plus-circle"></i> Section hinzufügen';
        addSec.onclick = () => addSection();
        canvas.appendChild(addSec);

        initSectionDnD();
    }

    // ─── Section Ops ───
    function addSection(afterIdx) {
        const idx = (afterIdx !== undefined) ? afterIdx : data.sections.length;
        const sec = {
            id: 's_' + rnd(), bg: '#ffffff', padding: '60px 0', bgImage: '',
            columns: [{ id: 'c_' + rnd(), width: '1', elements: [] }]
        };
        data.sections.splice(idx, 0, sec);
        changed(); render();
        LPBuilderSidebar?.showLayoutPicker(idx);
    }

    function removeSection(idx) {
        if (!confirm('Section löschen?')) return;
        data.sections.splice(idx, 1);
        changed(); render();
    }

    function editSection(idx) {
        selectedEl = null;
        LPBuilderSettings?.showSection?.(data.sections[idx], idx);
    }

    function changeLayout(secIdx) {
        LPBuilderSidebar?.showLayoutPicker(secIdx);
    }

    function setLayout(secIdx, layout) {
        const sec = data.sections[secIdx];
        if (!sec) return;
        const widths = layout.split(' ');
        const oldCols = sec.columns || [];
        sec.columns = widths.map((w, i) => oldCols[i] ? { ...oldCols[i], width: w } : { id: 'c_' + rnd(), width: w, elements: [] });
        // Remove extra old columns (move elements to last)
        if (oldCols.length > widths.length) {
            const lastCol = sec.columns[sec.columns.length - 1];
            for (let i = widths.length; i < oldCols.length; i++) {
                lastCol.elements.push(...(oldCols[i].elements || []));
            }
        }
        changed(); render();
    }

    // ─── Element Ops ───
    function addElement(secIdx, colIdx, type) {
        const el = LPBuilderElements ? LPBuilderElements.create(type) : { id: 'e_' + rnd(), type, content: {}, styles: {} };
        data.sections[secIdx].columns[colIdx].elements.push(el);
        changed(); render();
        const ei = data.sections[secIdx].columns[colIdx].elements.length - 1;
        selectElement(secIdx, colIdx, ei);
    }

    function removeEl(si, ci, ei) {
        data.sections[si].columns[ci].elements.splice(ei, 1);
        selectedEl = null;
        changed(); render();
    }

    function moveEl(si, ci, ei, dir) {
        const els = data.sections[si].columns[ci].elements;
        const ni = ei + dir;
        if (ni < 0 || ni >= els.length) return;
        [els[ei], els[ni]] = [els[ni], els[ei]];
        changed(); render();
    }

    function duplicateEl(si, ci, ei) {
        const orig = data.sections[si].columns[ci].elements[ei];
        const copy = JSON.parse(JSON.stringify(orig));
        copy.id = 'e_' + rnd();
        data.sections[si].columns[ci].elements.splice(ei + 1, 0, copy);
        changed(); render();
    }

    function selectElement(si, ci, ei) {
        const el = data.sections[si]?.columns[ci]?.elements[ei];
        if (!el) return;
        selectedEl = el.id;
        render();
        LPBuilderSettings?.showElement?.(el, si, ci, ei);
        // Mobile: open settings panel
        if (window.innerWidth < 768) {
            document.getElementById('builder-settings')?.classList.add('open');
        }
    }

    function updateElement(si, ci, ei, updates) {
        const el = data.sections[si]?.columns[ci]?.elements[ei];
        if (!el) return;
        if (updates.content) el.content = { ...el.content, ...updates.content };
        if (updates.styles) el.styles = { ...el.styles, ...updates.styles };
        changed(); render();
    }

    // ─── DnD: Elements ───
    let dragData = null;

    function onElDragStart(e) {
        const w = e.target.closest('.b-element');
        if (!w) return;
        dragData = { type: 'move', sec: +w.dataset.sec, col: +w.dataset.col, el: +w.dataset.el };
        e.dataTransfer.effectAllowed = 'move';
        w.classList.add('b-dragging');
    }

    function onColDragOver(e) {
        e.preventDefault();
        e.currentTarget.classList.add('b-col-over');
    }
    function onColDragLeave(e) { e.currentTarget.classList.remove('b-col-over'); }

    function onColDrop(e) {
        e.preventDefault();
        const col = e.currentTarget;
        col.classList.remove('b-col-over');
        const tSec = +col.dataset.sec, tCol = +col.dataset.col;

        // New element from sidebar
        const newType = e.dataTransfer.getData('element-type');
        if (newType) { addElement(tSec, tCol, newType); dragData = null; return; }

        // Move existing element
        if (dragData?.type === 'move') {
            const els = data.sections[dragData.sec].columns[dragData.col].elements;
            const [moved] = els.splice(dragData.el, 1);
            data.sections[tSec].columns[tCol].elements.push(moved);
            changed(); render();
        }
        dragData = null;
    }

    // ─── DnD: Sections ───
    function initSectionDnD() {
        document.querySelectorAll('.b-section').forEach(sec => {
            const handle = sec.querySelector('.b-sec-drag');
            if (!handle) return;
            handle.addEventListener('mousedown', () => sec.draggable = true);
            sec.addEventListener('dragend', () => { sec.draggable = false; sec.classList.remove('b-dragging'); });
            sec.addEventListener('dragstart', e => {
                dragData = { type: 'section', idx: +sec.dataset.idx };
                sec.classList.add('b-dragging');
            });
            sec.addEventListener('dragover', e => { if (dragData?.type === 'section') { e.preventDefault(); sec.classList.add('b-sec-over'); } });
            sec.addEventListener('dragleave', () => sec.classList.remove('b-sec-over'));
            sec.addEventListener('drop', e => {
                sec.classList.remove('b-sec-over');
                if (dragData?.type !== 'section') return;
                const from = dragData.idx, to = +sec.dataset.idx;
                if (from === to) return;
                const [moved] = data.sections.splice(from, 1);
                data.sections.splice(to, 0, moved);
                changed(); render();
                dragData = null;
            });
        });
    }

    // ─── History ───
    function pushHistory() {
        history = history.slice(0, historyIdx + 1);
        history.push(JSON.stringify(data));
        if (history.length > 50) history.shift();
        historyIdx = history.length - 1;
    }
    function undo() { if (historyIdx > 0) { historyIdx--; data = JSON.parse(history[historyIdx]); dirty = true; render(); } }
    function redo() { if (historyIdx < history.length - 1) { historyIdx++; data = JSON.parse(history[historyIdx]); dirty = true; render(); } }
    function changed() { dirty = true; pushHistory(); autoSave(); }

    function initKeyboard() {
        document.addEventListener('keydown', e => {
            if ((e.ctrlKey || e.metaKey) && e.key === 'z' && !e.shiftKey) { e.preventDefault(); undo(); }
            if ((e.ctrlKey || e.metaKey) && (e.key === 'y' || (e.key === 'z' && e.shiftKey))) { e.preventDefault(); redo(); }
            if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); save(); }
        });
    }

    // ─── Preview ───
    function setPreview(mode) {
        const c = document.getElementById('builder-canvas');
        if (!c) return;
        c.style.maxWidth = mode === 'mobile' ? '375px' : mode === 'tablet' ? '768px' : '100%';
        c.style.margin = mode === 'desktop' ? '0' : '0 auto';
        document.querySelectorAll('.b-preview-btn').forEach(b => b.classList.toggle('active', b.dataset.mode === mode));
    }

    // ─── Helpers ───
    function rnd() { return Math.random().toString(36).substr(2, 6); }
    function widthToFr(w) { return ({ '1/4': '1fr', '1/3': '1fr', '1/2': '1fr', '2/3': '2fr', '3/4': '3fr', '2/4': '2fr', '1': '1fr' })[w] || '1fr'; }
    function getData() { return data; }
    function setData(d) { data = d; changed(); render(); }

    return {
        init, save, publish, render, load, getData, setData,
        addSection, removeSection, editSection, changeLayout, setLayout,
        addElement, removeEl, moveEl, duplicateEl, selectElement, updateElement,
        setPreview, undo, redo,
    };
})();
