/**
 * glulando — Admin Webinare v1.0
 * Seite: /admin/webinars (#16)
 * CRUD + Status-Management (upcoming/live/ended)
 */

async function PageAdminWebinars(_, el) {
    Layout.setTitle('Webinare verwalten');
    el.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <h1 class="page-title" style="margin:0">Webinare</h1>
            <button class="btn btn-primary" id="new-webinar-btn">${icon('plus')} Neues Webinar</button>
        </div>
        <div id="webinars-list"><div class="skeleton" style="height:300px"></div></div>
        <div class="modal-backdrop hidden" id="webinar-modal-bg">
            <div class="modal-content" style="max-width:640px">
                <div class="modal-header"><h3 id="webinar-modal-title">Webinar erstellen</h3><button class="btn-icon" id="close-webinar-modal">${icon('close')}</button></div>
                <div class="modal-body" id="webinar-modal-body"></div>
            </div>
        </div>`;

    loadWebinars();
    document.getElementById('new-webinar-btn').addEventListener('click', () => showWebinarForm());
    document.getElementById('close-webinar-modal').addEventListener('click', closeWebinarModal);
    document.getElementById('webinar-modal-bg').addEventListener('click', (e) => { if (e.target.id === 'webinar-modal-bg') closeWebinarModal(); });
}

async function loadWebinars() {
    const data = await API.get('/admin/webinars');
    const list = document.getElementById('webinars-list');
    const webinars = data?.webinars || data || [];

    if (!webinars.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">🎬</div><h3>Noch keine Webinare</h3><p class="text-muted">Erstelle dein erstes Webinar (EverWebinar-Style).</p></div>';
        return;
    }

    const statusColors = { upcoming: 'badge-info', live: 'badge-success', ended: 'badge-neutral', draft: 'badge-neutral' };
    const statusLabels = { upcoming: '📅 Geplant', live: '🔴 LIVE', ended: '✅ Beendet', draft: '📝 Entwurf' };

    list.innerHTML = `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Titel</th><th>Status</th><th>Geplant</th><th>Chat</th><th>CTA</th><th style="width:200px">Aktionen</th></tr></thead>
        <tbody>${webinars.map(w => `<tr>
            <td class="font-semibold">${H.esc(w.title)}</td>
            <td><span class="badge ${statusColors[w.status] || 'badge-neutral'}">${statusLabels[w.status] || w.status}</span></td>
            <td class="text-sm text-muted">${w.scheduled_at ? new Date(w.scheduled_at).toLocaleString('de-DE') : '-'}</td>
            <td>${w.chat_enabled ? '✅' : '❌'}</td>
            <td>${w.cta_text ? '✅' : '❌'}</td>
            <td class="flex gap-2 flex-wrap">
                <button class="btn btn-secondary btn-sm edit-wb" data-id="${w.id}">Bearbeiten</button>
                ${w.status !== 'live' ? `<button class="btn btn-primary btn-sm status-wb" data-id="${w.id}" data-next="live">▶ Live</button>` : `<button class="btn btn-ghost btn-sm status-wb" data-id="${w.id}" data-next="ended">⏹ Beenden</button>`}
                <button class="btn btn-ghost btn-sm del-wb" data-id="${w.id}" style="color:var(--danger)">✕</button>
            </td>
        </tr>`).join('')}</tbody></table></div></div>`;

    list.querySelectorAll('.edit-wb').forEach(b => b.addEventListener('click', () => showWebinarForm(webinars.find(w => w.id == b.dataset.id))));
    list.querySelectorAll('.status-wb').forEach(b => b.addEventListener('click', async () => { await API.patch(`/admin/webinars/${b.dataset.id}/status`, { status: b.dataset.next }); Toast.success('Status aktualisiert'); loadWebinars(); }));
    list.querySelectorAll('.del-wb').forEach(b => b.addEventListener('click', async () => { if (confirm('Webinar loeschen?')) { await API.del(`/admin/webinars/${b.dataset.id}`); Toast.success('Geloescht'); loadWebinars(); } }));
}

function showWebinarForm(webinar = null) {
    const isEdit = !!webinar;
    document.getElementById('webinar-modal-title').textContent = isEdit ? 'Webinar bearbeiten' : 'Neues Webinar';
    document.getElementById('webinar-modal-body').innerHTML = `
        <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="wf-title" value="${H.esc(webinar?.title || '')}"></div>
        <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-textarea" id="wf-desc" rows="2">${H.esc(webinar?.description || '')}</textarea></div>
        <div class="form-group"><label class="form-label">Video-URL</label><input class="form-input" id="wf-video" value="${H.esc(webinar?.video_url || '')}" placeholder="https://..."></div>
        <div class="form-row">
            <div class="form-group"><label class="form-label">Geplant fuer</label><input class="form-input" type="datetime-local" id="wf-scheduled" value="${webinar?.scheduled_at ? webinar.scheduled_at.slice(0, 16) : ''}"></div>
            <div class="form-group"><label class="form-label">Dauer (Min)</label><input class="form-input" type="number" id="wf-duration" value="${webinar?.duration_minutes || 60}"></div>
        </div>
        <div class="form-row">
            <div class="form-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;"><input type="checkbox" id="wf-chat" ${webinar?.chat_enabled ? 'checked' : ''}> Chat aktivieren</label></div>
            <div class="form-group"><label class="form-label">Fake-Viewer</label><input class="form-input" type="number" id="wf-viewers" value="${webinar?.fake_viewers || 0}" min="0"></div>
        </div>
        <div class="form-group" style="border-top:1px solid var(--border);padding-top:12px;margin-top:8px;">
            <label class="form-label">CTA-Button</label>
            <div class="form-row"><input class="form-input" id="wf-cta-text" value="${H.esc(webinar?.cta_text || '')}" placeholder="Jetzt kaufen!"><input class="form-input" id="wf-cta-url" value="${H.esc(webinar?.cta_url || '')}" placeholder="https://..."></div>
            <div class="form-row" style="margin-top:8px;"><input class="form-input" type="number" id="wf-cta-ts" value="${webinar?.cta_show_at_seconds || 0}" placeholder="Einblenden nach (Sek)" min="0"><input class="form-input" id="wf-offer-title" value="${H.esc(webinar?.offer_title || '')}" placeholder="Angebots-Titel"></div>
            <div class="form-row" style="margin-top:8px;"><input class="form-input" type="number" id="wf-offer-price" value="${webinar?.offer_price || ''}" placeholder="Preis (EUR)"><input class="form-input" id="wf-offer-url" value="${H.esc(webinar?.offer_url || '')}" placeholder="Angebots-URL"></div>
        </div>
        <button class="btn btn-primary btn-block mt-4" id="wf-save">${isEdit ? 'Speichern' : 'Erstellen'}</button>`;

    document.getElementById('webinar-modal-bg').classList.remove('hidden');
    document.getElementById('wf-save').addEventListener('click', async () => {
        const body = {
            title: document.getElementById('wf-title').value,
            description: document.getElementById('wf-desc').value,
            video_url: document.getElementById('wf-video').value,
            scheduled_at: document.getElementById('wf-scheduled').value || null,
            duration_minutes: parseInt(document.getElementById('wf-duration').value) || 60,
            chat_enabled: document.getElementById('wf-chat').checked,
            fake_viewers: parseInt(document.getElementById('wf-viewers').value) || 0,
            cta_text: document.getElementById('wf-cta-text').value,
            cta_url: document.getElementById('wf-cta-url').value,
            cta_show_at_seconds: parseInt(document.getElementById('wf-cta-ts').value) || 0,
            offer_title: document.getElementById('wf-offer-title').value,
            offer_price: parseFloat(document.getElementById('wf-offer-price').value) || null,
            offer_url: document.getElementById('wf-offer-url').value,
        };
        if (!body.title) { Toast.error('Titel erforderlich'); return; }
        const res = isEdit ? await API.patch(`/admin/webinars/${webinar.id}`, body) : await API.post('/admin/webinars', body);
        if (res) { Toast.success(isEdit ? 'Gespeichert' : 'Erstellt'); closeWebinarModal(); loadWebinars(); }
    });
}

function closeWebinarModal() { document.getElementById('webinar-modal-bg')?.classList.add('hidden'); }

if (typeof Router !== 'undefined') {
    Router.add('/admin/webinars', PageAdminWebinars, { auth: true, admin: true });
}
