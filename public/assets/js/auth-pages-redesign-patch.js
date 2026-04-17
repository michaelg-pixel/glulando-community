/**
 * glulando - Auth Pages Redesign Patch v1.0
 *
 * Ueberschreibt PageLogin, PageRegister, PageForgotPassword, PageResetPassword
 * mit dem modernen Editorial-Split-Layout (konsistent zum Registration-Gate v4.0).
 * Die alte .auth-page/.auth-card CSS aus app.css wird NICHT angefasst -
 * dieser Patch nutzt eigenen Namespace .ap-* und rendert das Layout selbst.
 *
 * Laeuft NACH app.js + login-branding-patch.js und re-registriert die Routes.
 * 20260417-v001
 */
(function() {
'use strict';
if (typeof Router === 'undefined' || typeof Auth === 'undefined') return;

let _brand = null, _brandLoaded = false;
async function loadBrand() {
    if (_brandLoaded) return _brand;
    _brandLoaded = true;
    try {
        const r = await fetch('/api/v1/webapp/login-branding');
        const d = await r.json();
        if (d?.data?.has_branding) _brand = d.data;
    } catch(e) {}
    return _brand;
}

function esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

let _stylesInjected = false;
function injectStyles() {
    if (_stylesInjected || document.getElementById('ap-redesign-styles')) return;
    _stylesInjected = true;
    const s = document.createElement('style');
    s.id = 'ap-redesign-styles';
    s.textContent = `
    .ap-page{position:fixed;inset:0;display:flex;align-items:center;justify-content:center;padding:24px;background:#f5f5f7;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;overflow-y:auto;-webkit-overflow-scrolling:touch;z-index:1}
    body.dark .ap-page{background:#0a0a0a}
    .ap-card{width:100%;max-width:960px;background:#fff;border-radius:16px;overflow:hidden;display:flex;box-shadow:0 20px 60px rgba(0,0,0,0.08);max-height:92vh;animation:apIn .35s cubic-bezier(.16,1,.3,1)}
    body.dark .ap-card{background:#111;box-shadow:0 20px 60px rgba(0,0,0,0.6)}
    @keyframes apIn{from{transform:translateY(12px);opacity:0}to{transform:none;opacity:1}}
    .ap-brand{flex:0 0 42%;background:#0a0a0a;color:#fff;padding:44px 36px;display:flex;flex-direction:column;justify-content:space-between;position:relative}
    .ap-brand::before{content:"";position:absolute;top:0;right:0;bottom:0;width:1px;background:rgba(255,255,255,0.06)}
    .ap-brand-logo{width:44px;height:44px;border-radius:10px;object-fit:cover;margin-bottom:36px;background:rgba(255,255,255,0.06)}
    .ap-brand-initial{width:44px;height:44px;border-radius:10px;background:rgba(255,255,255,0.08);display:flex;align-items:center;justify-content:center;font-weight:600;font-size:18px;margin-bottom:36px;letter-spacing:-0.02em}
    .ap-brand h1{font-size:28px;font-weight:600;letter-spacing:-0.02em;line-height:1.2;margin:0 0 12px;color:#fff}
    .ap-brand-sub{color:rgba(255,255,255,0.6);font-size:14px;line-height:1.6;margin:0 0 32px}
    .ap-feats{display:flex;flex-direction:column;gap:14px;margin:0;padding:0;list-style:none}
    .ap-feat{display:flex;align-items:flex-start;gap:12px;font-size:13px;color:rgba(255,255,255,0.75);line-height:1.5}
    .ap-feat-dot{width:5px;height:5px;border-radius:50%;background:var(--ap-accent,#fff);flex-shrink:0;margin-top:7px}
    .ap-brand-foot{font-size:11px;color:rgba(255,255,255,0.35);letter-spacing:0.04em;text-transform:uppercase;margin-top:36px}
    .ap-main{flex:1;padding:44px 44px;overflow-y:auto;-webkit-overflow-scrolling:touch;color:#0a0a0a}
    body.dark .ap-main{color:#fafafa}
    .ap-header{margin-bottom:24px}
    .ap-header h2{font-size:24px;font-weight:600;margin:0 0 6px;letter-spacing:-0.015em;color:inherit}
    .ap-header p{color:#6b6b6b;font-size:14px;margin:0;line-height:1.55}
    body.dark .ap-header p{color:#a3a3a3}
    .ap-field{margin-bottom:14px}
    .ap-label{display:block;font-size:13px;font-weight:500;margin-bottom:6px;color:#404040}
    body.dark .ap-label{color:#d4d4d4}
    .ap-input{width:100%;padding:11px 14px;border:1px solid #e5e5e5;border-radius:8px;font-size:14px;background:#fff;color:#0a0a0a;box-sizing:border-box;transition:border-color .15s,box-shadow .15s;font-family:inherit}
    .ap-input::placeholder{color:#a3a3a3}
    .ap-input:focus{outline:none;border-color:#0a0a0a;box-shadow:0 0 0 3px rgba(10,10,10,0.05)}
    body.dark .ap-input{background:#1a1a1a;border-color:#2a2a2a;color:#fafafa}
    body.dark .ap-input:focus{border-color:#fafafa;box-shadow:0 0 0 3px rgba(250,250,250,0.08)}
    .ap-pw-wrap{position:relative}
    .ap-pw-wrap .ap-input{padding-right:42px}
    .ap-pw-toggle{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#737373;padding:6px;display:flex;align-items:center;justify-content:center;border-radius:6px}
    .ap-pw-toggle:hover{color:#0a0a0a;background:#f5f5f5}
    body.dark .ap-pw-toggle:hover{color:#fafafa;background:#222}
    .ap-pw-toggle svg{width:18px;height:18px}
    .ap-inline{display:flex;justify-content:space-between;align-items:center;margin:4px 0 18px;flex-wrap:wrap;gap:10px}
    .ap-chk{display:flex;align-items:center;gap:8px;font-size:13px;color:#525252;cursor:pointer}
    body.dark .ap-chk{color:#a3a3a3}
    .ap-chk input[type=checkbox]{width:15px;height:15px;accent-color:var(--ap-accent,#0a0a0a);cursor:pointer}
    .ap-link{font-size:13px;color:#525252;text-decoration:none}
    .ap-link:hover{color:#0a0a0a;text-decoration:underline;text-underline-offset:2px}
    body.dark .ap-link{color:#a3a3a3}
    body.dark .ap-link:hover{color:#fafafa}
    .ap-btn{width:100%;padding:13px;border:none;border-radius:8px;font-size:14.5px;font-weight:600;cursor:pointer;color:#fff;background:var(--ap-accent,#0a0a0a);transition:filter .15s,transform .05s;font-family:inherit;letter-spacing:-0.005em}
    .ap-btn:hover:not(:disabled){filter:brightness(1.15)}
    .ap-btn:active:not(:disabled){transform:scale(.99)}
    .ap-btn:disabled{opacity:.55;cursor:not-allowed}
    .ap-err{color:#b91c1c;font-size:13px;margin-bottom:14px;display:none;background:#fef2f2;border:1px solid #fee2e2;border-radius:8px;padding:10px 12px;line-height:1.4}
    body.dark .ap-err{background:rgba(239,68,68,0.08);border-color:rgba(239,68,68,0.2)}
    .ap-sep{display:flex;align-items:center;gap:12px;margin:20px 0;color:#a3a3a3;font-size:12px}
    .ap-sep::before,.ap-sep::after{content:"";flex:1;height:1px;background:#e5e5e5}
    body.dark .ap-sep::before,body.dark .ap-sep::after{background:#2a2a2a}
    .ap-alt{text-align:center;margin:0;font-size:14px;color:#525252}
    .ap-alt a{color:inherit;text-decoration:none}
    .ap-alt a strong{color:#0a0a0a;font-weight:600}
    .ap-alt-sub{font-size:13px;margin-top:10px;color:#a3a3a3}
    body.dark .ap-alt{color:#a3a3a3}
    body.dark .ap-alt a strong{color:#fafafa}
    .ap-success{text-align:center;padding:20px 0}
    .ap-success-dot{width:48px;height:48px;border-radius:50%;background:#d1fae5;color:#065f46;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;font-size:22px;font-weight:600}
    .ap-success h3{font-size:20px;font-weight:600;margin:0 0 8px;letter-spacing:-0.015em}
    .ap-success p{color:#6b6b6b;font-size:14px;margin:0 0 16px;line-height:1.55}
    @media(max-width:767px){
        .ap-page{padding:0;align-items:stretch}
        .ap-card{flex-direction:column;max-width:100%;max-height:none;min-height:100vh;min-height:100dvh;border-radius:0;box-shadow:none}
        .ap-brand{flex:0 0 auto;padding:24px 22px 20px}
        .ap-brand::before{display:none}
        .ap-brand-logo,.ap-brand-initial{width:36px;height:36px;font-size:16px;border-radius:8px;margin-bottom:14px}
        .ap-brand h1{font-size:20px;margin-bottom:4px}
        .ap-brand-sub{font-size:13px;margin-bottom:0}
        .ap-feats,.ap-brand-foot{display:none}
        .ap-main{padding:26px 22px 36px;overflow:visible}
        .ap-header h2{font-size:20px}
    }
    @media(min-width:768px) and (max-width:900px){.ap-card{max-width:720px}.ap-brand{padding:34px 28px}.ap-main{padding:36px 32px}}
    `;
    document.head.appendChild(s);
}

function renderShell(brand, title, subtitle, bodyHtml, footerHtml) {
    const color = brand?.primary_color || '#0a0a0a';
    const name = brand?.name || 'glulando';
    const logo = brand?.logo_url || '';
    const initial = (name.charAt(0) || 'G').toUpperCase();
    const brandHtml = logo
        ? `<img class="ap-brand-logo" src="${esc(logo)}" alt="">`
        : `<div class="ap-brand-initial">${esc(initial)}</div>`;
    return `
    <div class="ap-page">
        <div class="ap-card">
            <aside class="ap-brand">
                <div>
                    ${brandHtml}
                    <h1>${esc(name)}</h1>
                    <p class="ap-brand-sub">Deine Community fu\u0308r Lernen, Austausch und Wachstum.</p>
                    <ul class="ap-feats">
                        <li class="ap-feat"><span class="ap-feat-dot"></span>Kurse, Webinare und Community-Feed</li>
                        <li class="ap-feat"><span class="ap-feat-dot"></span>Perso\u0308nliche Empfehlungen</li>
                        <li class="ap-feat"><span class="ap-feat-dot"></span>Mobile-first \u2014 u\u0308berall verfu\u0308gbar</li>
                    </ul>
                </div>
                <div class="ap-brand-foot">Sicher &middot; DSGVO-konform</div>
            </aside>
            <main class="ap-main" style="--ap-accent:${esc(color)}">
                <div class="ap-header">
                    <h2>${esc(title)}</h2>
                    <p>${esc(subtitle)}</p>
                </div>
                ${bodyHtml}
                ${footerHtml || ''}
            </main>
        </div>
    </div>`;
}

const eyeIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const eyeOffIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

function bindPwToggle(inputId, toggleId) {
    const tog = document.getElementById(toggleId);
    const inp = document.getElementById(inputId);
    if (!tog || !inp) return;
    tog.addEventListener('click', () => {
        const isPw = inp.type === 'password';
        inp.type = isPw ? 'text' : 'password';
        tog.innerHTML = isPw ? eyeOffIcon : eyeIcon;
    });
}

// ═══ PageLogin ═══
window.PageLogin = async function(_, el) {
    injectStyles();
    const brand = await loadBrand();
    const body = `
    <form id="ap-login-form" autocomplete="on" novalidate>
        <div class="ap-err" id="ap-err"></div>
        <div class="ap-field">
            <label class="ap-label" for="ap-email">E-Mail</label>
            <input class="ap-input" type="email" id="ap-email" name="email" autocomplete="username" inputmode="email" placeholder="deine@email.de" required autofocus>
        </div>
        <div class="ap-field">
            <label class="ap-label" for="ap-pw">Passwort</label>
            <div class="ap-pw-wrap">
                <input class="ap-input" type="password" id="ap-pw" name="password" autocomplete="current-password" placeholder="Dein Passwort" required>
                <button type="button" class="ap-pw-toggle" id="ap-pw-toggle" aria-label="Passwort anzeigen">${eyeIcon}</button>
            </div>
        </div>
        <div class="ap-inline">
            <label class="ap-chk"><input type="checkbox" id="ap-remember"><span>Angemeldet bleiben</span></label>
            <a href="/forgot-password" data-link class="ap-link">Passwort vergessen?</a>
        </div>
        <button class="ap-btn" type="submit">Anmelden</button>
    </form>`;
    const footer = `
    <div class="ap-sep">oder</div>
    <p class="ap-alt"><a href="/register" data-link>Noch kein Konto? <strong>Registrieren</strong></a></p>
    <p class="ap-alt ap-alt-sub"><a href="/guest" data-link>Erstmal nur umschauen</a></p>`;
    el.innerHTML = renderShell(brand, 'Willkommen zuru\u0308ck', 'Melde dich an, um fortzufahren.', body, footer);

    bindPwToggle('ap-pw', 'ap-pw-toggle');
    const form = document.getElementById('ap-login-form');
    const errEl = document.getElementById('ap-err');
    const showErr = m => { errEl.textContent = m; errEl.style.display = 'block'; };

    form.addEventListener('submit', async e => {
        e.preventDefault();
        errEl.style.display = 'none';
        const email = document.getElementById('ap-email').value.trim();
        const pw = document.getElementById('ap-pw').value;
        const remember = document.getElementById('ap-remember').checked;
        if (!email || !pw) { showErr('Bitte E-Mail und Passwort eingeben'); return; }
        const btn = form.querySelector('button[type=submit]');
        btn.disabled = true; btn.textContent = 'Wird angemeldet\u2026';
        const ok = await Auth.login(email, pw, remember);
        if (ok) { try { Toast.success('Willkommen!'); } catch(e){} Router.navigate(Router.homeForRole()); }
        else { btn.disabled = false; btn.textContent = 'Anmelden'; }
    });
};

// ═══ PageRegister ═══ (schlank - vollstaendige Reg laeuft u\u0308ber Reg-Gate)
window.PageRegister = async function(_, el) {
    injectStyles();
    const brand = await loadBrand();
    const body = `
    <form id="ap-reg-form" autocomplete="on" novalidate>
        <div class="ap-err" id="ap-err"></div>
        <div style="display:flex;gap:10px">
            <div class="ap-field" style="flex:1">
                <label class="ap-label" for="ap-first">Vorname</label>
                <input class="ap-input" id="ap-first" autocomplete="given-name" placeholder="Max" required>
            </div>
            <div class="ap-field" style="flex:1">
                <label class="ap-label" for="ap-last">Nachname</label>
                <input class="ap-input" id="ap-last" autocomplete="family-name" placeholder="Mustermann" required>
            </div>
        </div>
        <div class="ap-field">
            <label class="ap-label" for="ap-email">E-Mail</label>
            <input class="ap-input" type="email" id="ap-email" autocomplete="email" inputmode="email" placeholder="deine@email.de" required>
        </div>
        <div class="ap-field">
            <label class="ap-label" for="ap-pw">Passwort</label>
            <div class="ap-pw-wrap">
                <input class="ap-input" type="password" id="ap-pw" autocomplete="new-password" minlength="8" placeholder="Mind. 8 Zeichen" required>
                <button type="button" class="ap-pw-toggle" id="ap-pw-toggle" aria-label="Passwort anzeigen">${eyeIcon}</button>
            </div>
        </div>
        <label class="ap-chk" style="margin:4px 0 16px"><input type="checkbox" id="ap-tos" required><span>Ich akzeptiere die <a href="/legal/tos" target="_blank" class="ap-link" style="text-decoration:underline">AGB</a> und <a href="/legal/privacy" target="_blank" class="ap-link" style="text-decoration:underline">Datenschutzerkla\u0308rung</a></span></label>
        <button class="ap-btn" type="submit">Konto erstellen</button>
    </form>`;
    const footer = `<p class="ap-alt" style="margin-top:18px"><a href="/login" data-link>Bereits ein Konto? <strong>Anmelden</strong></a></p>`;
    el.innerHTML = renderShell(brand, 'Konto erstellen', 'Starte in weniger als einer Minute.', body, footer);

    bindPwToggle('ap-pw', 'ap-pw-toggle');
    const form = document.getElementById('ap-reg-form');
    const errEl = document.getElementById('ap-err');
    const showErr = m => { errEl.textContent = m; errEl.style.display = 'block'; };

    form.addEventListener('submit', async e => {
        e.preventDefault();
        errEl.style.display = 'none';
        const first = document.getElementById('ap-first').value.trim();
        const last = document.getElementById('ap-last').value.trim();
        const email = document.getElementById('ap-email').value.trim();
        const pw = document.getElementById('ap-pw').value;
        const tos = document.getElementById('ap-tos').checked;
        if (!first || !last || !email || !pw) { showErr('Bitte alle Felder ausfu\u0308llen'); return; }
        if (pw.length < 8) { showErr('Passwort: mindestens 8 Zeichen'); return; }
        if (!tos) { showErr('Bitte AGB und Datenschutz akzeptieren'); return; }
        const btn = form.querySelector('button[type=submit]');
        btn.disabled = true; btn.textContent = 'Wird erstellt\u2026';
        const ok = await Auth.register({ first_name: first, last_name: last, email, password: pw, tos_accepted: true });
        if (ok) { try { Toast.success('Konto erstellt!'); } catch(e){} Router.navigate(Router.homeForRole()); }
        else { btn.disabled = false; btn.textContent = 'Konto erstellen'; }
    });
};

// ═══ PageForgotPassword ═══
window.PageForgotPassword = async function(_, el) {
    injectStyles();
    const brand = await loadBrand();
    const body = `
    <form id="ap-fp-form" novalidate>
        <div class="ap-err" id="ap-err"></div>
        <div class="ap-field">
            <label class="ap-label" for="ap-email">E-Mail</label>
            <input class="ap-input" type="email" id="ap-email" autocomplete="username" inputmode="email" placeholder="deine@email.de" required autofocus>
        </div>
        <button class="ap-btn" type="submit">Link zum Zuru\u0308cksetzen senden</button>
    </form>
    <div class="ap-success" id="ap-success" style="display:none">
        <div class="ap-success-dot">\u2713</div>
        <h3>E-Mail gesendet</h3>
        <p>Falls ein Konto mit dieser E-Mail existiert, erha\u0308ltst du in Ku\u0308rze einen Link zum Zuru\u0308cksetzen.<br>Pru\u0308fe auch deinen Spam-Ordner.</p>
    </div>`;
    const footer = `<p class="ap-alt" style="margin-top:18px"><a href="/login" data-link>\u2190 Zuru\u0308ck zum Login</a></p>`;
    el.innerHTML = renderShell(brand, 'Passwort vergessen?', 'Gib deine E-Mail ein \u2014 wir schicken dir einen Reset-Link.', body, footer);

    const form = document.getElementById('ap-fp-form');
    const errEl = document.getElementById('ap-err');
    form.addEventListener('submit', async e => {
        e.preventDefault();
        errEl.style.display = 'none';
        const email = document.getElementById('ap-email').value.trim();
        if (!email) { errEl.textContent = 'Bitte E-Mail eingeben'; errEl.style.display = 'block'; return; }
        const btn = form.querySelector('button[type=submit]');
        btn.disabled = true; btn.textContent = 'Wird gesendet\u2026';
        try {
            const res = await fetch(API.base + '/auth/forgot-password', {
                method: 'POST', headers: {'Content-Type':'application/json'},
                body: JSON.stringify({ email })
            });
            const d = await res.json();
            if (res.status === 429) {
                errEl.textContent = d.message || 'Zu viele Anfragen. Bitte spa\u0308ter erneut versuchen.';
                errEl.style.display = 'block';
                btn.disabled = false; btn.textContent = 'Link zum Zuru\u0308cksetzen senden';
                return;
            }
        } catch(e) {}
        form.style.display = 'none';
        document.getElementById('ap-success').style.display = 'block';
    });
};

// ═══ PageResetPassword ═══
window.PageResetPassword = async function(_, el) {
    injectStyles();
    const brand = await loadBrand();
    const params = new URLSearchParams(location.search);
    const token = params.get('token'), email = params.get('email');

    if (!token || !email) {
        const body = `<p style="color:#525252;font-size:14px;line-height:1.6;margin-bottom:18px">Dieser Link ist ungu\u0308ltig oder abgelaufen.</p>
            <a href="/forgot-password" data-link class="ap-btn" style="display:inline-block;text-align:center;text-decoration:none;box-sizing:border-box">Neuen Link anfordern</a>`;
        el.innerHTML = renderShell(brand, 'Link ungu\u0308ltig', 'Der Reset-Link ist nicht mehr gu\u0308ltig.', body, '');
        return;
    }

    const body = `
    <form id="ap-rp-form" novalidate>
        <div class="ap-err" id="ap-err"></div>
        <p style="font-size:13px;color:#6b6b6b;margin:0 0 14px">Neues Passwort fu\u0308r <strong style="color:#0a0a0a">${esc(email)}</strong></p>
        <div class="ap-field">
            <label class="ap-label" for="ap-pw">Neues Passwort</label>
            <div class="ap-pw-wrap">
                <input class="ap-input" type="password" id="ap-pw" autocomplete="new-password" minlength="8" placeholder="Mind. 8 Zeichen" required>
                <button type="button" class="ap-pw-toggle" id="ap-pw-toggle" aria-label="Passwort anzeigen">${eyeIcon}</button>
            </div>
        </div>
        <div class="ap-field">
            <label class="ap-label" for="ap-pw2">Passwort besta\u0308tigen</label>
            <input class="ap-input" type="password" id="ap-pw2" autocomplete="new-password" minlength="8" placeholder="Nochmal eingeben" required>
        </div>
        <button class="ap-btn" type="submit">Passwort speichern</button>
    </form>
    <div class="ap-success" id="ap-success" style="display:none">
        <div class="ap-success-dot">\u2713</div>
        <h3>Passwort gea\u0308ndert</h3>
        <p>Dein Passwort wurde erfolgreich zuru\u0308ckgesetzt.</p>
        <a href="/login" data-link class="ap-btn" style="display:inline-block;text-decoration:none;box-sizing:border-box;max-width:240px">Jetzt anmelden</a>
    </div>`;
    el.innerHTML = renderShell(brand, 'Neues Passwort wa\u0308hlen', 'Wa\u0308hle ein sicheres Passwort mit mindestens 8 Zeichen.', body, '');

    bindPwToggle('ap-pw', 'ap-pw-toggle');
    const form = document.getElementById('ap-rp-form');
    const errEl = document.getElementById('ap-err');
    form.addEventListener('submit', async e => {
        e.preventDefault();
        errEl.style.display = 'none';
        const pw = document.getElementById('ap-pw').value, pw2 = document.getElementById('ap-pw2').value;
        if (pw !== pw2) { errEl.textContent = 'Passwo\u0308rter stimmen nicht u\u0308berein'; errEl.style.display = 'block'; return; }
        if (pw.length < 8) { errEl.textContent = 'Passwort: mindestens 8 Zeichen'; errEl.style.display = 'block'; return; }
        const btn = form.querySelector('button[type=submit]');
        btn.disabled = true; btn.textContent = 'Wird gespeichert\u2026';
        try {
            const res = await fetch(API.base + '/auth/reset-password', {
                method: 'POST', headers: {'Content-Type':'application/json'},
                body: JSON.stringify({ token, email, password: pw, password_confirmation: pw2 })
            });
            const d = await res.json();
            if (!res.ok) {
                errEl.textContent = d.message || 'Fehler beim Zuru\u0308cksetzen';
                errEl.style.display = 'block';
                btn.disabled = false; btn.textContent = 'Passwort speichern';
                return;
            }
            form.style.display = 'none';
            document.getElementById('ap-success').style.display = 'block';
        } catch(e) {
            errEl.textContent = 'Netzwerkfehler \u2014 bitte erneut versuchen';
            errEl.style.display = 'block';
            btn.disabled = false; btn.textContent = 'Passwort speichern';
        }
    });
};

// Re-Register Routes mit den neuen Handlern
Router.add('/login', window.PageLogin, { auth: false });
Router.add('/register', window.PageRegister, { auth: false });
Router.add('/forgot-password', window.PageForgotPassword, { auth: false });
Router.add('/reset-password', window.PageResetPassword, { auth: false });

// Wenn User aktuell auf einer Auth-Seite ist -> sofort neu rendern mit neuem Design
const authPaths = ['/login', '/register', '/forgot-password', '/reset-password'];
if (authPaths.includes(location.pathname)) {
    setTimeout(() => { try { Router.resolve(); } catch(e){} }, 0);
}
})();
