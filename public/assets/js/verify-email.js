/**
 * glulando — Verify Email Page v1.2
 * Route: /verify-email?token=...&email=...
 * Auto-verifies token via API, logs user in.
 *
 * v1.2 (18.08.2026): FIX "Kurs blitzt kurz auf, dann Feed".
 *   1) Ziel-Ermittlung war zu eng: nur bei GENAU 1 Kurs mit has_access ging es
 *      in den Player, sonst /dashboard. Beim Referral-Willkommensgeschenk
 *      (ReferralGiftGrantService v1.1) entsteht ein Enrollment mit
 *      scope='preview' -> access_scope='preview'. Sobald der User noch einen
 *      weiteren Kurs hat, landete er im Feed.
 *      Jetzt: Geschenk-Kurs (access_scope='preview') hat Vorrang, sonst der
 *      erste Kurs mit Zugang.
 *   2) Der Wechsel lief per Router.navigate() MITTEN im Verify-Flow — spaete
 *      SPA-Resolves (Auth.init/boot-final-resolve) haben die Route danach
 *      wieder auf /dashboard gezogen: Kurs blitzt auf, dann Feed.
 *      Jetzt: harter location.replace() auf den Player. Nach dem Reload gibt
 *      es nur noch EINE Route, kein Rennen mehr. Token liegt bereits im
 *      localStorage, der Player-Boot (member-course-player-shell-patch /
 *      boot-final-resolve) faengt den Cold-Start sauber ab.
 * v1.1 (02.06.2026): Nach Aktivierung Kaeufer DIREKT in den gekauften Kurs.
 * 20260818-v001
 */

