/**
 * glulando SPA — Admin ContentFlow Page v2.0
 * Content-Kalender mit Bild-Generierung, Hashtags, Credit-Anzeige, Vorschau
 * UPDATE 14.03.2026: Image Gen, Hashtags, Edit-Preload, Credit-Kosten, Media-Preview
 * REGEL: < 300 Zeilen!
 */

window.PageAdminContentFlow = async function(params, el) {
    Layout.setTitle('ContentFlow');
    let currentStatus = '', currentPlatform = '';

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4 flex-wrap gap-2">
        <h1 class="page-title" style="margin:0">📅 ContentFlow</h1>
        <div class="flex gap-2">
            <button class="btn btn-secondary btn-sm" id="acf-ai-ideas">🤖 Ideen</button>
            <button class="btn btn-primary btn-sm" id="acf-new">${icon('plus')} Neu</button>
        </div>
    </div>
    <div class="kpi-grid mb-4" id="acf-stats"></div>
    <div style="display:flex;flex-direction:column;gap:8px;" class="mb-4">
        <div class="tabs" id="acf-status-tabs" style="overflow-x:auto;flex-wrap:nowrap;-webkit-overflow-scrolling:touch;">
            <button class="tab active" data-status="">Alle</button>
            <button class="tab" data-status="idea">💡 Ideen</button>
            <button class="tab" data-status="draft">📝 Entwurf</button>
            <button class="tab" data-status="scheduled">📅 Geplant</button>
            <button class="tab" data-status="published">✅ Live</button>
        </div>
        <select class="form-select" id="acf-platform" style="width:100%;max-width:200px;">
            <option value="">Alle Plattformen</option>
            <option value="instagram">Instagram</option><option value="facebook">Facebook</option>
            <option value="linkedin">LinkedIn</option><option value="tiktok">TikTok</option>
            <option value="youtube">YouTube</option><option value="twitter">Twitter/X</option>
            <option value="blog">Blog</option><option value="email">E-Mail</option>
        </select>
    </div>
    <div id="acf-list"><div class="skeleton" style="height:300px"></div></div>`;

    loadStats(); loadContent();

    async function loadStats() {
        const stats = await API.get('/content-calendar/stats');
        const s = document.getElementById('acf-stats');
        if (!stats) { s.innerHTML = ''; return; }
        s.innerHTML = `
            <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${stats.total ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">💡 Ideen</div><div class="kpi-value">${stats.ideas ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">📅 Geplant</div><div class="kpi-value">${stats.scheduled ?? 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">✅ Live</div><div class="kpi-value">${stats.published ?? 0}</div></div>`;
    }

    async function loadContent() {
        let url = '/content-calendar?limit=50';
        if (currentStatus) url += `&status=${currentStatus}`;
        if (currentPlatform) url += `&platform=${currentPlatform}`;
        const data = await API.get(url);
        const list = document.getElementById('acf-list');
        if (!data?.items?.length) {
            list.innerHTML = '<div class="empty-state"><div class="icon">📅</div><h3>Kein Content vorhanden</h3><p class="text-muted">Erstelle neuen Content oder lass die KI Ideen generieren.</p></div>';
            return;
        }
        list.innerHTML = data.items.map(i => {
            const img = (i.media_urls && i.media_urls.length) ? i.media_urls[0] : null;
            const tags = (i.hashtags && i.hashtags.length) ? i.hashtags.slice(0, 5).join(' ') : '';
            return `
            <div class="card mb-3" style="border-left:3px solid ${statusColor(i.status)};">
                <div class="card-body" style="padding:12px;">
                    <div class="flex gap-3 items-start">
                        ${img ? `<img src="${H.esc(img)}" alt="" style="width:64px;height:64px;border-radius:8px;object-fit:cover;flex-shrink:0;">` : ''}
                        <div style="flex:1;min-width:0;">
                            <div class="font-semibold" style="font-size:15px;margin-bottom:4px;">${H.esc(i.title)}</div>
                            ${(i.caption || i.content) ? `<div class="text-sm text-muted mb-2" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">${H.esc(H.truncate(i.caption || i.content || '', 120))}</div>` : ''}
                            <div class="flex gap-2 flex-wrap items-center">
                                <span class="badge ${statusBadge(i.status)}">${statusLabel(i.status)}</span>
                                <span class="badge badge-neutral">${i.platform || '-'}</span>
                                ${i.scheduled_at ? `<span class="text-xs text-muted">📅 ${new Date(i.scheduled_at).toLocaleDateString('de-DE', {day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}</span>` : ''}
                            </div>
                            ${tags ? `<div class="text-xs text-muted mt-1" style="opacity:.7">${H.esc(tags)}…</div>` : ''}
                        </div>
                        <div class="flex flex-col gap-1" style="flex-shrink:0;">
                            <button class="btn btn-ghost btn-sm acf-edit" data-id="${i.id}" title="Bearbeiten">✏️</button>
                            <button class="btn btn-ghost btn-sm acf-del" data-id="${i.id}" title="Löschen" style="color:var(--danger);">🗑️</button>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');
        list.querySelectorAll('.acf-edit').forEach(b => b.addEventListener('click', () => openEditor(b.dataset.id)));
        list.querySelectorAll('.acf-del').forEach(b => b.addEventListener('click', () => deleteContent(b.dataset.id)));
    }

    document.getElementById('acf-status-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#acf-status-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        currentStatus = e.target.dataset.status;
        loadContent();
    });
    document.getElementById('acf-platform').addEventListener('change', (e) => { currentPlatform = e.target.value; loadContent(); });
    document.getElementById('acf-new').addEventListener('click', () => openEditor(null));
    document.getElementById('acf-ai-ideas').addEventListener('click', async () => {
        const btn = document.getElementById('acf-ai-ideas');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const res = await API.post('/content-calendar/ai-ideas', { niche: State.webapp?.niche || 'Online-Business', platform: currentPlatform || 'instagram', count: 10 });
        btn.disabled = false; btn.innerHTML = '🤖 Ideen';
        if (res?.ideas) { Toast.success(`${res.ideas.length || 10} Ideen generiert!`); loadContent(); loadStats(); }
    });

    async function openEditor(contentId) {
        let existing = null;
        if (contentId) {
            existing = await API.get(`/content-calendar/${contentId}`);
            existing = existing?.item || null;
        }
        const ov = document.createElement('div');
        ov.className = 'modal-overlay';
        const mediaHtml = (existing?.media_urls?.length) ? existing.media_urls.map(u => `<img src="${H.esc(u)}" style="width:80px;height:80px;border-radius:8px;object-fit:cover;">`).join('') : '';
        const hashStr = (existing?.hashtags?.length) ? existing.hashtags.join(' ') : '';

        ov.innerHTML = `
        <div class="modal" style="max-width:520px;width:calc(100% - 24px);margin:12px auto;max-height:90vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center"><h2 style="margin:0;font-size:18px;">${contentId ? '✏️ Bearbeiten' : '📝 Neuer Content'}</h2><button class="btn btn-ghost acf-close">✕</button></div>
            <div class="modal-body" style="padding:12px;">
                <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="acf-m-title" value="${H.esc(existing?.title || '')}" placeholder="z.B. 5 Tipps fuer mehr Reichweite"></div>
                <div class="form-group"><label class="form-label">Caption / Text</label><textarea class="form-textarea" id="acf-m-caption" rows="4" placeholder="Content-Text...">${H.esc(existing?.content || '')}</textarea>
                    <div class="flex gap-1 mt-1">
                        <button class="btn btn-ghost btn-sm" id="acf-m-ai-caption" title="KI Caption">🤖 Caption</button>
                        <button class="btn btn-ghost btn-sm" id="acf-m-ai-hashtags" title="KI Hashtags">🏷️ Hashtags</button>
                    </div>
                </div>
                <div class="form-group"><label class="form-label">Hashtags</label><input class="form-input" id="acf-m-hashtags" value="${H.esc(hashStr)}" placeholder="#marketing #content #tipps"></div>
                <div class="grid-2" style="gap:8px;">
                    <div class="form-group"><label class="form-label">Plattform</label><select class="form-select" id="acf-m-platform"><option value="instagram">Instagram</option><option value="facebook">Facebook</option><option value="linkedin">LinkedIn</option><option value="tiktok">TikTok</option><option value="youtube">YouTube</option><option value="twitter">Twitter/X</option><option value="blog">Blog</option><option value="email">E-Mail</option></select></div>
                    <div class="form-group"><label class="form-label">Status</label><select class="form-select" id="acf-m-status"><option value="idea">Idee</option><option value="draft">Entwurf</option><option value="scheduled">Geplant</option></select></div>
                </div>
                <div class="form-group"><label class="form-label">Geplant fuer</label><input class="form-input" type="datetime-local" id="acf-m-scheduled" value="${existing?.scheduled_at ? existing.scheduled_at.slice(0,16) : ''}"></div>

                <div class="form-group">
                    <label class="form-label">Medien</label>
                    <div id="acf-m-media" class="flex gap-2 flex-wrap mb-2">${mediaHtml}</div>
                    <button class="btn btn-secondary btn-sm" id="acf-m-gen-img">🖼️ Bild generieren <span class="text-xs text-muted">(1 Credit)</span></button>
                    <div id="acf-m-img-prompt" style="display:none;" class="mt-2">
                        <input class="form-input mb-2" id="acf-m-prompt" placeholder="Bild-Beschreibung (oder leer = aus Titel)">
                        <div class="flex gap-2 items-center">
                            <button class="btn btn-primary btn-sm" id="acf-m-gen-go">⚡ Generieren (1 Credit)</button>
                            <button class="btn btn-ghost btn-sm" id="acf-m-gen-cancel">Abbrechen</button>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 mt-4">
                    <button class="btn btn-ghost acf-close">Abbrechen</button>
                    <button class="btn btn-primary" id="acf-m-save">💾 Speichern</button>
                </div>
            </div></div>`;
        document.body.appendChild(ov);

        if (existing?.platform) document.getElementById('acf-m-platform').value = existing.platform;
        if (existing?.status) document.getElementById('acf-m-status').value = existing.status;

        // Track media URLs in memory
        let mediaUrls = existing?.media_urls || [];

        // Image Generation toggle
        document.getElementById('acf-m-gen-img').addEventListener('click', () => {
            document.getElementById('acf-m-img-prompt').style.display = 'block';
            document.getElementById('acf-m-gen-img').style.display = 'none';
        });
        document.getElementById('acf-m-gen-cancel').addEventListener('click', () => {
            document.getElementById('acf-m-img-prompt').style.display = 'none';
            document.getElementById('acf-m-gen-img').style.display = '';
        });
        document.getElementById('acf-m-gen-go').addEventListener('click', async () => {
            const btn = document.getElementById('acf-m-gen-go');
            const prompt = document.getElementById('acf-m-prompt').value || document.getElementById('acf-m-title').value;
            if (!prompt) { Toast.error('Titel oder Prompt nötig'); return; }
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Generiere...';
            const res = await API.post('/admin/generate/image', { prompt, purpose: 'social', title: document.getElementById('acf-m-title').value });
            btn.disabled = false; btn.innerHTML = '⚡ Generieren (1 Credit)';
            if (res?.images?.length) {
                res.images.forEach(url => {
                    mediaUrls.push(url);
                    document.getElementById('acf-m-media').insertAdjacentHTML('beforeend', `<img src="${H.esc(url)}" style="width:80px;height:80px;border-radius:8px;object-fit:cover;">`);
                });
                Toast.success(`Bild generiert! (${res.credits_used} Credit)`);
                document.getElementById('acf-m-img-prompt').style.display = 'none';
                document.getElementById('acf-m-gen-img').style.display = '';
            }
        });

        // AI Caption
        document.getElementById('acf-m-ai-caption').addEventListener('click', async () => {
            const btn = document.getElementById('acf-m-ai-caption');
            const title = document.getElementById('acf-m-title').value;
            if (!title) { Toast.error('Titel eingeben'); return; }
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/content-calendar/ai-caption', { title, platform: document.getElementById('acf-m-platform').value, content_id: contentId ? parseInt(contentId) : 0 });
            btn.disabled = false; btn.innerHTML = '🤖 Caption';
            if (res?.caption) { document.getElementById('acf-m-caption').value = res.caption; Toast.success('Caption generiert!'); }
        });

        // AI Hashtags
        document.getElementById('acf-m-ai-hashtags').addEventListener('click', async () => {
            const btn = document.getElementById('acf-m-ai-hashtags');
            const title = document.getElementById('acf-m-title').value;
            if (!title) { Toast.error('Titel eingeben'); return; }
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/content-calendar/ai-hashtags', { title, platform: document.getElementById('acf-m-platform').value, content_id: contentId ? parseInt(contentId) : 0 });
            btn.disabled = false; btn.innerHTML = '🏷️ Hashtags';
            if (res?.hashtags?.length) { document.getElementById('acf-m-hashtags').value = res.hashtags.join(' '); Toast.success('Hashtags generiert!'); }
        });

        // Save
        document.getElementById('acf-m-save').addEventListener('click', async () => {
            const hashInput = document.getElementById('acf-m-hashtags').value.trim();
            const hashtags = hashInput ? hashInput.split(/\s+/).filter(h => h.startsWith('#') || h.length > 1).map(h => h.startsWith('#') ? h : '#' + h) : [];
            const payload = {
                title: document.getElementById('acf-m-title').value,
                caption: document.getElementById('acf-m-caption').value,
                platform: document.getElementById('acf-m-platform').value,
                status: document.getElementById('acf-m-status').value,
                scheduled_at: document.getElementById('acf-m-scheduled').value || null,
                media_urls: mediaUrls,
                hashtags,
            };
            if (!payload.title) { Toast.error('Titel erforderlich'); return; }
            const res = contentId ? await API.patch(`/content-calendar/${contentId}`, payload) : await API.post('/content-calendar', payload);
            if (res) { Toast.success('Gespeichert!'); ov.remove(); loadContent(); loadStats(); }
        });

        const close = () => ov.remove();
        ov.querySelectorAll('.acf-close').forEach(b => b.addEventListener('click', close));
        ov.addEventListener('click', (e) => { if (e.target === ov) close(); });
    }

    async function deleteContent(id) {
        if (!confirm('Content loeschen?')) return;
        const res = await API.del(`/content-calendar/${id}`);
        if (res) { Toast.success('Geloescht!'); loadContent(); loadStats(); }
    }

    function statusColor(s) { return { idea: 'var(--text-muted)', draft: 'var(--info)', scheduled: 'var(--warning)', published: 'var(--success)' }[s] || 'var(--border)'; }
    function statusBadge(s) { return { idea: 'badge-neutral', draft: 'badge-info', scheduled: 'badge-warning', published: 'badge-success' }[s] || 'badge-neutral'; }
    function statusLabel(s) { return { idea: '💡 Idee', draft: '📝 Entwurf', scheduled: '📅 Geplant', published: '✅ Live' }[s] || s; }
};

if (typeof Router !== 'undefined') {
    Router.add('/admin/content', window.PageAdminContentFlow, { auth: true, admin: true });
}
