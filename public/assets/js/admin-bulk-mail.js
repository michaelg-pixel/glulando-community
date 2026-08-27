/**
 * admin-bulk-mail.js v1.6 (27.08.2026)
 * Rundmail-Oberflaeche (Reaktivierung an alle / Werbung nur Opt-in) +
 * Spam-Indikator + KI-Texter + Test-Mail.
 *
 * v1.6 27.08.2026: ZWEI BEREINIGUNGEN.
 *      1. MutationObserver auf document.body mit subtree:true ENTFERNT.
 *         Er rief bei jeder DOM-Aenderung irgendwo auf der Seite tryInject
 *         auf — bei einem lebhaften Feed sind das Hunderte Aufrufe je
 *         Sekunde und die Oberflaeche friert ein. Der setInterval daneben
 *         tat bereits genau dasselbe alle 800 ms; der Observer war reine
 *         Doppelarbeit mit Risiko.
 *      2. Der Spam-Indikator rechnete hier eigene Punkte (100 = gut),
 *         waehrend der Autoresponder seit heute serverseitig prueft
 *         (0 = gut). Zwei Zahlensysteme fuer dieselbe Frage sind schlimmer
 *         als keins — wer beide sieht, glaubt keinem. Jetzt ruft auch die
 *         Rundmail MailSpamScoreService ueber /member/mail/spamcheck auf.
 *         Die Wortliste im Quelltext entfaellt damit; sie steht jetzt an
 *         einer Stelle im Backend.
 * v1.5 13.06.2026: Render in beliebigen Container moeglich + global als
 *      window.GlulandoBulkMail.render(container) exponiert.
 * v1.4 13.06.2026: PageAdminEmailSettings-Patch (Tab erschien erst nach Reload).
 * v1.2 13.06.2026: + Spam-Indikator + KI-Texter.
 * v1.1 13.06.2026: + Test-Mail.
 *
 * Mobil-first.
 */
