/**
 * glulando — Admin Course Editor v1.6
 * v1.6: + CTA-Buttons pro Lektion (Label + Link). Admin kann je Lektion bis zu
 *       5 Buttons mit Beschriftung + URL anlegen. Werden als `buttons`-Array
 *       gespeichert (course_videos.buttons, JSON) und im Player unter dem Video
 *       angezeigt. Mobile-optimiert, additive Erweiterung des Lektions-Modals.
 * v1.5: Video-URL-Feld akzeptiert jetzt auch Bunny-Stream-Links
 *       (player.mediadelivery.net/play/{lib}/{guid}). Der Player wandelt sie
 *       automatisch in die Embed-Form um (siehe member-course-player.js v3.8).
 *       Nur Label/Placeholder-Hinweis angepasst — keine Logik-Aenderung.
 * v1.4: + Datei-Anhang pro Lektion (PDF, max 20 MB). Nutzt vorhandenen
 *       /admin/resources/upload-Endpoint, speichert resource_id + resource_name
 *       an der Lektion. Member laden die Datei via /resources/{id}. Mobile-optimiert.
 * v1.3: + "Abrechnung"-Button im Header (ruft window.glOpenCourseBilling).
 *       Ersetzt den schwebenden FAB aus admin-courses-billing-patch.js.
 * v1.2: Fix "← Übersicht"-Link — nutzt jetzt Router.go() statt Hash-Anchor.
 *       Hash-Anchor (#/admin/courses) hängte nur an URL, triggerte kein Routing.
 * v1.1: + fixed_date Datums-Picker (drip_type='fixed_date')
 *       Toggle-Logik: Datum sichtbar bei fixed_date, Tage sonst.
 * v1.0: Initial - Module + Lektionen verwalten
 *
 * Route: /admin/courses/{id}/edit
 * Mobile-optimiert
 */

