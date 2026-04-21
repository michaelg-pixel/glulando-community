/**
 * glulando SPA — Registration Pages v2.1
 * v2.1 (20260421): /register Route-Registrierung entfernt (Flash-Fix).
 *        PageRegisterV2 bleibt als Fallback-Funktion, wird aber von
 *        member-register-consent.js mit KI-Consent-Version ueberschrieben.
 * v2.0: Signup → Stripe Checkout Integration, PLANS aus superadmin-core.js,
 *        Billing-Typ (Monthly/Yearly/Lifetime), 10 Gratis-Credits Hinweis
 * Admin-Signup (3-Step) + Member-Register (Community-Branding)
 */

// ═══════════════════════════════════════════════════
// ADMIN SIGNUP — /signup
// ═══════════════════════════════════════════════════
async function PageAdminSignup(_, el) {
    // PLANS aus superadmin-core.js oder Fallback
    const plans = typeof PLANS !== 'undefined' ? PLANS : {
        starter: { label: 'Starter', monthly: 49, yearly: 490, lifetime: 499, credits_monthly: 100, member_limit: 50, launch_bonus: 500 },
        pro: { label: 'Professional', monthly: 99, yearly: 990, lifetime: 999, credits_monthly: 300, member_limit: 200, launch_bonus: 1500 },
        enterprise: { label: 'Enterprise', monthly: 199, yearly: 1990, lifetime: 1999, credits_monthly: 1000, member_limit: 999, launch_bonus: 5000 },
    };
    const planKeys = Object.keys(plans);
    const colors = { starter: '#3B82F6', pro: '#8B5CF6', enterprise: '#F59E0B' };

    let selectedPlan = 'pro';
    let billingType = 'monthly';
    let subdomainValid = null, subdomainTimer = null;

    el.innerHTML = `
    <div class="auth-page" style="max-width:720px;margin:0 auto;padding:24px 16px;">
        <div class="auth-card" style="max-width:100%;padding:32px 24px;">
            <div class="logo"><span>glu</span>lando</div>
            <h1 style="font-size:24px;margin-bottom:4px;">Erstelle deine Community</h1>
            <p class="text-muted" style="margin-bottom:24px;">Starte in unter 2 Minuten dein eigenes KI-Business-Ecosystem</p>
            <div style="display:flex;gap:4px;margin-bottom:24px;">
                <div id="dot1" style="flex:1;height:4px;border-radius:2px;background:var(--primary);"></div>
                <div id="dot2" style="flex:1;height:4px;border-radius:2px;background:var(--border);"></div>
                <div id="dot3" style="flex:1;height:4px;border-radius:2px;background:var(--border);"></div>
            </div>

            <!-- STEP 1: Daten -->
            <div id="step1">
                <h2 style="font-size:18px;margin-bottom:16px;">1. Deine Daten</h2>
                <div class="form-row"><div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="su-first" placeholder="Max" autocomplete="given-name"></div><div class="form-group"><label class="form-label">Nachname *</label><input class="form-input" id="su-last" placeholder="Mustermann" autocomplete="family-name"></div></div>
                <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="su-email" placeholder="deine@email.de" autocomplete="email"></div>
                <div class="form-group"><label class="form-label">Passwort *</label><input class="form-input" type="password" id="su-pw" minlength="8" placeholder="Mind. 8 Zeichen" autocomplete="new-password"></div>
                <div style="background:#F0FDF4;border:1px solid #BBF7D0;border-radius:8px;padding:10px 14px;margin-bottom:16px;font-size:13px;">💎 Du erhaeltst <strong>10 Gratis-Credits</strong> bei Registrierung — sofort nutzbar!</div>
                <button class="btn btn-primary btn-block btn-lg" id="s1-next">Weiter →</button>
            </div>

            <!-- STEP 2: Community -->
            <div id="step2" class="hidden">
                <h2 style="font-size:18px;margin-bottom:16px;">2. Deine Community</h2>
                <div class="form-group"><label class="form-label">Community-Name *</label><input class="form-input" id="su-name" placeholder="z.B. Fitness Academy"></div>
                <div class="form-group"><label class="form-label">Subdomain *</label>
                    <div style="display:flex;align-items:center;border:1px solid var(--border);border-radius:8px;overflow:hidden;">
                        <input style="border:none;flex:1;padding:10px 12px;font-size:15px;outline:none;background:transparent;color:var(--text-primary);" id="su-sub" placeholder="dein-name" autocomplete="off">
                        <span style="padding:10px 12px;background:var(--bg-secondary);color:var(--text-muted);font-size:14px;white-space:nowrap;">.glulando.de</span>
                    </div>
                    <div id="sub-fb" class="form-hint"></div>
                </div>
                <div class="form-group"><label class="form-label">Nische</label><select class="form-select" id="su-niche"><option value="">Waehle...</option><option value="fitness">Fitness & Gesundheit</option><option value="business">Online Marketing</option><option value="coaching">Coaching & Beratung</option><option value="education">Bildung & Kurse</option><option value="finance">Finanzen</option><option value="creative">Kreativ & Design</option><option value="tech">Technologie</option><option value="other">Sonstiges</option></select></div>
                <div class="flex gap-2"><button class="btn btn-secondary" id="s2-back" style="flex:1;">← Zurueck</button><button class="btn btn-primary" id="s2-next" style="flex:2;">Weiter →</button></div>
            </div>

            <!-- STEP 3: Plan + Bezahlung -->
            <div id="step3" class="hidden">
                <h2 style="font-size:18px;margin-bottom:12px;">3. Plan waehlen</h2>
                <div class="tabs mb-3" id="billing-tabs" style="justify-content:center;">
                    <button class="tab active" data-bt="monthly">Monatlich</button>
                    <button class="tab" data-bt="yearly">Jaehrlich <span class="badge badge-success" style="font-size:10px;margin-left:4px;">-17%</span></button>
                    <button class="tab" data-bt="lifetime">Lifetime</button>
                </div>
                <div id="plan-cards" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px;"></div>
                <div id="plan-info" style="background:var(--bg-secondary);border-radius:8px;padding:12px 16px;margin-bottom:16px;font-size:13px;"></div>
                <div style="background:var(--bg-secondary);border-radius:8px;padding:14px;margin-bottom:16px;">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:14px;">
                        <input type="checkbox" id="su-tos" style="width:18px;height:18px;margin-top:2px;accent-color:#1E40AF;">
                        <span>Ich akzeptiere die <a href="/legal/tos" target="_blank" style="color:var(--primary);">AGB</a> und <a href="/legal/privacy" target="_blank" style="color:var(--primary);">Datenschutzerklaerung</a>. *</span>
                    </label>
                </div>
                <div class="flex gap-2"><button class="btn btn-secondary" id="s3-back" style="flex:1;">←</button><button class="btn btn-primary btn-lg" id="su-submit" style="flex:2;">🚀 Registrieren & bezahlen</button></div>
            </div>
            <p style="text-align:center;margin-top:20px;"><a href="/login" data-link>Bereits ein Konto? Anmelden</a></p>
        </div>
    </div>`;

    // --- Subdomain check ---
    const subIn = document.getElementById('su-sub'), fb = document.getElementById('sub-fb');
    document.getElementById('su-name').addEventListener('input', () => {
        if (!subIn.dataset.manual) {
            subIn.value = document.getElementById('su-name').value.toLowerCase().replace(/[äÄ]/g,'ae').replace(/[öÖ]/g,'oe').replace(/[üÜ]/g,'ue').replace(/ß/g,'ss').replace(/[^a-z0-9-]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'');
            chkSub();
        }
    });
    subIn.addEventListener('input', () => { subIn.dataset.manual = '1'; subIn.value = subIn.value.toLowerCase().replace(/[^a-z0-9-]/g,'-').replace(/-+/g,'-'); chkSub(); });

    function chkSub() {
        clearTimeout(subdomainTimer);
        const v = subIn.value.trim();
        if (v.length < 3) { fb.innerHTML = '<span class="text-muted">Mind. 3 Zeichen</span>'; subdomainValid = false; return; }
        if (v.length > 30) { fb.innerHTML = '<span style="color:#EF4444;">Max. 30 Zeichen</span>'; subdomainValid = false; return; }
        const res = ['www','api','app','admin','mail','ftp','bridge','community','platform','test','demo','staging'];
        if (res.includes(v)) { fb.innerHTML = '<span style="color:#EF4444;">❌ Reserviert</span>'; subdomainValid = false; return; }
        fb.innerHTML = '<span class="text-muted">Pruefe...</span>';
        subdomainTimer = setTimeout(async () => {
            try {
                const r = await fetch(API.base + '/auth/check-subdomain?subdomain=' + encodeURIComponent(v));
                const d = await r.json();
                if (d?.data?.available) { fb.innerHTML = '<span style="color:#22C55E;">✓ ' + H.esc(v) + '.glulando.de verfuegbar!</span>'; subdomainValid = true; }
                else { fb.innerHTML = '<span style="color:#EF4444;">❌ Vergeben</span>'; subdomainValid = false; }
            } catch { subdomainValid = true; fb.innerHTML = '<span class="text-muted">Offline</span>'; }
        }, 400);
    }

    // --- Plan cards ---
    function renderPlans() {
        document.getElementById('plan-cards').innerHTML = planKeys.map(k => {
            const p = plans[k], sel = k === selectedPlan, c = colors[k] || '#3B82F6';
            const price = billingType === 'lifetime' ? '€' + p.lifetime : billingType === 'yearly' ? '€' + Math.round(p.yearly / 12) + '/Mo' : '€' + p.monthly + '/Mo';
            const sub = billingType === 'yearly' ? '€' + p.yearly + '/Jahr' : billingType === 'lifetime' ? 'Einmalzahlung' : '';
            return `<div class="card plan-card" data-plan="${k}" style="cursor:pointer;border:2px solid ${sel ? c : 'var(--border)'};transition:all .2s;${k==='pro'?'position:relative;':''}">
                ${k === 'pro' ? '<div style="position:absolute;top:-10px;left:50%;transform:translateX(-50%);background:#8B5CF6;color:#fff;font-size:11px;padding:2px 10px;border-radius:10px;font-weight:600;">BELIEBT</div>' : ''}
                <div style="padding:16px;text-align:center;">
                    <h4 style="margin-bottom:4px;">${p.label}</h4>
                    <div style="font-size:22px;font-weight:700;color:${c};margin-bottom:2px;">${price}</div>
                    ${sub ? `<div class="text-xs text-muted mb-2">${sub}</div>` : '<div style="height:18px;"></div>'}
                    <div class="text-sm" style="text-align:left;">
                        <div>💎 ${p.credits_monthly} Credits/Mo</div>
                        <div>👥 ${p.member_limit} Members</div>
                        <div>🚀 +${p.launch_bonus} Launch-Bonus</div>
                    </div>
                </div>
            </div>`;
        }).join('');
        updatePlanInfo();

        document.querySelectorAll('.plan-card').forEach(c => c.addEventListener('click', () => {
            selectedPlan = c.dataset.plan; renderPlans();
        }));
    }

    function updatePlanInfo() {
        const p = plans[selectedPlan]; if (!p) return;
        const price = billingType === 'lifetime' ? '€' + p.lifetime + ' einmalig' : billingType === 'yearly' ? '€' + p.yearly + '/Jahr' : '€' + p.monthly + '/Monat';
        document.getElementById('plan-info').innerHTML = `<strong>${p.label}</strong> — ${price} · 💎 ${p.credits_monthly} Credits/Mo · 🚀 +${p.launch_bonus} Launch-Bonus Credits`;
        document.getElementById('su-submit').innerHTML = billingType === 'lifetime' ? `🚀 Registrieren & €${p.lifetime} bezahlen` : `🚀 Registrieren & ${price} starten`;
    }

    // Billing tabs
    document.getElementById('billing-tabs').addEventListener('click', (e) => {
        if (!e.target.dataset.bt) return;
        document.querySelectorAll('#billing-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active'); billingType = e.target.dataset.bt; renderPlans();
    });
    renderPlans();

    // --- Navigation ---
    const show = (s) => {
        document.getElementById('step1').classList.toggle('hidden', s !== 1);
        document.getElementById('step2').classList.toggle('hidden', s !== 2);
        document.getElementById('step3').classList.toggle('hidden', s !== 3);
        document.getElementById('dot2').style.background = s >= 2 ? 'var(--primary)' : 'var(--border)';
        document.getElementById('dot3').style.background = s >= 3 ? 'var(--primary)' : 'var(--border)';
    };

    document.getElementById('s1-next').addEventListener('click', () => {
        const f = document.getElementById('su-first').value.trim(), e = document.getElementById('su-email').value.trim(), p = document.getElementById('su-pw').value;
        if (!f || !e || !p) { Toast.error('Pflichtfelder ausfuellen'); return; }
        if (p.length < 8) { Toast.error('Passwort: mind. 8 Zeichen'); return; }
        if (!e.includes('@')) { Toast.error('Ungueltige E-Mail'); return; }
        show(2);
    });
    document.getElementById('s2-back').addEventListener('click', () => show(1));
    document.getElementById('s2-next').addEventListener('click', () => {
        if (!document.getElementById('su-name').value.trim()) { Toast.error('Community-Name erforderlich'); return; }
        if (!subdomainValid) { Toast.error('Gueltige Subdomain waehlen'); return; }
        show(3);
    });
    document.getElementById('s3-back').addEventListener('click', () => show(2));

    // --- Submit: Create Account → Stripe Checkout ---
    document.getElementById('su-submit').addEventListener('click', async () => {
        if (!document.getElementById('su-tos').checked) { Toast.error('Bitte AGB akzeptieren'); return; }
        const btn = document.getElementById('su-submit');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';

        const payload = {
            first_name: document.getElementById('su-first').value.trim(),
            last_name: document.getElementById('su-last').value.trim(),
            email: document.getElementById('su-email').value.trim(),
            password: document.getElementById('su-pw').value,
            community_name: document.getElementById('su-name').value.trim(),
            subdomain: subIn.value.trim(),
            niche: document.getElementById('su-niche').value,
            plan: selectedPlan,
            billing_type: billingType,
            tos_accepted: true,
        };

        try {
            const res = await fetch(API.base + '/auth/signup-admin', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                credentials: 'include', body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok) { Toast.error(data.message || 'Fehler'); btn.disabled = false; btn.innerHTML = '🚀 Registrieren'; return; }

            // Token speichern
            State.token = data.data.access_token;
            State.user = data.data.user;
            localStorage.setItem('gl_token', State.token);
            if (data.data.refresh_token) localStorage.setItem('gl_refresh', data.data.refresh_token);

            // Stripe Checkout URL vom Backend? → Redirect
            if (data.data.checkout_url) {
                Toast.success('Account erstellt! Weiterleitung zur Bezahlung...');
                setTimeout(() => { window.location.href = data.data.checkout_url; }, 800);
                return;
            }

            // Kein Checkout? Direkt zur Subdomain weiterleiten (z.B. Free-Tier oder Lifetime-Test)
            Toast.success('Community erstellt! Willkommen 🎉');
            const sub = data.data.subdomain || payload.subdomain;
            setTimeout(() => { window.location.href = 'https://' + sub + '.glulando.de/admin'; }, 1500);
        } catch { Toast.error('Netzwerkfehler'); btn.disabled = false; btn.innerHTML = '🚀 Registrieren'; }
    });
}

