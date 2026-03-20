/**
 * admin-funnels.js v1.0 — Funnel Builder Liste
 * Cards mit Status, Steps, Health Score + Neuer Funnel Modal
 */
(function () {
    const TEMPLATES = [
        { id: 'webinar', icon: '&#x1F4FA;', label: 'Webinar-Funnel', desc: 'Registrierung → Webinar → Salespage → Checkout' },
        { id: 'vsl', icon: '&#x1F3AC;', label: 'VSL-Funnel', desc: 'VSL → Opt-in → Telefon → Checkout' },
        { id: 'course', icon: '&#x1F393;', label: 'Videokurs-Funnel', desc: 'Freebie → Salespage → Checkout → Kurs' },
        { id: 'optin', icon: '&#x1F4E7;', label: 'Opt-in Funnel', desc: 'Lead-Magnet → Danke → Follow-up' },
        { id: 'custom', icon: '&#x1F3A8;', label: 'Leerer Canvas', desc: 'Starte komplett von Null' },
    ];

    Router.add('/admin/funnels', async () => {
        Layout.setTitle('Funnels');
        const main = document.getElementById('main-content');
        main.innerHTML = `
            <div class="p-4 max-w-6xl mx-auto">
                <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">Funnels</h1>
                        <p class="text-sm text-gray-500 mt-1">Erstelle und verwalte deine Marketing-Funnels</p>
                    </div>
                    <button id="btn-new-funnel" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 transition">
                        + Neuer Funnel
                    </button>
                </div>
                <div id="funnel-list" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"></div>
                <div id="funnel-empty" class="hidden text-center py-16 text-gray-400">
                    <div class="text-5xl mb-4">&#x1F3AF;</div>
                    <p class="text-lg font-medium mb-2">Noch keine Funnels</p>
                    <p class="text-sm">Erstelle deinen ersten Funnel und gewinne Kunden.</p>
                </div>
            </div>`;

        document.getElementById('btn-new-funnel').onclick = showNewModal;
        loadFunnels();
    });

    async function loadFunnels() {
        try {
            const res = await API.get('/admin/funnels');
            const list = document.getElementById('funnel-list');
            const empty = document.getElementById('funnel-empty');
            if (!res?.data?.funnels?.length) {
                list.classList.add('hidden');
                empty.classList.remove('hidden');
                return;
            }
            empty.classList.add('hidden');
            list.classList.remove('hidden');
            list.innerHTML = res.data.funnels.map(f => funnelCard(f)).join('');
            list.querySelectorAll('[data-funnel-id]').forEach(card => {
                card.onclick = () => Router.navigate('/admin/funnels/' + card.dataset.funnelId);
            });
        } catch (e) {
            Toast.error('Funnels konnten nicht geladen werden.');
        }
    }

    function funnelCard(f) {
        const statusColors = {
            draft: 'bg-gray-100 text-gray-600',
            active: 'bg-green-100 text-green-700',
            paused: 'bg-yellow-100 text-yellow-700',
            archived: 'bg-red-100 text-red-600',
        };
        const statusLabels = { draft: 'Entwurf', active: 'Aktiv', paused: 'Pausiert', archived: 'Archiviert' };
        const cls = statusColors[f.status] || statusColors.draft;
        const lbl = statusLabels[f.status] || f.status;
        const conv = f.total_views > 0 ? ((f.total_conversions / f.total_views) * 100).toFixed(1) + '%' : '—';

        return `<div data-funnel-id="${f.id}" class="bg-white rounded-xl border border-gray-200 p-5 cursor-pointer hover:shadow-md transition group">
            <div class="flex items-start justify-between mb-3">
                <h3 class="font-semibold text-gray-900 group-hover:text-blue-600 transition truncate pr-2">${H.esc(f.title)}</h3>
                <span class="text-xs px-2 py-0.5 rounded-full whitespace-nowrap ${cls}">${lbl}</span>
            </div>
            ${f.description ? `<p class="text-xs text-gray-500 mb-3 line-clamp-2">${H.esc(f.description)}</p>` : ''}
            <div class="flex items-center gap-4 text-xs text-gray-500 mt-auto pt-3 border-t border-gray-100">
                <span title="Steps">${icon('layers', 14)} ${f.step_count || 0} Steps</span>
                <span title="Views">${icon('eye', 14)} ${f.total_views}</span>
                <span title="Conversion">${icon('trending-up', 14)} ${conv}</span>
            </div>
        </div>`;
    }

    function showNewModal() {
        const overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4';
        overlay.innerHTML = `
            <div class="bg-white rounded-2xl max-w-lg w-full max-h-[85vh] overflow-y-auto shadow-xl">
                <div class="p-5 border-b">
                    <h2 class="text-lg font-bold">Neuer Funnel</h2>
                    <p class="text-sm text-gray-500 mt-1">Waehle eine Vorlage oder starte leer</p>
                </div>
                <div class="p-5 space-y-2" id="tpl-list">
                    ${TEMPLATES.map(t => `
                        <button data-tpl="${t.id}" class="w-full text-left p-4 rounded-xl border border-gray-200 hover:border-blue-400 hover:bg-blue-50 transition flex items-start gap-3">
                            <span class="text-2xl">${t.icon}</span>
                            <div>
                                <span class="font-medium text-sm">${t.label}</span>
                                <p class="text-xs text-gray-500 mt-0.5">${t.desc}</p>
                            </div>
                        </button>
                    `).join('')}
                </div>
                <div class="p-5 border-t hidden" id="tpl-form">
                    <label class="block text-sm font-medium mb-1">Funnel-Name</label>
                    <input id="new-funnel-title" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="z.B. Abnehm-Coaching Funnel" />
                    <div class="flex gap-2 mt-4">
                        <button id="btn-back-tpl" class="px-4 py-2 text-sm border rounded-lg hover:bg-gray-50">Zurueck</button>
                        <button id="btn-create-funnel" class="flex-1 bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700">Erstellen</button>
                    </div>
                </div>
            </div>`;

        overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });

        let selectedTpl = '';
        overlay.querySelectorAll('[data-tpl]').forEach(btn => {
            btn.onclick = () => {
                selectedTpl = btn.dataset.tpl;
                overlay.querySelector('#tpl-list').classList.add('hidden');
                overlay.querySelector('#tpl-form').classList.remove('hidden');
                overlay.querySelector('#new-funnel-title').focus();
            };
        });

        const backBtn = overlay.querySelector('#btn-back-tpl');
        if (backBtn) backBtn.onclick = () => {
            overlay.querySelector('#tpl-form').classList.add('hidden');
            overlay.querySelector('#tpl-list').classList.remove('hidden');
        };

        const createBtn = overlay.querySelector('#btn-create-funnel');
        if (createBtn) createBtn.onclick = async () => {
            const title = overlay.querySelector('#new-funnel-title').value.trim();
            if (!title) { Toast.error('Bitte Titel eingeben.'); return; }
            createBtn.disabled = true;
            createBtn.textContent = 'Wird erstellt...';
            try {
                const res = await API.post('/admin/funnels', { title, template_type: selectedTpl });
                overlay.remove();
                Toast.success('Funnel erstellt!');
                Router.navigate('/admin/funnels/' + res.data.id);
            } catch (e) {
                Toast.error('Fehler beim Erstellen.');
                createBtn.disabled = false;
                createBtn.textContent = 'Erstellen';
            }
        };

        document.body.appendChild(overlay);
    }
})();
