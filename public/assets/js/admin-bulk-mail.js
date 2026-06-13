/**
 * admin-bulk-mail.js v1.4
 * Dritter Tab "Rundmail" auf der E-Mail-Einstellungen-Seite.
 *
 * v1.4 13.06.2026: FIX Tab erschien erst nach manuellem Reload. Statt nur
 *      MutationObserver wird jetzt die globale Render-Funktion
 *      PageAdminEmailSettings umschlossen -> Tab wird nach JEDEM Render
 *      injiziert (SPA-Navigation + Reload). Observer/Intervall als Netz.
 * v1.3 13.06.2026: Einklinken ueber #email-tabs-Existenz statt Pfad.
 * v1.2 13.06.2026: + Spam-Indikator (live Text-Score) + KI-Texter.
 * v1.1 13.06.2026: + Test-Mail-Feld + Button.
 *
 * Reaktivierung (an alle Members) vs. Werbung (nur Newsletter-Opt-in).
 * Mobil-first.
 */
(function () {
    'use strict';

    var TAB_KEY = 'bulkmail';
    var DEFAULT_TEST_EMAIL = 'michael.gluska@gmail.com';

    // ---- Spam-Wortliste (DE/EN, gaengige Trigger) ----
    var SPAM_WORDS = [
        'gratis', 'kostenlos', '100%', 'garantiert', 'risikofrei', 'gewinn',
        'gewinnen', 'reich werden', 'schnell geld', 'sofort geld', 'cash',
        'bonus', 'rabatt', 'sonderangebot', 'nur heute', 'jetzt zuschlagen',
        'klicke hier', 'klick hier', 'jetzt kaufen', 'dringend', 'letzte chance',
        'exklusiv', 'wunder', 'unglaublich', 'viagra', 'gewicht verlieren',
        'abnehmen', 'kredit', 'schuldenfrei', 'million', 'millionaer',
        'free', 'winner', 'cash', 'cheap', 'order now', 'buy now', 'click here',
        'limited time', 'act now', 'guarantee', 'no risk', 'amazing'
    ];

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
            renderBulkMailTab();
        });
    }

    function getArea() { return document.getElementById('email-tab-content'); }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function $(id) { return document.getElementById(id); }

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

            // Spam-Indikator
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
        $('bm-subject').addEventListener('input', updateSpam);
        $('bm-body').addEventListener('input', updateSpam);
        $('bm-send-btn').addEventListener('click', submitCampaign);
        $('bm-test-btn').addEventListener('click', sendTest);
        $('bm-ai-gen').addEventListener('click', function () { aiDraft('generate'); });
        $('bm-ai-improve').addEventListener('click', function () { aiDraft('improve'); });

        updateTypeHint();
        updateCount();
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

    // ---- Spam-Score: rein clientseitig, ehrlich, ohne Garantie ----
    function updateSpam() {
        var box = $('bm-spam');
        if (!box) return;
        var subject = ($('bm-subject').value || '');
        var body = ($('bm-body').value || '');
        var text = (subject + ' ' + body);
        var lower = text.toLowerCase();

        if (text.trim().length < 3) {
            box.style.background = '#f8fafc';
            box.style.borderColor = 'rgba(0,0,0,0.07)';
            box.innerHTML = '<span class="text-muted">Spam-Check: Schreibe Betreff und Text, um die Zustellbarkeit zu pr\u00fcfen.</span>';
            return;
        }

        var issues = [];
        var penalty = 0;

        // 1) Spam-Woerter
        var hits = [];
        SPAM_WORDS.forEach(function (w) {
            if (lower.indexOf(w) !== -1) hits.push(w);
        });
        if (hits.length) {
            penalty += Math.min(hits.length * 8, 32);
            issues.push('Spam-typische W\u00f6rter: ' + esc(hits.slice(0, 5).join(', ')));
        }

        // 2) Ausrufezeichen
        var ex = (text.match(/!/g) || []).length;
        if (ex >= 3) { penalty += 12; issues.push('Zu viele Ausrufezeichen (' + ex + ') \u2014 wirkt schreierisch.'); }

        // 3) GROSSBUCHSTABEN-Woerter (>=3 Zeichen, komplett CAPS)
        var capsWords = (text.match(/\b[A-Z\u00C4\u00D6\u00DC]{3,}\b/g) || []).length;
        if (capsWords >= 2) { penalty += 14; issues.push('Mehrere W\u00f6rter komplett in GROSSBUCHSTABEN.'); }

        // 4) Betreff-Laenge
        if (subject.length > 60) { penalty += 8; issues.push('Betreff ist lang (' + subject.length + ' Zeichen) \u2014 unter 55 ist ideal.'); }
        if (subject.trim().length > 0 && subject.length < 10) { penalty += 6; issues.push('Betreff sehr kurz \u2014 wirkt schnell wie Spam.'); }

        // 5) Link-Dichte
        var links = (text.match(/https?:\/\//gi) || []).length;
        if (links >= 4) { penalty += 12; issues.push('Viele Links (' + links + ') \u2014 weniger ist besser zustellbar.'); }

        // 6) Nur-Grossbuchstaben-Betreff
        if (subject.length > 6 && subject === subject.toUpperCase()) {
            penalty += 14; issues.push('Betreff ist komplett in Gro\u00dfbuchstaben.');
        }

        // 7) Body sehr kurz / nur Link
        if (body.replace(/https?:\/\/\S+/gi, '').trim().length < 40 && body.length > 0) {
            penalty += 8; issues.push('Sehr wenig Text \u2014 reine Link-Mails landen oft im Spam.');
        }

        var score = Math.max(0, 100 - penalty); // 100 = top
        var color, bg, label;
        if (score >= 80) { color = '#16a34a'; bg = 'rgba(22,163,74,0.08)'; label = 'Gute Zustellbarkeit'; }
        else if (score >= 55) { color = '#d97706'; bg = 'rgba(217,119,6,0.08)'; label = 'Mittel \u2014 noch optimierbar'; }
        else { color = '#dc2626'; bg = 'rgba(220,38,38,0.08)'; label = 'Hohes Spam-Risiko'; }

        box.style.background = bg;
        box.style.borderColor = color;
        var html = '<div style="display:flex;align-items:center;gap:8px;margin-bottom:' + (issues.length ? '6px' : '0') + '">' +
            '<span style="font-weight:700;color:' + color + '">Spam-Score: ' + score + '/100</span>' +
            '<span style="color:' + color + ';font-size:12px">\u00b7 ' + label + '</span></div>';
        if (issues.length) {
            html += '<ul style="margin:0;padding-left:18px;color:#475569">';
            issues.forEach(function (i) { html += '<li>' + i + '</li>'; });
            html += '</ul>';
        } else {
            html += '<div class="text-sm text-muted">Keine offensichtlichen Spam-Ausl\u00f6ser im Text gefunden.</div>';
        }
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
        // Auch den jeweils anderen Button sperren.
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

    // ---- Einklinken: Render-Funktion der E-Mail-Seite patchen (deterministisch) ----
    // (v1.4) Der MutationObserver allein war nicht zuverlaessig, weil die SPA
    // den Seiteninhalt teils in einem Schritt ersetzt, den der Observer nicht
    // sauber meldet — der Tab erschien erst nach manuellem Reload.
    // Loesung: Wir umschliessen die globale Render-Funktion PageAdminEmailSettings.
    // Nach JEDEM Aufruf (SPA-Navigation oder Reload) injizieren wir den Tab,
    // sobald die Tab-Leiste im DOM ist. Observer + Intervall bleiben als Netz.
    function tryInject() {
        var tabs = document.getElementById('email-tabs');
        if (tabs && !tabs.querySelector('[data-tab="' + TAB_KEY + '"]')) {
            injectTab();
        }
    }

    // Mehrfach kurz nacheinander versuchen (deckt async-Renderschritte ab).
    function injectBurst() {
        tryInject();
        [60, 180, 400, 800, 1500].forEach(function (ms) { setTimeout(tryInject, ms); });
    }

    // Globale Render-Funktion patchen, sobald sie existiert.
    function patchPageFn() {
        if (typeof window.PageAdminEmailSettings !== 'function') return false;
        if (window.PageAdminEmailSettings.__bmPatched) return true;
        var orig = window.PageAdminEmailSettings;
        var wrapped = function () {
            var r = orig.apply(this, arguments);
            if (r && typeof r.then === 'function') { r.then(injectBurst); }
            injectBurst();
            return r;
        };
        wrapped.__bmPatched = true;
        window.PageAdminEmailSettings = wrapped;
        return true;
    }

    if (!patchPageFn()) {
        var tries = 0;
        var iv = setInterval(function () {
            if (patchPageFn() || ++tries > 40) clearInterval(iv);
        }, 150);
    }

    // Sicherheitsnetz: Observer + leichter Dauer-Check.
    var obs = new MutationObserver(tryInject);
    obs.observe(document.body, { childList: true, subtree: true });
    setInterval(tryInject, 800);

    // Falls die Seite beim Laden des Skripts schon offen ist.
    tryInject();
})();
