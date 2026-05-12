/**
 * glulando — Admin Course Certificate Settings v1.0
 *
 * Fuegt einen "Zertifikat"-Button zu jeder Kurs-Karte hinzu (im Admin-Bereich
 * /admin/courses), der ein Modal mit Konfigurationsformular oeffnet.
 *
 * Endpoints:
 *   GET /admin/courses/{id}/certificate  - Config laden
 *   PUT /admin/courses/{id}/certificate  - Config speichern
 *
 * Hängt sich an existierende .c-edit[data-id] Buttons (Anker), kein Eingriff
 * in admin-courses.js noetig.
 *
 * Mobile-optimiert
 */
(function () {
    if (window.__glCourseCertSettings) return;
    window.__glCourseCertSettings = true;

    const FLAG = 'data-gl-cert-added';

    function openModal(courseId) {
        // Container
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-start;justify-content:center;padding:16px;overflow-y:auto';
        m.innerHTML = '<div style="background:var(--bg);border-radius:12px;max-width:560px;width:100%;margin:20px 0;padding:20px"><div style="text-align:center;padding:30px"><div class="skeleton" style="height:60px"></div></div></div>';
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };

        // Config laden
        API.get(`/admin/courses/${courseId}/certificate`).then(res => {
            const c = res?.config || {};
            m.firstChild.innerHTML = `
                <h3 style="margin:0 0 16px">🎓 Zertifikat-Einstellungen</h3>
                <div class="form-group" style="display:flex;align-items:center;gap:10px;background:rgba(99,102,241,.06);padding:12px;border-radius:8px;margin-bottom:14px">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;font-size:14px">
                        <input type="checkbox" id="cert-enabled" ${parseInt(c.enabled,10) === 1 ? 'checked' : ''} style="width:18px;height:18px">
                        Zertifikat fuer diesen Kurs aktivieren
                    </label>
                </div>
                <div class="form-group"><label class="form-label">Titel</label>
                    <input class="form-input" id="cert-title" value="${H.esc(c.title || 'Teilnahmezertifikat')}" maxlength="255"></div>
                <div class="form-group"><label class="form-label">Untertitel <span class="text-xs text-muted">(optional)</span></label>
                    <input class="form-input" id="cert-subtitle" value="${H.esc(c.subtitle || '')}" placeholder="z.B. fuer die erfolgreiche Teilnahme" maxlength="255"></div>
                <div class="form-group"><label class="form-label">Beschreibung <span class="text-xs text-muted">(optional)</span></label>
                    <textarea class="form-textarea" id="cert-desc" rows="2" placeholder="z.B. mit Erfolg den Online-Kurs abgeschlossen.">${H.esc(c.description || '')}</textarea></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                    <div class="form-group"><label class="form-label">Aussteller-Name</label>
                        <input class="form-input" id="cert-issuer" value="${H.esc(c.issuer_name || '')}" placeholder="Dein Name"></div>
                    <div class="form-group"><label class="form-label">Aussteller-Titel</label>
                        <input class="form-input" id="cert-issuer-title" value="${H.esc(c.issuer_title || 'Coach')}" placeholder="Coach"></div>
                </div>
                <div class="form-group"><label class="form-label">Logo-URL <span class="text-xs text-muted">(optional)</span></label>
                    <input class="form-input" id="cert-logo" value="${H.esc(c.logo_url || '')}" placeholder="https://..." maxlength="500"></div>
                <div class="form-group"><label class="form-label">Unterschrift-URL <span class="text-xs text-muted">(optional)</span></label>
                    <input class="form-input" id="cert-sig" value="${H.esc(c.signature_url || '')}" placeholder="https://..." maxlength="500"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">
                    <div class="form-group"><label class="form-label">Akzent</label>
                        <input class="form-input" type="color" id="cert-accent" value="${H.esc(c.accent_color || '#6366f1')}" style="height:38px;padding:2px"></div>
                    <div class="form-group"><label class="form-label">Text</label>
                        <input class="form-input" type="color" id="cert-text" value="${H.esc(c.text_color || '#1e293b')}" style="height:38px;padding:2px"></div>
                    <div class="form-group"><label class="form-label">BG</label>
                        <input class="form-input" type="color" id="cert-bg" value="${H.esc(c.bg_color || '#ffffff')}" style="height:38px;padding:2px"></div>
                </div>
                <div class="form-group" style="background:#f8fafc;padding:10px;border-radius:8px;margin:8px 0">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px">
                        <input type="checkbox" id="cert-require-all" ${parseInt(c.require_all_videos,10) === 1 ? 'checked' : ''}>
                        Alle Lektionen muessen abgeschlossen sein
                    </label>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;margin-top:6px">
                        <input type="checkbox" id="cert-send-email" ${parseInt(c.send_email,10) === 1 ? 'checked' : ''}>
                        Zertifikat per E-Mail senden
                    </label>
                </div>
                <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">
                    <button class="btn btn-primary" id="cert-save" style="flex:1;min-width:140px">💾 Speichern</button>
                    <button class="btn btn-ghost" id="cert-cancel" style="flex:1;min-width:100px">Abbrechen</button>
                </div>
                <p class="text-xs text-muted" style="margin:10px 0 0;text-align:center">Vorschau-Test: erst speichern → Lektionen abschliessen → "🎓 Zertifikat" im Player</p>
            `;

            const $ = id => document.getElementById(id);
            $('cert-cancel').onclick = () => m.remove();
            $('cert-save').onclick = async () => {
                const payload = {
                    enabled: $('cert-enabled').checked,
                    title: $('cert-title').value.trim(),
                    subtitle: $('cert-subtitle').value.trim(),
                    description: $('cert-desc').value.trim(),
                    issuer_name: $('cert-issuer').value.trim(),
                    issuer_title: $('cert-issuer-title').value.trim(),
                    logo_url: $('cert-logo').value.trim(),
                    signature_url: $('cert-sig').value.trim(),
                    bg_color: $('cert-bg').value,
                    accent_color: $('cert-accent').value,
                    text_color: $('cert-text').value,
                    require_all_videos: $('cert-require-all').checked,
                    send_email: $('cert-send-email').checked,
                };
                const btn = $('cert-save');
                btn.disabled = true; btn.textContent = '⏳ Speichern...';
                const r = await API.put(`/admin/courses/${courseId}/certificate`, payload);
                if (r) {
                    if (window.Toast) Toast.success('Zertifikat-Einstellungen gespeichert');
                    m.remove();
                } else {
                    btn.disabled = false; btn.textContent = '💾 Speichern';
                }
            };
        }).catch(() => {
            if (window.Toast) Toast.error('Konnte Config nicht laden');
            m.remove();
        });
    }

    function makeBtn(courseId) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-ghost gl-cert-btn';
        btn.dataset.id = String(courseId);
        btn.title = 'Zertifikat konfigurieren';
        btn.style.cssText = 'padding:6px 8px;font-size:12px';
        btn.innerHTML = '🎓';
        btn.onclick = (e) => {
            e.preventDefault();
            e.stopPropagation();
            openModal(courseId);
        };
        return btn;
    }

    function scan(root = document) {
        root.querySelectorAll('.c-edit[data-id]').forEach(editBtn => {
            const actions = editBtn.parentElement;
            if (!actions || actions.hasAttribute(FLAG)) return;
            const id = parseInt(editBtn.dataset.id, 10);
            if (!id) return;
            const delBtn = actions.querySelector('.c-del[data-id]');
            const certBtn = makeBtn(id);
            if (delBtn) actions.insertBefore(certBtn, delBtn);
            else actions.appendChild(certBtn);
            actions.setAttribute(FLAG, '1');
        });
    }

    function init() {
        scan();
        new MutationObserver(muts => {
            for (const mu of muts) {
                mu.addedNodes.forEach(n => {
                    if (n.nodeType !== 1) return;
                    scan(n);
                });
            }
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
