/**
 * glulando.de — admin-plan.js v2.1
 * FIX: Router.add() statt window.routes + gl_token statt token
 */

// ═══════════════════════════════════════════════════════════════
// PlanCheck — Globales Utility für Feature-Gating
// ═══════════════════════════════════════════════════════════════
window.PlanCheck = {
    _cache: null,
    _cacheTime: 0,
    _ttl: 60000,

    async loadFeatures() {
        if (this._cache && Date.now() - this._cacheTime < this._ttl) return this._cache;
        try {
            const r = await fetch('/api/v1/admin/plan/features', { headers: { 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') } });
            const d = await r.json();
            if (d.success) { this._cache = d.data; this._cacheTime = Date.now(); }
            return this._cache;
        } catch (e) { console.error('PlanCheck:', e); return null; }
    },

    async isEnabled(feature) {
        const data = await this.loadFeatures();
        if (!data) return true;
        for (const g of data.groups) {
            for (const f of g.features) {
                if (f.feature === feature) return f.enabled;
            }
        }
        return true;
    },

    async requireFeature(feature) {
        const enabled = await this.isEnabled(feature);
        if (!enabled) { this.showUpgradeModal(feature); return false; }
        return true;
    },

    showUpgradeModal(feature) {
        const existing = document.getElementById('plan-upgrade-modal');
        if (existing) existing.remove();
        const name = feature.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
        const m = document.createElement('div');
        m.id = 'plan-upgrade-modal';
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;z-index:10000;';
        m.innerHTML = `<div style="background:#1e1e2e;border-radius:16px;padding:32px;max-width:420px;width:90%;text-align:center;border:1px solid rgba(255,255,255,.1);"><div style="font-size:48px;margin-bottom:16px;">🔒</div><h3 style="color:#fff;font-size:20px;margin-bottom:8px;">${name}</h3><p style="color:#94a3b8;margin-bottom:24px;">Dieses Feature ist in deinem aktuellen Plan nicht enthalten.</p><div style="display:flex;gap:12px;justify-content:center;"><button onclick="this.closest('#plan-upgrade-modal').remove()" style="padding:10px 20px;border-radius:8px;border:1px solid rgba(255,255,255,.2);background:transparent;color:#fff;cursor:pointer;">Schließen</button><button onclick="this.closest('#plan-upgrade-modal').remove();Router.navigate('/admin/upgrade')" style="padding:10px 20px;border-radius:8px;border:none;background:linear-gradient(135deg,#8B5CF6,#6366F1);color:#fff;cursor:pointer;font-weight:600;">Upgrade ansehen</button></div></div>`;
        document.body.appendChild(m);
        m.addEventListener('click', e => { if (e.target === m) m.remove(); });
    },

    invalidate() { this._cache = null; this._cacheTime = 0; }
};

// ═══════════════════════════════════════════════════════════════
// Helper: Auth-Header
// ═══════════════════════════════════════════════════════════════
function _planAuthHeaders() {
    return { 'Authorization': 'Bearer ' + localStorage.getItem('gl_token'), 'Content-Type': 'application/json' };
}

// ═══════════════════════════════════════════════════════════════
// PageAdminUpgrade — Vollständige Settings-Seite
// ═══════════════════════════════════════════════════════════════
async function PageAdminPlanSettings(_, el) {
    Layout.setTitle('Plan & Einstellungen');
    el.innerHTML = '<div style="padding:24px;color:#94a3b8;text-align:center;">Laden...</div>';

    let activeTab = 'overview';
    let planData = null, accessData = null, featuresData = null;

    // Load all data
    try {
        const h = { 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') };
        const [planRes, accessRes, featRes] = await Promise.all([
            fetch('/api/v1/admin/plan/current', { headers: h }).then(r => r.json()),
            fetch('/api/v1/admin/plan/access', { headers: h }).then(r => r.json()),
            fetch('/api/v1/admin/plan/features', { headers: h }).then(r => r.json()),
        ]);
        planData = planRes.success ? planRes.data : null;
        accessData = accessRes.success ? accessRes.data?.access : null;
        featuresData = featRes.success ? featRes.data : null;
    } catch (e) { console.error('Plan-Daten:', e); }

    const plan = planData?.plan || {};

    function renderPage() {
        el.innerHTML = `
        <div style="max-width:960px;margin:0 auto;padding:24px 16px;">
            <div style="margin-bottom:24px;">
                <h1 style="color:#fff;font-size:24px;font-weight:700;margin:0 0 4px;">Plan & Einstellungen</h1>
                <p style="color:#94a3b8;margin:0;">Aktueller Plan: <span style="display:inline-block;padding:2px 10px;border-radius:12px;background:${plan.badge_color || '#6B7280'};color:#fff;font-size:13px;font-weight:600;">${plan.name || 'Free'}</span></p>
            </div>
            <div id="plan-tabs" style="display:flex;gap:4px;margin-bottom:24px;background:rgba(255,255,255,.05);border-radius:12px;padding:4px;">
                ${['overview','access','features','upgrade'].map(t => `
                    <button data-tab="${t}" style="flex:1;padding:10px 16px;border:none;border-radius:8px;cursor:pointer;font-size:14px;font-weight:500;transition:all .2s;
                        ${activeTab === t ? 'background:rgba(139,92,246,.3);color:#fff;' : 'background:transparent;color:#94a3b8;'}">
                        ${{overview:'📊 Übersicht',access:'🔐 Zugang',features:'⚡ Features',upgrade:'🚀 Upgrade'}[t]}
                    </button>
                `).join('')}
            </div>
            <div id="plan-tab-content"></div>
        </div>`;

        el.querySelectorAll('#plan-tabs button').forEach(btn => {
            btn.addEventListener('click', () => {
                activeTab = btn.dataset.tab;
                el.querySelectorAll('#plan-tabs button').forEach(b => {
                    b.style.background = b.dataset.tab === activeTab ? 'rgba(139,92,246,.3)' : 'transparent';
                    b.style.color = b.dataset.tab === activeTab ? '#fff' : '#94a3b8';
                });
                renderTab();
            });
        });
        renderTab();
    }

    function renderTab() {
        const tc = document.getElementById('plan-tab-content');
        if (!tc) return;
        const tabs = { overview: renderOverview, access: renderAccess, features: renderFeatures, upgrade: renderUpgrade };
        (tabs[activeTab] || tabs.overview)(tc);
    }

    // ─── OVERVIEW ─────────────────────────────────
    function renderOverview(tc) {
        const usage = planData?.usage || {};
        const sub = planData?.subscription || {};
        const card = (t,v,x) => `<div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:16px;"><div style="color:#94a3b8;font-size:13px;margin-bottom:6px;">${t}</div><div style="color:#fff;font-size:20px;font-weight:600;margin-bottom:8px;">${v}</div>${x||''}</div>`;
        const bar = (p,c) => `<div style="height:6px;background:rgba(255,255,255,.1);border-radius:3px;overflow:hidden;"><div style="height:100%;width:${Math.min(p,100)}%;background:${c};border-radius:3px;"></div></div>`;
        tc.innerHTML = `
        <div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));">
            ${card('Mitglieder', `${usage.members||0} / ${usage.member_limit||50}`, bar(usage.member_percent||0,'#3B82F6'))}
            ${card('Features aktiv', `${usage.features_enabled||0} / ${usage.features_total||0}`, bar(usage.features_total?(usage.features_enabled/usage.features_total*100):0,'#8B5CF6'))}
            ${card('Credits', `${usage.credits_balance||0}`, `<span style="color:#94a3b8;font-size:13px;">${plan.credits_monthly||0} / Monat inkl.</span>`)}
            ${card('Abo-Status', sub.status==='active'?'✅ Aktiv':sub.status==='trialing'?'⏳ Trial':'❌ Inaktiv', sub.trial_ends_at?`<span style="color:#94a3b8;font-size:13px;">Trial bis ${new Date(sub.trial_ends_at).toLocaleDateString('de')}</span>`:'')}
        </div>
        <div style="margin-top:24px;background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
            <h3 style="color:#fff;font-size:16px;margin:0 0 12px;">Dein Plan: ${plan.name||'Free'}</h3>
            <p style="color:#94a3b8;margin:0 0 16px;">${plan.description||''}</p>
            ${plan.price_monthly>0?`<p style="color:#fff;font-size:24px;font-weight:700;margin:0;">${plan.price_monthly}€<span style="color:#94a3b8;font-size:14px;font-weight:400;">/Monat</span></p>`:'<p style="color:#10b981;font-size:18px;font-weight:600;margin:0;">Kostenlos</p>'}
        </div>`;
    }

    // ─── ACCESS ───────────────────────────────────
    function renderAccess(tc) {
        const a = accessData || {};
        const iStyle = 'width:100%;padding:10px 12px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:8px;color:#fff;font-size:14px;outline:none;box-sizing:border-box;';
        const sStyle = iStyle + 'appearance:auto;';
        const tog = (id, label, checked) => `<div style="display:flex;align-items:center;justify-content:space-between;padding:4px 0;"><span style="color:#e2e8f0;font-size:14px;">${label}</span><label style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer;"><input type="checkbox" id="${id}" ${checked?'checked':''} style="opacity:0;width:0;height:0;"><span class="tog-track" style="position:absolute;inset:0;background:${checked?'#8B5CF6':'#374151'};border-radius:12px;transition:all .3s;"><span style="position:absolute;top:2px;left:${checked?'22px':'2px'};width:20px;height:20px;background:#fff;border-radius:50%;transition:all .3s;"></span></span></label></div>`;

        tc.innerHTML = `<div id="access-form" style="display:flex;flex-direction:column;gap:20px;">
            <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
                <h3 style="color:#fff;font-size:16px;margin:0 0 16px;">🔐 Registrierung</h3>
                <div style="display:grid;gap:12px;">
                    <div><label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Registrierungsmodus</label>
                    <select id="acc-reg-mode" style="${sStyle}"><option value="open" ${a.registration_mode==='open'?'selected':''}>Offen — Jeder kann sich registrieren</option><option value="invite_only" ${a.registration_mode==='invite_only'?'selected':''}>Nur Einladung</option><option value="funnel_only" ${a.registration_mode==='funnel_only'?'selected':''}>Nur über Funnel/Landing Page</option><option value="closed" ${a.registration_mode==='closed'?'selected':''}>Geschlossen</option></select></div>
                    ${tog('acc-doi','Double Opt-In (E-Mail Bestätigung)',a.double_opt_in_required!==false)}
                    ${tog('acc-pub-register','Öffentliche Registrierungsseite',a.public_register_page!==false)}
                </div>
            </div>
            <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
                <h3 style="color:#fff;font-size:16px;margin:0 0 16px;">🆓 Free-Zugang (kostenlose Mitglieder)</h3>
                <div style="display:grid;gap:12px;">
                    ${tog('acc-free-enabled','Free-Zugang aktiviert',a.free_member_enabled!==false)}
                    <div id="free-details" style="${a.free_member_enabled===false?'display:none;':''}display:grid;gap:12px;grid-template-columns:1fr 1fr;">
                        <div><label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Chat-Limit pro Tag</label><input type="number" id="acc-free-chat" value="${a.free_member_chat_limit??5}" min="0" max="100" style="${iStyle}"></div>
                        <div><label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Start-Credits</label><input type="number" id="acc-free-credits" value="${a.free_member_credits??10}" min="0" max="1000" style="${iStyle}"></div>
                    </div>
                </div>
            </div>
            <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
                <h3 style="color:#fff;font-size:16px;margin:0 0 16px;">🌐 Öffentliche Seiten</h3>
                <div style="display:grid;gap:12px;">
                    ${tog('acc-pub-webinar','Webinar-Seiten öffentlich',a.public_webinar_pages!==false)}
                    ${tog('acc-pub-vsl','VSL-Seiten öffentlich',a.public_vsl_pages!==false)}
                    ${tog('acc-pub-landing','Landing Pages öffentlich',a.public_landing_pages!==false)}
                </div>
            </div>
            <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
                <h3 style="color:#fff;font-size:16px;margin:0 0 16px;">💰 Bezahlte Mitgliedschaft</h3>
                <div style="display:grid;gap:12px;">
                    ${tog('acc-paid-enabled','Bezahlte Mitgliedschaft aktivieren',a.member_paid_enabled===true)}
                    <div id="paid-details" style="${!a.member_paid_enabled?'display:none;':''}display:grid;gap:12px;">
                        <div style="display:grid;gap:12px;grid-template-columns:1fr 1fr;">
                            <div><label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Standard-Preis (€/Monat)</label><input type="number" id="acc-price-monthly" value="${a.member_price_monthly||''}" min="0" step="0.01" placeholder="z.B. 29.90" style="${iStyle}"></div>
                            <div><label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Premium-Preis (€/Monat)</label><input type="number" id="acc-price-premium" value="${a.member_premium_price_monthly||''}" min="0" step="0.01" placeholder="z.B. 49.90" style="${iStyle}"></div>
                        </div>
                        <div><label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Zahlungsanbieter</label>
                        <select id="acc-payment-provider" style="${sStyle}"><option value="" ${!a.member_payment_provider?'selected':''}>— Nicht konfiguriert —</option><option value="stripe" ${a.member_payment_provider==='stripe'?'selected':''}>Stripe</option><option value="digistore24" ${a.member_payment_provider==='digistore24'?'selected':''}>Digistore24</option></select></div>
                        <div id="stripe-fields" style="${a.member_payment_provider!=='stripe'?'display:none;':''}"><label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Stripe Price ID</label><input type="text" id="acc-stripe-price" value="${a.member_stripe_price_id||''}" placeholder="price_..." style="${iStyle}"></div>
                        <div id="digi-fields" style="${a.member_payment_provider!=='digistore24'?'display:none;':''}"><label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Digistore24 Produkt-ID</label><input type="text" id="acc-digi-product" value="${a.member_digistore_product_id||''}" placeholder="Produkt-ID" style="${iStyle}"></div>
                    </div>
                </div>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:12px;"><button id="btn-save-access" style="padding:12px 32px;border:none;border-radius:10px;background:linear-gradient(135deg,#8B5CF6,#6366F1);color:#fff;font-size:15px;font-weight:600;cursor:pointer;">💾 Einstellungen speichern</button></div>
            <div id="access-feedback" style="display:none;"></div>
        </div>`;

        // Toggle bindings
        function bindTog(id, fn) {
            const inp = document.getElementById(id); if (!inp) return;
            inp.addEventListener('change', () => { const tr = inp.nextElementSibling; const kn = tr?.querySelector('span'); tr.style.background = inp.checked?'#8B5CF6':'#374151'; if(kn) kn.style.left = inp.checked?'22px':'2px'; if(fn) fn(); });
        }
        bindTog('acc-free-enabled', () => { document.getElementById('free-details').style.display = document.getElementById('acc-free-enabled').checked?'grid':'none'; });
        bindTog('acc-paid-enabled', () => { document.getElementById('paid-details').style.display = document.getElementById('acc-paid-enabled').checked?'grid':'none'; });
        ['acc-doi','acc-pub-register','acc-pub-webinar','acc-pub-vsl','acc-pub-landing'].forEach(id => bindTog(id));

        document.getElementById('acc-payment-provider')?.addEventListener('change', function() {
            document.getElementById('stripe-fields').style.display = this.value==='stripe'?'block':'none';
            document.getElementById('digi-fields').style.display = this.value==='digistore24'?'block':'none';
        });

        document.getElementById('btn-save-access').addEventListener('click', async () => {
            const btn = document.getElementById('btn-save-access');
            const fb = document.getElementById('access-feedback');
            btn.disabled = true; btn.textContent = '⏳ Speichern...';
            const body = {
                registration_mode: document.getElementById('acc-reg-mode').value,
                double_opt_in_required: document.getElementById('acc-doi').checked,
                public_register_page: document.getElementById('acc-pub-register').checked,
                free_member_enabled: document.getElementById('acc-free-enabled').checked,
                free_member_chat_limit: parseInt(document.getElementById('acc-free-chat')?.value)||5,
                free_member_credits: parseInt(document.getElementById('acc-free-credits')?.value)||10,
                public_webinar_pages: document.getElementById('acc-pub-webinar').checked,
                public_vsl_pages: document.getElementById('acc-pub-vsl').checked,
                public_landing_pages: document.getElementById('acc-pub-landing').checked,
                member_paid_enabled: document.getElementById('acc-paid-enabled').checked,
                member_price_monthly: parseFloat(document.getElementById('acc-price-monthly')?.value)||null,
                member_premium_price_monthly: parseFloat(document.getElementById('acc-price-premium')?.value)||null,
                member_payment_provider: document.getElementById('acc-payment-provider')?.value||null,
                member_stripe_price_id: document.getElementById('acc-stripe-price')?.value||null,
                member_digistore_product_id: document.getElementById('acc-digi-product')?.value||null,
            };
            try {
                const r = await fetch('/api/v1/admin/plan/access', { method:'PATCH', headers:_planAuthHeaders(), body:JSON.stringify(body) });
                const d = await r.json();
                fb.style.display='block';
                fb.style.cssText=`padding:12px 16px;border-radius:8px;margin-top:4px;font-size:14px;${d.success?'background:rgba(16,185,129,.15);color:#10b981;border:1px solid rgba(16,185,129,.3);':'background:rgba(239,68,68,.15);color:#ef4444;border:1px solid rgba(239,68,68,.3);'}`;
                fb.textContent=d.success?`✅ Gespeichert! (${d.data?.updated_fields||0} Felder aktualisiert)`:`❌ Fehler: ${d.error||'Unbekannt'}`;
                if(d.success) accessData=body;
            } catch(e) { fb.style.display='block'; fb.textContent='❌ Netzwerkfehler: '+e.message; }
            btn.disabled=false; btn.innerHTML='💾 Einstellungen speichern';
            setTimeout(()=>{fb.style.display='none';},5000);
        });
    }

    // ─── FEATURES ─────────────────────────────────
    function renderFeatures(tc) {
        if (!featuresData) { tc.innerHTML='<p style="color:#ef4444;padding:20px;">Features konnten nicht geladen werden.</p>'; return; }
        const iconMap = {users:'👥','book-open':'📚',cpu:'🤖',briefcase:'💼',settings:'⚙️'};
        tc.innerHTML = `<div style="display:flex;flex-direction:column;gap:16px;">
            <div style="background:rgba(139,92,246,.1);border:1px solid rgba(139,92,246,.3);border-radius:12px;padding:16px;display:flex;align-items:center;gap:12px;"><span style="font-size:20px;">💡</span><p style="color:#c4b5fd;margin:0;font-size:14px;"><strong>Feature-Overrides:</strong> Hier kannst du einzelne Features ein- oder ausschalten.</p></div>
            ${featuresData.groups.map(g => `<div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;overflow:hidden;">
                <div style="padding:16px 20px;border-bottom:1px solid rgba(255,255,255,.06);display:flex;align-items:center;gap:10px;">
                    <span style="font-size:18px;">${iconMap[g.icon]||'📦'}</span>
                    <h3 style="color:#fff;font-size:15px;margin:0;font-weight:600;">${g.label}</h3>
                    <span style="color:#64748b;font-size:12px;margin-left:auto;">${g.features.filter(f=>f.enabled).length}/${g.features.length} aktiv</span>
                </div>
                <div style="padding:12px 20px;display:flex;flex-direction:column;gap:8px;">
                    ${g.features.map((f,i) => `<div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;${i<g.features.length-1?'border-bottom:1px solid rgba(255,255,255,.04);':''}">
                        <div style="display:flex;align-items:center;gap:10px;flex:1;">
                            <span style="font-size:13px;color:${f.enabled?'#10b981':'#ef4444'};">${f.enabled?'●':'○'}</span>
                            <span style="color:#e2e8f0;font-size:14px;">${f.name}</span>
                            ${f.overridden?'<span style="font-size:10px;padding:2px 6px;border-radius:4px;background:rgba(245,158,11,.2);color:#f59e0b;">Override</span>':''}
                            ${f.limit!==null?`<span style="font-size:11px;color:#64748b;">(Limit: ${f.limit})</span>`:''}
                            ${f.sidebar_route?`<a href="${f.sidebar_route}" data-link style="font-size:11px;color:#6366f1;text-decoration:none;margin-left:4px;">→ öffnen</a>`:''}
                        </div>
                        <label style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer;">
                            <input type="checkbox" data-feature="${f.feature}" ${f.enabled?'checked':''} style="opacity:0;width:0;height:0;">
                            <span style="position:absolute;inset:0;background:${f.enabled?'#8B5CF6':'#374151'};border-radius:12px;transition:all .3s;"><span style="position:absolute;top:2px;left:${f.enabled?'22px':'2px'};width:20px;height:20px;background:#fff;border-radius:50%;transition:all .3s;"></span></span>
                        </label>
                    </div>`).join('')}
                </div>
            </div>`).join('')}
        </div>`;

        tc.querySelectorAll('input[data-feature]').forEach(input => {
            input.addEventListener('change', async () => {
                const feature = input.dataset.feature, enabled = input.checked;
                const track = input.nextElementSibling, knob = track?.querySelector('span');
                track.style.background = enabled?'#8B5CF6':'#374151';
                if(knob) knob.style.left = enabled?'22px':'2px';
                try {
                    const r = await fetch(`/api/v1/admin/plan/features/${feature}`, { method:'PATCH', headers:_planAuthHeaders(), body:JSON.stringify({enabled}) });
                    const d = await r.json();
                    if(!d.success) { input.checked=!enabled; track.style.background=!enabled?'#8B5CF6':'#374151'; if(knob) knob.style.left=!enabled?'22px':'2px'; Toast.error(d.error||'Fehler'); }
                    else { Toast.success(`${feature} ${enabled?'aktiviert':'deaktiviert'}`); window.PlanCheck.invalidate(); }
                } catch(e) { input.checked=!enabled; Toast.error('Netzwerkfehler'); }
            });
        });
    }

    // ─── UPGRADE ──────────────────────────────────
    function renderUpgrade(tc) {
        const upgrades = planData?.upgrades||[];
        if(!upgrades.length) { tc.innerHTML='<div style="text-align:center;padding:40px;"><span style="font-size:48px;">🎉</span><h3 style="color:#fff;margin:16px 0 8px;">Du hast den höchsten Plan!</h3><p style="color:#94a3b8;">Alle Features sind freigeschaltet.</p></div>'; return; }
        tc.innerHTML = `<div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));">
            ${upgrades.map(u => `<div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:24px;display:flex;flex-direction:column;">
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;"><span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:${u.badge_color};"></span><h3 style="color:#fff;font-size:18px;margin:0;">${u.name}</h3></div>
                <p style="color:#94a3b8;font-size:13px;margin:0 0 16px;flex:1;">${u.description}</p>
                <div style="margin-bottom:16px;"><span style="color:#fff;font-size:28px;font-weight:700;">${u.price_monthly}€</span><span style="color:#94a3b8;font-size:13px;">/Monat</span>${u.price_yearly?`<br><span style="color:#64748b;font-size:12px;">${u.price_yearly}€/Jahr (spare ${Math.round((1-u.price_yearly/(u.price_monthly*12))*100)}%)</span>`:''}</div>
                <div style="font-size:13px;color:#94a3b8;margin-bottom:20px;"><div style="padding:4px 0;">👥 Bis ${u.member_limit} Mitglieder</div><div style="padding:4px 0;">⚡ ${u.credits} Credits/Monat</div></div>
                <button class="upgrade-btn" data-plan="${u.plan}" style="padding:12px;border:none;border-radius:10px;background:linear-gradient(135deg,${u.badge_color},${u.badge_color}dd);color:#fff;font-size:14px;font-weight:600;cursor:pointer;">Auf ${u.name} upgraden</button>
            </div>`).join('')}
        </div>`;
        tc.querySelectorAll('.upgrade-btn').forEach(b => {
            b.addEventListener('click', async () => {
                b.disabled=true; b.textContent='⏳...';
                try {
                    const r = await fetch('/api/v1/admin/billing/checkout', { method:'POST', headers:_planAuthHeaders(), body:JSON.stringify({plan:b.dataset.plan}) });
                    const d = await r.json();
                    if(d.success && d.data?.checkout_url) window.location.href=d.data.checkout_url;
                    else Toast.error('Stripe Checkout noch nicht konfiguriert.');
                } catch(e) { Toast.error('Checkout-Fehler'); }
                b.disabled=false; b.textContent='Upgraden';
            });
        });
    }

    renderPage();
}

// ═══════════════════════════════════════════════════════════════
// ROUTE REGISTRIEREN — über Router.add() (wie alle anderen Pages)
// ═══════════════════════════════════════════════════════════════
Router.add('/admin/upgrade', PageAdminPlanSettings, { auth: true, admin: true });
