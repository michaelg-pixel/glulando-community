/**
 * glulando — Admin Certificate Editor v2.0
 * Bild-Upload für Logo, Hintergrundbild, Unterschrift
 * Aufruf: openCertificateEditor(courseId)
 */

async function openCertificateEditor(courseId) {
    const data = await API.get(`/admin/courses/${courseId}/certificate`);
    const cert = data?.certificate || {};
    const quizCount = data?.quiz_count || 0;

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.style.alignItems = 'flex-start';
    overlay.style.paddingTop = '24px';
    overlay.innerHTML = `
    <div class="modal" style="max-width:720px;max-height:90vh;overflow-y:auto;">
        <div class="modal-header">
            <h3>🎓 Zertifikat — Kurs #${courseId}</h3>
            <button class="btn btn-ghost btn-sm modal-close">✕</button>
        </div>
        <div class="modal-body">
            <div class="flex items-center gap-3 mb-4" style="padding:12px;border-radius:10px;background:rgba(99,102,241,.06);border:1px solid rgba(99,102,241,.15);">
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;">
                    <input type="checkbox" id="ce-enabled" ${cert.enabled ? 'checked' : ''}>
                    Zertifikat aktivieren
                </label>
                <span class="text-sm text-muted">(${quizCount} Quizze)</span>
            </div>

            <div class="form-group">
                <label class="form-label">Zertifikat-Titel</label>
                <input class="form-input" id="ce-title" value="${H.esc(cert.title || 'Teilnahmezertifikat')}">
            </div>
            <div class="form-group">
                <label class="form-label">Untertitel <span class="text-muted">(optional)</span></label>
                <input class="form-input" id="ce-subtitle" value="${H.esc(cert.subtitle || '')}">
            </div>
            <div class="form-group">
                <label class="form-label">Beschreibung auf dem Zertifikat</label>
                <textarea class="form-textarea" id="ce-desc" rows="2">${H.esc(cert.description || 'hat den Kurs erfolgreich abgeschlossen und alle Wissenstests bestanden.')}</textarea>
            </div>

            <div class="grid-2 gap-4">
                <div class="form-group">
                    <label class="form-label">Aussteller Name</label>
                    <input class="form-input" id="ce-issuer" value="${H.esc(cert.issuer_name || '')}">
                </div>
                <div class="form-group">
                    <label class="form-label">Aussteller Titel</label>
                    <input class="form-input" id="ce-issuer-title" value="${H.esc(cert.issuer_title || '')}">
                </div>
            </div>

            <h4 class="mt-4 mb-3">🖼️ Bilder hochladen</h4>
            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;" class="mb-4">
                ${certUploadBox('logo', 'Logo', cert.logo_url)}
                ${certUploadBox('bg', 'Hintergrundbild', cert.bg_image_url)}
                ${certUploadBox('sig', 'Unterschrift', cert.signature_url)}
            </div>

            <h4 class="mb-3">🎨 Farben</h4>
            <div class="flex gap-4 mb-4">
                ${certColorPicker('bg-color', 'Hintergrund', cert.bg_color || '#ffffff')}
                ${certColorPicker('accent', 'Akzent', cert.accent_color || '#6366f1')}
                ${certColorPicker('text', 'Text', cert.text_color || '#1e293b')}
            </div>

            <h4 class="mb-3">⚙️ Bedingungen</h4>
            <div class="flex flex-col gap-3 mb-4">
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" id="ce-req-quizzes" ${cert.require_all_quizzes !== 0 ? 'checked' : ''}> Alle Quizze bestehen
                </label>
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" id="ce-req-videos" ${cert.require_all_videos ? 'checked' : ''}> Alle Videos abschließen
                </label>
                <div class="flex items-center gap-2">
                    <label class="form-label" style="margin:0;">Mindest-Score:</label>
                    <input class="form-input" type="number" id="ce-min-score" value="${cert.min_quiz_score || 70}" min="0" max="100" style="width:80px;">
                    <span class="text-muted">%</span>
                </div>
            </div>

            <h4 class="mb-3">📬 Zustellung</h4>
            <div class="flex flex-col gap-3 mb-4">
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" id="ce-send-email" ${cert.send_email !== 0 ? 'checked' : ''}> Per E-Mail senden
                </label>
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" checked disabled> Im Kurs-Player anzeigen (immer aktiv)
                </label>
            </div>

            <div id="ce-preview" class="mb-4" style="border:1px solid var(--border);border-radius:12px;overflow:hidden;"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary modal-close">Abbrechen</button>
            <button class="btn btn-ghost" id="ce-preview-btn">👁️ Vorschau</button>
            <button class="btn btn-primary" id="ce-save">💾 Speichern</button>
        </div>
    </div>`;

    document.body.appendChild(overlay);
    initCertUploads(overlay);
    initCertColorSync(overlay);

    // Preview
    overlay.querySelector('#ce-preview-btn')?.addEventListener('click', () => renderCertPreview(overlay));

    // Save
    overlay.querySelector('#ce-save')?.addEventListener('click', async () => {
        const btn = overlay.querySelector('#ce-save');
        btn.disabled = true; btn.textContent = '⏳...';
        const res = await API.post(`/admin/courses/${courseId}/certificate`, {
            enabled: overlay.querySelector('#ce-enabled').checked,
            title: overlay.querySelector('#ce-title').value,
            subtitle: overlay.querySelector('#ce-subtitle').value,
            description: overlay.querySelector('#ce-desc').value,
            issuer_name: overlay.querySelector('#ce-issuer').value,
            issuer_title: overlay.querySelector('#ce-issuer-title').value,
            logo_url: overlay.querySelector('#ce-logo-url')?.value || '',
            bg_image_url: overlay.querySelector('#ce-bg-url')?.value || '',
            signature_url: overlay.querySelector('#ce-sig-url')?.value || '',
            bg_color: overlay.querySelector('#ce-bg-color')?.value || '#ffffff',
            accent_color: overlay.querySelector('#ce-accent')?.value || '#6366f1',
            text_color: overlay.querySelector('#ce-text')?.value || '#1e293b',
            require_all_quizzes: overlay.querySelector('#ce-req-quizzes').checked,
            require_all_videos: overlay.querySelector('#ce-req-videos').checked,
            min_quiz_score: parseInt(overlay.querySelector('#ce-min-score').value) || 70,
            send_email: overlay.querySelector('#ce-send-email').checked,
        });
        if (res) { Toast.success('🎓 Zertifikat gespeichert!'); overlay.remove(); }
        else { btn.disabled = false; btn.textContent = '💾 Speichern'; }
    });

    overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => overlay.remove()));
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
}

