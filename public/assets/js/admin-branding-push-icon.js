/**
 * glulando — Push Notification Icon Upload Patch
 * Adds push_icon_url field to admin branding push tab
 * 20260326-v001
 */
(function(){

const origPageAdminBranding = window.PageAdminBranding;
if (!origPageAdminBranding) return;

// Wait for branding page to render, then inject push icon section
const observer = new MutationObserver(function(mutations) {
    const pushTab = document.querySelector('.br-tab-content[data-tab="push"]');
    if (!pushTab) return;
    if (pushTab.querySelector('#push-icon-section')) return;

    // Find the last card in push tab (before the preview column)
    const pushGrid = pushTab.querySelector('.br-grid');
    if (!pushGrid) return;
    const leftCol = pushGrid.children[0];
    if (!leftCol) return;

    // Get current push_icon_url from branding data (stored in a data attribute)
    const existingVal = pushTab.dataset.pushIconUrl || '';

    // Create the new section
    const section = document.createElement('div');
    section.id = 'push-icon-section';
    section.className = 'card mb-4 br-section';
    section.innerHTML = `
        <div class="card-header"><h3>Push-Benachrichtigungs-Icon</h3></div>
        <div class="card-body">
            <div class="form-group">
                <label class="form-label">Icon fuer Push-Nachrichten</label>
                <div style="display:flex;gap:8px;align-items:center;">
                    <input class="form-input" id="br-push-icon-url" value="${H.esc(existingVal)}" placeholder="https://... oder Upload">
                    <button class="btn btn-secondary btn-sm" id="br-push-icon-upload">Upload</button>
                </div>
                <p class="text-sm text-muted" style="margin-top:6px;">
                    Das kleine Bild in der Push-Benachrichtigung (statt dem grauen G). Empfohlen: 192x192 PNG, quadratisch.
                </p>
                ${existingVal ? `<div id="push-icon-preview" style="margin-top:8px;"><img src="${H.esc(existingVal)}" style="height:48px;width:48px;object-fit:cover;border-radius:8px;border:1px solid var(--border);"></div>` : '<div id="push-icon-preview"></div>'}
            </div>
            <button class="btn btn-primary btn-sm section-save">Speichern</button>
        </div>`;

    leftCol.appendChild(section);

    // Upload handler
    const uploadBtn = section.querySelector('#br-push-icon-upload');
    if (uploadBtn) {
        uploadBtn.addEventListener('click', function() {
            const inp = document.createElement('input');
            inp.type = 'file';
            inp.accept = 'image/png,image/jpeg,image/webp';
            inp.onchange = async function() {
                const file = inp.files[0];
                if (!file) return;
                if (file.size > 2 * 1024 * 1024) {
                    Toast.error('Max. 2MB');
                    return;
                }
                const fd = new FormData();
                fd.append('file', file);
                fd.append('purpose', 'branding');
                uploadBtn.disabled = true;
                uploadBtn.textContent = '...';
                try {
                    const res = await fetch(API.base + '/admin/upload/image', {
                        method: 'POST',
                        headers: { 'Authorization': 'Bearer ' + State.token },
                        body: fd
                    });
                    const d = await res.json();
                    if (d?.data?.url) {
                        document.querySelector('#br-push-icon-url').value = d.data.url;
                        const prev = document.querySelector('#push-icon-preview');
                        if (prev) prev.innerHTML = '<img src="' + H.esc(d.data.url) + '" style="height:48px;width:48px;object-fit:cover;border-radius:8px;border:1px solid var(--border);">';
                        Toast.success('Icon hochgeladen!');
                    } else {
                        Toast.error(d?.error || 'Upload fehlgeschlagen');
                    }
                } catch(e) {
                    Toast.error('Upload-Fehler');
                }
                uploadBtn.disabled = false;
                uploadBtn.textContent = 'Upload';
            };
            inp.click();
        });
    }

    // Save handler
    const saveBtn = section.querySelector('.section-save');
    if (saveBtn) {
        saveBtn.addEventListener('click', async function() {
            saveBtn.disabled = true;
            saveBtn.textContent = 'Speichern...';
            const url = document.querySelector('#br-push-icon-url')?.value.trim() || '';
            const res = await API.patch('/admin/branding', { push_icon_url: url });
            saveBtn.disabled = false;
            saveBtn.textContent = 'Speichern';
            if (res) Toast.success('Push-Icon gespeichert!');
        });
    }

    // Also patch the main collectBrPayload to include push_icon_url
    const origSaveBtns = pushTab.closest('[class]')?.parentElement?.querySelectorAll('.section-save') || [];
    // Already handled by our own save button above
});

// Patch: inject push_icon_url into the initial data load
const origAdd = Router.add;
Router.add('/admin/branding', async function(params, el) {
    await origPageAdminBranding(params, el);

    // After render, fetch branding data to get push_icon_url and inject it
    const data = await API.get('/admin/branding');
    if (data?.branding?.push_icon_url) {
        const pushTab = el.querySelector('.br-tab-content[data-tab="push"]');
        if (pushTab) pushTab.dataset.pushIconUrl = data.branding.push_icon_url;
    }

    // Trigger observer to inject the section
    observer.observe(el, { childList: true, subtree: true });

    // Also trigger immediately in case DOM is already built
    const pushTab = el.querySelector('.br-tab-content[data-tab="push"]');
    if (pushTab) {
        if (data?.branding?.push_icon_url) {
            pushTab.dataset.pushIconUrl = data.branding.push_icon_url;
        }
        observer.disconnect();
        // Manually trigger injection
        const evt = new Event('push-icon-inject');
        setTimeout(() => {
            const pushGrid = pushTab.querySelector('.br-grid');
            if (pushGrid && !pushTab.querySelector('#push-icon-section')) {
                const leftCol = pushGrid.children[0];
                if (leftCol) {
                    observer.observe(el, { childList: true, subtree: true });
                    // Force trigger by re-dispatching
                    const tmp = document.createElement('span');
                    leftCol.appendChild(tmp);
                    tmp.remove();
                }
            }
        }, 100);
    }
}, { auth: true, admin: true });

})();
