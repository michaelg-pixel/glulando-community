/**
 * glulando — Member Register Consent Upgrade v1.5
 * v1.5 (20260505): Branding-Logo prominenter im Header (72px), document.title +
 *                  Favicon dynamisch auf Community-Branding gesetzt, sodass
 *                  /register pro Tenant sofort als deren Marke erkennbar ist.
 *                  Header-Bereich kompakt mit Logo + Community-Name.
 * v1.4 (20260504): Turnstile + Honeypot Integration.
 *                  V2-Form ist jetzt <form> (vorher <div>), email-Input
 *                  bekommt name="email" → register-bot-shield.js und
 *                  register-turnstile-patch.js erkennen Form automatisch
 *                  und injizieren Honeypot + Turnstile-Widget.
 *                  Submit-Handler liest beide Werte aus dem DOM und
 *                  merged sie in den Payload, damit der direkte fetch()
 *                  (ohne Auth.register-Wrapper) auch Bot-Schutz hat.
 * v1.3 (20260504): Detail-Validierungsfehler aus data.errors[] anzeigen.
 * v1.2 (20260503): EU AI Act Art.50 — Text in KI-Consent-Box klargestellt.
 * v1.1 (20260427): Korrekte Legal-Links.
 * v1.0: DSGVO-konformer Consent-Flow.
 */

