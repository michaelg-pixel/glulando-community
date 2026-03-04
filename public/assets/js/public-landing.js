/**
 * glulando — Public Landing Page v1.0
 * Route: /p/:slug  (kein Login erforderlich)
 * Entry Point: Admin erstellt Seite → Besucher sieht sie → Opt-in / Registrierung
 */

// ═══════════════════════════════════════════════════
// PUBLIC LANDING PAGE
// ═══════════════════════════════════════════════════
async function PagePublicLanding({ slug }, el) {
    // Nav ausblenden für ablenkungsfreies Layout
    const nav = document.getElementById('sidebar') || document.getElementById('nav') || document.querySelector('.sidebar') || document.querySelector('nav');
    if (nav) nav.style.display = 'none';
    const main = document.getElementById('main-content') || document.getElementById('content') || document.querySelector('.main-content');
    if (main) { main.style.marginLeft = '0'; main.style.padding = '0'; }

    el.style.cssText = 'min-height:100vh;padding:0;margin:0;max-width:100%;';
    el.innerHTML = `<div id="lp-loading" style="display:flex;align-items:center;justify-content:center;min-height:60vh;"><div class="spinner"></div></div>`;

    const data = await _lpFetch(slug);

    if (!data?.page) {
        el.innerHTML = _lpNotFound();
        return;
    }

    const p = data.page;
    document.title = p.meta_title || p.title || 'Willkommen';

    // Meta OG
    if (p.meta_description) { let m = document.createElement('meta'); m.name='description'; m.content=p.meta_description; document.head.appendChild(m); }
    if (p.og_image_url) { let m = document.createElement('meta'); m.property='og:image'; m.content=p.og_image_url; document.head.appendChild(m); }

    // Custom CSS
    if (p.custom_css) { let s = document.createElement('style'); s.textContent = p.custom_css; document.head.appendChild(s); }

    el.innerHTML = _lpRender(p);
    _lpBindEvents(el, p, slug);
}

async function _lpFetch(slug) {
    try {
        const res = await fetch(`/api/v1/p/${slug}`);
        if (!res.ok) return null;
        return await res.json();
    } catch (e) { return null; }
}

function _lpRender(p) {
    const bg  = p.background_color || '#FFFFFF';
    const fg  = p.text_color       || '#111111';
    const pri = p.primary_color    || '#1E40AF';
    const cta = p.cta_color        || pri;
    const ff  = p.font_family      || 'Inter';

    return `
    <div id="lp-wrap" style="background:${bg};color:${fg};font-family:'${ff}',sans-serif;min-height:100vh;">

        <!-- Hero -->
        <div style="max-width:720px;margin:0 auto;padding:48px 20px 32px;text-align:center;">
            ${p.hero_image_url ? `<img src="${H.esc(p.hero_image_url)}" alt="" style="max-width:100%;max-height:240px;object-fit:contain;margin-bottom:32px;border-radius:12px;">` : ''}

            ${p.headline ? `<h1 style="font-size:clamp(24px,5vw,42px);font-weight:800;line-height:1.2;margin:0 0 16px;">${H.esc(p.headline)}</h1>` : ''}
            ${p.subheadline ? `<p style="font-size:clamp(16px,3vw,22px);opacity:.75;margin:0 0 32px;line-height:1.5;">${H.esc(p.subheadline)}</p>` : ''}

            <!-- CTA-Button (Direkt-Link) -->
            ${p.cta_text && p.cta_url && !p.optin_enabled ? `
            <a href="${H.esc(p.cta_url)}" class="lp-cta-btn" style="display:inline-block;background:${cta};color:#fff;padding:16px 40px;border-radius:10px;font-size:18px;font-weight:700;text-decoration:none;box-shadow:0 4px 20px ${cta}55;transition:transform .15s,box-shadow .15s;">
                ${H.esc(p.cta_text)}
            </a>` : ''}
        </div>

        <!-- Body Content -->
        ${p.body_html ? `<div style="max-width:720px;margin:0 auto;padding:0 20px 40px;" id="lp-body">${p.body_html}</div>` : ''}

        <!-- Opt-in Formular -->
        ${p.optin_enabled ? `
        <div style="max-width:520px;margin:0 auto;padding:0 20px 56px;">
            <div id="lp-optin" style="background:${_lpLighten(bg)};border:1px solid ${pri}33;border-radius:16px;padding:32px 28px;text-align:center;">
                ${p.optin_headline ? `<h2 style="font-size:22px;font-weight:700;margin:0 0 24px;">${H.esc(p.optin_headline)}</h2>` : ''}
                <div style="display:flex;flex-direction:column;gap:12px;" id="optin-form">
                    <input id="lp-name"  class="form-input" placeholder="Dein Vorname" style="text-align:center;font-size:16px;padding:14px;">
                    <input id="lp-email" class="form-input" type="email" placeholder="Deine E-Mail-Adresse" style="text-align:center;font-size:16px;padding:14px;">
                    <button id="lp-submit" style="background:${cta};color:#fff;border:none;border-radius:10px;padding:16px;font-size:17px;font-weight:700;cursor:pointer;transition:opacity .15s;box-shadow:0 4px 20px ${cta}55;">
                        ${H.esc(p.optin_button_text || 'Jetzt kostenlos anmelden')} →
                    </button>
                    <p style="font-size:12px;opacity:.55;margin:4px 0 0;">🔒 Kein Spam. Jederzeit abmeldbar.</p>
                </div>
                <div id="optin-success" style="display:none;padding:24px 0;">
                    <div style="font-size:48px;margin-bottom:12px;">🎉</div>
                    <h3 style="font-size:20px;font-weight:700;margin:0 0 8px;">Du bist dabei!</h3>
                    <p style="opacity:.7;margin:0;">Du wirst gleich weitergeleitet...</p>
                </div>
            </div>
        </div>` : ''}

        <!-- Footer -->
        <div style="text-align:center;padding:24px;font-size:12px;opacity:.35;border-top:1px solid ${fg}11;">
            Powered by glulando
        </div>
    </div>

    <style>
        #lp-body img { max-width:100%; border-radius:8px; }
        #lp-body h2,#lp-body h3 { margin-top:28px; }
        #lp-body p { line-height:1.7; margin-bottom:14px; }
        .lp-cta-btn:hover { transform:translateY(-2px); box-shadow:0 8px 28px ${cta}77 !important; }
        @media(max-width:480px) {
            #lp-optin { padding:24px 16px; border-radius:12px; }
        }
    </style>`;
}

