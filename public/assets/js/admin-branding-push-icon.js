/**
 * glulando — Push Notification Icon Upload Patch v2
 * v2: Uses MutationObserver to inject into push tab (Router keeps direct fn ref)
 * 20260411-v002
 */
(function(){
'use strict';

let injected = false;

function injectPushIcon() {
    if (injected) return;
    const pushTab = document.querySelector('.br-tab-content[data-tab="push"]');
    if (!pushTab) return;
    const pushGrid = pushTab.querySelector('.br-grid');
    if (!pushGrid) return;
    const leftCol = pushGrid.children[0];
    if (!leftCol || leftCol.querySelector('#push-icon-section')) return;

    injected = true;

    // Fetch current push_icon_url
    API.get('/admin/branding').then(data => {
        const iconUrl = data?.branding?.push_icon_url || '';

        const card = document.createElement('div');
        card.id = 'push-icon-section';
        card.className = 'card mb-4 br-section';
        card.innerHTML = `
            <div class="card-header"><h3>Push-Notification Icon</h3></div>
            <div class="card-body">
                <p class="text-sm text-muted" style="margin-bottom:12px;">
                    Das Icon/Avatar-Bild, das Members in den Push-Benachrichtigungen sehen (statt dem Standard-G).
                    Empfohlen: 192\u00d7192 PNG, quadratisch.
                </p>
                <div class="form-group">
                    <label class="form-label">Icon-URL</label>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <input class="form-input" id="br-push-icon-url"
                               value="${H.esc(iconUrl)}"
                               placeholder="https://... oder Upload">
                        <button class="btn btn-secondary btn-sm" id="br-push-icon-upload">Upload</button>
                    </div>
                </div>
                <div id="push-icon-preview" style="margin-top:8px;display:flex;align-items:center;gap:12px;">
                    ${iconUrl
                        ? '<img src="' + H.esc(iconUrl) + '" style="height:48px;width:48px;object-fit:cover;border-radius:10px;border:1px solid var(--border);">'
                        : '<div style="width:48px;height:48px;border-radius:10px;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:20px;">G</div>'
                    }
                    <span class="text-sm text-muted">${iconUrl ? 'Aktuelles Push-Icon' : 'Standard-Icon (Buchstabe G)'}</span>
                </div>
                <button class="btn btn-primary btn-sm" id="push-icon-save" style="margin-top:12px;">Speichern</button>
            </div>`;

        // Insert at top of left column for visibility
        leftCol.insertBefore(card, leftCol.firstChild);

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
                        document.querySelector('#br-push-icon-url').value = d.data.url;
                        card.querySelector('#push-icon-preview').innerHTML =
                            '<img src="' + H.esc(d.data.url) + '" style="height:48px;width:48px;object-fit:cover;border-radius:10px;border:1px solid var(--border);">' +
                            '<span class="text-sm text-muted">Neues Push-Icon</span>';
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
            const val = document.querySelector('#br-push-icon-url')?.value.trim() || '';
            const res = await API.patch('/admin/branding', { push_icon_url: val || null });
            btn.disabled = false; btn.textContent = 'Speichern';
            if (res) Toast.success('Push-Icon gespeichert!');
        });
    }).catch(() => {});
}

// Observe DOM for branding page render
const obs = new MutationObserver(() => {
    if (location.hash === '#/admin/branding' || location.pathname === '/admin/branding') {
        const pushTab = document.querySelector('.br-tab-content[data-tab="push"]');
        if (pushTab && !pushTab.querySelector('#push-icon-section')) {
            injected = false;
            injectPushIcon();
        }
    }
});
obs.observe(document.body, { childList: true, subtree: true });

// Also try on tab clicks
document.addEventListener('click', function(e) {
    const tab = e.target.closest('.br-tab[data-tab="push"]');
    if (tab) setTimeout(injectPushIcon, 100);
});

})();
