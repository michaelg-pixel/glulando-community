/**
 * admin-bulk-mail.js v1.1
 * Dritter Tab "Rundmail" auf /admin/settings/email.
 *
 * v1.1 13.06.2026: + Test-Mail-Feld + Button ("Test an mich senden"). Schickt
 *      die fertige Mail als Vorschau an EINE Adresse (Default vorbefuellt),
 *      ohne eine Kampagne anzulegen oder Members zu erreichen.
 *
 * Reaktivierung (an alle Members) vs. Werbung (nur Newsletter-Opt-in).
 * Der Empfaenger-Zaehler aktualisiert sich live je nach Typ + Inaktivitaets-
 * Filter ("X von Y duerfen erreicht werden") — so sieht der Admin sofort,
 * wen die Kampagne rechtens erreicht.
 *
 * Mobil-first. Klinkt sich per MutationObserver in die bestehende
 * #email-tabs Leiste ein (admin-email-settings.js rendert sie).
 */
(function () {
    'use strict';

    var TAB_KEY = 'bulkmail';
    var injected = false;
    var DEFAULT_TEST_EMAIL = 'michael.gluska@gmail.com';

    function injectTab() {
        var tabs = document.getElementById('email-tabs');
        if (!tabs) return;
        if (tabs.querySelector('[data-tab="' + TAB_KEY + '"]')) return;

        var btn = document.createElement('button');
        btn.className = 'tab';
        btn.dataset.tab = TAB_KEY;
        btn.innerHTML = '\uD83D\uDCE3 Rundmail';
        tabs.appendChild(btn);

        // Eigener Click-Handler (die Haupt-Tableiste kennt diesen Tab nicht).
        btn.addEventListener('click', function () {
            tabs.querySelectorAll('.tab').forEach(function (t) { t.classList.remove('active'); });
            btn.classList.add('active');
            renderBulkMailTab();
        });
    }

    function getArea() { return document.getElementById('email-tab-content'); }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    async function renderBulkMailTab() {
        var area = getArea();
        if (!area) return;
        area.innerHTML = '<div class="skeleton" style="height:320px"></div>';

        var list = [];
        try {
            var resp = await API.get('/admin/bulk-mail');
            list = (resp && resp.campaigns) || [];
        } catch (e) { list = []; }

        area.innerHTML =
        '<div class="card mb-4"><div class="card-body">' +
            '<div class="ems-header">' +
                '<span class="ems-header-icon">\uD83D\uDCE3</span>' +
                '<div class="ems-header-text">' +
                    '<div class="font-semibold text-lg">Rundmail an Members</div>' +
                    '<div class="text-sm text-muted">Reaktivierung an alle oder Werbung an Newsletter-Abonnenten</div>' +
                '</div>' +
            '</div>' +

            '<div class="form-group mb-3">' +
                '<label class="form-label">Art der Nachricht *</label>' +
                '<select class="form-select" id="bm-type">' +
                    '<option value="reactivation">\uD83D\uDD04 Reaktivierung (an alle Members)</option>' +
                    '<option value="marketing">\uD83D\uDCB0 Werbung (nur Newsletter-Abonnenten)</option>' +
                '</select>' +
                '<div class="text-sm text-muted" style="margin-top:6px" id="bm-type-hint"></div>' +
            '</div>' +

            '<div class="form-group mb-3">' +
                '<label class="form-label">Nur inaktive Members (optional)</label>' +
                '<select class="form-select" id="bm-inactive">' +
                    '<option value="">Alle (kein Filter)</option>' +
                    '<option value="7">7+ Tage nicht eingeloggt</option>' +
                    '<option value="14">14+ Tage nicht eingeloggt</option>' +
                    '<option value="30">30+ Tage nicht eingeloggt</option>' +
                '</select>' +
            '</div>' +

            '<div class="alert mb-3" id="bm-count" style="background:rgba(59,130,246,0.08);border:1px solid rgba(59,130,246,0.2);border-radius:8px;padding:12px 16px;font-size:13px;line-height:1.5">' +
                'Empf\u00e4nger werden berechnet\u2026' +
            '</div>' +

            '<div class="form-group mb-3">' +
                '<label class="form-label">Betreff *</label>' +
                '<input type="text" class="form-input" id="bm-subject" placeholder="z.B. Wir vermissen dich in der Community!">' +
            '</div>' +
            '<div class="form-group mb-3">' +
                '<label class="form-label">Nachricht *</label>' +
                '<textarea class="form-input" id="bm-body" rows="5" placeholder="Deine Nachricht an die Members\u2026" style="resize:vertical"></textarea>' +
            '</div>' +
            '<div class="ems-grid mb-3">' +
                '<div class="form-group"><label class="form-label">Button-Text (optional)</label>' +
                    '<input type="text" class="form-input" id="bm-cta-text" placeholder="z.B. Jetzt reinschauen"></div>' +
                '<div class="form-group"><label class="form-label">Button-Link (optional)</label>' +
                    '<input type="text" class="form-input" id="bm-cta-url" placeholder="https://\u2026"></div>' +
            '</div>' +

            // Test-Mail-Block: Vorschau an EINE Adresse, kein Member betroffen.
            '<div style="background:#f8fafc;border:1px solid rgba(0,0,0,0.07);border-radius:8px;padding:14px 16px;margin-bottom:16px">' +
                '<div class="font-semibold mb-2" style="font-size:14px">\uD83E\uDDEA Test-Mail senden</div>' +
                '<div class="text-sm text-muted mb-2">Schickt die Mail nur an diese eine Adresse \u2014 kein Mitglied wird angeschrieben.</div>' +
                '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' +
                    '<input type="email" class="form-input" id="bm-test-email" value="' + esc(DEFAULT_TEST_EMAIL) + '" placeholder="deine@email.de" style="flex:1;min-width:200px">' +
                    '<button class="btn btn-secondary" id="bm-test-btn" type="button">An mich senden</button>' +
                '</div>' +
            '</div>' +

            '<div class="form-group mb-3">' +
                '<label class="form-label">Versand</label>' +
                '<select class="form-select" id="bm-schedule">' +
                    '<option value="now">Sofort senden</option>' +
                    '<option value="scheduled">Zu festem Zeitpunkt</option>' +
                    '<option value="weekly">Automatisch w\u00f6chentlich</option>' +
                    '<option value="monthly">Automatisch monatlich</option>' +
                '</select>' +
            '</div>' +
            '<div class="form-group mb-3" id="bm-datetime-wrap" style="display:none">' +
                '<label class="form-label">Zeitpunkt</label>' +
                '<input type="datetime-local" class="form-input" id="bm-datetime">' +
            '</div>' +

            '<div class="ems-btns mt-2">' +
                '<button class="btn btn-primary" id="bm-send-btn">\uD83D\uDCE4 Kampagne starten</button>' +
            '</div>' +
        '</div></div>' +
        renderHistory(list);

        // Listener
        document.getElementById('bm-type').addEventListener('change', updateCount);
        document.getElementById('bm-inactive').addEventListener('change', updateCount);
        document.getElementById('bm-schedule').addEventListener('change', function (e) {
            document.getElementById('bm-datetime-wrap').style.display = e.target.value === 'scheduled' ? 'block' : 'none';
        });
        document.getElementById('bm-send-btn').addEventListener('click', submitCampaign);
        document.getElementById('bm-test-btn').addEventListener('click', sendTest);

        updateTypeHint();
        updateCount();
    }

    function renderHistory(list) {
        if (!list || !list.length) return '';
        var rows = list.map(function (c) {
            var typeLabel = c.campaign_type === 'marketing' ? 'Werbung' : 'Reaktivierung';
            var statusMap = { draft: 'Entwurf', scheduled: 'Geplant', sending: 'Sendet\u2026', sent: 'Gesendet', cancelled: 'Gestoppt', failed: 'Fehler' };
            var status = statusMap[c.status] || c.status;
            var cancelBtn = (c.status === 'scheduled' || c.status === 'sending')
                ? '<button class="btn btn-sm btn-secondary" data-cancel="' + c.id + '">Stoppen</button>' : '';
            return '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid rgba(0,0,0,0.06)">' +
                '<div style="min-width:0;flex:1">' +
                    '<div class="font-semibold" style="font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(c.subject) + '</div>' +
                    '<div class="text-sm text-muted">' + typeLabel + ' \u00b7 ' + status + ' \u00b7 ' + (c.sent_count || 0) + '/' + (c.total_recipients || 0) + ' gesendet</div>' +
                '</div>' + cancelBtn +
            '</div>';
        }).join('');
        return '<div class="card"><div class="card-body">' +
            '<div class="font-semibold mb-2">Letzte Kampagnen</div>' + rows + '</div></div>';
    }

    function updateTypeHint() {
        var type = document.getElementById('bm-type').value;
        var hint = document.getElementById('bm-type-hint');
        if (!hint) return;
        hint.innerHTML = type === 'marketing'
            ? '\u2696\ufe0f Werbung darf nur an Members mit Newsletter-H\u00e4kchen gehen. Andere werden automatisch ausgeschlossen.'
            : '\u2709\ufe0f Geht an alle aktiven Members deiner Community (z.B. \u201eKomm zur\u00fcck\u201c).';
    }

    async function updateCount() {
        updateTypeHint();
        var box = document.getElementById('bm-count');
        if (!box) return;
        var type = document.getElementById('bm-type').value;
        var inactive = document.getElementById('bm-inactive').value;
        box.innerHTML = 'Empf\u00e4nger werden berechnet\u2026';
        try {
            var payload = { campaign_type: type };
            if (inactive) payload.inactive_days = parseInt(inactive, 10);
            var res = await API.post('/admin/bulk-mail/preview', payload);
            var n = (res && res.recipients) || 0;
            var optin = (res && res.optin_total) || 0;
            if (type === 'marketing') {
                box.innerHTML = '\uD83D\uDC65 <strong>' + n + '</strong> Empf\u00e4nger ' +
                    '<span class="text-muted">(von ' + optin + ' mit Newsletter-Opt-in)</span>';
            } else {
                box.innerHTML = '\uD83D\uDC65 <strong>' + n + '</strong> Empf\u00e4nger werden erreicht';
            }
            if (n === 0) box.innerHTML += '<br><span class="text-muted">Mit diesen Einstellungen gibt es aktuell niemanden.</span>';
        } catch (e) {
            box.innerHTML = '<span class="text-muted">Empf\u00e4nger konnten nicht berechnet werden.</span>';
        }
    }

    // Test-/Vorschau-Mail an eine einzige Adresse (kein Member betroffen).
    async function sendTest() {
        var type = document.getElementById('bm-type').value;
        var subject = document.getElementById('bm-subject').value.trim();
        var body = document.getElementById('bm-body').value.trim();
        var ctaText = document.getElementById('bm-cta-text').value.trim();
        var ctaUrl = document.getElementById('bm-cta-url').value.trim();
        var testEmail = document.getElementById('bm-test-email').value.trim();

        if (!subject || !body) { Toast.error('Betreff und Nachricht ausf\u00fcllen, dann testen.'); return; }
        if (!testEmail || testEmail.indexOf('@') === -1) { Toast.error('Bitte eine g\u00fcltige E-Mail-Adresse angeben.'); return; }

        var btn = document.getElementById('bm-test-btn');
        btn.disabled = true; var orig = btn.textContent; btn.textContent = 'Sende\u2026';
        try {
            var res = await API.post('/admin/bulk-mail/test', {
                campaign_type: type,
                subject: subject,
                body: body,
                cta_text: ctaText,
                cta_url: ctaUrl,
                test_email: testEmail
            });
            if (res) Toast.success((res.message) || ('Test-Mail an ' + testEmail + ' gesendet!'));
        } catch (e) {
            Toast.error('Test-Mail konnte nicht gesendet werden.');
        }
        if (btn) { btn.disabled = false; btn.textContent = orig; }
    }

    async function submitCampaign() {
        var type = document.getElementById('bm-type').value;
        var subject = document.getElementById('bm-subject').value.trim();
        var body = document.getElementById('bm-body').value.trim();
        var ctaText = document.getElementById('bm-cta-text').value.trim();
        var ctaUrl = document.getElementById('bm-cta-url').value.trim();
        var inactive = document.getElementById('bm-inactive').value;
        var schedule = document.getElementById('bm-schedule').value;
        var datetime = document.getElementById('bm-datetime').value;

        if (!subject || !body) { Toast.error('Betreff und Nachricht sind erforderlich.'); return; }
        if (schedule === 'scheduled' && !datetime) { Toast.error('Bitte Zeitpunkt w\u00e4hlen.'); return; }

        var label = type === 'marketing' ? 'Werbe-Mail' : 'Reaktivierungs-Mail';
        var when = schedule === 'now' ? 'sofort an alle passenden Members senden'
            : (schedule === 'scheduled' ? 'zum gew\u00e4hlten Zeitpunkt senden' : 'ab jetzt ' + (schedule === 'weekly' ? 'w\u00f6chentlich' : 'monatlich') + ' senden');
        if (!confirm('Diese ' + label + ' wird ' + when + '. Fortfahren?')) return;

        var payload = {
            campaign_type: type,
            subject: subject,
            body: body,
            cta_text: ctaText,
            cta_url: ctaUrl
        };
        if (inactive) payload.inactive_days = parseInt(inactive, 10);
        if (schedule === 'now') payload.send_now = true;
        else if (schedule === 'scheduled') payload.scheduled_at = datetime;
        else payload.recurrence = schedule; // weekly | monthly

        var btn = document.getElementById('bm-send-btn');
        btn.disabled = true; btn.textContent = 'Wird gestartet\u2026';
        try {
            var res = await API.post('/admin/bulk-mail', payload);
            if (res) {
                Toast.success(res.message || 'Kampagne gestartet!');
                renderBulkMailTab();
            }
        } catch (e) {
            Toast.error('Fehler beim Starten der Kampagne.');
        }
        if (btn) { btn.disabled = false; btn.innerHTML = '\uD83D\uDCE4 Kampagne starten'; }
    }

    // Cancel-Button (Event-Delegation auf den Content-Bereich)
    document.addEventListener('click', async function (e) {
        var t = e.target;
        if (!t || !t.dataset || !t.dataset.cancel) return;
        if (!confirm('Diese Kampagne wirklich stoppen?')) return;
        try {
            await API.post('/admin/bulk-mail/' + t.dataset.cancel + '/cancel', {});
            Toast.success('Kampagne gestoppt.');
            renderBulkMailTab();
        } catch (err) { Toast.error('Konnte nicht gestoppt werden.'); }
    });

    // Tab einklinken, sobald die E-Mail-Seite gerendert ist.
    var obs = new MutationObserver(function () {
        if (location.pathname === '/admin/settings/email' && document.getElementById('email-tabs')) {
            if (!document.querySelector('#email-tabs [data-tab="' + TAB_KEY + '"]')) injectTab();
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    var lastPath = '';
    setInterval(function () {
        if (location.pathname === _lastPathRef()) return;
        if (location.pathname === '/admin/settings/email') setTimeout(injectTab, 250);
    }, 400);
    function _lastPathRef() { var p = lastPath; lastPath = location.pathname; return p; }
})();
