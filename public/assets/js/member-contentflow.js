/**
 * glulando SPA — Member ContentFlow Page v1.0
 * Gleiche Funktionen wie Admin: Kalender, Liste, KI, Media
 * Nutzt ContentFlowCalendar, ContentFlowStrategyWizard, ContentFlowAutoPilot
 * REGEL: < 300 Zeilen!
 */

window.PageMemberContentFlow = async function(params, el) {
    Layout.setTitle('ContentFlow');
    let currentStatus = '', currentPlatform = '', viewMode = 'list';

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4 flex-wrap gap-2">
        <h1 class="page-title" style="margin:0">📅 ContentFlow</h1>
        <div class="flex gap-2 flex-wrap">
            <button class="btn btn-sm" id="mcf-strategy" style="background:linear-gradient(135deg,#06B6D4,#8B5CF6);color:#fff;border:0;">🧠 Strategie</button>
            <button class="btn btn-sm" id="mcf-autopilot" style="background:linear-gradient(135deg,#8B5CF6,#EC4899);color:#fff;border:0;">🚀 Auto-Pilot</button>
            <button class="btn btn-primary btn-sm" id="mcf-new">${typeof icon==='function'?icon('plus'):'+'} Neu</button>
        </div>
    </div>
    <div class="kpi-grid mb-4" id="mcf-stats"></div>
    <div style="display:flex;flex-direction:column;gap:8px;" class="mb-4">
        <div class="flex justify-between items-center flex-wrap gap-2">
            <div class="tabs" id="mcf-status-tabs" style="overflow-x:auto;flex-wrap:nowrap;-webkit-overflow-scrolling:touch;">
                <button class="tab active" data-status="">Alle</button>
                <button class="tab" data-status="idea">💡 Ideen</button>
                <button class="tab" data-status="draft">📝 Entwurf</button>
                <button class="tab" data-status="scheduled">📅 Geplant</button>
                <button class="tab" data-status="published">✅ Live</button>
            </div>
            <div class="flex gap-1" id="mcf-view-toggle">
                <button class="btn btn-sm btn-secondary mcf-view active" data-view="list">☰ Liste</button>
                <button class="btn btn-sm btn-ghost mcf-view" data-view="calendar">📅 Kalender</button>
            </div>
        </div>
        <select class="form-select" id="mcf-platform" style="width:100%;max-width:200px;">
            <option value="">Alle Plattformen</option>
            <option value="instagram">Instagram</option>
            <option value="facebook">Facebook</option>
            <option value="linkedin">LinkedIn</option>
            <option value="tiktok">TikTok</option>
            <option value="youtube">YouTube</option>
            <option value="twitter">Twitter/X</option>
            <option value="blog">Blog</option>
            <option value="email">E-Mail</option>
        </select>
    </div>
    <div id="mcf-list"><div class="skeleton" style="height:300px"></div></div>
    <div id="mcf-calendar" style="display:none;"></div>`;

    loadStats(); loadContent();

    // Strategy + AutoPilot (shared components)
    document.getElementById('mcf-strategy').addEventListener('click', () => {
        if (typeof ContentFlowStrategyWizard !== 'undefined') ContentFlowStrategyWizard.open();
        else Toast.error('Strategie-Berater nicht verfuegbar.');
    });
    document.getElementById('mcf-autopilot').addEventListener('click', () => {
        if (typeof ContentFlowAutoPilot !== 'undefined') ContentFlowAutoPilot.open();
        else Toast.error('Auto-Pilot nicht verfuegbar.');
    });

    // View Toggle
    document.getElementById('mcf-view-toggle').addEventListener('click', (e) => {
        const btn = e.target.closest('.mcf-view'); if (!btn) return;
        viewMode = btn.dataset.view;
        document.querySelectorAll('.mcf-view').forEach(b => {
            b.className = `btn btn-sm ${b.dataset.view === viewMode ? 'btn-secondary active' : 'btn-ghost'}`;
        });
        document.getElementById('mcf-list').style.display = viewMode === 'list' ? '' : 'none';
        document.getElementById('mcf-calendar').style.display = viewMode === 'calendar' ? '' : 'none';
        if (viewMode === 'calendar' && typeof ContentFlowCalendar !== 'undefined') {
            ContentFlowCalendar.render(document.getElementById('mcf-calendar'), (id) => openEditor(id), (d) => openEditor(null, d));
        }
    });

    async function loadStats() {
        const s = await API.get('/content-calendar/stats');
        const el = document.getElementById('mcf-stats');
        if (!s) { el.innerHTML = ''; return; }
        el.innerHTML = `
            <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${s.total ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">💡 Ideen</div><div class="kpi-value">${s.ideas ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">📅 Geplant</div><div class="kpi-value">${s.scheduled ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">✅ Live</div><div class="kpi-value">${s.published ?? 0}</div></div>`;
    }

    window._mcfRefresh = () => { loadContent(); loadStats(); };

    async function loadContent() {
        let url = '/content-calendar?limit=50';
        if (currentStatus) url += `&status=${currentStatus}`;
        if (currentPlatform) url += `&platform=${currentPlatform}`;
        const data = await API.get(url);
        const list = document.getElementById('mcf-list');
        if (!data?.items?.length) {
            list.innerHTML = '<div class="empty-state"><div class="icon">📅</div><h3>Kein Content</h3><p class="text-muted">Starte mit dem <strong>🧠 Strategie-Berater</strong> oder erstelle deinen ersten Post.</p></div>';
            return;
        }
        list.innerHTML = data.items.map(i => {
            const img = i.media_urls?.length ? i.media_urls[0] : null;
            const tags = i.hashtags?.length ? i.hashtags.slice(0, 5).join(' ') : '';
            return `<div class="card mb-3" style="border-left:3px solid ${statusColor(i.status)};">
                <div class="card-body" style="padding:12px;">
                    <div class="flex gap-3 items-start">
                        ${img ? `<img src="${H.esc(img)}" style="width:56px;height:56px;border-radius:8px;object-fit:cover;flex-shrink:0;">` : ''}
                        <div style="flex:1;min-width:0;">
                            <div class="font-semibold" style="font-size:15px;margin-bottom:4px;">${H.esc(i.title)}</div>
                            ${i.content ? `<div class="text-sm text-muted mb-2" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">${H.esc(H.truncate(i.content, 100))}</div>` : ''}
                            <div class="flex gap-2 flex-wrap items-center">
                                <span class="badge ${statusBadge(i.status)}">${statusLabel(i.status)}</span>
                                <span class="badge badge-neutral">${i.platform || '-'}</span>
                                ${i.scheduled_at ? `<span class="text-xs text-muted">📅 ${new Date(i.scheduled_at).toLocaleDateString('de-DE', {day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit'})}</span>` : ''}
                            </div>
                            ${tags ? `<div class="text-xs text-muted mt-1" style="opacity:.7">${H.esc(tags)}</div>` : ''}
                        </div>
                        <div class="flex flex-col gap-1" style="flex-shrink:0;">
                            <button class="btn btn-ghost btn-sm mcf-edit" data-id="${i.id}">✏️</button>
                            <button class="btn btn-ghost btn-sm mcf-del" data-id="${i.id}" style="color:var(--danger);">🗑️</button>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');
        list.querySelectorAll('.mcf-edit').forEach(b => b.addEventListener('click', () => openEditor(b.dataset.id)));
        list.querySelectorAll('.mcf-del').forEach(b => b.addEventListener('click', () => delContent(b.dataset.id)));
    }

    // Tab + Platform Filter
    document.getElementById('mcf-status-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#mcf-status-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        currentStatus = e.target.dataset.status;
        loadContent();
    });
    document.getElementById('mcf-platform').addEventListener('change', (e) => { currentPlatform = e.target.value; loadContent(); });
    document.getElementById('mcf-new').addEventListener('click', () => openEditor(null));

    // ══ Editor Modal (identisch wie Admin) ══
    async function openEditor(contentId, presetDate) {
        let ex = null;
        if (contentId) { const r = await API.get(`/content-calendar/${contentId}`); ex = r?.item || null; }
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        const mediaHtml = (ex?.media_urls?.length) ? ex.media_urls.map(u => `<img src="${H.esc(u)}" style="width:64px;height:64px;border-radius:8px;object-fit:cover;">`).join('') : '';
        const hashStr = (ex?.hashtags?.length) ? ex.hashtags.join(' ') : '';
        const schedVal = ex?.scheduled_at ? ex.scheduled_at.slice(0, 16) : (presetDate ? presetDate + 'T10:00' : '');
        ov.innerHTML = `
        <div class="modal" style="max-width:540px;width:calc(100% - 24px);margin:12px auto;max-height:90vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">${contentId ? '✏️ Bearbeiten' : '📝 Neuer Content'}</h2>
                <button class="btn btn-ghost mcf-close">✕</button>
            </div>
            <div class="modal-body" style="padding:12px;">
                <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="mcf-m-title" value="${H.esc(ex?.title || '')}"></div>
                <div class="form-group"><label class="form-label">Caption</label><textarea class="form-textarea" id="mcf-m-caption" rows="3">${H.esc(ex?.content || '')}</textarea>
                    <div class="flex gap-1 mt-1">
                        <button class="btn btn-ghost btn-sm" id="mcf-m-ai-caption">🤖 Caption</button>
                        <button class="btn btn-ghost btn-sm" id="mcf-m-ai-hashtags">🏷️ Hashtags</button>
                    </div>
                </div>
                <div class="form-group"><label class="form-label">Hashtags</label><input class="form-input" id="mcf-m-hashtags" value="${H.esc(hashStr)}"></div>
                <div class="grid-2" style="gap:8px;">
                    <div class="form-group"><label class="form-label">Plattform</label><select class="form-select" id="mcf-m-platform"><option value="instagram">Instagram</option><option value="facebook">Facebook</option><option value="linkedin">LinkedIn</option><option value="tiktok">TikTok</option><option value="youtube">YouTube</option><option value="twitter">Twitter/X</option></select></div>
                    <div class="form-group"><label class="form-label">Status</label><select class="form-select" id="mcf-m-status"><option value="idea">Idee</option><option value="draft">Entwurf</option><option value="scheduled">Geplant</option></select></div>
                </div>
                <div class="form-group"><label class="form-label">Geplant</label><input class="form-input" type="datetime-local" id="mcf-m-scheduled" value="${schedVal}"></div>
                <div class="flex justify-end gap-2 mt-4">
                    <button class="btn btn-ghost mcf-close">Abbrechen</button>
                    <button class="btn btn-primary" id="mcf-m-save">💾 Speichern</button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(ov);
        if (ex?.platform) document.getElementById('mcf-m-platform').value = ex.platform;
        if (ex?.status) document.getElementById('mcf-m-status').value = ex.status;
        if (presetDate) document.getElementById('mcf-m-status').value = 'scheduled';

        // AI Caption
        document.getElementById('mcf-m-ai-caption').addEventListener('click', async () => {
            const b = document.getElementById('mcf-m-ai-caption');
            const t = document.getElementById('mcf-m-title').value; if (!t) return;
            b.disabled = true; b.innerHTML = '<span class="spinner-sm"></span>';
            const r = await API.post('/content-calendar/ai-caption', {title: t, platform: document.getElementById('mcf-m-platform').value});
            b.disabled = false; b.innerHTML = '🤖 Caption';
            if (r?.caption) document.getElementById('mcf-m-caption').value = r.caption;
        });
        // AI Hashtags
        document.getElementById('mcf-m-ai-hashtags').addEventListener('click', async () => {
            const b = document.getElementById('mcf-m-ai-hashtags');
            const t = document.getElementById('mcf-m-title').value; if (!t) return;
            b.disabled = true; b.innerHTML = '<span class="spinner-sm"></span>';
            const r = await API.post('/content-calendar/ai-hashtags', {title: t, platform: document.getElementById('mcf-m-platform').value});
            b.disabled = false; b.innerHTML = '🏷️ Hashtags';
            if (r?.hashtags?.length) document.getElementById('mcf-m-hashtags').value = r.hashtags.join(' ');
        });
        // Save
        document.getElementById('mcf-m-save').addEventListener('click', async () => {
            const hi = document.getElementById('mcf-m-hashtags').value.trim();
            const ht = hi ? hi.split(/\s+/).filter(h => h.length > 1).map(h => h.startsWith('#') ? h : '#' + h) : [];
            const p = {
                title: document.getElementById('mcf-m-title').value,
                caption: document.getElementById('mcf-m-caption').value,
                platform: document.getElementById('mcf-m-platform').value,
                status: document.getElementById('mcf-m-status').value,
                scheduled_at: document.getElementById('mcf-m-scheduled').value || null,
                media_urls: ex?.media_urls || [],
                hashtags: ht
            };
            if (!p.title) { Toast.error('Titel!'); return; }
            const r = contentId ? await API.patch(`/content-calendar/${contentId}`, p) : await API.post('/content-calendar', p);
            if (r) { Toast.success('Gespeichert!'); ov.remove(); loadContent(); loadStats();
                if (viewMode === 'calendar' && typeof ContentFlowCalendar !== 'undefined') ContentFlowCalendar.render(document.getElementById('mcf-calendar'), (id) => openEditor(id), (d) => openEditor(null, d));
            }
        });
        const close = () => ov.remove();
        ov.querySelectorAll('.mcf-close').forEach(b => b.addEventListener('click', close));
        ov.addEventListener('click', (e) => { if (e.target === ov) close(); });
    }

    async function delContent(id) {
        if (!confirm('Wirklich loeschen?')) return;
        const r = await API.del(`/content-calendar/${id}`);
        if (r) { Toast.success('Geloescht!'); loadContent(); loadStats(); }
    }

    function statusColor(s) { return {idea:'var(--text-muted)',draft:'var(--info)',scheduled:'var(--warning)',published:'var(--success)'}[s] || 'var(--border)'; }
    function statusBadge(s) { return {idea:'badge-neutral',draft:'badge-info',scheduled:'badge-warning',published:'badge-success'}[s] || 'badge-neutral'; }
    function statusLabel(s) { return {idea:'💡 Idee',draft:'📝 Entwurf',scheduled:'📅 Geplant',published:'✅ Live'}[s] || s; }
};

if (typeof Router !== 'undefined') Router.add('/content', window.PageMemberContentFlow, {auth: true});