Router.add('/admin/courses/{id}/edit', async function PageAdminCourseEditor(params, el) {
    const courseId = parseInt(params.id);
    Layout.setTitle('Kurs-Editor');

    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const status = await API.get('/admin/courses/feature-status');
    if (!status?.has_feature) {
        Toast.error('Videokurs-Modul nicht aktiviert');
        Router.go('/admin/courses');
        return;
    }

    const render = async () => {
        const res = await API.get('/admin/courses');
        const course = (res?.courses || []).find(c => c.id === courseId);
        if (!course) {
            el.innerHTML = `<div style="padding:40px;text-align:center">
                <h2>Kurs nicht gefunden</h2>
                <button class="btn btn-primary" id="ce-back-empty">← Zur Übersicht</button>
            </div>`;
            const beBtn = document.getElementById('ce-back-empty');
            if (beBtn) beBtn.onclick = () => Router.go('/admin/courses');
            return;
        }

        const detail = await API.get(`/admin/courses/${courseId}/detail`).catch(() => null);
        const modules = detail?.modules || [];

        el.innerHTML = `
        <div style="max-width:880px;margin:0 auto;padding:0 16px;">
            <div style="margin-bottom:16px">
                <button class="btn btn-ghost" id="ce-back" style="padding:6px 10px;font-size:13px">← Übersicht</button>
            </div>
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
                <div>
                    <h1 class="page-title" style="margin:0">${H.esc(course.title)}</h1>
                    <p class="text-sm text-muted" style="margin:4px 0 0">
                        ${course.status === 'published' ? '● Live' : 'Entwurf'} · 
                        ${modules.length} Module · 
                        ${modules.reduce((s, m) => s + (m.lessons?.length || 0), 0)} Lektionen
                    </p>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button class="btn btn-ghost" id="ce-billing" style="padding:10px 14px">💳 Abrechnung</button>
                    <button class="btn btn-primary" id="mod-add" style="padding:10px 16px">＋ Neues Modul</button>
                </div>
            </div>
            <div id="mod-list">
                ${modules.length === 0 ? `
                    <div class="card"><div class="card-body" style="text-align:center;padding:32px 16px">
                        <div style="font-size:42px;margin-bottom:8px">📚</div>
                        <h3 style="margin:0 0 6px">Noch kein Modul</h3>
                        <p class="text-sm text-muted" style="margin:0">Lege das erste Modul an, dann füge Lektionen hinzu.</p>
                    </div></div>
                ` : modules.map(renderModule).join('')}
            </div>
        </div>`;

        const backBtn = document.getElementById('ce-back');
        if (backBtn) backBtn.onclick = () => Router.go('/admin/courses');

        document.getElementById('mod-add').onclick = () => openModuleModal();

        const billBtn = document.getElementById('ce-billing');
        if (billBtn) billBtn.onclick = () => {
            if (typeof window.glOpenCourseBilling === 'function') window.glOpenCourseBilling(courseId);
            else Toast.error('Abrechnung wird noch geladen …');
        };

        el.querySelectorAll('.mod-edit').forEach(b => b.onclick = e => {
            const id = parseInt(e.currentTarget.dataset.id);
            const mod = modules.find(m => m.id === id);
            if (mod) openModuleModal(mod);
        });
        el.querySelectorAll('.mod-del').forEach(b => b.onclick = async e => {
            if (!confirm('Modul mit allen Lektionen wirklich löschen?')) return;
            const id = parseInt(e.currentTarget.dataset.id);
            await API.delete(`/admin/courses/modules/${id}`);
            Toast.success('Gelöscht');
            render();
        });
        el.querySelectorAll('.les-add').forEach(b => b.onclick = e => {
            const moduleId = parseInt(e.currentTarget.dataset.module);
            openLessonModal(moduleId);
        });
        el.querySelectorAll('.les-edit').forEach(b => b.onclick = e => {
            const id = parseInt(e.currentTarget.dataset.id);
            const moduleId = parseInt(e.currentTarget.dataset.module);
            const mod = modules.find(m => m.id === moduleId);
            const les = mod?.lessons?.find(l => l.id === id);
            if (les) openLessonModal(moduleId, les);
        });
        el.querySelectorAll('.les-del').forEach(b => b.onclick = async e => {
            if (!confirm('Lektion wirklich löschen?')) return;
            const id = parseInt(e.currentTarget.dataset.id);
            await API.delete(`/admin/courses/lessons/${id}`);
            Toast.success('Gelöscht');
            render();
        });
    };

    function renderModule(m) {
        let dripLabel;
        if (m.drip_type === 'fixed_date') {
            dripLabel = m.fixed_unlock_date
                ? 'ab ' + new Date(m.fixed_unlock_date).toLocaleDateString('de-DE', {day:'2-digit', month:'2-digit', year:'numeric'})
                : 'festes Datum (nicht gesetzt)';
        } else {
            dripLabel = {
                'immediate': 'sofort',
                'days_after_enrollment': `${m.drip_days || 0}T nach Kauf`,
                'days_after_previous': `${m.drip_days || 0}T nach vorigem`,
            }[m.drip_type] || 'sofort';
        }

        return `<div class="card mb-3"><div class="card-body" style="padding:14px 16px">
            <div style="display:flex;justify-content:space-between;gap:8px;align-items:flex-start;margin-bottom:10px;flex-wrap:wrap">
                <div style="flex:1;min-width:200px">
                    <strong style="font-size:15px">📚 ${H.esc(m.title)}</strong>
                    <div class="text-xs text-muted" style="margin-top:2px">Freischaltung: ${dripLabel}</div>
                </div>
                <div style="display:flex;gap:4px">
                    <button class="btn btn-ghost mod-edit" data-id="${m.id}" style="padding:4px 8px;font-size:12px">✏️</button>
                    <button class="btn btn-ghost mod-del" data-id="${m.id}" style="padding:4px 8px;font-size:12px">🗑️</button>
                </div>
            </div>
            <div style="border-top:1px solid var(--border);padding-top:10px">
                ${(m.lessons || []).length === 0
                    ? '<p class="text-sm text-muted" style="margin:0 0 8px">Noch keine Lektion</p>'
                    : `<div style="display:flex;flex-direction:column;gap:6px;margin-bottom:8px">
                        ${m.lessons.map((l, i) => renderLesson(l, m.id, i + 1)).join('')}
                    </div>`}
                <button class="btn btn-ghost les-add" data-module="${m.id}" style="padding:6px 10px;font-size:12px;width:100%">＋ Lektion hinzufügen</button>
            </div>
        </div></div>`;
    }

    function renderLesson(l, moduleId, num) {
        const previewBadge = l.is_free_preview == 1 ? ' <span style="background:var(--success);color:#fff;padding:1px 6px;border-radius:8px;font-size:10px">Vorschau</span>' : '';
        const dripBadge = l.drip_days > 0 ? ` <span style="background:var(--bg-secondary);padding:1px 6px;border-radius:8px;font-size:10px">+${l.drip_days}T</span>` : '';
        const fileBadge = l.resource_id ? ' <span style="background:#dbeafe;color:#1e40af;padding:1px 6px;border-radius:8px;font-size:10px">📎 Datei</span>' : '';
        const btnCount = Array.isArray(l.buttons) ? l.buttons.length : 0;
        const btnBadge = btnCount > 0 ? ` <span style="background:#ede9fe;color:#6d28d9;padding:1px 6px;border-radius:8px;font-size:10px">🔗 ${btnCount} Button${btnCount > 1 ? 's' : ''}</span>` : '';
        return `<div style="display:flex;align-items:center;gap:8px;padding:8px;background:var(--bg-secondary);border-radius:6px">
            <span style="font-size:13px;color:var(--text-muted);min-width:24px">${num}.</span>
            <div style="flex:1;font-size:13px;line-height:1.3;min-width:0">
                <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${H.esc(l.title)}${previewBadge}${dripBadge}${fileBadge}${btnBadge}</div>
                ${l.video_url ? `<div class="text-xs text-muted" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">🎬 ${H.esc(l.video_url.slice(0, 50))}…</div>` : ''}
            </div>
            <button class="btn btn-ghost les-edit" data-id="${l.id}" data-module="${moduleId}" style="padding:4px 6px;font-size:11px">✏️</button>
            <button class="btn btn-ghost les-del" data-id="${l.id}" style="padding:4px 6px;font-size:11px">🗑️</button>
        </div>`;
    }

    function openModuleModal(mod = null) {
        const isEdit = !!mod;
        const dripType = mod?.drip_type || 'immediate';
        // ISO-Format fuer datetime-local: YYYY-MM-DDTHH:mm
        const fixedVal = mod?.fixed_unlock_date
            ? mod.fixed_unlock_date.replace(' ', 'T').slice(0, 16)
            : '';

        const m = makeModal(`
            <h3 style="margin:0 0 12px">${isEdit ? '✏️ Modul bearbeiten' : '＋ Neues Modul'}</h3>
            <div class="form-group"><label class="form-label">Titel *</label>
                <input class="form-input" id="mm-title" value="${H.esc(mod?.title || '')}" placeholder="z.B. Grundlagen" maxlength="255"></div>
            <div class="form-group"><label class="form-label">Beschreibung</label>
                <textarea class="form-textarea" id="mm-desc" rows="2">${H.esc(mod?.description || '')}</textarea></div>
            <div class="form-group"><label class="form-label">Freischaltung</label>
                <select class="form-input" id="mm-drip">
                    <option value="immediate" ${dripType === 'immediate' ? 'selected' : ''}>Sofort verfügbar</option>
                    <option value="days_after_enrollment" ${dripType === 'days_after_enrollment' ? 'selected' : ''}>X Tage nach Kauf</option>
                    <option value="days_after_previous" ${dripType === 'days_after_previous' ? 'selected' : ''}>X Tage nach vorigem Modul</option>
                    <option value="fixed_date" ${dripType === 'fixed_date' ? 'selected' : ''}>📅 Festes Datum</option>
                </select></div>
            <div class="form-group" id="mm-days-grp" style="display:${(dripType === 'days_after_enrollment' || dripType === 'days_after_previous') ? 'block' : 'none'}">
                <label class="form-label">Tage</label>
                <input class="form-input" type="number" min="0" id="mm-days" value="${mod?.drip_days || 0}">
            </div>
            <div class="form-group" id="mm-date-grp" style="display:${dripType === 'fixed_date' ? 'block' : 'none'}">
                <label class="form-label">Freischaltungs-Datum + Uhrzeit</label>
                <input class="form-input" type="datetime-local" id="mm-fixed-date" value="${fixedVal}">
                <p class="text-xs text-muted" style="margin:4px 0 0">Das Modul wird für alle Mitglieder zu diesem Zeitpunkt freigeschaltet.</p>
            </div>
            <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
                <button class="btn btn-primary" id="mm-save" style="flex:1;min-width:140px">💾 Speichern</button>
                <button class="btn btn-ghost" id="mm-cancel" style="flex:1;min-width:100px">Abbrechen</button>
            </div>
        `);

        document.getElementById('mm-drip').onchange = e => {
            const v = e.target.value;
            document.getElementById('mm-days-grp').style.display = (v === 'days_after_enrollment' || v === 'days_after_previous') ? 'block' : 'none';
            document.getElementById('mm-date-grp').style.display = v === 'fixed_date' ? 'block' : 'none';
        };
        document.getElementById('mm-cancel').onclick = () => m.remove();
        document.getElementById('mm-save').onclick = async () => {
            const drip = document.getElementById('mm-drip').value;
            const fixedDateVal = document.getElementById('mm-fixed-date').value;
            const payload = {
                title: document.getElementById('mm-title').value.trim(),
                description: document.getElementById('mm-desc').value.trim(),
                drip_type: drip,
                drip_days: parseInt(document.getElementById('mm-days').value) || 0,
                fixed_unlock_date: drip === 'fixed_date' ? (fixedDateVal || null) : null,
            };
            if (!payload.title) { Toast.error('Titel erforderlich'); return; }
            if (drip === 'fixed_date' && !fixedDateVal) { Toast.error('Bitte Datum + Uhrzeit wählen'); return; }
            const btn = document.getElementById('mm-save');
            btn.disabled = true; btn.textContent = '⏳ Speichern...';
            const res = isEdit
                ? await API.patch(`/admin/courses/modules/${mod.id}`, payload)
                : await API.post(`/admin/courses/${courseId}/modules`, payload);
            if (res) { Toast.success(isEdit ? 'Aktualisiert' : 'Angelegt'); m.remove(); render(); }
            else { btn.disabled = false; btn.textContent = '💾 Speichern'; }
        };
    }

    // v1.6: eine Button-Zeile (Label + URL) im Lektions-Modal rendern
    function buttonRowHtml(label, url) {
        return `<div class="lm-btn-row" style="display:flex;gap:6px;margin-bottom:6px;align-items:center">
            <input class="form-input lm-btn-label" value="${H.esc(label || '')}" placeholder="Button-Text" maxlength="80" style="flex:1;min-width:0">
            <input class="form-input lm-btn-url" value="${H.esc(url || '')}" placeholder="https://..." maxlength="500" style="flex:1.4;min-width:0">
            <button type="button" class="btn btn-ghost lm-btn-del" style="padding:6px 10px;font-size:13px;flex-shrink:0">✕</button>
        </div>`;
    }

    function openLessonModal(moduleId, lesson = null) {
        const isEdit = !!lesson;
        // v1.4: aktueller Datei-Status der Lektion (resource_id + Name)
        let resId   = lesson?.resource_id ? parseInt(lesson.resource_id) : 0;
        let resName = lesson?.resource_name || '';
        // v1.6: vorhandene Buttons (Array von {label,url})
        const existingButtons = Array.isArray(lesson?.buttons) ? lesson.buttons : [];

        const m = makeModal(`
            <h3 style="margin:0 0 12px">${isEdit ? '✏️ Lektion bearbeiten' : '＋ Neue Lektion'}</h3>
            <div class="form-group"><label class="form-label">Titel *</label>
                <input class="form-input" id="lm-title" value="${H.esc(lesson?.title || '')}" placeholder="z.B. Schritt 1 — Setup" maxlength="255"></div>
            <div class="form-group"><label class="form-label">Video-URL <span class="text-xs text-muted">(YouTube/Vimeo/Loom/Bunny)</span></label>
                <input class="form-input" id="lm-url" value="${H.esc(lesson?.video_url || '')}" placeholder="YouTube-Link oder Bunny: https://player.mediadelivery.net/play/...">
                <p class="text-xs text-muted" style="margin:4px 0 0">Bunny-Stream: einfach den Link aus dem Bunny-Dashboard einfügen (player.mediadelivery.net/play/...) — wird automatisch eingebettet.</p></div>
            <div class="form-group"><label class="form-label">Beschreibung</label>
                <textarea class="form-textarea" id="lm-desc" rows="3">${H.esc(lesson?.description || '')}</textarea></div>
            <div class="form-group"><label class="form-label">Thumbnail-URL</label>
                <input class="form-input" id="lm-thumb" value="${H.esc(lesson?.thumbnail_url || '')}" placeholder="https://..."></div>
            <div class="form-group">
                <label class="form-label">Buttons / Links <span class="text-xs text-muted">(optional, max. 5)</span></label>
                <div id="lm-btn-list">${existingButtons.map(b => buttonRowHtml(b.label, b.url)).join('')}</div>
                <button type="button" id="lm-btn-add" class="btn btn-ghost" style="padding:6px 10px;font-size:12px;width:100%">＋ Button hinzufügen</button>
                <p class="text-xs text-muted" style="margin:4px 0 0">Wird im Kurs unter dem Video angezeigt. Nur https-Links.</p>
            </div>
            <div class="form-group">
                <label class="form-label">Datei zum Download <span class="text-xs text-muted">(PDF, max. 20 MB — optional)</span></label>
                <div id="lm-file-current" style="display:${resId ? 'flex' : 'none'};align-items:center;gap:8px;padding:8px 10px;background:var(--bg-secondary);border-radius:6px;margin-bottom:8px;flex-wrap:wrap">
                    <span style="font-size:13px;flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">📎 ${H.esc(resName || 'Datei angehängt')}</span>
                    <a id="lm-file-view" href="/resources/${resId}" target="_blank" rel="noopener" class="btn btn-ghost" style="padding:4px 10px;font-size:12px">Ansehen ↗</a>
                    <button type="button" id="lm-file-remove" class="btn btn-ghost" style="padding:4px 10px;font-size:12px">Entfernen</button>
                </div>
                <input class="form-input" type="file" id="lm-file" accept="application/pdf,.pdf">
                <p class="text-xs text-muted" style="margin:4px 0 0">Mitglieder können die Datei in dieser Lektion herunterladen.</p>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div class="form-group">
                    <label class="form-label">Tage nach Modul-Start</label>
                    <input class="form-input" type="number" min="0" id="lm-drip" value="${lesson?.drip_days || 0}">
                </div>
                <div class="form-group" style="display:flex;align-items:flex-end;padding-bottom:4px">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
                        <input type="checkbox" id="lm-preview" ${lesson?.is_free_preview == 1 ? 'checked' : ''}>
                        <span>Kostenlose Vorschau</span>
                    </label>
                </div>
            </div>
            <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
                <button class="btn btn-primary" id="lm-save" style="flex:1;min-width:140px">💾 Speichern</button>
                <button class="btn btn-ghost" id="lm-cancel" style="flex:1;min-width:100px">Abbrechen</button>
            </div>
        `);

        // v1.6: Button-Zeilen verwalten (Add / Remove, max. 5)
        const btnList = document.getElementById('lm-btn-list');
        const addBtn  = document.getElementById('lm-btn-add');
        const bindRemove = (row) => {
            const del = row.querySelector('.lm-btn-del');
            if (del) del.onclick = () => row.remove();
        };
        btnList.querySelectorAll('.lm-btn-row').forEach(bindRemove);
        if (addBtn) addBtn.onclick = () => {
            if (btnList.querySelectorAll('.lm-btn-row').length >= 5) { Toast.error('Maximal 5 Buttons'); return; }
            const tmp = document.createElement('div');
            tmp.innerHTML = buttonRowHtml('', '');
            const row = tmp.firstElementChild;
            btnList.appendChild(row);
            bindRemove(row);
        };

        // v1.4: vorhandene Datei entfernen (loescht nur die Verknuepfung an der Lektion)
        const removeBtn = document.getElementById('lm-file-remove');
        if (removeBtn) removeBtn.onclick = () => {
            resId = 0; resName = '';
            document.getElementById('lm-file-current').style.display = 'none';
        };

        document.getElementById('lm-cancel').onclick = () => m.remove();
        document.getElementById('lm-save').onclick = async () => {
            const title = document.getElementById('lm-title').value.trim();
            if (!title) { Toast.error('Titel erforderlich'); return; }

            // v1.6: Buttons einsammeln + validieren
            const buttons = [];
            let btnError = '';
            btnList.querySelectorAll('.lm-btn-row').forEach(row => {
                const lbl = (row.querySelector('.lm-btn-label')?.value || '').trim();
                const u   = (row.querySelector('.lm-btn-url')?.value || '').trim();
                if (!lbl && !u) return; // leere Zeile ignorieren
                if (!lbl || !u) { btnError = 'Jeder Button braucht Text und Link'; return; }
                if (!/^https?:\/\//i.test(u)) { btnError = 'Button-Links müssen mit http(s):// beginnen'; return; }
                buttons.push({ label: lbl.slice(0, 80), url: u.slice(0, 500) });
            });
            if (btnError) { Toast.error(btnError); return; }

            const btn = document.getElementById('lm-save');
            btn.disabled = true; btn.textContent = '⏳ Speichern...';

            // v1.4: Falls neue Datei gewaehlt -> erst hochladen (vorhandenes
            // Resource-System), dann resource_id/-name an die Lektion haengen.
            const fileInput = document.getElementById('lm-file');
            const f = fileInput && fileInput.files && fileInput.files[0];
            if (f) {
                if (!/\.pdf$/i.test(f.name)) { Toast.error('Nur PDF-Dateien erlaubt'); btn.disabled = false; btn.textContent = '💾 Speichern'; return; }
                if (f.size > 20 * 1024 * 1024) { Toast.error('Datei zu groß (max. 20 MB)'); btn.disabled = false; btn.textContent = '💾 Speichern'; return; }
                btn.textContent = '⏳ Datei lädt…';
                try {
                    const fd = new FormData();
                    fd.append('file', f);
                    fd.append('title', title);
                    const up = await fetch(API.base + '/admin/resources/upload', {
                        method: 'POST',
                        headers: { 'Authorization': 'Bearer ' + State.token },
                        body: fd
                    });
                    let d = {};
                    try { d = await up.json(); } catch (_) { d = {}; }
                    if (up.ok && d && d.data && typeof d.data.id !== 'undefined') {
                        resId = parseInt(d.data.id);
                        resName = (d.data.title || f.name);
                    } else {
                        Toast.error('Datei-Upload fehlgeschlagen');
                        btn.disabled = false; btn.textContent = '💾 Speichern';
                        return;
                    }
                } catch (e) {
                    Toast.error('Datei-Upload fehlgeschlagen');
                    btn.disabled = false; btn.textContent = '💾 Speichern';
                    return;
                }
            }

            const payload = {
                title: title,
                video_url: document.getElementById('lm-url').value.trim(),
                description: document.getElementById('lm-desc').value.trim(),
                thumbnail_url: document.getElementById('lm-thumb').value.trim(),
                drip_days: parseInt(document.getElementById('lm-drip').value) || 0,
                is_free_preview: document.getElementById('lm-preview').checked ? 1 : 0,
                resource_id: resId || null,
                resource_name: resId ? resName : null,
                buttons: buttons,
            };
            btn.textContent = '⏳ Speichern...';
            const res = isEdit
                ? await API.patch(`/admin/courses/lessons/${lesson.id}`, payload)
                : await API.post(`/admin/courses/modules/${moduleId}/lessons`, payload);
            if (res) { Toast.success(isEdit ? 'Aktualisiert' : 'Angelegt'); m.remove(); render(); }
            else { btn.disabled = false; btn.textContent = '💾 Speichern'; }
        };
    }

    function makeModal(html) {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-start;justify-content:center;padding:16px;overflow-y:auto';
        m.innerHTML = `<div style="background:var(--bg);border-radius:12px;max-width:560px;width:100%;margin:20px 0;padding:20px">${html}</div>`;
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };
        return m;
    }

    render();
}, { auth: true, admin: true });