(function () {
    'use strict';

    var TAB_KEY = 'bulkmail';
    var DEFAULT_TEST_EMAIL = 'michael.gluska@gmail.com';
    var activeContainerId = 'email-tab-content'; // wird beim Render gesetzt

    var spamTimer = null;
    var spamLast = '';

    function injectTab() {
        var tabs = document.getElementById('email-tabs');
        if (!tabs) return;
        if (tabs.querySelector('[data-tab="' + TAB_KEY + '"]')) return;
        var btn = document.createElement('button');
        btn.className = 'tab';
        btn.dataset.tab = TAB_KEY;
        btn.innerHTML = '\uD83D\uDCE3 Rundmail';
        tabs.appendChild(btn);
        btn.addEventListener('click', function () {
            tabs.querySelectorAll('.tab').forEach(function (t) { t.classList.remove('active'); });
            btn.classList.add('active');
            renderBulkMailTab('email-tab-content');
        });
    }

    function getArea() { return document.getElementById(activeContainerId); }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function $(id) { return document.getElementById(id); }

    // containerId optional; Default ist der E-Mail-Tab-Bereich.
    async function renderBulkMailTab(containerId) {
        if (containerId) activeContainerId = containerId;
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

            // KI-Texter Block
            '<div style="background:linear-gradient(135deg,rgba(124,58,237,0.06),rgba(59,130,246,0.06));border:1px solid rgba(124,58,237,0.18);border-radius:8px;padding:14px 16px;margin-bottom:16px">' +
                '<div class="font-semibold mb-2" style="font-size:14px">\u2728 Mit KI schreiben</div>' +
                '<div class="text-sm text-muted mb-2">Stichwort oder kurzes Briefing eingeben \u2014 die KI macht einen konversionsstarken Entwurf.</div>' +
                '<textarea class="form-input" id="bm-ai-brief" rows="2" placeholder="z.B. Komm zur\u00fcck, neue Videos sind online \u2014 freundlich und motivierend" style="resize:vertical;margin-bottom:8px"></textarea>' +
                '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
                    '<button class="btn btn-primary btn-sm" id="bm-ai-gen" type="button">\u2728 Entwurf erstellen</button>' +
                    '<button class="btn btn-secondary btn-sm" id="bm-ai-improve" type="button">\uD83D\uDD27 Vorhandenen Text verbessern</button>' +
                '</div>' +
            '</div>' +

            '<div class="form-group mb-3">' +
                '<label class="form-label">Betreff *</label>' +
                '<input type="text" class="form-input" id="bm-subject" placeholder="z.B. Wir vermissen dich in der Community!">' +
            '</div>' +
            '<div class="form-group mb-2">' +
                '<label class="form-label">Nachricht *</label>' +
                '<textarea class="form-input" id="bm-body" rows="6" placeholder="Deine Nachricht an die Members\u2026" style="resize:vertical"></textarea>' +
            '</div>' +

            // Spam-Indikator (Serverpruefung, siehe Kopfkommentar v1.6)
            '<div id="bm-spam" style="border-radius:8px;padding:10px 14px;margin-bottom:16px;font-size:13px;line-height:1.5;background:#f8fafc;border:1px solid rgba(0,0,0,0.07)">' +
                '<span class="text-muted">Spam-Check: Schreibe Betreff und Text, um die Zustellbarkeit zu pr\u00fcfen.</span>' +
            '</div>' +

            '<div class="ems-grid mb-3">' +
                '<div class="form-group"><label class="form-label">Button-Text (optional)</label>' +
                    '<input type="text" class="form-input" id="bm-cta-text" placeholder="z.B. Jetzt reinschauen"></div>' +
                '<div class="form-group"><label class="form-label">Button-Link (optional)</label>' +
                    '<input type="text" class="form-input" id="bm-cta-url" placeholder="https://\u2026"></div>' +
            '</div>' +

            // Test-Mail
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
        $('bm-type').addEventListener('change', updateCount);
        $('bm-inactive').addEventListener('change', updateCount);
        $('bm-schedule').addEventListener('change', function (e) {
            $('bm-datetime-wrap').style.display = e.target.value === 'scheduled' ? 'block' : 'none';
        });
        $('bm-subject').addEventListener('input', kickSpam);
        $('bm-body').addEventListener('input', kickSpam);
        $('bm-send-btn').addEventListener('click', submitCampaign);
        $('bm-test-btn').addEventListener('click', sendTest);
        $('bm-ai-gen').addEventListener('click', function () { aiDraft('generate'); });
        $('bm-ai-improve').addEventListener('click', function () { aiDraft('improve'); });

        updateTypeHint();
        updateCount();
        spamLast = '';
        updateSpam();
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
        var hint = $('bm-type-hint');
        if (!hint) return;
        hint.innerHTML = $('bm-type').value === 'marketing'
            ? '\u2696\ufe0f Werbung darf nur an Members mit Newsletter-H\u00e4kchen gehen. Andere werden automatisch ausgeschlossen.'
            : '\u2709\ufe0f Geht an alle aktiven Members deiner Community (z.B. \u201eKomm zur\u00fcck\u201c).';
    }

    async function updateCount() {
        updateTypeHint();
        var box = $('bm-count');
        if (!box) return;
        var type = $('bm-type').value;
        var inactive = $('bm-inactive').value;
        box.innerHTML = 'Empf\u00e4nger werden berechnet\u2026';
        try {
            var payload = { campaign_type: type };
            if (inactive) payload.inactive_days = parseInt(inactive, 10);
            var res = await API.post('/admin/bulk-mail/preview', payload);
            var n = (res && res.recipients) || 0;
            var optin = (res && res.optin_total) || 0;
            if (type === 'marketing') {
                box.innerHTML = '\uD83D\uDC65 <strong>' + n + '</strong> Empf\u00e4nger <span class="text-muted">(von ' + optin + ' mit Newsletter-Opt-in)</span>';
            } else {
                box.innerHTML = '\uD83D\uDC65 <strong>' + n + '</strong> Empf\u00e4nger werden erreicht';
            }
            if (n === 0) box.innerHTML += '<br><span class="text-muted">Mit diesen Einstellungen gibt es aktuell niemanden.</span>';
        } catch (e) {
            box.innerHTML = '<span class="text-muted">Empf\u00e4nger konnten nicht berechnet werden.</span>';
        }
    }

    // ---- Spam-Check: serverseitig, gleiche Regeln wie im Autoresponder ----

    /** Nicht bei jedem Tastendruck — sonst eine Anfrage je Buchstabe. */
    function kickSpam() {
        clearTimeout(spamTimer);
        spamTimer = setTimeout(updateSpam, 1200);
    }

    function spamNote(text) {
        var box = $('bm-spam');
        if (!box) return;
        box.style.background = '#f8fafc';
        box.style.borderColor = 'rgba(0,0,0,0.07)';
        box.innerHTML = '<span class="text-muted">' + esc(text) + '</span>';
    }

    async function updateSpam() {
        var box = $('bm-spam');
        if (!box) return;
        var subEl = $('bm-subject'), bodyEl = $('bm-body');
        if (!subEl || !bodyEl) return;

        var subject = subEl.value || '';
        var body = bodyEl.value || '';

        if (!subject.trim() && !body.trim()) {
            spamNote('Spam-Check: Schreibe Betreff und Text, um die Zustellbarkeit zu pr\u00fcfen.');
            spamLast = '';
            return;
        }
        var key = subject + '\u0000' + body;
        if (key === spamLast) return;
        spamLast = key;

        spamNote('Spam-Check l\u00e4uft\u2026');

        var res = null;
        try {
            res = await API.post('/member/mail/spamcheck', { subject: subject, body_html: body });
        } catch (e) { res = null; }

        box = $('bm-spam');
        if (!box) return;                       // Tab zwischenzeitlich gewechselt
        if (!res || typeof res.score === 'undefined') {
            spamNote('Spam-Check gerade nicht m\u00f6glich.');
            spamLast = '';
            return;
        }

        var color, bg;
        if (res.level === 'good') { color = '#16a34a'; bg = 'rgba(22,163,74,0.08)'; }
        else if (res.level === 'warn') { color = '#d97706'; bg = 'rgba(217,119,6,0.08)'; }
        else { color = '#dc2626'; bg = 'rgba(220,38,38,0.08)'; }

        var st = res.stats || {};
        var html = '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:' +
            ((res.issues && res.issues.length) ? '6px' : '0') + '">' +
            '<span style="font-weight:700;color:' + color + '">' + esc(res.label || '') + '</span>' +
            '<span class="text-muted" style="font-size:12px">\u00b7 ' + (st.words || 0) +
            ' W\u00f6rter \u00b7 ' + (st.links || 0) + ' Links</span></div>';

        if (res.issues && res.issues.length) {
            html += '<ul style="margin:0;padding-left:18px;color:#475569">';
            res.issues.forEach(function (i) {
                html += '<li><strong>' + esc(i.title) + '</strong> \u2014 ' + esc(i.hint) + '</li>';
            });
            html += '</ul>';
        } else {
            html += '<div class="text-sm text-muted">Keine offensichtlichen Spam-Ausl\u00f6ser gefunden.</div>';
        }

        box.style.background = bg;
        box.style.borderColor = color;
        box.innerHTML = html;
    }

    // ---- KI-Texter ----
    async function aiDraft(mode) {
        var type = $('bm-type').value;
        var brief = $('bm-ai-brief').value.trim();
        var subject = $('bm-subject').value.trim();
        var body = $('bm-body').value.trim();

        if (mode === 'generate' && !brief) { Toast.error('Bitte ein Stichwort oder kurzes Briefing eingeben.'); return; }
        if (mode === 'improve' && !body) { Toast.error('Es gibt noch keinen Text zum Verbessern.'); return; }

        var btn = mode === 'generate' ? $('bm-ai-gen') : $('bm-ai-improve');
        var orig = btn.innerHTML;
        btn.disabled = true; btn.textContent = 'KI schreibt\u2026';
        var other = mode === 'generate' ? $('bm-ai-improve') : $('bm-ai-gen');
        if (other) other.disabled = true;

        try {
            var res = await API.post('/admin/bulk-mail/ai-draft', {
                mode: mode,
                campaign_type: type,
                briefing: brief,
                subject: subject,
                body: body
            });
            if (res && res.body) {
                if (res.subject) $('bm-subject').value = res.subject;
                $('bm-body').value = res.body;
                updateSpam();
                Toast.success(mode === 'generate' ? 'Entwurf erstellt!' : 'Text verbessert!');
            } else {
                Toast.error('Die KI konnte keinen Text erstellen.');
            }
        } catch (e) {
            Toast.error('KI-Anfrage fehlgeschlagen. Bitte erneut versuchen.');
        }
        if (btn) { btn.disabled = false; btn.innerHTML = orig; }
        if (other) other.disabled = false;
    }

    // ---- Test-Mail ----
    async function sendTest() {
        var type = $('bm-type').value;
        var subject = $('bm-subject').value.trim();
        var body = $('bm-body').value.trim();
        var ctaText = $('bm-cta-text').value.trim();
        var ctaUrl = $('bm-cta-url').value.trim();
        var testEmail = $('bm-test-email').value.trim();

        if (!subject || !body) { Toast.error('Betreff und Nachricht ausf\u00fcllen, dann testen.'); return; }
        if (!testEmail || testEmail.indexOf('@') === -1) { Toast.error('Bitte eine g\u00fcltige E-Mail-Adresse angeben.'); return; }

        var btn = $('bm-test-btn');
        btn.disabled = true; var orig = btn.textContent; btn.textContent = 'Sende\u2026';
        try {
            var res = await API.post('/admin/bulk-mail/test', {
                campaign_type: type, subject: subject, body: body,
                cta_text: ctaText, cta_url: ctaUrl, test_email: testEmail
            });
            if (res) Toast.success((res.message) || ('Test-Mail an ' + testEmail + ' gesendet!'));
        } catch (e) {
            Toast.error('Test-Mail konnte nicht gesendet werden.');
        }
        if (btn) { btn.disabled = false; btn.textContent = orig; }
    }

    async function submitCampaign() {
        var type = $('bm-type').value;
        var subject = $('bm-subject').value.trim();
        var body = $('bm-body').value.trim();
        var ctaText = $('bm-cta-text').value.trim();
        var ctaUrl = $('bm-cta-url').value.trim();
        var inactive = $('bm-inactive').value;
        var schedule = $('bm-schedule').value;
        var datetime = $('bm-datetime').value;

        if (!subject || !body) { Toast.error('Betreff und Nachricht sind erforderlich.'); return; }
        if (schedule === 'scheduled' && !datetime) { Toast.error('Bitte Zeitpunkt w\u00e4hlen.'); return; }

        var label = type === 'marketing' ? 'Werbe-Mail' : 'Reaktivierungs-Mail';
        var when = schedule === 'now' ? 'sofort an alle passenden Members senden'
            : (schedule === 'scheduled' ? 'zum gew\u00e4hlten Zeitpunkt senden' : 'ab jetzt ' + (schedule === 'weekly' ? 'w\u00f6chentlich' : 'monatlich') + ' senden');
        if (!confirm('Diese ' + label + ' wird ' + when + '. Fortfahren?')) return;

        var payload = { campaign_type: type, subject: subject, body: body, cta_text: ctaText, cta_url: ctaUrl };
        if (inactive) payload.inactive_days = parseInt(inactive, 10);
        if (schedule === 'now') payload.send_now = true;
        else if (schedule === 'scheduled') payload.scheduled_at = datetime;
        else payload.recurrence = schedule;

        var btn = $('bm-send-btn');
        btn.disabled = true; btn.textContent = 'Wird gestartet\u2026';
        try {
            var res = await API.post('/admin/bulk-mail', payload);
            if (res) { Toast.success(res.message || 'Kampagne gestartet!'); renderBulkMailTab(); }
        } catch (e) {
            Toast.error('Fehler beim Starten der Kampagne.');
        }
        if (btn) { btn.disabled = false; btn.innerHTML = '\uD83D\uDCE4 Kampagne starten'; }
    }

    // Cancel (Event-Delegation)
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

    // ---- Global exponieren, damit andere Seiten die Oberflaeche einbinden koennen ----
    window.GlulandoBulkMail = {
        render: function (containerId) { renderBulkMailTab(containerId || 'email-tab-content'); }
    };

    // ---- Fallback: Tab in /admin/settings/email einklinken (falls genutzt) ----
    // KEIN MutationObserver — siehe Kopfkommentar v1.6. Der Takt genuegt.
    function tryInject() {
        var tabs = document.getElementById('email-tabs');
        if (tabs && !tabs.querySelector('[data-tab="' + TAB_KEY + '"]')) injectTab();
    }
    setInterval(tryInject, 800);
    tryInject();
})();