function _lpBindEvents(el, p, slug) {
    const submitBtn = document.getElementById('lp-submit');
    if (!submitBtn) return;

    submitBtn.addEventListener('click', async () => {
        const name  = document.getElementById('lp-name')?.value?.trim();
        const email = document.getElementById('lp-email')?.value?.trim();

        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            _lpShake('lp-email');
            return;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-sm" style="border-color:#fff3;border-top-color:#fff;"></span>';

        try {
            const res = await fetch(`/api/v1/p/${slug}/optin`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ email, name }),
            });
            const json = await res.json();

            // Erfolg anzeigen
            document.getElementById('optin-form').style.display = 'none';
            document.getElementById('optin-success').style.display = 'block';

            // Weiterleitung: custom URL oder Registrierung mit vorausgefüllter E-Mail
            const redirect = json?.data?.redirect_url || p.optin_redirect_url;
            setTimeout(() => {
                if (redirect) {
                    window.location.href = redirect;
                } else {
                    // Standard: zur Community-Registrierung mit E-Mail vorausfüllen
                    Router.navigate('/register?email=' + encodeURIComponent(email) + '&name=' + encodeURIComponent(name));
                }
            }, 1500);
        } catch (e) {
            submitBtn.disabled = false;
            submitBtn.textContent = p.optin_button_text || 'Jetzt kostenlos anmelden';
        }
    });

    // Enter-Taste auf Eingabefeldern
    ['lp-name', 'lp-email'].forEach(id => {
        document.getElementById(id)?.addEventListener('keydown', e => {
            if (e.key === 'Enter') submitBtn.click();
        });
    });
}

function _lpShake(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.style.animation = 'none';
    el.style.border = '2px solid #EF4444';
    setTimeout(() => { el.style.animation = ''; el.style.border = ''; }, 2000);
}

function _lpLighten(hex) {
    // Hintergrundfarbe leicht aufhellen/abdunkeln für Opt-in-Box
    return hex === '#FFFFFF' || hex === '#ffffff' ? '#F8FAFC' : hex + '22';
}

function _lpNotFound() {
    return `<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:80vh;text-align:center;padding:32px;">
        <div style="font-size:64px;margin-bottom:16px;">🔍</div>
        <h2 style="font-size:22px;font-weight:700;margin:0 0 8px;">Seite nicht gefunden</h2>
        <p style="color:#6B7280;margin:0 0 24px;">Diese Seite existiert nicht oder ist nicht öffentlich.</p>
        <a href="/" style="background:#1E40AF;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;">Zur Startseite</a>
    </div>`;
}

// ═══════════════════════════════════════════════════
// ROUTE
// ═══════════════════════════════════════════════════
Router.add('/p/:slug', PagePublicLanding, { auth: false });