function certUploadBox(key, label, existingUrl) {
    const hasImg = existingUrl && existingUrl.length > 5;
    return `
    <div style="text-align:center;">
        <label class="form-label" style="font-size:12px;">${label}</label>
        <div class="ce-upload-zone" data-key="${key}" style="width:100%;height:80px;border:2px dashed var(--border);border-radius:10px;display:flex;align-items:center;justify-content:center;cursor:pointer;overflow:hidden;position:relative;background:var(--bg-secondary);">
            ${hasImg ? `<img src="${H.esc(existingUrl)}" style="max-width:100%;max-height:100%;object-fit:contain;">` : `<span style="font-size:11px;color:var(--text-secondary);">📁 Hochladen</span>`}
            <input type="file" accept="image/*" style="position:absolute;inset:0;opacity:0;cursor:pointer;" class="ce-file-input" data-key="${key}">
        </div>
        <input type="hidden" id="ce-${key}-url" value="${H.esc(existingUrl || '')}">
        ${hasImg ? `<button class="btn btn-ghost btn-sm ce-clear-img" data-key="${key}" style="font-size:10px;margin-top:4px;">✕ Entfernen</button>` : ''}
    </div>`;
}

function certColorPicker(key, label, value) {
    return `
    <div class="form-group" style="flex:1;">
        <label class="form-label" style="font-size:12px;">${label}</label>
        <div class="flex items-center gap-2">
            <input type="color" id="ce-${key}" value="${value}" style="width:36px;height:28px;border:none;cursor:pointer;">
            <input class="form-input ce-hex" data-for="ce-${key}" value="${value}" style="width:85px;font-size:11px;">
        </div>
    </div>`;
}

