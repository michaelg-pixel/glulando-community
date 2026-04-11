/**
 * glulando — Admin Push Notifications UI
 * Route: /admin/push
 * 20260412-v004 — + KI-Bild generieren Button
 */

async function PageAdminPush(_, el) {
    Layout.setTitle('Push-Nachrichten');
    let pushImageUrl = '';

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Push-Nachrichten</h1>
        <div id="push-stats-badge" class="badge badge-neutral">Lade...</div>
    </div>

    <div class="kpi-grid mb-6">
        <div class="card kpi-card"><div class="kpi-label">Abonnenten</div><div class="kpi-value" id="ps-total">-</div></div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h3>Nachricht senden</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Empfaenger</label>
                    <select class="form-input" id="push-target">
                        <option value="broadcast">Alle Abonnenten</option>
                        <option value="self">Nur ich (Test)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Titel</label>
                    <input class="form-input" id="push-title" placeholder="z.B. Neues Webinar verfuegbar!" maxlength="80">
                </div>
                <div class="form-group">
                    <label class="form-label">Nachricht</label>
                    <textarea class="form-textarea" id="push-body" rows="3"
                        placeholder="z.B. Melde dich jetzt an — nur noch 3 Plaetze!" maxlength="200"></textarea>
                    <div class="text-sm text-muted mt-1"><span id="push-chars">0</span>/200 Zeichen</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Link (optional)</label>
                    <input class="form-input" id="push-url" placeholder="z.B. /webinars/5 oder https://...">
                </div>

                <!-- Bild -->
                <div class="form-group">
                    <label class="form-label">Bild (optional)</label>
                    <div id="push-img-upload-area">
                        <input type="file" id="push-img-file" accept="image/jpeg,image/png,image/webp"
                            style="display:none">
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <button class="btn btn-secondary btn-sm" id="push-img-btn" type="button"
                                style="display:flex;align-items:center;gap:6px;">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"
                                    viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline
                                    points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                                Bild hochladen
                            </button>
                            <button class="btn btn-sm" id="push-ai-img-btn" type="button"
                                style="display:flex;align-items:center;gap:6px;background:linear-gradient(135deg,#8b5cf6,#6366f1);color:#fff;border:none;">
                                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"
                                    viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
                                KI-Bild generieren
                            </button>
                        </div>
                        <div class="text-sm text-muted mt-1">JPG, PNG oder WebP — ideal 720\u00d7480px, max 2 MB. Oder per KI aus Titel + Nachricht generieren.</div>
                    </div>
                    <div id="push-img-preview" style="display:none;margin-top:8px;">
                        <div style="position:relative;display:inline-block;max-width:280px;border-radius:8px;overflow:hidden;border:1px solid var(--border, #333);">
                            <img id="push-img-thumb" src="" style="width:100%;display:block;" alt="Push-Bild">
                            <button id="push-img-remove" type="button" style="
                                position:absolute;top:6px;right:6px;
                                background:rgba(0,0,0,.7);color:#fff;border:none;
                                width:28px;height:28px;border-radius:50%;cursor:pointer;
                                font-size:16px;display:flex;align-items:center;justify-content:center;
                            ">&times;</button>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="form-group">
                    <div class="flex items-center justify-between mb-2">
                        <label class="form-label" style="margin:0">Action-Buttons (optional)</label>
                        <button class="btn btn-secondary btn-xs" id="push-toggle-actions" type="button">+ Buttons</button>
                    </div>
                    <div id="push-actions-wrap" style="display:none;">
                        <div class="text-sm text-muted mb-2">Max. 2 Buttons (Chrome + Android)</div>
                        <div class="flex gap-2 mb-2" style="flex-wrap:wrap;">
                            <input class="form-input" id="push-act1-title" placeholder="Button 1 Text" style="flex:1;min-width:120px">
                            <input class="form-input" id="push-act1-url" placeholder="Button 1 URL" style="flex:1;min-width:120px">
                        </div>
                        <div class="flex gap-2" style="flex-wrap:wrap;">
                            <input class="form-input" id="push-act2-title" placeholder="Button 2 Text" style="flex:1;min-width:120px">
                            <input class="form-input" id="push-act2-url" placeholder="Button 2 URL" style="flex:1;min-width:120px">
                        </div>
                    </div>
                </div>

                <button class="btn btn-primary btn-block" id="push-send-btn">Senden</button>
                <div id="push-result" class="mt-3"></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Vorlagen</h3></div>
            <div class="card-body flex flex-col gap-2" id="push-templates">
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Neues Webinar"
                    data-body="Dein naechstes Webinar startet bald — sei dabei!"
                    data-act1="Jetzt anmelden" data-act1url="/webinars">Webinar-Erinnerung</button>
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Neuer Kurs verfuegbar"
                    data-body="Ein neuer Kurs wartet auf dich. Starte jetzt!"
                    data-act1="Kurs ansehen" data-act1url="/courses">Neuer Kurs</button>
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Dein Coach hat eine Nachricht"
                    data-body="Dein KI-Coach hat einen Tipp fuer dich. Schau mal rein!">Coach-Nachricht</button>
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Credits fast leer"
                    data-body="Dein Credit-Guthaben ist niedrig. Sichere dir jetzt Nachschub!"
                    data-act1="Credits kaufen" data-act1url="/credits">Credit-Warnung</button>
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Community-Update"
                    data-body="Es gibt neue Beitraege in der Community. Schau vorbei!">Community-Update</button>
            </div>
            <div class="card-header mt-4"><h3>Tipps</h3></div>
            <div class="card-body text-sm text-muted">
                <p style="margin-bottom:8px;">Kurze Titel (max. 40 Zeichen) funktionieren am besten.</p>
                <p style="margin-bottom:8px;">Bilder erhoehen die Klickrate um bis zu 56% (Chrome/Android).</p>
                <p style="margin-bottom:8px;">Empfohlene Groesse: 720\u00d7480px (3:2), JPG oder PNG.</p>
                <p>Sende nicht mehr als 1-2 Push pro Woche um Abmeldungen zu vermeiden.</p>
            </div>
        </div>
    </div>`;

    // --- Stats ---
    try {
        const stats = await GlPush.stats();
        document.getElementById('ps-total').textContent = stats.subscribers || 0;
        document.getElementById('push-stats-badge').textContent = (stats.subscribers || 0) + ' Abonnenten';
        document.getElementById('push-stats-badge').className = 'badge ' + (stats.subscribers > 0 ? 'badge-success' : 'badge-warning');
    } catch (e) { document.getElementById('ps-total').textContent = '?'; }

    // --- Zeichen-Counter ---
    document.getElementById('push-body').addEventListener('input', e => {
        document.getElementById('push-chars').textContent = e.target.value.length;
    });

    // --- Helper: show uploaded/generated image ---
    function showImage(url) {
        pushImageUrl = url;
        document.getElementById('push-img-thumb').src = url;
        document.getElementById('push-img-preview').style.display = 'block';
        document.getElementById('push-img-upload-area').style.display = 'none';
    }

    function clearImage() {
        pushImageUrl = '';
        document.getElementById('push-img-thumb').src = '';
        document.getElementById('push-img-preview').style.display = 'none';
        document.getElementById('push-img-upload-area').style.display = 'block';
    }

    // --- Bild-Upload ---
    const fileInput = document.getElementById('push-img-file');
    document.getElementById('push-img-btn').addEventListener('click', () => fileInput.click());

    fileInput.addEventListener('change', async () => {
        const file = fileInput.files[0];
        if (!file) return;
        if (file.size > 2 * 1024 * 1024) { Toast.error('Max. 2 MB'); fileInput.value = ''; return; }

        const btn = document.getElementById('push-img-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm"></span> Hochladen...';

        try {
            const token = typeof State !== 'undefined' ? State.token : localStorage.getItem('gl_token');
            const fd = new FormData();
            fd.append('file', file);
            fd.append('purpose', 'push');
            const res = await fetch('/api/v1/upload/image', {
                method: 'POST', headers: { 'Authorization': 'Bearer ' + token }, body: fd
            });
            const json = await res.json();
            const url = json?.data?.url || json?.url;
            if (!url) throw new Error(json?.message || 'Upload fehlgeschlagen');
            showImage(url);
            Toast.success('Bild hochgeladen');
        } catch (e) {
            Toast.error('Upload fehlgeschlagen: ' + e.message);
        }
        btn.disabled = false;
        btn.innerHTML = '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg> Bild hochladen';
        fileInput.value = '';
    });

    document.getElementById('push-img-remove').addEventListener('click', clearImage);

    // --- KI-Bild generieren ---
    document.getElementById('push-ai-img-btn').addEventListener('click', async () => {
        const title = document.getElementById('push-title').value.trim();
        const body  = document.getElementById('push-body').value.trim();

        if (!title && !body) {
            Toast.error('Bitte zuerst Titel oder Nachricht eingeben');
            return;
        }

        const btn = document.getElementById('push-ai-img-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm"></span> Generiere...';

        try {
            const token = typeof State !== 'undefined' ? State.token : localStorage.getItem('gl_token');
            const res = await fetch('/api/v1/admin/push/generate-image', {
                method: 'POST',
                headers: {
                    'Authorization': 'Bearer ' + token,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ title, body })
            });
            const json = await res.json();
            const url = json?.data?.url;
            if (!url) throw new Error(json?.error || json?.message || 'Generierung fehlgeschlagen');
            showImage(url);
            Toast.success('KI-Bild generiert!');
        } catch (e) {
            Toast.error(e.message || 'KI-Bild Fehler');
        }

        btn.disabled = false;
        btn.innerHTML = '<svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg> KI-Bild generieren';
    });

    // --- Action-Buttons Toggle ---
    document.getElementById('push-toggle-actions').addEventListener('click', () => {
        const w = document.getElementById('push-actions-wrap');
        const btn = document.getElementById('push-toggle-actions');
        const open = w.style.display === 'none';
        w.style.display = open ? 'block' : 'none';
        btn.textContent = open ? '\u2212 Buttons' : '+ Buttons';
    });

    // --- Vorlagen ---
    document.getElementById('push-templates').addEventListener('click', e => {
        const btn = e.target.closest('.push-tpl');
        if (!btn) return;
        document.getElementById('push-title').value = btn.dataset.title || '';
        document.getElementById('push-body').value = btn.dataset.body || '';
        document.getElementById('push-chars').textContent = (btn.dataset.body || '').length;
        if (btn.dataset.act1) {
            document.getElementById('push-act1-title').value = btn.dataset.act1 || '';
            document.getElementById('push-act1-url').value = btn.dataset.act1url || '';
            document.getElementById('push-actions-wrap').style.display = 'block';
            document.getElementById('push-toggle-actions').textContent = '\u2212 Buttons';
        }
    });

    // --- Payload ---
    function buildPayload() {
        const payload = {
            title: document.getElementById('push-title').value.trim(),
            body:  document.getElementById('push-body').value.trim(),
            url:   document.getElementById('push-url').value.trim() || '/',
        };
        if (pushImageUrl) payload.image = pushImageUrl;

        const act1t = document.getElementById('push-act1-title').value.trim();
        const act1u = document.getElementById('push-act1-url').value.trim();
        const act2t = document.getElementById('push-act2-title').value.trim();
        const act2u = document.getElementById('push-act2-url').value.trim();
        const actions = [], actionUrls = {};
        if (act1t) { actions.push({ action: 'act1', title: act1t }); if (act1u) actionUrls.act1 = act1u; }
        if (act2t) { actions.push({ action: 'act2', title: act2t }); if (act2u) actionUrls.act2 = act2u; }
        if (actions.length) { payload.actions = actions; payload.actionUrls = actionUrls; }
        return payload;
    }

    // --- Senden ---
    document.getElementById('push-send-btn').addEventListener('click', async () => {
        const payload = buildPayload();
        const target = document.getElementById('push-target').value;
        const resultEl = document.getElementById('push-result');

        if (!payload.title || !payload.body) { Toast.error('Titel und Nachricht sind Pflichtfelder'); return; }

        const btn = document.getElementById('push-send-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm"></span> Wird gesendet...';

        try {
            let result;
            if (target === 'self') {
                result = await GlPush.testPush(payload);
            } else {
                if (!confirm('Push an ALLE Abonnenten senden?')) { btn.disabled = false; btn.textContent = 'Senden'; return; }
                result = await GlPush.broadcast(payload);
            }

            resultEl.style.display = 'block';
            if (result.sent > 0) {
                resultEl.innerHTML = `<div class="card" style="border-left:4px solid #22c55e;"><div class="card-body text-sm">${result.sent} Push gesendet${result.failed ? ', ' + result.failed + ' fehlgeschlagen' : ''}</div></div>`;
                Toast.success(result.sent + ' Push gesendet!');
            } else {
                resultEl.innerHTML = `<div class="card" style="border-left:4px solid #f59e0b;"><div class="card-body text-sm">Keine Nachrichten gesendet. ${result.failed ? result.failed + ' fehlgeschlagen.' : 'Keine Abonnenten.'}</div></div>`;
                Toast.error('Keine Push gesendet');
            }
        } catch (e) { Toast.error('Fehler beim Senden'); }

        btn.disabled = false; btn.textContent = 'Senden';
    });
}

Router.add('/admin/push', PageAdminPush, { auth: true, admin: true });
