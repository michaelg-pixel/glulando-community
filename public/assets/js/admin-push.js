/**
 * glulando — Admin Push Notifications UI
 * Route: /admin/push
 * 20260317-v001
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
                <button class="btn btn-primary btn-block" id="push-send-btn">Senden</button>
                <div id="push-result" class="mt-3 hidden"></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Vorlagen</h3></div>
            <div class="card-body flex flex-col gap-2" id="push-templates">
                <button class="btn btn-secondary btn-sm push-tpl" data-title="Neues Webinar" data-body="Dein naechstes Webinar startet bald — sei dabei!">Webinar-Erinnerung</button>
                <button class="btn btn-secondary btn-sm push-tpl" data-title="Neuer Kurs verfuegbar" data-body="Ein neuer Kurs wartet auf dich. Starte jetzt!">Neuer Kurs</button>
                <button class="btn btn-secondary btn-sm push-tpl" data-title="Dein Coach hat eine Nachricht" data-body="Dein KI-Coach hat einen Tipp fuer dich. Schau mal rein!">Coach-Nachricht</button>
                <button class="btn btn-secondary btn-sm push-tpl" data-title="Credits fast leer" data-body="Dein Credit-Guthaben ist niedrig. Sichere dir jetzt Nachschub!">Credit-Warnung</button>
                <button class="btn btn-secondary btn-sm push-tpl" data-title="Community-Update" data-body="Es gibt neue Beitraege in der Community. Schau vorbei!">Community-Update</button>
            </div>
            <div class="card-header mt-4"><h3>Tipps</h3></div>
            <div class="card-body text-sm text-muted">
                <p style="margin-bottom:8px;">Kurze Titel (max. 40 Zeichen) funktionieren am besten.</p>
                <p style="margin-bottom:8px;">Nutze Emojis sparsam fuer mehr Aufmerksamkeit.</p>
                <p>Sende nicht mehr als 1-2 Push pro Woche um Abmeldungen zu vermeiden.</p>
            </div>
        </div>
    </div>`;

    // Stats laden
    try {
        const stats = await GlPush.stats();
        document.getElementById('ps-total').textContent = stats.subscribers || 0;
        document.getElementById('push-stats-badge').textContent =
            (stats.subscribers || 0) + ' Abonnenten';
        document.getElementById('push-stats-badge').className =
            'badge ' + (stats.subscribers > 0 ? 'badge-success' : 'badge-warning');
    } catch (e) {
        document.getElementById('ps-total').textContent = '?';
    }

    // Zeichen-Counter
    document.getElementById('push-body').addEventListener('input', e => {
        document.getElementById('push-chars').textContent = e.target.value.length;
    });

    // Vorlagen
    document.getElementById('push-templates').addEventListener('click', e => {
        const btn = e.target.closest('.push-tpl');
        if (!btn) return;
        document.getElementById('push-title').value = btn.dataset.title || '';
        document.getElementById('push-body').value = btn.dataset.body || '';
        document.getElementById('push-chars').textContent =
            (btn.dataset.body || '').length;
    });

    // Senden
    document.getElementById('push-send-btn').addEventListener('click', async () => {
        const title = document.getElementById('push-title').value.trim();
        const body = document.getElementById('push-body').value.trim();
        const url = document.getElementById('push-url').value.trim();
        const target = document.getElementById('push-target').value;
        const resultEl = document.getElementById('push-result');

        if (!title || !body) {
            Toast.error('Titel und Nachricht sind Pflichtfelder');
            return;
        }

        const btn = document.getElementById('push-send-btn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm"></span> Wird gesendet...';

        try {
            let result;
            if (target === 'self') {
                result = await GlPush.testPush(title, body);
            } else {
                if (!confirm('Push an ALLE Abonnenten senden?')) {
                    btn.disabled = false;
                    btn.textContent = 'Senden';
                    return;
                }
                result = await GlPush.broadcast(title, body, url || '/');
            }

            resultEl.classList.remove('hidden');
            if (result.sent > 0) {
                resultEl.innerHTML = `<div class="card" style="border-left:4px solid #22c55e;"><div class="card-body text-sm">${result.sent} Push-Nachrichten gesendet${result.failed ? ', ' + result.failed + ' fehlgeschlagen' : ''}</div></div>`;
                Toast.success(result.sent + ' Push gesendet!');
            } else {
                resultEl.innerHTML = `<div class="card" style="border-left:4px solid #f59e0b;"><div class="card-body text-sm">Keine Nachrichten gesendet. ${result.failed ? result.failed + ' fehlgeschlagen.' : 'Keine Abonnenten gefunden.'}</div></div>`;
                Toast.error('Keine Push gesendet');
            }
        } catch (e) {
            Toast.error('Fehler beim Senden');
        }

        btn.disabled = false;
        btn.textContent = 'Senden';
    });
}

Router.add('/admin/push', PageAdminPush, { auth: true, admin: true });