function initCertUploads(overlay) {
    overlay.querySelectorAll('.ce-file-input').forEach(inp => {
        inp.addEventListener('change', async () => {
            const file = inp.files[0];
            if (!file) return;
            const key = inp.dataset.key;
            const zone = overlay.querySelector(`.ce-upload-zone[data-key="${key}"]`);
            zone.innerHTML = '<span style="font-size:11px;color:var(--text-secondary);">⏳ Wird hochgeladen...</span>';

            const fd = new FormData();
            fd.append('file', file);
            fd.append('purpose', 'certificate_' + key);

            try {
                const tk = localStorage.getItem('gl_token');
                const r = await fetch('/api/v1/admin/upload/image', {
                    method: 'POST', headers: { Authorization: 'Bearer ' + tk }, body: fd
                });
                const d = await r.json();
                const url = d?.data?.url || d?.url;
                if (url) {
                    overlay.querySelector(`#ce-${key}-url`).value = url;
                    zone.innerHTML = `<img src="${url}" style="max-width:100%;max-height:100%;object-fit:contain;">`;
                    zone.insertAdjacentHTML('beforeend', `<input type="file" accept="image/*" style="position:absolute;inset:0;opacity:0;cursor:pointer;" class="ce-file-input" data-key="${key}">`);
                    initCertUploads(overlay); // Re-bind
                    Toast.success(`${key === 'logo' ? 'Logo' : key === 'bg' ? 'Hintergrundbild' : 'Unterschrift'} hochgeladen!`);
                } else { zone.innerHTML = '<span style="color:var(--danger);font-size:11px;">Fehler</span>'; }
            } catch (e) { zone.innerHTML = '<span style="color:var(--danger);font-size:11px;">Upload fehlgeschlagen</span>'; }
        });
    });
    overlay.querySelectorAll('.ce-clear-img').forEach(btn => {
        btn.addEventListener('click', () => {
            const key = btn.dataset.key;
            overlay.querySelector(`#ce-${key}-url`).value = '';
            const zone = overlay.querySelector(`.ce-upload-zone[data-key="${key}"]`);
            zone.innerHTML = `<span style="font-size:11px;color:var(--text-secondary);">📁 Hochladen</span><input type="file" accept="image/*" style="position:absolute;inset:0;opacity:0;cursor:pointer;" class="ce-file-input" data-key="${key}">`;
            btn.remove();
            initCertUploads(overlay);
        });
    });
}

function initCertColorSync(overlay) {
    overlay.querySelectorAll('.ce-hex').forEach(hex => {
        const picker = overlay.querySelector('#' + hex.dataset.for);
        if (!picker) return;
        picker.addEventListener('input', () => { hex.value = picker.value; });
        hex.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(hex.value)) picker.value = hex.value; });
    });
}

function renderCertPreview(overlay) {
    const p = overlay.querySelector('#ce-preview');
    const bg = overlay.querySelector('#ce-bg-color')?.value || '#ffffff';
    const ac = overlay.querySelector('#ce-accent')?.value || '#6366f1';
    const tc = overlay.querySelector('#ce-text')?.value || '#1e293b';
    const bgImg = overlay.querySelector('#ce-bg-url')?.value;
    const logo = overlay.querySelector('#ce-logo-url')?.value;
    const sig = overlay.querySelector('#ce-sig-url')?.value;
    const title = overlay.querySelector('#ce-title')?.value || 'Teilnahmezertifikat';
    const subtitle = overlay.querySelector('#ce-subtitle')?.value;
    const desc = overlay.querySelector('#ce-desc')?.value;
    const issuer = overlay.querySelector('#ce-issuer')?.value;
    const issuerTitle = overlay.querySelector('#ce-issuer-title')?.value;

    p.innerHTML = `
    <div style="padding:40px 32px;text-align:center;background:${bg};${bgImg ? `background-image:url(${H.esc(bgImg)});background-size:cover;background-position:center;` : ''}position:relative;">
        <div style="border:3px solid ${ac};border-radius:12px;padding:32px;${bgImg ? 'background:rgba(255,255,255,.85);' : ''}">
            ${logo ? `<img src="${H.esc(logo)}" style="max-height:48px;margin-bottom:16px;" onerror="this.style.display='none'">` : ''}
            <div style="font-size:24px;font-weight:700;color:${ac};margin-bottom:4px;">${H.esc(title)}</div>
            ${subtitle ? `<div style="font-size:13px;color:${tc};opacity:.6;margin-bottom:16px;">${H.esc(subtitle)}</div>` : ''}
            <div style="font-size:22px;font-weight:600;color:${tc};margin:12px 0 8px;">Max Mustermann</div>
            <div style="font-size:13px;color:${tc};opacity:.7;max-width:400px;margin:0 auto 20px;">${H.esc(desc)}</div>
            <div style="display:flex;justify-content:center;gap:40px;margin-bottom:16px;">
                <div><div style="font-size:10px;color:${tc};opacity:.4;text-transform:uppercase;">Datum</div><div style="font-size:13px;color:${tc};">06.03.2026</div></div>
                <div><div style="font-size:10px;color:${tc};opacity:.4;text-transform:uppercase;">Zertifikat-Nr.</div><div style="font-size:13px;color:${tc};">GL-A1B2C3D4</div></div>
            </div>
            ${sig || issuer ? `<div style="margin-top:16px;border-top:1px solid ${ac}30;padding-top:12px;">
                ${sig ? `<img src="${H.esc(sig)}" style="max-height:40px;margin-bottom:4px;" onerror="this.style.display='none'">` : ''}
                ${issuer ? `<div style="font-size:13px;font-weight:600;color:${tc};">${H.esc(issuer)}</div>` : ''}
                ${issuerTitle ? `<div style="font-size:11px;color:${tc};opacity:.5;">${H.esc(issuerTitle)}</div>` : ''}
            </div>` : ''}
        </div>
    </div>`;
}
