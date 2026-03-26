/**
 * glulando — Push Notification Icon Upload Patch
 * Injects push_icon_url field into admin branding push tab
 * 20260326-v001
 */
(function(){

// Intercept branding page render to inject push icon field
const origPage = window.PageAdminBranding;
if (!origPage) return;

window.PageAdminBranding = async function(params, el) {
    // Run original branding page
    await origPage(params, el);

    // Fetch push_icon_url (branding data is already loaded, fetch again for this field)
    const data = await API.get('/admin/branding');
    const iconUrl = data?.branding?.push_icon_url || '';

    // Find push tab left column
    const pushTab = el.querySelector('.br-tab-content[data-tab="push"]');
    if (!pushTab) return;
    const pushGrid = pushTab.querySelector('.br-grid');
    if (!pushGrid) return;
    const leftCol = pushGrid.children[0];
    if (!leftCol || leftCol.querySelector('#push-icon-section')) return;

    // Create push icon card
    const card = document.createElement('div');
    card.id = 'push-icon-section';
    card.className = 'card mb-4 br-section';
    card.innerHTML = `
        <div class="card-header"><h3>Push-Benachrichtigungs-Icon</h3></div>
        <div class="card-body">
            <div class="form-group">
                <label class="form-label">Icon fuer Push-Nachrichten</label>
                <div style="display:flex;gap:8px;align-items:center;">
                    <input class="form-input" id="br-push-icon-url"
                           value="${H.esc(iconUrl)}"
                           placeholder="https://... oder Upload">
                    <button class="btn btn-secondary btn-sm" id="br-push-icon-upload">Upload</button>
                </div>
                <p class="text-sm text-muted" style="margin-top:6px;">
                    Das kleine Bild in Push-Benachrichtigungen (statt dem Standard-Icon).
                    Empfohlen: 192x192 PNG, quadratisch.
                </p>
                <div id="push-icon-preview" style="margin-top:8px;">
                    ${iconUrl ? '<img src="' + H.esc(iconUrl) + '" style="height:48px;width:48px;object-fit:cover;border-radius:8px;border:1px solid var(--border);">' : ''}
                </div>
            </div>
            <button class="btn btn-primary btn-sm" id="push-icon-save">Speichern</button>
        </div>`;

    leftCol.appendChild(card);

    // Upload handler
    card.querySelector('#br-push-icon-upload').addEventListener('click', function() {
        const inp = document.createElement('input');
        inp.type = 'file';
        inp.accept = 'image/png,image/jpeg,image/webp';
        inp.onchange = async function() {
            const file = inp.files[0];
            if (!file) return;
            if (file.size > 2 * 1024 * 1024) { Toast.error('Max. 2MB'); return; }
            const fd = new FormData();
            fd.append('file', file);
            fd.append('purpose', 'branding');
            const btn = card.querySelector('#br-push-icon-upload');
            btn.disabled = true; btn.textContent = '...';
            try {
                const res = await fetch(API.base + '/admin/upload/image', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + State.token },
                    body: fd
                });
                const d = await res.json();
                if (d?.data?.url) {
                    el.querySelector('#br-push-icon-url').value = d.data.url;
                    card.querySelector('#push-icon-preview').innerHTML =
                        '<img src="' + H.esc(d.data.url) + '" style="height:48px;width:48px;object-fit:cover;border-radius:8px;border:1px solid var(--border);">';
                    Toast.success('Icon hochgeladen!');
                } else {
                    Toast.error(d?.error || 'Upload fehlgeschlagen');
                }
            } catch(e) { Toast.error('Upload-Fehler'); }
            btn.disabled = false; btn.textContent = 'Upload';
        };
        inp.click();
    });

    // Save handler
    card.querySelector('#push-icon-save').addEventListener('click', async function() {
        const btn = this;
        btn.disabled = true; btn.textContent = 'Speichern...';
        const val = el.querySelector('#br-push-icon-url')?.value.trim() || '';
        const res = await API.patch('/admin/branding', { push_icon_url: val || null });
        btn.disabled = false; btn.textContent = 'Speichern';
        if (res) Toast.success('Push-Icon gespeichert!');
    });
};

})();
