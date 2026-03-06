/**
 * glulando — Admin Certificate Editor v1.0
 * Wird als Tab im Kurs-Editor eingebunden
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
    <div class="modal" style="max-width:700px;max-height:90vh;overflow-y:auto;">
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
                <span class="text-sm text-muted">(${quizCount} Quizze in diesem Kurs)</span>
            </div>

            <div id="ce-fields">
                <div class="form-group">
                    <label class="form-label">Zertifikat-Titel</label>
                    <input class="form-input" id="ce-title" value="${H.esc(cert.title || 'Teilnahmezertifikat')}" placeholder="Teilnahmezertifikat">
                </div>
                <div class="form-group">
                    <label class="form-label">Untertitel <span class="text-muted">(optional)</span></label>
                    <input class="form-input" id="ce-subtitle" value="${H.esc(cert.subtitle || '')}" placeholder="z.B. Online-Kurs Abschluss">
                </div>
                <div class="form-group">
                    <label class="form-label">Beschreibung / Text auf dem Zertifikat</label>
                    <textarea class="form-textarea" id="ce-desc" rows="3" placeholder="hat den Kurs {kurs_name} erfolgreich abgeschlossen und alle Wissenstests bestanden.">${H.esc(cert.description || 'hat den Kurs erfolgreich abgeschlossen und alle Wissenstests bestanden.')}</textarea>
                </div>

                <div class="grid-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Aussteller Name</label>
                        <input class="form-input" id="ce-issuer" value="${H.esc(cert.issuer_name || '')}" placeholder="Max Mustermann">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Aussteller Titel</label>
                        <input class="form-input" id="ce-issuer-title" value="${H.esc(cert.issuer_title || '')}" placeholder="Coach & Trainer">
                    </div>
                </div>

                <div class="grid-2 gap-4">
                    <div class="form-group">
                        <label class="form-label">Logo URL <span class="text-muted">(optional)</span></label>
                        <input class="form-input" id="ce-logo" value="${H.esc(cert.logo_url || '')}" placeholder="https://...">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Unterschrift URL <span class="text-muted">(optional)</span></label>
                        <input class="form-input" id="ce-sig" value="${H.esc(cert.signature_url || '')}" placeholder="https://...">
                    </div>
                </div>

                <h4 class="mt-4 mb-3">🎨 Farben</h4>
                <div class="flex gap-4 mb-4">
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Hintergrund</label>
                        <div class="flex items-center gap-2">
                            <input type="color" id="ce-bg" value="${cert.bg_color || '#ffffff'}" style="width:40px;height:32px;border:none;cursor:pointer;">
                            <input class="form-input" id="ce-bg-hex" value="${cert.bg_color || '#ffffff'}" style="width:90px;font-size:12px;">
                        </div>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Akzent</label>
                        <div class="flex items-center gap-2">
                            <input type="color" id="ce-accent" value="${cert.accent_color || '#6366f1'}" style="width:40px;height:32px;border:none;cursor:pointer;">
                            <input class="form-input" id="ce-accent-hex" value="${cert.accent_color || '#6366f1'}" style="width:90px;font-size:12px;">
                        </div>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Text</label>
                        <div class="flex items-center gap-2">
                            <input type="color" id="ce-text" value="${cert.text_color || '#1e293b'}" style="width:40px;height:32px;border:none;cursor:pointer;">
                            <input class="form-input" id="ce-text-hex" value="${cert.text_color || '#1e293b'}" style="width:90px;font-size:12px;">
                        </div>
                    </div>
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

                <div id="ce-preview" class="mb-4" style="border:1px solid var(--border);border-radius:12px;padding:24px;text-align:center;"></div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary modal-close">Abbrechen</button>
            <button class="btn btn-ghost" id="ce-preview-btn">👁️ Vorschau</button>
            <button class="btn btn-primary" id="ce-save">💾 Speichern</button>
        </div>
    </div>`;

    document.body.appendChild(overlay);

    // Color sync
    ['bg', 'accent', 'text'].forEach(k => {
        const picker = overlay.querySelector(`#ce-${k}`);
        const hex = overlay.querySelector(`#ce-${k}-hex`);
        picker.addEventListener('input', () => { hex.value = picker.value; });
        hex.addEventListener('input', () => { picker.value = hex.value; });
    });

    // Preview
    overlay.querySelector('#ce-preview-btn')?.addEventListener('click', () => {
        const p = overlay.querySelector('#ce-preview');
        const bg = overlay.querySelector('#ce-bg').value;
        const ac = overlay.querySelector('#ce-accent').value;
        const tc = overlay.querySelector('#ce-text').value;
        p.style.background = bg;
        p.innerHTML = `
            <div style="border:3px solid ${ac};border-radius:12px;padding:32px;">
                ${overlay.querySelector('#ce-logo').value ? `<img src="${H.esc(overlay.querySelector('#ce-logo').value)}" style="max-height:40px;margin-bottom:12px;" onerror="this.style.display='none'">` : ''}
                <div style="font-size:24px;font-weight:700;color:${ac};margin-bottom:4px;">${H.esc(overlay.querySelector('#ce-title').value)}</div>
                ${overlay.querySelector('#ce-subtitle').value ? `<div style="font-size:14px;color:${tc};opacity:.6;margin-bottom:16px;">${H.esc(overlay.querySelector('#ce-subtitle').value)}</div>` : ''}
                <div style="font-size:20px;font-weight:600;color:${tc};margin-bottom:8px;">Max Mustermann</div>
                <div style="font-size:13px;color:${tc};opacity:.7;max-width:400px;margin:0 auto 20px;">${H.esc(overlay.querySelector('#ce-desc').value)}</div>
                <div style="display:flex;justify-content:center;gap:40px;margin-top:16px;">
                    <div style="text-align:center;"><div style="font-size:11px;color:${tc};opacity:.5;">DATUM</div><div style="font-size:13px;color:${tc};">06.03.2026</div></div>
                    <div style="text-align:center;"><div style="font-size:11px;color:${tc};opacity:.5;">ZERTIFIKAT-NR.</div><div style="font-size:13px;color:${tc};">GL-A1B2C3D4</div></div>
                </div>
                ${overlay.querySelector('#ce-issuer').value ? `<div style="margin-top:16px;border-top:1px solid ${ac}30;padding-top:12px;"><div style="font-size:13px;font-weight:600;color:${tc};">${H.esc(overlay.querySelector('#ce-issuer').value)}</div><div style="font-size:11px;color:${tc};opacity:.5;">${H.esc(overlay.querySelector('#ce-issuer-title').value)}</div></div>` : ''}
            </div>`;
    });

    // Save
    overlay.querySelector('#ce-save')?.addEventListener('click', async () => {
        const res = await API.post(`/admin/courses/${courseId}/certificate`, {
            enabled: overlay.querySelector('#ce-enabled').checked,
            title: overlay.querySelector('#ce-title').value,
            subtitle: overlay.querySelector('#ce-subtitle').value,
            description: overlay.querySelector('#ce-desc').value,
            issuer_name: overlay.querySelector('#ce-issuer').value,
            issuer_title: overlay.querySelector('#ce-issuer-title').value,
            logo_url: overlay.querySelector('#ce-logo').value,
            signature_url: overlay.querySelector('#ce-sig').value,
            bg_color: overlay.querySelector('#ce-bg').value,
            accent_color: overlay.querySelector('#ce-accent').value,
            text_color: overlay.querySelector('#ce-text').value,
            require_all_quizzes: overlay.querySelector('#ce-req-quizzes').checked,
            require_all_videos: overlay.querySelector('#ce-req-videos').checked,
            min_quiz_score: parseInt(overlay.querySelector('#ce-min-score').value) || 70,
        });
        if (res) { Toast.success('🎓 Zertifikat gespeichert!'); overlay.remove(); }
    });

    overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => overlay.remove()));
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
}