Router.add('/verify-email', async function(_, el) {
    var params = new URLSearchParams(location.search);
    var token = params.get('token') || '';
    var email = params.get('email') || '';

    // Hide chrome
    var sb = document.querySelector('.sidebar'); if (sb) sb.style.display = 'none';
    var tb = document.querySelector('.topbar'); if (tb) tb.style.display = 'none';

    var brandColor = '#6366f1', brandName = 'glulando';
    try {
        var r = await fetch(API.base + '/platform/info');
        var d = await r.json();
        if (d && d.data) {
            brandColor = d.data.primary_color || brandColor;
            brandName = d.data.webapp_name || brandName;
        }
    } catch(e) {}

    el.innerHTML = '<div style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;background:linear-gradient(135deg,#f8fafc,#eef2ff)">' +
        '<div style="max-width:400px;width:100%;background:#fff;border-radius:20px;box-shadow:0 20px 60px rgba(0,0,0,.08);overflow:hidden;text-align:center" id="ve-card">' +
        '<div style="background:linear-gradient(135deg,' + brandColor + ',' + brandColor + 'cc);padding:32px 24px">' +
        '<div style="font-size:48px;margin-bottom:12px">\u2709\uFE0F</div>' +
        '<h2 style="color:#fff;font-size:22px;margin:0">E-Mail wird best\u00e4tigt...</h2></div>' +
        '<div style="padding:32px 24px" id="ve-body">' +
        '<div style="margin-bottom:16px"><div class="spinner" style="width:36px;height:36px;border:3px solid #e2e8f0;border-top-color:' + brandColor + ';border-radius:50%;animation:spin .8s linear infinite;margin:0 auto"></div></div>' +
        '<p style="color:#6b7280;font-size:14px">Einen Moment, dein Konto wird aktiviert...</p>' +
        '</div></div></div>';

    if (!token) {
        showResult(false, 'Kein Best\u00e4tigungstoken gefunden.', 'Bitte klicke den Link in deiner E-Mail erneut.');
        return;
    }

    try {
        var res = await fetch(API.base + '/auth/verify-email', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({ token: token })
        });
        var data = await res.json();

        if (res.ok && data.data && data.data.verified) {
            // Auto-Login
            if (data.data.access_token) {
                localStorage.setItem('gl_token', data.data.access_token);
                if (typeof State !== 'undefined') {
                    State.token = data.data.access_token;
                    State.user = data.data.user || null;
                }
                if (data.data.refresh_token) {
                    localStorage.setItem('gl_refresh', data.data.refresh_token);
                }
            }
            // Remove reg gate flag so dashboard loads normally
            localStorage.setItem('gl_reg_gate_done', '1');

            showResult(true,
                'Willkommen bei ' + H.esc(brandName) + '!',
                'Dein Konto ist aktiviert. Du wirst gleich weitergeleitet...'
            );

            // v1.2: Ziel ermitteln — Geschenk-/Kaufkurs -> direkt in den Player.
            var target = await resolvePostVerifyTarget();
            setTimeout(function() {
                goTarget(target);
            }, 1500);
        } else {
            var msg = data.message || 'Best\u00e4tigung fehlgeschlagen.';
            showResult(false, 'Fehler', msg, email);
        }
    } catch(e) {
        showResult(false, 'Netzwerkfehler', 'Bitte versuche es erneut.', email);
    }

    /**
     * v1.2: Kurs mit Zugang finden. Prioritaet:
     *   1. access_scope === 'preview'  -> Referral-Willkommensgeschenk
     *   2. erster Kurs mit has_access  -> Kauf / Freischaltung
     *   3. /dashboard
     */
    async function resolvePostVerifyTarget() {
        try {
            var cr = await API.get('/courses');
            var courses = (cr && cr.courses) || [];
            var owned = courses.filter(function(c) { return c && c.has_access && c.slug; });
            if (owned.length) {
                var gift = owned.filter(function(c) { return c.access_scope === 'preview'; });
                var pick = gift.length ? gift[0] : owned[0];
                return '/courses/' + encodeURIComponent(pick.slug) + '/learn';
            }
        } catch (e) {}
        return '/dashboard';
    }

    /**
     * v1.2: Kurs-Ziel per HARTEM Reload. Router.navigate() aus dem Verify-Flow
     * heraus wurde von spaeteren Resolves ueberschrieben (Kurs blitzte auf,
     * dann Feed). Dashboard bleibt SPA-Navigation.
     */
    function goTarget(target) {
        if (target.indexOf('/courses/') === 0) {
            try { location.replace(target); return; } catch (e) {}
        }
        Router.navigate(target);
    }

    function showResult(ok, title, text, resendEmail) {
        var body = document.getElementById('ve-body');
        if (!body) return;

        var ico = ok ? '\u2705' : '\u274C';
        var html = '<div style="font-size:48px;margin-bottom:16px">' + ico + '</div>' +
            '<h3 style="font-size:20px;margin-bottom:8px;color:#1e293b">' + H.esc(title) + '</h3>' +
            '<p style="color:#6b7280;font-size:14px;line-height:1.6;margin-bottom:20px">' + H.esc(text) + '</p>';

        if (ok) {
            html += '<div style="background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:12px;padding:14px;font-size:13px;color:#166534">' +
                '\uD83C\uDF81 Dein Zugang ist freigeschaltet.</div>';
        } else if (resendEmail) {
            html += '<button id="ve-resend" style="background:' + brandColor + ';color:#fff;border:none;border-radius:12px;padding:12px 24px;font-size:14px;font-weight:600;cursor:pointer;margin-bottom:12px">Best\u00e4tigungs-Mail erneut senden</button>' +
                '<br><a href="/login" data-link style="color:' + brandColor + ';font-size:13px;text-decoration:none">Zum Login</a>';
        }

        body.innerHTML = html;

        // Update header
        var card = document.getElementById('ve-card');
        if (card) {
            var hdr = card.querySelector('div > div:first-child');
            if (hdr) {
                var hdrIco = ok ? '\uD83C\uDF89' : '\u26A0\uFE0F';
                var hdrTxt = ok ? 'Konto aktiviert!' : 'Fehler';
                hdr.innerHTML = '<div style="font-size:48px;margin-bottom:12px">' + hdrIco + '</div>' +
                    '<h2 style="color:#fff;font-size:22px;margin:0">' + hdrTxt + '</h2>';
            }
        }

        if (resendEmail) {
            document.getElementById('ve-resend')?.addEventListener('click', async function() {
                var btn = this;
                btn.disabled = true; btn.textContent = 'Wird gesendet...';
                try {
                    await fetch(API.base + '/auth/resend-verification', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ email: resendEmail })
                    });
                    btn.textContent = '\u2705 Gesendet!';
                    btn.style.background = '#22c55e';
                    setTimeout(function() {
                        btn.disabled = false;
                        btn.textContent = 'Erneut senden';
                        btn.style.background = brandColor;
                    }, 5000);
                } catch(e) {
                    btn.textContent = 'Fehler';
                    btn.disabled = false;
                    setTimeout(function() { btn.textContent = 'Erneut senden'; }, 3000);
                }
            });
        }
    }
}, { auth: false });