async function PageRegisterV2(_, el) {
    var urlP = new URLSearchParams(location.search);
    var preEmail = urlP.get('email') || '', preName = urlP.get('name') || '';
    var redir = urlP.get('redirect') || '';
    var host = location.hostname, sub = host.split('.')[0];
    var isSub = host.includes('.glulando.de') && !['www','app'].includes(sub);

    var brandName = 'glulando', brandColor = '#6366f1', brandLogo = '';
    if (isSub) {
        try {
            var r = await fetch(API.base + '/platform/info');
            var d = await r.json();
            if (d && d.data) {
                brandName = d.data.webapp_name || brandName;
                brandColor = d.data.primary_color || brandColor;
                brandLogo = d.data.logo_url || '';
            }
        } catch(e) {}
    }

    // v1.5: document.title + Favicon dynamisch auf Tenant-Branding setzen
    try {
        if (isSub && brandName) {
            document.title = 'Konto erstellen \u2014 ' + brandName;
        }
        if (brandLogo) {
            var existingFav = document.querySelector('link[rel="icon"], link[rel="shortcut icon"]');
            if (existingFav) existingFav.href = brandLogo;
            else {
                var fav = document.createElement('link');
                fav.rel = 'icon';
                fav.href = brandLogo;
                document.head.appendChild(fav);
            }
        }
    } catch(e) {}

    var ctxHtml = '';
    if (redir) {
        var icon = redir.includes('webinar') ? '\uD83C\uDFA5' : '\uD83D\uDE80';
        ctxHtml = '<div style="background:' + brandColor + '12;border:1.5px solid ' + brandColor + '30;border-radius:12px;padding:12px 16px;margin-bottom:20px;display:flex;align-items:center;gap:10px;">' +
            '<span style="font-size:22px;">' + icon + '</span><div><div style="font-size:13px;font-weight:600;color:' + brandColor + ';">Fast geschafft!</div>' +
            '<div style="font-size:12px;color:var(--text-muted);">Erstelle kostenlos ein Konto um loszulegen.</div></div></div>';
    }

    // v1.5: Logo prominenter (72px), Community-Name groesser direkt darunter
    var headerHtml;
    if (isSub && brandLogo) {
        headerHtml = '<div style="text-align:center;margin-bottom:16px;">' +
            '<img src="' + H.esc(brandLogo) + '" alt="' + H.esc(brandName) + '" style="width:72px;height:72px;border-radius:18px;object-fit:cover;display:block;margin:0 auto 10px;box-shadow:0 4px 12px rgba(0,0,0,0.08);">' +
            '<div style="font-size:18px;font-weight:700;color:var(--text-primary,#1e293b);line-height:1.2;">' + H.esc(brandName) + '</div>' +
            '</div>';
    } else if (isSub) {
        // Tenant ohne Logo: Initial-Avatar mit Brand-Farbe
        var initial = (brandName || '?').charAt(0).toUpperCase();
        headerHtml = '<div style="text-align:center;margin-bottom:16px;">' +
            '<div style="width:72px;height:72px;border-radius:18px;background:' + brandColor + ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:32px;font-weight:800;margin:0 auto 10px;box-shadow:0 4px 12px rgba(0,0,0,0.08);">' + initial + '</div>' +
            '<div style="font-size:18px;font-weight:700;color:var(--text-primary,#1e293b);line-height:1.2;">' + H.esc(brandName) + '</div>' +
            '</div>';
    } else {
        headerHtml = '<div class="logo" style="text-align:center;margin-bottom:16px;"><span>glu</span>lando</div>';
    }

    el.innerHTML = '<div class="auth-page" style="min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:16px;">' +
        '<div class="auth-card" style="max-width:440px;width:100%;padding:28px 24px;">' +
        headerHtml +
        '<h1 style="font-size:22px;text-align:center;margin-bottom:4px;">Konto erstellen</h1>' +
        '<p class="text-muted" style="text-align:center;margin-bottom:20px;font-size:14px;">Werde Teil der Community</p>' +
        ctxHtml +
        // v1.4: <form> statt <div> + onsubmit=return false (Submit nur via Button-Click)
        '<form id="reg-step-form" onsubmit="return false;" autocomplete="on">' +
        '<div id="reg-err" style="color:#ef4444;font-size:13px;margin-bottom:12px;display:none;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:8px 12px;"></div>' +
        '<div style="display:flex;gap:10px;margin-bottom:14px;">' +
        '<div style="flex:1;"><label class="form-label" style="font-size:12px;">Vorname *</label><input class="form-input" id="reg-first" name="first_name" placeholder="Max" autocomplete="given-name" value="' + H.esc(preName.split(' ')[0] || '') + '"></div>' +
        '<div style="flex:1;"><label class="form-label" style="font-size:12px;">Nachname *</label><input class="form-input" id="reg-last" name="last_name" placeholder="Mustermann" autocomplete="family-name" value="' + H.esc(preName.split(' ').slice(1).join(' ') || '') + '"></div></div>' +
        // v1.4: name="email" → triggert Honeypot- und Turnstile-Auto-Inject
        '<div style="margin-bottom:14px;"><label class="form-label" style="font-size:12px;">E-Mail *</label><input class="form-input" type="email" id="reg-email" name="email" placeholder="deine@email.de" autocomplete="email" value="' + H.esc(preEmail) + '"></div>' +
        '<div style="margin-bottom:18px;"><label class="form-label" style="font-size:12px;">Passwort *</label><input class="form-input" type="password" id="reg-pw" name="password" minlength="8" placeholder="Mind. 8 Zeichen" autocomplete="new-password"></div>' +

        // ═══ CONSENT BLOCK ═══
        '<div style="border:1.5px solid var(--border);border-radius:12px;padding:16px;margin-bottom:18px;background:var(--bg-secondary);">' +
        '<div style="font-size:13px;font-weight:600;margin-bottom:12px;color:var(--text-primary);">Einwilligungen</div>' +

        // 1. AGB
        '<label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;margin-bottom:12px;line-height:1.5;color:var(--text-secondary);">' +
        '<input type="checkbox" id="reg-tos" style="width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:' + brandColor + ';">' +
        '<span>Ich akzeptiere die <a href="/legal/agb" target="_blank" data-link style="color:' + brandColor + ';font-weight:500;">AGB</a>. *</span></label>' +

        // 2. Datenschutz
        '<label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;margin-bottom:12px;line-height:1.5;color:var(--text-secondary);">' +
        '<input type="checkbox" id="reg-privacy" style="width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:' + brandColor + ';">' +
        '<span>Ich habe die <a href="/legal/datenschutz" target="_blank" data-link style="color:' + brandColor + ';font-weight:500;">Datenschutzerkl\u00e4rung</a> gelesen und stimme zu. *</span></label>' +

        // 3. KI-Consent (required) — EU AI Act Art.50
        '<div style="background:linear-gradient(135deg,#faf5ff,#f5f3ff);border:1.5px solid #ddd6fe;border-radius:10px;padding:12px;margin-bottom:12px;">' +
        '<div style="font-size:12px;font-weight:600;color:#6d28d9;margin-bottom:6px;display:flex;align-items:center;gap:6px;">\uD83E\uDD16 KI-betriebene Community</div>' +
        '<div style="font-size:11px;color:#6b7280;line-height:1.5;margin-bottom:8px;">Posts, Kommentare und Antworten in dieser Community werden \u00fcberwiegend durch KI-Experten und einen KI-Coach erzeugt &mdash; das sind <b>keine echten Personen</b>. Alle KI-Inhalte sind sichtbar mit \u201E\uD83E\uDD16 KI\u201C gekennzeichnet (EU AI Act Art. 50).</div>' +
        '<label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:12px;line-height:1.5;color:#4b5563;">' +
        '<input type="checkbox" id="reg-ai" style="width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:#7c3aed;">' +
        '<span>Ich verstehe, dass diese Community KI-betrieben ist, und willige in die KI-gest\u00fctzte Interaktion und personalisierte Empfehlungen ein. <a href="/legal/datenschutz" target="_blank" data-link style="color:#7c3aed;">Mehr erfahren</a> *</span></label></div>' +

        // 4. Newsletter (optional)
        '<label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;margin-bottom:12px;line-height:1.5;color:var(--text-secondary);">' +
        '<input type="checkbox" id="reg-newsletter" style="width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:' + brandColor + ';">' +
        '<span>\uD83D\uDCE7 Ja, ich m\u00f6chte News, Updates und Angebote per E-Mail erhalten. <span style="color:var(--text-muted);font-size:11px;">(optional)</span></span></label>' +

        // 5. Push (optional)
        '<label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;line-height:1.5;color:var(--text-secondary);">' +
        '<input type="checkbox" id="reg-push" style="width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:' + brandColor + ';">' +
        '<span>\uD83D\uDD14 Push-Benachrichtigungen aktivieren <span style="color:var(--text-muted);font-size:11px;">(optional)</span></span></label>' +

        '</div>' + // end consent block

        // v1.4: type="submit" + class btn-block → Turnstile-Widget wird DAVOR injiziert
        '<button class="btn btn-primary btn-block btn-lg" type="submit" id="reg-submit" style="background:' + brandColor + ';border-radius:12px;font-size:16px;padding:14px;">Kostenlos registrieren</button>' +
        '</form>' + // end reg-step-form

        // ═══ VERIFY PENDING (hidden) ═══
        '<div id="reg-step-verify" class="hidden" style="text-align:center;padding:20px 0;">' +
        '<div style="font-size:48px;margin-bottom:16px;">\u2709\uFE0F</div>' +
        '<h2 style="font-size:20px;margin-bottom:8px;">Pr\u00fcfe dein Postfach!</h2>' +
        '<p style="color:var(--text-muted);font-size:14px;margin-bottom:16px;">Wir haben dir eine Best\u00e4tigungs-E-Mail geschickt.<br>Klicke den Link in der Mail um dein Konto zu aktivieren.</p>' +
        '<div id="reg-verify-email" style="background:var(--bg-secondary);border-radius:8px;padding:12px;font-size:14px;font-weight:600;margin-bottom:16px;word-break:break-all;"></div>' +
        '<div style="font-size:12px;color:var(--text-muted);margin-bottom:16px;">Schau auch im Spam-Ordner nach.</div>' +
        '<button class="btn btn-secondary" id="reg-resend" style="font-size:13px;">Best\u00e4tigungs-Mail erneut senden</button>' +
        '</div>' +

        '<p style="text-align:center;margin-top:16px;font-size:13px;"><a href="/login' + (redir ? '?redirect=' + encodeURIComponent(redir) : '') + '" data-link style="color:' + brandColor + ';">Bereits ein Konto? Anmelden</a></p>' +
        '</div>' + // end auth-card

        // ═══ FOOTER LINKS ═══
        '<div style="margin-top:20px;padding:12px 16px;text-align:center;font-size:12px;color:#9ca3af;">' +
        '<a href="/legal/impressum" data-link style="color:#9ca3af;text-decoration:none;margin:0 8px;">Impressum</a>' +
        '<span style="color:#d1d5db;">|</span>' +
        '<a href="/legal/datenschutz" data-link style="color:#9ca3af;text-decoration:none;margin:0 8px;">Datenschutz</a>' +
        '<span style="color:#d1d5db;">|</span>' +
        '<a href="/legal/agb" data-link style="color:#9ca3af;text-decoration:none;margin:0 8px;">AGB</a>' +
        '<div style="margin-top:6px;font-size:11px;color:#d1d5db;">\u00a9 ' + new Date().getFullYear() + ' Glulando &mdash; Powered by glulando</div>' +
        '</div>' +

        '</div>'; // end auth-page

    if (preEmail) setTimeout(function() { document.getElementById('reg-pw')?.focus(); }, 100);

    // ═══ SUBMIT ═══
    document.getElementById('reg-submit').addEventListener('click', async function(e) {
        if (e && e.preventDefault) e.preventDefault();
        var errEl = document.getElementById('reg-err');
        errEl.style.display = 'none';

        var first = (document.getElementById('reg-first').value || '').trim();
        var last = (document.getElementById('reg-last').value || '').trim();
        var email = (document.getElementById('reg-email').value || '').trim();
        var pw = document.getElementById('reg-pw').value || '';
        var tos = document.getElementById('reg-tos').checked;
        var privacy = document.getElementById('reg-privacy').checked;
        var ai = document.getElementById('reg-ai').checked;
        var newsletter = document.getElementById('reg-newsletter').checked;
        var push = document.getElementById('reg-push').checked;

        // Validation
        if (!first || !last) { errEl.textContent = 'Vor- und Nachname erforderlich'; errEl.style.display = 'block'; return; }
        if (!email || !email.includes('@')) { errEl.textContent = 'G\u00fcltige E-Mail erforderlich'; errEl.style.display = 'block'; return; }
        if (pw.length < 8) { errEl.textContent = 'Passwort: mind. 8 Zeichen'; errEl.style.display = 'block'; return; }
        if (!tos) { errEl.textContent = 'Bitte akzeptiere die AGB'; errEl.style.display = 'block'; return; }
        if (!privacy) { errEl.textContent = 'Bitte stimme der Datenschutzerkl\u00e4rung zu'; errEl.style.display = 'block'; return; }
        if (!ai) { errEl.textContent = 'Bitte willige in die KI-Nutzung ein'; errEl.style.display = 'block'; return; }

        var btn = this;
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt\u2026';

        try {
            var payload = {
                first_name: first, last_name: last, email: email, password: pw,
                tos_accepted: true, privacy_accepted: true,
                ai_consent: true, marketing_optin: newsletter, push_optin: push
            };

            // v1.4: Honeypot-Wert (Bot-Shield) in Payload mergen
            var hpEl = document.querySelector('input[name="_hp"][data-bot-shield="1"]');
            payload._hp = hpEl ? (hpEl.value || '') : '';

            // v1.4: Turnstile-Token in Payload mergen (falls Widget aktiv)
            var tsEl = document.querySelector('input[name="cf-turnstile-response"]');
            if (tsEl && tsEl.value) payload.turnstile_token = tsEl.value;

            var ref = new URLSearchParams(location.search).get('ref') || '';
            if (ref) payload.ref_code = ref;

            var res = await fetch(API.base + '/auth/register', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                credentials: 'include', body: JSON.stringify(payload)
            });
            var data = await res.json();

            if (!res.ok && res.status !== 200 && res.status !== 201) {
                if (data.data && data.data.status === 'pending_verification') {
                    showVerifyScreen(email);
                    return;
                }
                // v1.3: Detail-Errors aus data.errors[] anzeigen
                var msg = data.message || 'Fehler bei der Registrierung';
                if (data.errors && Array.isArray(data.errors) && data.errors.length) {
                    msg += ': ' + data.errors.join(', ');
                }
                errEl.textContent = msg;
                errEl.style.display = 'block';
                btn.disabled = false; btn.textContent = 'Kostenlos registrieren';
                // v1.4: Turnstile-Widget zuruecksetzen, damit User neu probieren kann
                try {
                    if (window.turnstile && tsEl) {
                        var widget = tsEl.closest('[data-sitekey], .gl-turnstile-widget');
                        if (widget && window.turnstile.reset) window.turnstile.reset();
                    }
                } catch(e) {}
                return;
            }

            showVerifyScreen(email);
        } catch(e) {
            errEl.textContent = 'Netzwerkfehler \u2014 bitte erneut versuchen';
            errEl.style.display = 'block';
            btn.disabled = false; btn.textContent = 'Kostenlos registrieren';
        }
    });

    function showVerifyScreen(email) {
        document.getElementById('reg-step-form').classList.add('hidden');
        document.getElementById('reg-step-verify').classList.remove('hidden');
        document.getElementById('reg-verify-email').textContent = email;

        document.getElementById('reg-resend')?.addEventListener('click', async function() {
            var btn = this;
            btn.disabled = true; btn.textContent = 'Wird gesendet\u2026';
            try {
                await fetch(API.base + '/auth/resend-verification', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ email: email })
                });
                btn.textContent = '\u2705 Gesendet!';
                setTimeout(function() { btn.disabled = false; btn.textContent = 'Erneut senden'; }, 5000);
            } catch(e) {
                btn.textContent = 'Fehler'; btn.disabled = false;
                setTimeout(function() { btn.textContent = 'Erneut senden'; }, 3000);
            }
        });
    }

    ['reg-first','reg-last','reg-email','reg-pw'].forEach(function(id) {
        var inp = document.getElementById(id);
        if (inp) inp.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') { e.preventDefault(); document.getElementById('reg-submit').click(); }
        });
    });
}

// Override route
Router.add('/register', PageRegisterV2, { auth: false });
