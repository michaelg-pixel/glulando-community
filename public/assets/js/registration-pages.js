/**
 * glulando SPA — Registration Pages v1.1
 * v1.1: URL-Parameter email/name/redirect für Landing-Page-Flow
 * Admin-Signup (Subdomain + Plan + TOS) + Member-Register (Community-Branding)
 */

// ═══════════════════════════════════════════════════
// ADMIN SIGNUP — /signup
// ═══════════════════════════════════════════════════
async function PageAdminSignup(_, el) {
    const plans = [
        { id: 'starter', name: 'Starter', price: '€49/M', priceLifetime: '€499', features: ['Community Feed','KI-Coach','1 Kurs','10 Members'], color: '#3B82F6' },
        { id: 'professional', name: 'Professional', price: '€99/M', priceLifetime: '€999', features: ['Alles aus Starter','+3 Add-Ons','Unbegr. Kurse','100 Members'], color: '#8B5CF6', popular: true },
        { id: 'enterprise', name: 'Enterprise', price: '€199/M', priceLifetime: '€1.999', features: ['Alles unlimitiert','White-Label','Custom Domain','Priority Support'], color: '#F59E0B' },
    ];
    let selectedPlan = 'professional';
    let subdomainValid = null;
    let subdomainTimer = null;

    el.innerHTML = `
    <div class="auth-page" style="max-width:720px;margin:0 auto;padding:24px 16px;">
        <div class="auth-card" style="max-width:100%;padding:32px 24px;">
            <div class="logo"><span>glu</span>lando</div>
            <h1 style="font-size:24px;margin-bottom:4px;">Erstelle deine Community</h1>
            <p class="text-muted" style="margin-bottom:28px;">Starte in unter 2 Minuten dein eigenes KI-Business-Ecosystem</p>
            <div class="signup-steps" style="display:flex;gap:4px;margin-bottom:28px;">
                <div class="step-dot active" style="flex:1;height:4px;border-radius:2px;background:var(--primary);"></div>
                <div class="step-dot" id="step2-dot" style="flex:1;height:4px;border-radius:2px;background:var(--border);"></div>
                <div class="step-dot" id="step3-dot" style="flex:1;height:4px;border-radius:2px;background:var(--border);"></div>
            </div>
            <div id="signup-step1">
                <h2 style="font-size:18px;margin-bottom:16px;">1. Deine Daten</h2>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Vorname *</label>
                        <input class="form-input" id="su-first" required placeholder="Max" autocomplete="given-name"></div>
                    <div class="form-group"><label class="form-label">Nachname *</label>
                        <input class="form-input" id="su-last" required placeholder="Mustermann" autocomplete="family-name"></div>
                </div>
                <div class="form-group"><label class="form-label">E-Mail *</label>
                    <input class="form-input" type="email" id="su-email" required placeholder="deine@email.de" autocomplete="email"></div>
                <div class="form-group"><label class="form-label">Passwort *</label>
                    <input class="form-input" type="password" id="su-pw" required minlength="8" placeholder="Mind. 8 Zeichen" autocomplete="new-password"></div>
                <button class="btn btn-primary btn-block btn-lg" id="step1-next">Weiter →</button>
            </div>
            <div id="signup-step2" class="hidden">
                <h2 style="font-size:18px;margin-bottom:16px;">2. Deine Community</h2>
                <div class="form-group"><label class="form-label">Community-Name *</label>
                    <input class="form-input" id="su-name" placeholder="z.B. Fitness Academy"></div>
                <div class="form-group"><label class="form-label">Subdomain *</label>
                    <div style="display:flex;align-items:center;border:1px solid var(--border);border-radius:8px;overflow:hidden;">
                        <input style="border:none;flex:1;padding:10px 12px;font-size:15px;outline:none;background:transparent;color:var(--text-primary);" id="su-subdomain" placeholder="dein-name" autocomplete="off">
                        <span style="padding:10px 12px;background:var(--bg-secondary);color:var(--text-muted);font-size:14px;white-space:nowrap;">.glulando.de</span>
                    </div>
                    <div id="subdomain-feedback" class="form-hint"></div>
                </div>
                <div class="form-group"><label class="form-label">Nische</label>
                    <select class="form-select" id="su-niche">
                        <option value="">Waehle deine Nische...</option>
                        <option value="fitness">Fitness & Gesundheit</option>
                        <option value="business">Online Marketing & Business</option>
                        <option value="coaching">Coaching & Beratung</option>
                        <option value="education">Bildung & Kurse</option>
                        <option value="finance">Finanzen & Investieren</option>
                        <option value="creative">Kreativ & Design</option>
                        <option value="tech">Technologie & IT</option>
                        <option value="other">Sonstiges</option>
                    </select></div>
                <div class="flex gap-2">
                    <button class="btn btn-secondary" id="step2-back" style="flex:1;">← Zurueck</button>
                    <button class="btn btn-primary" id="step2-next" style="flex:2;">Weiter →</button>
                </div>
            </div>
            <div id="signup-step3" class="hidden">
                <h2 style="font-size:18px;margin-bottom:16px;">3. Plan waehlen</h2>
                <div id="plan-cards" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:20px;">
                    ${plans.map(p => `
                    <div class="card plan-card ${p.id === selectedPlan ? 'selected' : ''}" data-plan="${p.id}" style="cursor:pointer;border:2px solid ${p.id === selectedPlan ? p.color : 'var(--border)'};position:relative;transition:all .2s;">
                        ${p.popular ? '<div style="position:absolute;top:-10px;left:50%;transform:translateX(-50%);background:#8B5CF6;color:#fff;font-size:11px;padding:2px 10px;border-radius:10px;font-weight:600;">BELIEBT</div>' : ''}
                        <div class="card-body" style="padding:16px;text-align:center;">
                            <h4 style="margin-bottom:4px;">${p.name}</h4>
                            <div style="font-size:20px;font-weight:700;color:${p.color};margin-bottom:8px;">${p.price}</div>
                            <div class="text-sm text-muted" style="margin-bottom:12px;">oder ${p.priceLifetime} lifetime</div>
                            <ul style="text-align:left;font-size:13px;list-style:none;padding:0;margin:0;">
                                ${p.features.map(f => `<li style="padding:2px 0;">✓ ${f}</li>`).join('')}
                            </ul>
                        </div>
                    </div>`).join('')}
                </div>
                <div class="form-group" style="background:var(--bg-secondary);border-radius:8px;padding:16px;">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:14px;">
                        <input type="checkbox" id="su-tos" style="width:18px;height:18px;margin-top:2px;accent-color:#1E40AF;">
                        <span>Ich akzeptiere die <a href="/legal/tos" target="_blank" style="color:var(--primary);">AGB</a> und <a href="/legal/privacy" target="_blank" style="color:var(--primary);">Datenschutzerklaerung</a> von glulando. *</span>
                    </label>
                </div>
                <div class="form-group">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:14px;">
                        <input type="checkbox" id="su-newsletter" style="width:18px;height:18px;margin-top:2px;accent-color:#1E40AF;" checked>
                        <span>Tipps & Updates per E-Mail erhalten (jederzeit abbestellbar)</span>
                    </label>
                </div>
                <div class="flex gap-2">
                    <button class="btn btn-secondary" id="step3-back" style="flex:1;">← Zurueck</button>
                    <button class="btn btn-primary btn-lg" id="submit-signup" style="flex:2;">🚀 Community erstellen</button>
                </div>
            </div>
            <p style="text-align:center;margin-top:20px;"><a href="/login" data-link>Bereits ein Konto? Anmelden</a></p>
        </div>
    </div>`;

    const subInput = document.getElementById('su-subdomain');
    const nameInput = document.getElementById('su-name');
    const feedback = document.getElementById('subdomain-feedback');

    nameInput.addEventListener('input', () => {
        if (!subInput.dataset.manual) {
            subInput.value = nameInput.value.toLowerCase()
                .replace(/[äÄ]/g,'ae').replace(/[öÖ]/g,'oe').replace(/[üÜ]/g,'ue').replace(/ß/g,'ss')
                .replace(/[^a-z0-9-]/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
            checkSubdomain();
        }
    });
    subInput.addEventListener('input', () => {
        subInput.dataset.manual = '1';
        subInput.value = subInput.value.toLowerCase().replace(/[^a-z0-9-]/g, '-').replace(/-+/g, '-');
        checkSubdomain();
    });

    function checkSubdomain() {
        clearTimeout(subdomainTimer);
        const val = subInput.value.trim();
        if (val.length < 3) { feedback.innerHTML = '<span style="color:var(--text-muted);">Mind. 3 Zeichen</span>'; subdomainValid = false; return; }
        if (val.length > 30) { feedback.innerHTML = '<span style="color:#EF4444;">Max. 30 Zeichen</span>'; subdomainValid = false; return; }
        const reserved = ['www','api','app','admin','mail','ftp','bridge','community','platform','test','demo','staging'];
        if (reserved.includes(val)) { feedback.innerHTML = '<span style="color:#EF4444;">❌ Reserviert</span>'; subdomainValid = false; return; }
        feedback.innerHTML = '<span style="color:var(--text-muted);">Pruefe...</span>';
        subdomainTimer = setTimeout(async () => {
            try {
                const res = await fetch(API.base + '/auth/check-subdomain?subdomain=' + encodeURIComponent(val));
                const data = await res.json();
                if (data?.data?.available) { feedback.innerHTML = '<span style="color:#22C55E;">✓ ' + H.esc(val) + '.glulando.de ist verfuegbar!</span>'; subdomainValid = true; }
                else { feedback.innerHTML = '<span style="color:#EF4444;">❌ Bereits vergeben</span>'; subdomainValid = false; }
            } catch { feedback.innerHTML = '<span style="color:var(--text-muted);">Offline-Check nicht moeglich</span>'; subdomainValid = true; }
        }, 400);
    }

    document.getElementById('plan-cards').addEventListener('click', (e) => {
        const card = e.target.closest('.plan-card');
        if (!card) return;
        selectedPlan = card.dataset.plan;
        document.querySelectorAll('.plan-card').forEach(c => {
            const p = plans.find(x => x.id === c.dataset.plan);
            c.style.borderColor = c.dataset.plan === selectedPlan ? p.color : 'var(--border)';
            c.classList.toggle('selected', c.dataset.plan === selectedPlan);
        });
    });

    const show = (step) => {
        document.getElementById('signup-step1').classList.toggle('hidden', step !== 1);
        document.getElementById('signup-step2').classList.toggle('hidden', step !== 2);
        document.getElementById('signup-step3').classList.toggle('hidden', step !== 3);
        document.getElementById('step2-dot').style.background = step >= 2 ? 'var(--primary)' : 'var(--border)';
        document.getElementById('step3-dot').style.background = step >= 3 ? 'var(--primary)' : 'var(--border)';
    };

    document.getElementById('step1-next').addEventListener('click', () => {
        const first = document.getElementById('su-first').value.trim();
        const email = document.getElementById('su-email').value.trim();
        const pw = document.getElementById('su-pw').value;
        if (!first || !email || !pw) { Toast.error('Bitte alle Pflichtfelder ausfuellen'); return; }
        if (pw.length < 8) { Toast.error('Passwort: mind. 8 Zeichen'); return; }
        if (!email.includes('@')) { Toast.error('Ungueltige E-Mail'); return; }
        show(2);
    });
    document.getElementById('step2-back').addEventListener('click', () => show(1));
    document.getElementById('step2-next').addEventListener('click', () => {
        if (!document.getElementById('su-name').value.trim()) { Toast.error('Community-Name erforderlich'); return; }
        if (!subdomainValid) { Toast.error('Bitte eine gueltige Subdomain waehlen'); return; }
        show(3);
    });
    document.getElementById('step3-back').addEventListener('click', () => show(2));

    document.getElementById('submit-signup').addEventListener('click', async () => {
        if (!document.getElementById('su-tos').checked) { Toast.error('Bitte AGB akzeptieren'); return; }
        const btn = document.getElementById('submit-signup');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';

        const payload = {
            first_name: document.getElementById('su-first').value.trim(),
            last_name: document.getElementById('su-last').value.trim(),
            email: document.getElementById('su-email').value.trim(),
            password: document.getElementById('su-pw').value,
            community_name: document.getElementById('su-name').value.trim(),
            subdomain: document.getElementById('su-subdomain').value.trim(),
            niche: document.getElementById('su-niche').value,
            plan: selectedPlan,
            tos_accepted: true,
            newsletter: document.getElementById('su-newsletter').checked,
        };

        try {
            const res = await fetch(API.base + '/auth/signup-admin', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                credentials: 'include', body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok) { Toast.error(data.message || 'Fehler'); btn.disabled = false; btn.innerHTML = '🚀 Community erstellen'; return; }

            State.token = data.data.access_token;
            State.user = data.data.user;
            localStorage.setItem('gl_token', State.token);
            if (data.data.refresh_token) localStorage.setItem('gl_refresh', data.data.refresh_token);
            try { if (window.PasswordCredential) await navigator.credentials.store(new PasswordCredential({ id: payload.email, password: payload.password })); } catch {}

            Toast.success('Community erstellt! Willkommen 🎉');
            const subdomain = data.data.subdomain || payload.subdomain;
            setTimeout(() => { window.location.href = 'https://' + subdomain + '.glulando.de/admin'; }, 1500);
        } catch { Toast.error('Netzwerkfehler'); btn.disabled = false; btn.innerHTML = '🚀 Community erstellen'; }
    });
}

// ═══════════════════════════════════════════════════
// MEMBER REGISTER v1.1 — /register
// Neu: URL-Parameter email/name/redirect für Landing-Page → Webinar/Kurs Flow
// ═══════════════════════════════════════════════════
async function PageRegisterV2(_, el) {
    // URL-Parameter auslesen (vom Landing-Page Opt-in mitgegeben)
    const urlParams  = new URLSearchParams(location.search);
    const prefillEmail   = urlParams.get('email') || '';
    const prefillName    = urlParams.get('name')  || '';
    const redirectAfter  = urlParams.get('redirect') || ''; // z.B. /webinars/5

    const host = location.hostname;
    const subdomain = host.split('.')[0];
    const isSubdomain = host.includes('.glulando.de') && subdomain !== 'www' && subdomain !== 'app';

    let brandName = 'glulando';
    let brandColor = '#1E40AF';
    if (isSubdomain) {
        try {
            const info = await fetch(API.base + '/platform/info');
            const d = await info.json();
            if (d?.data) { brandName = d.data.webapp_name || brandName; brandColor = d.data.primary_color || brandColor; }
        } catch {}
    }

    // Kontext-Banner wenn von Landing Page kommend
    const contextBanner = redirectAfter ? `
    <div style="background:${brandColor}15;border:1px solid ${brandColor}33;border-radius:8px;padding:12px 16px;margin-bottom:20px;display:flex;align-items:center;gap:10px;">
        <span style="font-size:20px;">${redirectAfter.includes('webinars') ? '🎥' : redirectAfter.includes('courses') ? '📚' : '🚀'}</span>
        <div>
            <div style="font-size:13px;font-weight:600;color:${brandColor};">Fast geschafft!</div>
            <div style="font-size:12px;color:var(--text-muted);">Erstelle jetzt kostenlos ein Konto um ${redirectAfter.includes('webinars') ? 'am Webinar teilzunehmen' : redirectAfter.includes('courses') ? 'den Kurs zu starten' : 'loszulegen'}.</div>
        </div>
    </div>` : '';

    el.innerHTML = `
    <div class="auth-page">
        <div class="auth-card">
            <div class="logo"><span>glu</span>lando</div>
            ${isSubdomain ? `<div style="text-align:center;margin-bottom:16px;"><span class="badge badge-info" style="font-size:13px;">Community: ${H.esc(brandName)}</span></div>` : ''}
            <h1 style="font-size:22px;">Konto erstellen</h1>
            <p class="text-muted" style="margin-bottom:${redirectAfter ? '16px' : '24px'};">Werde Teil der Community und starte sofort.</p>
            ${contextBanner}
            <form id="register-form-v2" action="/register" method="post">
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Vorname *</label>
                        <input class="form-input" name="first_name" id="reg-first" required placeholder="Max" autocomplete="given-name" value="${H.esc(prefillName.split(' ')[0] || '')}"></div>
                    <div class="form-group"><label class="form-label">Nachname *</label>
                        <input class="form-input" name="last_name" id="reg-last" required placeholder="Mustermann" autocomplete="family-name" value="${H.esc(prefillName.split(' ').slice(1).join(' ') || '')}"></div>
                </div>
                <div class="form-group"><label class="form-label">E-Mail *</label>
                    <input class="form-input" type="email" name="email" id="reg-email" required placeholder="deine@email.de" autocomplete="email" value="${H.esc(prefillEmail)}"></div>
                <div class="form-group"><label class="form-label">Passwort *</label>
                    <div style="position:relative;">
                        <input class="form-input" type="password" name="password" id="register-password" required minlength="8" placeholder="Mind. 8 Zeichen" style="padding-right:44px;" autocomplete="new-password">
                        <button type="button" id="toggle-register-pw" title="Passwort anzeigen" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;display:flex;align-items:center;">${icon('eye')}</button>
                    </div>
                </div>
                <div style="background:var(--bg-secondary);border-radius:8px;padding:14px;margin-bottom:16px;">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:14px;">
                        <input type="checkbox" name="tos" id="reg-tos" required style="width:18px;height:18px;margin-top:2px;accent-color:${brandColor};">
                        <span>Ich akzeptiere die <a href="/legal/tos" target="_blank" style="color:var(--primary);">AGB</a> und <a href="/legal/privacy" target="_blank" style="color:var(--primary);">Datenschutzerklaerung</a>. *</span>
                    </label>
                </div>
                <button class="btn btn-primary btn-block btn-lg" type="submit" style="background:${brandColor};">
                    ${redirectAfter.includes('webinars') ? '🎥 Registrieren & Webinar starten' : redirectAfter.includes('courses') ? '📚 Registrieren & Kurs starten' : 'Kostenlos registrieren'}
                </button>
            </form>
            <p style="text-align:center;margin-top:16px;"><a href="/login${redirectAfter ? '?redirect='+encodeURIComponent(redirectAfter) : ''}" data-link>Bereits ein Konto? Anmelden</a></p>
        </div>
    </div>`;

    if (prefillEmail) {
        // E-Mail ist vorausgefüllt → direkt Passwort-Feld fokussieren
        setTimeout(() => document.getElementById('register-password')?.focus(), 100);
    }

    setupPasswordToggle('register-password', 'toggle-register-pw');

    document.getElementById('register-form-v2').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!document.getElementById('reg-tos').checked) { Toast.error('Bitte AGB akzeptieren'); return; }
        const fd = new FormData(e.target);
        const btn = e.target.querySelector('button[type=submit]');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';
        const ok = await Auth.register(Object.fromEntries(fd));
        if (ok) {
            Toast.success('Willkommen! 🎉');
            // Nach Registrierung: zum Ziel navigieren oder Standard-Home
            if (redirectAfter) {
                Router.navigate(redirectAfter);
            } else {
                Router.navigate(Router.homeForRole());
            }
        } else {
            btn.disabled = false;
            btn.textContent = redirectAfter.includes('webinars') ? '🎥 Registrieren & Webinar starten' : 'Kostenlos registrieren';
        }
    });
}

// ═══════════════════════════════════════════════════
// ROUTES
// ═══════════════════════════════════════════════════
Router.add('/signup', PageAdminSignup, { auth: false });
Router.add('/register', PageRegisterV2, { auth: false });