// ═══════════════════════════════════════════════════
// MEMBER REGISTER — /register (Fallback, wird von member-register-consent.js ueberschrieben)
// ═══════════════════════════════════════════════════
async function PageRegisterV2(_, el) {
    const urlParams = new URLSearchParams(location.search);
    const prefillEmail = urlParams.get('email') || '', prefillName = urlParams.get('name') || '', redirectAfter = urlParams.get('redirect') || '';
    const host = location.hostname, subdomain = host.split('.')[0];
    const isSub = host.includes('.glulando.de') && !['www','app'].includes(subdomain);

    let brandName = 'glulando', brandColor = '#1E40AF';
    if (isSub) { try { const r = await fetch(API.base+'/platform/info'); const d = await r.json(); if(d?.data){brandName=d.data.webapp_name||brandName;brandColor=d.data.primary_color||brandColor;} } catch{} }

    const ctx = redirectAfter ? `<div style="background:${brandColor}15;border:1px solid ${brandColor}33;border-radius:8px;padding:12px 16px;margin-bottom:20px;display:flex;align-items:center;gap:10px;"><span style="font-size:20px;">${redirectAfter.includes('webinar')?'🎥':'🚀'}</span><div><div style="font-size:13px;font-weight:600;color:${brandColor};">Fast geschafft!</div><div style="font-size:12px;color:var(--text-muted);">Erstelle kostenlos ein Konto um loszulegen.</div></div></div>` : '';
    const btnLabel = redirectAfter.includes('webinar') ? '🎥 Registrieren & Webinar starten' : redirectAfter.includes('course') ? '📚 Registrieren & Kurs starten' : 'Kostenlos registrieren';

    el.innerHTML = `
    <div class="auth-page"><div class="auth-card">
        <div class="logo"><span>glu</span>lando</div>
        ${isSub ? `<div style="text-align:center;margin-bottom:16px;"><span class="badge badge-info" style="font-size:13px;">Community: ${H.esc(brandName)}</span></div>` : ''}
        <h1 style="font-size:22px;">Konto erstellen</h1>
        <p class="text-muted" style="margin-bottom:${redirectAfter?'16':'24'}px;">Werde Teil der Community.</p>
        ${ctx}
        <form id="reg-form">
            <div class="form-row"><div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="reg-first" required placeholder="Max" autocomplete="given-name" value="${H.esc(prefillName.split(' ')[0]||'')}"></div><div class="form-group"><label class="form-label">Nachname *</label><input class="form-input" id="reg-last" required placeholder="Mustermann" autocomplete="family-name" value="${H.esc(prefillName.split(' ').slice(1).join(' ')||'')}"></div></div>
            <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="reg-email" required placeholder="deine@email.de" autocomplete="email" value="${H.esc(prefillEmail)}"></div>
            <div class="form-group"><label class="form-label">Passwort *</label><input class="form-input" type="password" id="reg-pw" required minlength="8" placeholder="Mind. 8 Zeichen" autocomplete="new-password"></div>
            <div style="background:var(--bg-secondary);border-radius:8px;padding:14px;margin-bottom:16px;">
                <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:14px;">
                    <input type="checkbox" id="reg-tos" required style="width:18px;height:18px;margin-top:2px;accent-color:${brandColor};">
                    <span>Ich akzeptiere die <a href="/legal/tos" target="_blank" style="color:var(--primary);">AGB</a> und <a href="/legal/privacy" target="_blank" style="color:var(--primary);">Datenschutzerklaerung</a>. *</span>
                </label>
            </div>
            <button class="btn btn-primary btn-block btn-lg" type="submit" style="background:${brandColor};">${btnLabel}</button>
        </form>
        <p style="text-align:center;margin-top:16px;"><a href="/login${redirectAfter?'?redirect='+encodeURIComponent(redirectAfter):''}" data-link>Bereits ein Konto? Anmelden</a></p>
    </div></div>`;

    if (prefillEmail) setTimeout(() => document.getElementById('reg-pw')?.focus(), 100);

    document.getElementById('reg-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!document.getElementById('reg-tos').checked) { Toast.error('Bitte AGB akzeptieren'); return; }
        const btn = e.target.querySelector('button[type=submit]');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';
        const ok = await Auth.register({
            first_name: document.getElementById('reg-first').value.trim(),
            last_name: document.getElementById('reg-last').value.trim(),
            email: document.getElementById('reg-email').value.trim(),
            password: document.getElementById('reg-pw').value, tos: 'on',
        });
        if (ok) { Toast.success('Willkommen! 🎉'); Router.navigate(redirectAfter || Router.homeForRole()); }
        else { btn.disabled = false; btn.textContent = btnLabel; }
    });
}

// Nur /signup registrieren. /register wird von member-register-consent.js registriert (mit KI-Consent, DSGVO-konform).
Router.add('/signup', PageAdminSignup, { auth: false });
