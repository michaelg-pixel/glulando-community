/**
 * glulando — Admin VSLs v1.0
 * Seite: /admin/vsls (#17)
 * CRUD + Publish Toggle
 */

async function PageAdminVsls(_, el) {
    Layout.setTitle('VSLs verwalten');
    el.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <h1 class="page-title" style="margin:0">Video Sales Letters</h1>
            <button class="btn btn-primary" id="new-vsl-btn">${icon('plus')} Neue VSL</button>
        </div>
        <div id="vsls-list"><div class="skeleton" style="height:300px"></div></div>
        <div class="modal-backdrop hidden" id="vsl-modal-bg">
            <div class="modal-content" style="max-width:600px">
                <div class="modal-header"><h3 id="vsl-modal-title">VSL erstellen</h3><button class="btn-icon" id="close-vsl-modal">${icon('close')}</button></div>
                <div class="modal-body" id="vsl-modal-body"></div>
            </div>
        </div>`;

    loadVsls();
    document.getElementById('new-vsl-btn').addEventListener('click', () => showVslForm());
    document.getElementById('close-vsl-modal').addEventListener('click', closeVslModal);
    document.getElementById('vsl-modal-bg').addEventListener('click', (e) => { if (e.target.id === 'vsl-modal-bg') closeVslModal(); });
}

async function loadVsls() {
    const data = await API.get('/admin/vsls');
    const list = document.getElementById('vsls-list');
    const vsls = data?.vsls || data || [];

    if (!vsls.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">🎥</div><h3>Noch keine VSLs</h3><p class="text-muted">Erstelle deine erste Video Sales Letter.</p></div>';
        return;
    }

    list.innerHTML = `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Titel</th><th>Status</th><th>CTA</th><th>Views</th><th>Erstellt</th><th style="width:160px">Aktionen</th></tr></thead>
        <tbody>${vsls.map(v => `<tr>
            <td class="font-semibold">${H.esc(v.title)}</td>
            <td><span class="badge ${v.status === 'published' ? 'badge-success' : 'badge-neutral'}">${v.status || 'draft'}</span></td>
            <td>${v.cta_text ? H.esc(v.cta_text) : '<span class="text-muted">-</span>'}</td>
            <td>${v.view_count || 0}</td>
            <td class="text-muted text-sm">${v.created_at ? new Date(v.created_at).toLocaleDateString('de-DE') : '-'}</td>
            <td class="flex gap-2">
                <button class="btn btn-secondary btn-sm edit-vsl" data-id="${v.id}">Bearbeiten</button>
                <button class="btn btn-sm ${v.status === 'published' ? 'btn-ghost' : 'btn-primary'} toggle-vsl" data-id="${v.id}">${v.status === 'published' ? 'Entwurf' : 'Live'}</button>
                <button class="btn btn-ghost btn-sm del-vsl" data-id="${v.id}" style="color:var(--danger)">✕</button>
            </td>
        </tr>`).join('')}</tbody></table></div></div>`;

    list.querySelectorAll('.edit-vsl').forEach(b => b.addEventListener('click', () => showVslForm(vsls.find(v => v.id == b.dataset.id))));
    list.querySelectorAll('.toggle-vsl').forEach(b => b.addEventListener('click', async () => { await API.patch(`/admin/vsls/${b.dataset.id}/publish`); loadVsls(); }));
    list.querySelectorAll('.del-vsl').forEach(b => b.addEventListener('click', async () => { if (confirm('VSL loeschen?')) { await API.del(`/admin/vsls/${b.dataset.id}`); Toast.success('Geloescht'); loadVsls(); } }));
}

function showVslForm(vsl = null) {
    const isEdit = !!vsl;
    document.getElementById('vsl-modal-title').textContent = isEdit ? 'VSL bearbeiten' : 'Neue VSL';
    document.getElementById('vsl-modal-body').innerHTML = `
        <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="vf-title" value="${H.esc(vsl?.title || '')}"></div>
        <div class="form-group"><label class="form-label">Video-URL</label><input class="form-input" id="vf-video" value="${H.esc(vsl?.video_url || '')}" placeholder="https://..."></div>
        <div class="form-group"><label class="form-label">Headline</label><input class="form-input" id="vf-headline" value="${H.esc(vsl?.headline || '')}" placeholder="Deine Power-Headline"></div>
        <div class="form-group"><label class="form-label">Sub-Headline</label><input class="form-input" id="vf-subheadline" value="${H.esc(vsl?.sub_headline || '')}"></div>
        <div class="form-row">
            <div class="form-group"><label class="form-label">CTA-Text</label><input class="form-input" id="vf-cta-text" value="${H.esc(vsl?.cta_text || '')}" placeholder="Jetzt sichern!"></div>
            <div class="form-group"><label class="form-label">CTA-URL</label><input class="form-input" id="vf-cta-url" value="${H.esc(vsl?.cta_url || '')}"></div>
        </div>
        <div class="form-row">
            <div class="form-group"><label class="form-label">CTA einblenden nach (Sek)</label><input class="form-input" type="number" id="vf-cta-delay" value="${vsl?.cta_delay_seconds || 0}" min="0"></div>
            <div class="form-group"><label class="form-label">Hintergrundfarbe</label><input class="form-input" type="color" id="vf-bg" value="${vsl?.background_color || '#0f172a'}" style="height:42px;padding:4px;"></div>
        </div>
        <button class="btn btn-primary btn-block mt-4" id="vf-save">${isEdit ? 'Speichern' : 'Erstellen'}</button>`;

    document.getElementById('vsl-modal-bg').classList.remove('hidden');
    document.getElementById('vf-save').addEventListener('click', async () => {
        const body = {
            title: document.getElementById('vf-title').value,
            video_url: document.getElementById('vf-video').value,
            headline: document.getElementById('vf-headline').value,
            sub_headline: document.getElementById('vf-subheadline').value,
            cta_text: document.getElementById('vf-cta-text').value,
            cta_url: document.getElementById('vf-cta-url').value,
            cta_delay_seconds: parseInt(document.getElementById('vf-cta-delay').value) || 0,
            background_color: document.getElementById('vf-bg').value,
        };
        if (!body.title) { Toast.error('Titel erforderlich'); return; }
        const res = isEdit ? await API.patch(`/admin/vsls/${vsl.id}`, body) : await API.post('/admin/vsls', body);
        if (res) { Toast.success(isEdit ? 'Gespeichert' : 'Erstellt'); closeVslModal(); loadVsls(); }
    });
}

function closeVslModal() { document.getElementById('vsl-modal-bg')?.classList.add('hidden'); }

if (typeof Router !== 'undefined') {
    Router.add('/admin/vsls', PageAdminVsls, { auth: true, admin: true });
}
