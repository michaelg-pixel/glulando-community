/**
 * admin-funnel-canvas.js v1.1 — Funnel Canvas Editor
 * v1.1: Fullscreen-Modus wie LP Builder (Sidebar + Topbar weg)
 * Visueller Node-Editor: Drag, Connect, Side-Panel
 * Mobile: vertikale Step-Liste
 */
(function () {
    let funnel = null, steps = [], conns = [];
    let dragStep = null, dragOff = { x: 0, y: 0 };
    let connectFrom = null;
    const GRID = 20;
    const NODE_W = 180, NODE_H = 70;
    const snap = v => Math.round(v / GRID) * GRID;

    const NODE_COLORS = {
        optin: '#8B5CF6', vsl: '#8B5CF6', salespage: '#8B5CF6', thankyou: '#8B5CF6', downsell: '#8B5CF6',
        webinar: '#F97316', course: '#F97316', podcast: '#F97316',
        email_sequence: '#10B981', push: '#10B981', wait: '#10B981', condition: '#10B981',
        checkout: '#EAB308', upsell: '#EAB308',
        phone_call: '#EC4899', call_booking: '#EC4899', sms: '#EC4899',
        note: '#6B7280', tag: '#6B7280',
    };
    const NODE_ICONS = {
        optin: '&#x1F4E7;', vsl: '&#x1F3AC;', salespage: '&#x1F680;', thankyou: '&#x1F389;', downsell: '&#x2198;&#xFE0F;',
        webinar: '&#x1F4FA;', course: '&#x1F393;', podcast: '&#x1F399;&#xFE0F;',
        email_sequence: '&#x2709;&#xFE0F;', push: '&#x1F514;', wait: '&#x23F1;&#xFE0F;', condition: '&#x1F500;',
        checkout: '&#x1F4B3;', upsell: '&#x1F4E6;',
        phone_call: '&#x1F4DE;', call_booking: '&#x1F4C5;', sms: '&#x1F4F1;',
        note: '&#x1F4DD;', tag: '&#x1F3F7;&#xFE0F;',
    };

    // ─── Fullscreen Helpers ─────────────────────────
    function enterFullscreen() {
        const sidebar = document.querySelector('.sidebar');
        const topbar = document.querySelector('.topbar');
        const mainContent = document.querySelector('.main-content');
        const pageContent = document.querySelector('.page-content');
        if (sidebar) sidebar.style.display = 'none';
        if (topbar) topbar.style.display = 'none';
        if (mainContent) { mainContent.style.marginLeft = '0'; mainContent.style.width = '100%'; }
        if (pageContent) { pageContent.style.padding = '0'; pageContent.style.maxWidth = 'none'; }
    }

    function exitFullscreen() {
        const sidebar = document.querySelector('.sidebar');
        const topbar = document.querySelector('.topbar');
        const mainContent = document.querySelector('.main-content');
        const pageContent = document.querySelector('.page-content');
        if (sidebar) sidebar.style.display = '';
        if (topbar) topbar.style.display = '';
        if (mainContent) { mainContent.style.marginLeft = ''; mainContent.style.width = ''; }
        if (pageContent) { pageContent.style.padding = ''; pageContent.style.maxWidth = ''; }
    }

    Router.add('/admin/funnels/:id', async (params) => {
        Layout.setTitle('Funnel Editor');

        // Fullscreen aktivieren
        enterFullscreen();

        // Cleanup bei Navigation
        if (Router._funnelCleanup) Router._funnelCleanup();
        Router._funnelCleanup = exitFullscreen;
        window.addEventListener('popstate', function onPop() {
            exitFullscreen();
            window.removeEventListener('popstate', onPop);
            Router._funnelCleanup = null;
        }, { once: true });

        const main = document.getElementById('main-content');
        main.innerHTML = `<div class="flex flex-col" style="height:100dvh" id="funnel-editor">
            <div id="funnel-toolbar" class="flex items-center gap-2 p-3 border-b bg-white flex-wrap" style="flex-shrink:0">
                <button id="btn-funnel-back" class="text-sm text-gray-500 hover:text-gray-700 flex items-center gap-1">&larr; <span class="hidden sm:inline">Zurueck</span></button>
                <h2 id="funnel-title" class="font-semibold text-sm truncate flex-1 min-w-0"></h2>
                <button id="btn-add-step" class="bg-blue-600 text-white px-3 py-1.5 rounded-lg text-xs font-medium">+ Node</button>
                <button id="btn-save-pos" class="border px-3 py-1.5 rounded-lg text-xs hover:bg-gray-50">Speichern</button>
                <select id="funnel-status" class="border rounded-lg text-xs px-2 py-1.5"></select>
            </div>
            <div id="canvas-wrap" class="flex-1 relative overflow-auto bg-gray-50" style="min-height:0">
                <svg id="conn-svg" class="absolute inset-0 w-full h-full pointer-events-none" style="z-index:1"></svg>
                <div id="canvas-nodes" class="absolute inset-0" style="z-index:2"></div>
            </div>
            <div id="mobile-steps" class="hidden"></div>
        </div>`;

        document.getElementById('btn-funnel-back').onclick = () => {
            exitFullscreen();
            Router._funnelCleanup = null;
            Router.navigate('/admin/funnels');
        };

        await loadFunnel(params.id);
        document.getElementById('btn-add-step').onclick = showAddNodeModal;
        document.getElementById('btn-save-pos').onclick = savePositions;
        document.getElementById('funnel-status').onchange = updateStatus;
    });

    async function loadFunnel(id) {
        try {
            const res = await API.get('/admin/funnels/' + id);
            funnel = res.data.funnel;
            steps = funnel.steps || [];
            conns = funnel.connections || [];
            document.getElementById('funnel-title').textContent = funnel.title;
            renderStatusSelect();
            if (window.innerWidth <= 768) { renderMobileList(); } else { renderCanvas(); }
        } catch (e) { Toast.error('Funnel nicht gefunden.'); exitFullscreen(); Router.navigate('/admin/funnels'); }
    }

    function renderStatusSelect() {
        const sel = document.getElementById('funnel-status');
        ['draft', 'active', 'paused', 'archived'].forEach(s => {
            const o = document.createElement('option');
            o.value = s; o.textContent = { draft: 'Entwurf', active: 'Aktiv', paused: 'Pausiert', archived: 'Archiviert' }[s];
            if (s === funnel.status) o.selected = true;
            sel.appendChild(o);
        });
    }

    async function updateStatus() {
        const s = document.getElementById('funnel-status').value;
        try {
            await API.patch('/admin/funnels/' + funnel.id, { status: s });
            funnel.status = s;
            Toast.success('Status aktualisiert.');
        } catch (e) { Toast.error('Fehler.'); }
    }

    // ─── Canvas Rendering ───────────────────────────

    function renderCanvas() {
        document.getElementById('canvas-wrap').classList.remove('hidden');
        document.getElementById('mobile-steps').classList.add('hidden');
        const container = document.getElementById('canvas-nodes');
        container.innerHTML = '';
        steps.forEach(s => {
            const node = document.createElement('div');
            node.className = 'absolute rounded-xl shadow-sm border-2 bg-white cursor-grab select-none';
            node.style.cssText = `left:${s.canvas_x}px;top:${s.canvas_y}px;width:${NODE_W}px;min-height:${NODE_H}px;border-color:${NODE_COLORS[s.step_type] || '#9CA3AF'}`;
            node.dataset.stepId = s.id;
            node.innerHTML = `
                <div class="px-3 py-2 rounded-t-lg text-white text-xs font-medium flex items-center gap-1.5" style="background:${NODE_COLORS[s.step_type] || '#9CA3AF'}">
                    <span>${NODE_ICONS[s.step_type] || ''}</span>
                    <span class="truncate">${s.step_type}</span>
                    <button class="ml-auto opacity-60 hover:opacity-100 conn-btn" title="Verbinden">&#x27A1;&#xFE0F;</button>
                </div>
                <div class="px-3 py-2 text-xs font-medium text-gray-700 truncate">${H.esc(s.title)}</div>
                <div class="absolute -bottom-3 left-1/2 -translate-x-1/2 w-3 h-3 rounded-full border-2 border-white bg-gray-300 conn-target" data-step-id="${s.id}"></div>`;

            node.addEventListener('mousedown', e => startDrag(e, s, node));
            node.addEventListener('touchstart', e => startDrag(e, s, node), { passive: false });

            node.querySelector('.conn-btn').addEventListener('click', e => {
                e.stopPropagation();
                if (connectFrom === s.id) { connectFrom = null; Toast.info('Verbindung abgebrochen.'); return; }
                connectFrom = s.id;
                Toast.info('Klicke auf Ziel-Node...');
            });

            node.addEventListener('click', e => {
                if (e.target.closest('.conn-btn')) return;
                if (connectFrom && connectFrom !== s.id) {
                    createConnection(connectFrom, s.id);
                    connectFrom = null;
                    return;
                }
                showStepPanel(s);
            });

            container.appendChild(node);
        });
        drawConnections();
    }

    function startDrag(e, step, node) {
        if (e.target.closest('.conn-btn')) return;
        e.preventDefault();
        const pt = e.touches ? e.touches[0] : e;
        const wrap = document.getElementById('canvas-wrap');
        const rect = wrap.getBoundingClientRect();
        dragStep = step;
        dragOff = { x: pt.clientX - step.canvas_x + wrap.scrollLeft - rect.left, y: pt.clientY - step.canvas_y + wrap.scrollTop - rect.top };
        node.style.zIndex = 10;
        node.style.cursor = 'grabbing';
        const onMove = ev => {
            const p = ev.touches ? ev.touches[0] : ev;
            step.canvas_x = snap(p.clientX - rect.left + wrap.scrollLeft - dragOff.x);
            step.canvas_y = snap(Math.max(0, p.clientY - rect.top + wrap.scrollTop - dragOff.y));
            node.style.left = step.canvas_x + 'px';
            node.style.top = step.canvas_y + 'px';
            drawConnections();
        };
        const onUp = () => {
            node.style.zIndex = ''; node.style.cursor = 'grab';
            dragStep = null;
            document.removeEventListener('mousemove', onMove);
            document.removeEventListener('mouseup', onUp);
            document.removeEventListener('touchmove', onMove);
            document.removeEventListener('touchend', onUp);
        };
        document.addEventListener('mousemove', onMove);
        document.addEventListener('mouseup', onUp);
        document.addEventListener('touchmove', onMove, { passive: false });
        document.addEventListener('touchend', onUp);
    }

    function drawConnections() {
        const svg = document.getElementById('conn-svg');
        if (!svg) return;
        // Defs nur einmal
        if (!svg.querySelector('defs')) {
            const defs = document.createElementNS('http://www.w3.org/2000/svg', 'defs');
            defs.innerHTML = '<marker id="arrow" viewBox="0 0 10 10" refX="10" refY="5" markerWidth="6" markerHeight="6" orient="auto"><path d="M0,0 L10,5 L0,10 Z" fill="#94A3B8"/></marker>';
            svg.appendChild(defs);
        }
        // Alte Pfade entfernen (nicht defs)
        svg.querySelectorAll('path, text').forEach(el => el.remove());

        conns.forEach(c => {
            const from = steps.find(s => s.id === c.from_step_id);
            const to = steps.find(s => s.id === c.to_step_id);
            if (!from || !to) return;
            const x1 = from.canvas_x + NODE_W / 2, y1 = from.canvas_y + NODE_H;
            const x2 = to.canvas_x + NODE_W / 2, y2 = to.canvas_y;
            const midY = (y1 + y2) / 2;
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', `M${x1},${y1} C${x1},${midY} ${x2},${midY} ${x2},${y2}`);
            path.setAttribute('stroke', '#94A3B8');
            path.setAttribute('stroke-width', '2');
            path.setAttribute('fill', 'none');
            path.setAttribute('marker-end', 'url(#arrow)');
            svg.appendChild(path);
            if (c.label) {
                const txt = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                txt.setAttribute('x', (x1 + x2) / 2); txt.setAttribute('y', midY - 6);
                txt.setAttribute('text-anchor', 'middle');
                txt.setAttribute('fill', '#94A3B8');
                txt.setAttribute('font-size', '10');
                txt.textContent = c.label;
                svg.appendChild(txt);
            }
        });
    }

    // ─── Mobile Step-Liste ──────────────────────────

    function renderMobileList() {
        const el = document.getElementById('mobile-steps');
        el.classList.remove('hidden');
        document.getElementById('canvas-wrap').classList.add('hidden');
        el.className = 'flex-1 overflow-y-auto p-4 space-y-2';
        el.innerHTML = steps.length ? steps.map(s => `
            <div class="bg-white rounded-xl border p-3 flex items-center gap-3 active:bg-gray-50" data-sid="${s.id}">
                <span class="text-xl">${NODE_ICONS[s.step_type] || ''}</span>
                <div class="flex-1 min-w-0">
                    <div class="text-sm font-medium truncate">${H.esc(s.title)}</div>
                    <div class="text-xs text-gray-400">${s.step_type}</div>
                </div>
                <span class="text-gray-300">&rarr;</span>
            </div>
        `).join('') : '<p class="text-center text-gray-400 py-8">Noch keine Steps</p>';
        el.querySelectorAll('[data-sid]').forEach(card => {
            card.onclick = () => { const s = steps.find(x => x.id == card.dataset.sid); if (s) showStepPanel(s); };
        });
    }

    // ─── Side Panel ─────────────────────────────────

    function showStepPanel(step) {
        let existing = document.getElementById('step-panel');
        if (existing) existing.remove();
        const panel = document.createElement('div');
        panel.id = 'step-panel';
        panel.className = 'fixed right-0 top-0 h-full w-80 max-w-full bg-white shadow-2xl z-50 overflow-y-auto border-l';
        panel.innerHTML = `
            <div class="p-4 border-b flex items-center justify-between">
                <h3 class="font-semibold text-sm">${NODE_ICONS[step.step_type] || ''} ${H.esc(step.title)}</h3>
                <button id="close-panel" class="text-gray-400 hover:text-gray-700 text-lg">&times;</button>
            </div>
            <div class="p-4 space-y-4">
                <div>
                    <label class="block text-xs font-medium mb-1">Titel</label>
                    <input id="panel-title" class="w-full border rounded-lg px-3 py-2 text-sm" value="${H.esc(step.title)}" />
                </div>
                <div>
                    <label class="block text-xs font-medium mb-1">Typ</label>
                    <input class="w-full border rounded-lg px-3 py-2 text-sm bg-gray-50" value="${step.step_type}" disabled />
                </div>
                <button id="btn-save-step" class="w-full bg-blue-600 text-white py-2 rounded-lg text-sm font-medium">Speichern</button>
                <button id="btn-delete-step" class="w-full border border-red-300 text-red-600 py-2 rounded-lg text-sm hover:bg-red-50">Step loeschen</button>
            </div>`;
        document.body.appendChild(panel);
        panel.querySelector('#close-panel').onclick = () => panel.remove();
        panel.querySelector('#btn-save-step').onclick = async () => {
            const title = panel.querySelector('#panel-title').value.trim();
            if (!title) return;
            try {
                await API.patch(`/admin/funnels/${funnel.id}/steps/${step.id}`, { title });
                step.title = title;
                renderCanvas(); renderMobileList();
                panel.remove();
                Toast.success('Gespeichert.');
            } catch (e) { Toast.error('Fehler.'); }
        };
        panel.querySelector('#btn-delete-step').onclick = async () => {
            if (!confirm('Step wirklich loeschen?')) return;
            try {
                await API.delete(`/admin/funnels/${funnel.id}/steps/${step.id}`);
                steps = steps.filter(s => s.id !== step.id);
                conns = conns.filter(c => c.from_step_id !== step.id && c.to_step_id !== step.id);
                renderCanvas(); renderMobileList();
                panel.remove();
                Toast.success('Geloescht.');
            } catch (e) { Toast.error('Fehler.'); }
        };
    }

    // ─── Add Node Modal ─────────────────────────────

    function showAddNodeModal() {
        const types = [
            { cat: 'Seiten', items: ['optin','vsl','salespage','thankyou','downsell'] },
            { cat: 'Media', items: ['webinar','course','podcast'] },
            { cat: 'Automation', items: ['email_sequence','push','wait','condition'] },
            { cat: 'Zahlung', items: ['checkout','upsell'] },
            { cat: 'Telefonie', items: ['phone_call','call_booking','sms'] },
            { cat: 'Utility', items: ['note','tag'] },
        ];
        const ov = document.createElement('div');
        ov.className = 'fixed inset-0 bg-black/50 z-50 flex items-end sm:items-center justify-center';
        ov.innerHTML = `<div class="bg-white rounded-t-2xl sm:rounded-2xl max-w-md w-full max-h-[80vh] overflow-y-auto shadow-xl">
            <div class="p-4 border-b font-semibold text-sm">Node hinzufuegen</div>
            <div class="p-4 space-y-4">${types.map(g => `
                <div><div class="text-xs font-medium text-gray-400 mb-2">${g.cat}</div>
                <div class="grid grid-cols-3 gap-2">${g.items.map(t => `
                    <button data-type="${t}" class="border rounded-lg p-2 text-center hover:border-blue-400 hover:bg-blue-50 transition">
                        <div class="text-lg">${NODE_ICONS[t] || ''}</div>
                        <div class="text-[10px] mt-1 text-gray-600">${t.replace('_', ' ')}</div>
                    </button>`).join('')}</div></div>`).join('')}
            </div></div>`;
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        ov.querySelectorAll('[data-type]').forEach(btn => {
            btn.onclick = async () => {
                const type = btn.dataset.type;
                try {
                    const maxX = steps.reduce((m, s) => Math.max(m, s.canvas_x), 0);
                    const res = await API.post(`/admin/funnels/${funnel.id}/steps`, {
                        title: type.replace('_', ' '), step_type: type,
                        canvas_x: maxX + NODE_W + 40, canvas_y: 80,
                    });
                    steps.push({ id: res.data.id, title: type.replace('_', ' '), step_type: type, canvas_x: maxX + NODE_W + 40, canvas_y: 80, config: {}, step_order: steps.length + 1 });
                    renderCanvas(); renderMobileList();
                    ov.remove();
                    Toast.success('Node hinzugefuegt.');
                } catch (e) { Toast.error('Fehler.'); }
            };
        });
        document.body.appendChild(ov);
    }

    // ─── Actions ────────────────────────────────────

    async function createConnection(fromId, toId) {
        try {
            const res = await API.post(`/admin/funnels/${funnel.id}/connections`, { from_step_id: fromId, to_step_id: toId });
            conns.push({ id: res.data.id, from_step_id: fromId, to_step_id: toId, label: null, condition_type: 'default' });
            drawConnections();
            Toast.success('Verbunden.');
        } catch (e) { Toast.error('Verbindung fehlgeschlagen.'); }
    }

    async function savePositions() {
        const positions = steps.map(s => ({ id: s.id, x: s.canvas_x, y: s.canvas_y }));
        try {
            await API.post(`/admin/funnels/${funnel.id}/steps/positions`, { positions });
            Toast.success('Positionen gespeichert.');
        } catch (e) { Toast.error('Fehler.'); }
    }
})();
