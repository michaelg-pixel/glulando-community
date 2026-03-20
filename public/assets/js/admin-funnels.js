/**
 * admin-funnels.js v1.3 — Funnel Builder Liste
 * v1.3: FIX page-content statt main-content
 * v1.2: Branding-Farben (primary_color) auf Cards + Buttons anwenden
 */
(function () {
    let brandColor = null;

    const TEMPLATES = [
        { id: 'webinar', icon: '&#x1F4FA;', label: 'Webinar-Funnel', desc: 'Registrierung &rarr; Webinar &rarr; Salespage &rarr; Checkout' },
        { id: 'vsl', icon: '&#x1F3AC;', label: 'VSL-Funnel', desc: 'VSL &rarr; Opt-in &rarr; Telefon &rarr; Checkout' },
        { id: 'course', icon: '&#x1F393;', label: 'Videokurs-Funnel', desc: 'Freebie &rarr; Salespage &rarr; Checkout &rarr; Kurs' },
        { id: 'optin', icon: '&#x1F4E7;', label: 'Opt-in Funnel', desc: 'Lead-Magnet &rarr; Danke &rarr; Follow-up' },
        { id: 'custom', icon: '&#x1F3A8;', label: 'Leerer Canvas', desc: 'Starte komplett von Null' },
    ];

    async function loadBranding() {
        try {
            const res = await API.get('/webapp/branding');
            if (res?.primary_color) brandColor = res.primary_color;
        } catch (e) { /* fallback to default */ }
    }

    function pc(fallback) { return brandColor || fallback || '#2563EB'; }
    function pcLight() { return brandColor ? brandColor + '18' : '#2563EB18'; }

    function getMain() {
        return document.getElementById('page-content') || document.getElementById('main-content') || document.querySelector('.page-content');
    }

    Router.add('/admin/funnels', async () => {
        Layout.setTitle('Funnels');
        await loadBranding();

        const main = getMain();
        if (!main) { console.error('admin-funnels: kein Container gefunden'); return; }
        main.innerHTML = `
            <div class="p-4 max-w-6xl mx-auto">
                <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">Funnels</h1>
                        <p class="text-sm text-gray-500 mt-1">Erstelle und verwalte deine Marketing-Funnels</p>
                    </div>
                    <div class="flex gap-2">
                        <button id="btn-wizard" class="text-white px-4 py-2 rounded-lg text-sm font-medium hover:opacity-90 transition flex items-center gap-1.5" style="background:${pc()}">
                            &#x2728; KI-Wizard
                        </button>
                        <button id="btn-new-funnel" class="border px-4 py-2 rounded-lg text-sm font-medium hover:bg-gray-50 transition" style="border-color:${pc()};color:${pc()}">
                            + Manuell
                        </button>
                    </div>
                </div>
                <div id="funnel-list" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"></div>
                <div id="funnel-empty" class="hidden text-center py-16 text-gray-400">
                    <div class="text-5xl mb-4">&#x1F3AF;</div>
                    <p class="text-lg font-medium mb-2">Noch keine Funnels</p>
                    <p class="text-sm mb-4">Erstelle deinen ersten Funnel und gewinne Kunden.</p>
                    <button onclick="Router.navigate('/admin/funnels/wizard')" class="text-white px-6 py-2.5 rounded-xl text-sm font-medium hover:opacity-90 transition" style="background:${pc()}">
                        &#x2728; Mit KI-Wizard starten
                    </button>
                </div>
            </div>`;

        document.getElementById('btn-wizard').onclick = () => Router.navigate('/admin/funnels/wizard');
        document.getElementById('btn-new-funnel').onclick = showNewModal;
        loadFunnels();
    });

    async function loadFunnels() {
        try {
            const res = await API.get('/admin/funnels');
            const list = document.getElementById('funnel-list');
            const empty = document.getElementById('funnel-empty');
            if (!list || !empty) return;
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
            active: '',
            paused: 'bg-yellow-100 text-yellow-700',
            archived: 'bg-red-100 text-red-600',
        };
        const statusLabels = { draft: 'Entwurf', active: 'Aktiv', paused: 'Pausiert', archived: 'Archiviert' };
        const cls = statusColors[f.status] || statusColors.draft;
        const lbl = statusLabels[f.status] || f.status;
        const conv = f.total_views > 0 ? ((f.total_conversions / f.total_views) * 100).toFixed(1) + '%' : '&#x2014;';

        const activeStyle = f.status === 'active'
            ? `background:${pcLight()};color:${pc()}`
            : '';

        return `<div data-funnel-id="${f.id}" class="bg-white rounded-xl border border-gray-200 p-5 cursor-pointer hover:shadow-md transition group" style="border-top:3px solid ${pc()}">
            <div class="flex items-start justify-between mb-3">
                <h3 class="font-semibold text-gray-900 group-hover:text-blue-600 transition truncate pr-2" onmouseover="this.style.color='${pc()}'" onmouseout="this.style.color=''">${H.esc(f.title)}</h3>
                <span class="text-xs px-2 py-0.5 rounded-full whitespace-nowrap ${cls}" ${activeStyle ? `style="${activeStyle}"` : ''}>${lbl}</span>
            </div>
            ${f.description ? `<p class="text-xs text-gray-500 mb-3 line-clamp-2">${H.esc(f.description)}</p>` : ''}
            <div class="flex items-center gap-4 text-xs text-gray-500 mt-auto pt-3 border-t border-gray-100">
                <span title="Steps">${icon('layers', 14)} ${f.step_count || 0} Steps</span>
                <span title="Views">${icon('eye', 14)} ${f.total_views}</span>
                <span title="Conversion" style="color:${f.total_conversions > 0 ? pc() : ''};font-weight:${f.total_conversions > 0 ? '600' : ''}">${icon('trending-up', 14)} ${conv}</span>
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
                    <button data-tpl="wizard" class="w-full text-left p-4 rounded-xl border-2 transition flex items-start gap-3" style="border-color:${pc()};background:${pcLight()}">
                        <span class="text-2xl">&#x2728;</span>
                        <div>
                            <span class="font-medium text-sm" style="color:${pc()}">KI-Komplett-Wizard</span>
                            <p class="text-xs mt-0.5" style="color:${pc()}88">Beschreib dein Ziel &mdash; KI baut alles in unter 2 Min</p>
                        </div>
                    </button>
                    <div class="border-t my-3"></div>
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
                    <input id="new-funnel-title" class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none" style="border-color:#d1d5db" onfocus="this.style.borderColor='${pc()}'" onblur="this.style.borderColor='#d1d5db'" placeholder="z.B. Abnehm-Coaching Funnel" />
                    <div class="flex gap-2 mt-4">
                        <button id="btn-back-tpl" class="px-4 py-2 text-sm border rounded-lg hover:bg-gray-50">Zurueck</button>
                        <button id="btn-create-funnel" class="flex-1 text-white px-4 py-2 rounded-lg text-sm font-medium hover:opacity-90" style="background:${pc()}">Erstellen</button>
                    </div>
                </div>
            </div>`;

        overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });

        let selectedTpl = '';
        overlay.querySelectorAll('[data-tpl]').forEach(btn => {
            btn.onclick = () => {
                if (btn.dataset.tpl === 'wizard') {
                    overlay.remove();
                    Router.navigate('/admin/funnels/wizard');
                    return;
                }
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
