/**
 * glulando — Admin Push Notifications UI
 * Route: /admin/push
 * 20260319-v002 — image + action buttons support
 */

async function PageAdminPush(_, el) {
    Layout.setTitle('Push-Nachrichten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Push-Nachrichten</h1>
        <div id="push-stats-badge" class="badge badge-neutral">Lade...</div>
    </div>

    <div class="kpi-grid mb-6" id="push-stats">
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
                    <label class="form-label">Bild-URL (optional)</label>
                    <input class="form-input" id="push-image" placeholder="https://... (JPG/PNG, ideal 1350x900)">
                    <div class="text-sm text-muted mt-1">Grosses Bild in der Notification (Chrome, Edge, Android)</div>
                    <div id="push-image-preview" class="mt-2 hidden" style="border-radius:8px;overflow:hidden;max-width:300px;">
                        <img id="push-image-img" src="" style="width:100%;display:block;" alt="Vorschau">
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="form-group">
                    <div class="flex items-center justify-between mb-2">
                        <label class="form-label" style="margin:0">Action-Buttons (optional)</label>
                        <button class="btn btn-secondary btn-xs" id="push-toggle-actions" type="button">+ Buttons</button>
                    </div>
                    <div id="push-actions-wrap" class="hidden" style="display:none;">
                        <div class="text-sm text-muted mb-2">Max. 2 Buttons — funktioniert auf Chrome + Android</div>
                        <div class="flex gap-2 mb-2">
                            <input class="form-input" id="push-act1-title" placeholder="Button 1 Text" style="flex:1">
                            <input class="form-input" id="push-act1-url" placeholder="Button 1 URL" style="flex:1">
                        </div>
                        <div class="flex gap-2">
                            <input class="form-input" id="push-act2-title" placeholder="Button 2 Text" style="flex:1">
                            <input class="form-input" id="push-act2-url" placeholder="Button 2 URL" style="flex:1">
                        </div>
                    </div>
                </div>

                <button class="btn btn-primary btn-block" id="push-send-btn">Senden</button>
                <div id="push-result" class="mt-3 hidden"></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Vorlagen</h3></div>
            <div class="card-body flex flex-col gap-2" id="push-templates">
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Neues Webinar"
                    data-body="Dein naechstes Webinar startet bald — sei dabei!"
                    data-image=""
                    data-act1="Jetzt anmelden" data-act1url="/webinars">Webinar-Erinnerung</button>
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Neuer Kurs verfuegbar"
                    data-body="Ein neuer Kurs wartet auf dich. Starte jetzt!"
                    data-image=""
                    data-act1="Kurs ansehen" data-act1url="/courses">Neuer Kurs</button>
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Dein Coach hat eine Nachricht"
                    data-body="Dein KI-Coach hat einen Tipp fuer dich. Schau mal rein!"
                    data-image="">Coach-Nachricht</button>
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Credits fast leer"
                    data-body="Dein Credit-Guthaben ist niedrig. Sichere dir jetzt Nachschub!"
                    data-image=""
                    data-act1="Credits kaufen" data-act1url="/credits">Credit-Warnung</button>
                <button class="btn btn-secondary btn-sm push-tpl"
                    data-title="Community-Update"
                    data-body="Es gibt neue Beitraege in der Community. Schau vorbei!"
                    data-image="">Community-Update</button>
            </div>
            <div class="card-header mt-4"><h3>Tipps</h3></div>
            <div class="card-body text-sm text-muted">
                <p style="margin-bottom:8px;">Kurze Titel (max. 40 Zeichen) funktionieren am besten.</p>
                <p style="margin-bottom:8px;">Bilder erhoehen die Klickrate um bis zu 56% (Chrome/Android).</p>
                <p style="margin-bottom:8px;">Optimale Bildgroesse: 1350×900px (2:1), JPG oder PNG.</p>
                <p>Sende nicht mehr als 1-2 Push pro Woche um Abmeldungen zu vermeiden.</p>
            </div>
        </div>
    </div>`;

    // Stats laden
    try {
        const stats = await GlPush.stats();
        document.getElementById('ps-total').textContent = stats.subscribers || 0;
        document.getElementById('push-stats-badge').textContent = (stats.subscribers || 0) + ' Abonnenten';
        document.getElementById('push-stats-badge').className = 'badge ' + (stats.subscribers > 0 ? 'badge-success' : 'badge-warning');
    } catch (e) {
        document.getElementById('ps-total').textContent = '?';
    }

    // Zeichen-Counter
    document.getElementById('push-body').addEventListener('input', e => {
        document.getElementById('push-chars').textContent = e.target.value.length;
    });

    // Bild-Vorschau
    document.getElementById('push-image').addEventListener('input', e => {
        const url = e.target.value.trim();
        const wrap = document.getElementById('push-image-preview');
        const img = document.getElementById('push-image-img');
        if (url && (url.startsWith('http') || url.startsWith('/'))) {
            img.src = url;
            img.onerror = () => { wrap.classList.add('hidden'); wrap.style.display = 'none'; };
            img.onload = () => { wrap.classList.remove('hidden'); wrap.style.display = 'block'; };
        } else {
            wrap.classList.add('hidden'); wrap.style.display = 'none';
        }
    });

    // Action-Buttons Toggle
    document.getElementById('push-toggle-actions').addEventListener('click', () => {
        const w = document.getElementById('push-actions-wrap');
        const btn = document.getElementById('push-toggle-actions');
        if (w.style.display === 'none') {
            w.style.display = 'block'; w.classList.remove('hidden'); btn.textContent = '− Buttons';
        } else {
            w.style.display = 'none'; w.classList.add('hidden'); btn.textContent = '+ Buttons';
        }
    });

    // Vorlagen
    document.getElementById('push-templates').addEventListener('click', e => {
        const btn = e.target.closest('.push-tpl');
        if (!btn) return;
        document.getElementById('push-title').value = btn.dataset.title || '';
        document.getElementById('push-body').value = btn.dataset.body || '';
        document.getElementById('push-chars').textContent = (btn.dataset.body || '').length;
        document.getElementById('push-image').value = btn.dataset.image || '';
        document.getElementById('push-image').dispatchEvent(new Event('input'));
        if (btn.dataset.act1) {
            document.getElementById('push-act1-title').value = btn.dataset.act1 || '';
            document.getElementById('push-act1-url').value = btn.dataset.act1url || '';
            const w = document.getElementById('push-actions-wrap');
            w.style.display = 'block'; w.classList.remove('hidden');
            document.getElementById('push-toggle-actions').textContent = '− Buttons';
        }
    });

    // Payload zusammenbauen
    function buildPayload() {
        const payload = {
            title: document.getElementById('push-title').value.trim(),
            body:  document.getElementById('push-body').value.trim(),
            url:   document.getElementById('push-url').value.trim() || '/',
        };
        const img = document.getElementById('push-image').value.trim();
        if (img) payload.image = img;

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

    // Senden
    document.getElementById('push-send-btn').addEventListener('click', async () => {
        const payload = buildPayload();
        const target = document.getElementById('push-target').value;
        const resultEl = document.getElementById('push-result');

        if (!payload.title || !payload.body) {
            Toast.error('Titel und Nachricht sind Pflichtfelder');
            return;
        }

        const btn = document.getElementById('push-send-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm"></span> Wird gesendet...';

        try {
            let result;
            if (target === 'self') {
                result = await GlPush.testPush(payload);
            } else {
                if (!confirm('Push an ALLE Abonnenten senden?')) {
                    btn.disabled = false; btn.textContent = 'Senden'; return;
                }
                result = await GlPush.broadcast(payload);
            }

            resultEl.classList.remove('hidden');
            if (result.sent > 0) {
                resultEl.innerHTML = `<div class="card" style="border-left:4px solid #22c55e;"><div class="card-body text-sm">${result.sent} Push gesendet${result.failed ? ', ' + result.failed + ' fehlgeschlagen' : ''}</div></div>`;
                Toast.success(result.sent + ' Push gesendet!');
            } else {
                resultEl.innerHTML = `<div class="card" style="border-left:4px solid #f59e0b;"><div class="card-body text-sm">Keine Nachrichten gesendet. ${result.failed ? result.failed + ' fehlgeschlagen.' : 'Keine Abonnenten.'}</div></div>`;
                Toast.error('Keine Push gesendet');
            }
        } catch (e) {
            Toast.error('Fehler beim Senden');
        }

        btn.disabled = false; btn.textContent = 'Senden';
    });
}

Router.add('/admin/push', PageAdminPush, { auth: true, admin: true });
