/**
 * glulando.de — admin-plan.js v2
 * FUNKTIONALE Plan & Zugangs-Einstellungen
 * 
 * 4 Tabs:
 * 1. Übersicht — Plan-Status, Nutzung, Credits
 * 2. Zugang — Free-Member, Registrierung, Public Pages, Abo-Preise
 * 3. Features — Alle Features ein/aus toggeln
 * 4. Upgrade — Plan-Vergleich + Upgrade-Button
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
            const r = await fetch('/api/v1/admin/plan/features', { headers: { 'Authorization': 'Bearer ' + localStorage.getItem('token') } });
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
        m.innerHTML = `
            <div style="background:#1e1e2e;border-radius:16px;padding:32px;max-width:420px;width:90%;text-align:center;border:1px solid rgba(255,255,255,.1);">
                <div style="font-size:48px;margin-bottom:16px;">🔒</div>
                <h3 style="color:#fff;font-size:20px;margin-bottom:8px;">${name}</h3>
                <p style="color:#94a3b8;margin-bottom:24px;">Dieses Feature ist in deinem aktuellen Plan nicht enthalten. Upgrade für Zugriff.</p>
                <div style="display:flex;gap:12px;justify-content:center;">
                    <button onclick="this.closest('#plan-upgrade-modal').remove()" style="padding:10px 20px;border-radius:8px;border:1px solid rgba(255,255,255,.2);background:transparent;color:#fff;cursor:pointer;">Schließen</button>
                    <button onclick="this.closest('#plan-upgrade-modal').remove();window.router?.navigate('/admin/upgrade')" style="padding:10px 20px;border-radius:8px;border:none;background:linear-gradient(135deg,#8B5CF6,#6366F1);color:#fff;cursor:pointer;font-weight:600;">Upgrade ansehen</button>
                </div>
            </div>`;
        document.body.appendChild(m);
        m.addEventListener('click', e => { if (e.target === m) m.remove(); });
    },

    invalidate() { this._cache = null; this._cacheTime = 0; }
};

// ═══════════════════════════════════════════════════════════════
// PageAdminUpgrade — Vollständige Settings-Seite
// ═══════════════════════════════════════════════════════════════
window.PageAdminUpgrade = {
    activeTab: 'overview',
    planData: null,
    accessData: null,
    featuresData: null,

    async render(container) {
        container.innerHTML = '<div style="padding:24px;color:#94a3b8;text-align:center;">Laden...</div>';
        await this.loadAllData();
        this.renderPage(container);
    },

    async loadAllData() {
        const token = localStorage.getItem('token');
        const h = { 'Authorization': 'Bearer ' + token };
        try {
            const [planRes, accessRes, featRes] = await Promise.all([
                fetch('/api/v1/admin/plan/current', { headers: h }).then(r => r.json()),
                fetch('/api/v1/admin/plan/access', { headers: h }).then(r => r.json()),
                fetch('/api/v1/admin/plan/features', { headers: h }).then(r => r.json()),
            ]);
            this.planData = planRes.success ? planRes.data : null;
            this.accessData = accessRes.success ? accessRes.data?.access : null;
            this.featuresData = featRes.success ? featRes.data : null;
        } catch (e) {
            console.error('Plan-Daten laden fehlgeschlagen:', e);
        }
    },

    renderPage(container) {
        const plan = this.planData?.plan || {};
        const usage = this.planData?.usage || {};

        container.innerHTML = `
        <div style="max-width:960px;margin:0 auto;padding:24px 16px;">
            <div style="margin-bottom:24px;">
                <h1 style="color:#fff;font-size:24px;font-weight:700;margin:0 0 4px;">Plan & Einstellungen</h1>
                <p style="color:#94a3b8;margin:0;">Aktueller Plan: <span style="display:inline-block;padding:2px 10px;border-radius:12px;background:${plan.badge_color || '#6B7280'};color:#fff;font-size:13px;font-weight:600;">${plan.name || 'Free'}</span></p>
            </div>

            <!-- Tabs -->
            <div id="plan-tabs" style="display:flex;gap:4px;margin-bottom:24px;background:rgba(255,255,255,.05);border-radius:12px;padding:4px;">
                ${['overview','access','features','upgrade'].map(t => `
                    <button data-tab="${t}" style="flex:1;padding:10px 16px;border:none;border-radius:8px;cursor:pointer;font-size:14px;font-weight:500;transition:all .2s;
                        ${this.activeTab === t ? 'background:rgba(139,92,246,.3);color:#fff;' : 'background:transparent;color:#94a3b8;'}">
                        ${{overview:'📊 Übersicht',access:'🔐 Zugang',features:'⚡ Features',upgrade:'🚀 Upgrade'}[t]}
                    </button>
                `).join('')}
            </div>

            <!-- Tab Content -->
            <div id="plan-tab-content"></div>
        </div>`;

        // Tab clicks
        container.querySelectorAll('#plan-tabs button').forEach(btn => {
            btn.addEventListener('click', () => {
                this.activeTab = btn.dataset.tab;
                container.querySelectorAll('#plan-tabs button').forEach(b => {
                    b.style.background = b.dataset.tab === this.activeTab ? 'rgba(139,92,246,.3)' : 'transparent';
                    b.style.color = b.dataset.tab === this.activeTab ? '#fff' : '#94a3b8';
                });
                this.renderTabContent(container.querySelector('#plan-tab-content'));
            });
        });

        this.renderTabContent(container.querySelector('#plan-tab-content'));
    },

    renderTabContent(el) {
        const renderers = {
            overview: () => this.renderOverview(el),
            access: () => this.renderAccess(el),
            features: () => this.renderFeatures(el),
            upgrade: () => this.renderUpgrade(el),
        };
        (renderers[this.activeTab] || renderers.overview)();
    },

    // ─── TAB 1: ÜBERSICHT ─────────────────────────────────
    renderOverview(el) {
        const plan = this.planData?.plan || {};
        const usage = this.planData?.usage || {};
        const sub = this.planData?.subscription || {};

        el.innerHTML = `
        <div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));">
            ${this._card('Mitglieder', `${usage.members || 0} / ${usage.member_limit || 50}`, this._progressBar(usage.member_percent || 0, '#3B82F6'))}
            ${this._card('Features aktiv', `${usage.features_enabled || 0} / ${usage.features_total || 0}`, this._progressBar(usage.features_total ? (usage.features_enabled / usage.features_total * 100) : 0, '#8B5CF6'))}
            ${this._card('Credits', `${usage.credits_balance || 0}`, `<span style="color:#94a3b8;font-size:13px;">${plan.credits_monthly || 0} / Monat inkl.</span>`)}
            ${this._card('Abo-Status', sub.status === 'active' ? '✅ Aktiv' : sub.status === 'trialing' ? '⏳ Trial' : '❌ Inaktiv', 
                sub.trial_ends_at ? `<span style="color:#94a3b8;font-size:13px;">Trial bis ${new Date(sub.trial_ends_at).toLocaleDateString('de')}</span>` : '')}
        </div>

        <div style="margin-top:24px;background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
            <h3 style="color:#fff;font-size:16px;margin:0 0 12px;">Dein Plan: ${plan.name || 'Free'}</h3>
            <p style="color:#94a3b8;margin:0 0 16px;">${plan.description || ''}</p>
            ${plan.price_monthly > 0 ? `<p style="color:#fff;font-size:24px;font-weight:700;margin:0;">${plan.price_monthly}€<span style="color:#94a3b8;font-size:14px;font-weight:400;">/Monat</span></p>` : '<p style="color:#10b981;font-size:18px;font-weight:600;margin:0;">Kostenlos</p>'}
        </div>`;
    },

    // ─── TAB 2: ZUGANGS-EINSTELLUNGEN ─────────────────────
    renderAccess(el) {
        const a = this.accessData || {};

        el.innerHTML = `
        <div id="access-form" style="display:flex;flex-direction:column;gap:20px;">
            
            <!-- Registrierung -->
            <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
                <h3 style="color:#fff;font-size:16px;margin:0 0 16px;">🔐 Registrierung</h3>
                <div style="display:grid;gap:12px;">
                    <div>
                        <label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Registrierungsmodus</label>
                        <select id="acc-reg-mode" style="${this._selectStyle()}">
                            <option value="open" ${a.registration_mode === 'open' ? 'selected' : ''}>Offen — Jeder kann sich registrieren</option>
                            <option value="invite_only" ${a.registration_mode === 'invite_only' ? 'selected' : ''}>Nur Einladung</option>
                            <option value="funnel_only" ${a.registration_mode === 'funnel_only' ? 'selected' : ''}>Nur über Funnel/Landing Page</option>
                            <option value="closed" ${a.registration_mode === 'closed' ? 'selected' : ''}>Geschlossen</option>
                        </select>
                    </div>
                    ${this._toggle('acc-doi', 'Double Opt-In (E-Mail Bestätigung)', a.double_opt_in_required !== false)}
                    ${this._toggle('acc-pub-register', 'Öffentliche Registrierungsseite', a.public_register_page !== false)}
                </div>
            </div>

            <!-- Free Member -->
            <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
                <h3 style="color:#fff;font-size:16px;margin:0 0 16px;">🆓 Free-Zugang (kostenlose Mitglieder)</h3>
                <div style="display:grid;gap:12px;">
                    ${this._toggle('acc-free-enabled', 'Free-Zugang aktiviert', a.free_member_enabled !== false)}
                    <div id="free-details" style="${a.free_member_enabled === false ? 'display:none;' : ''}display:grid;gap:12px;grid-template-columns:1fr 1fr;">
                        <div>
                            <label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Chat-Limit pro Tag</label>
                            <input type="number" id="acc-free-chat" value="${a.free_member_chat_limit ?? 5}" min="0" max="100" style="${this._inputStyle()}">
                        </div>
                        <div>
                            <label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Start-Credits</label>
                            <input type="number" id="acc-free-credits" value="${a.free_member_credits ?? 10}" min="0" max="1000" style="${this._inputStyle()}">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Öffentliche Seiten -->
            <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
                <h3 style="color:#fff;font-size:16px;margin:0 0 16px;">🌐 Öffentliche Seiten</h3>
                <div style="display:grid;gap:12px;">
                    ${this._toggle('acc-pub-webinar', 'Webinar-Seiten öffentlich', a.public_webinar_pages !== false)}
                    ${this._toggle('acc-pub-vsl', 'VSL-Seiten öffentlich', a.public_vsl_pages !== false)}
                    ${this._toggle('acc-pub-landing', 'Landing Pages öffentlich', a.public_landing_pages !== false)}
                </div>
            </div>

            <!-- Bezahlte Mitgliedschaft -->
            <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:20px;">
                <h3 style="color:#fff;font-size:16px;margin:0 0 16px;">💰 Bezahlte Mitgliedschaft</h3>
                <div style="display:grid;gap:12px;">
                    ${this._toggle('acc-paid-enabled', 'Bezahlte Mitgliedschaft aktivieren', a.member_paid_enabled === true)}
                    <div id="paid-details" style="${!a.member_paid_enabled ? 'display:none;' : ''}display:grid;gap:12px;">
                        <div style="display:grid;gap:12px;grid-template-columns:1fr 1fr;">
                            <div>
                                <label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Standard-Preis (€/Monat)</label>
                                <input type="number" id="acc-price-monthly" value="${a.member_price_monthly || ''}" min="0" step="0.01" placeholder="z.B. 29.90" style="${this._inputStyle()}">
                            </div>
                            <div>
                                <label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Premium-Preis (€/Monat)</label>
                                <input type="number" id="acc-price-premium" value="${a.member_premium_price_monthly || ''}" min="0" step="0.01" placeholder="z.B. 49.90" style="${this._inputStyle()}">
                            </div>
                        </div>
                        <div>
                            <label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Zahlungsanbieter</label>
                            <select id="acc-payment-provider" style="${this._selectStyle()}">
                                <option value="" ${!a.member_payment_provider ? 'selected' : ''}>— Nicht konfiguriert —</option>
                                <option value="stripe" ${a.member_payment_provider === 'stripe' ? 'selected' : ''}>Stripe</option>
                                <option value="digistore24" ${a.member_payment_provider === 'digistore24' ? 'selected' : ''}>Digistore24</option>
                            </select>
                        </div>
                        <div id="stripe-fields" style="${a.member_payment_provider !== 'stripe' ? 'display:none;' : ''}">
                            <label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Stripe Price ID</label>
                            <input type="text" id="acc-stripe-price" value="${a.member_stripe_price_id || ''}" placeholder="price_..." style="${this._inputStyle()}">
                        </div>
                        <div id="digi-fields" style="${a.member_payment_provider !== 'digistore24' ? 'display:none;' : ''}">
                            <label style="color:#94a3b8;font-size:13px;display:block;margin-bottom:6px;">Digistore24 Produkt-ID</label>
                            <input type="text" id="acc-digi-product" value="${a.member_digistore_product_id || ''}" placeholder="Produkt-ID" style="${this._inputStyle()}">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Save Button -->
            <div style="display:flex;justify-content:flex-end;gap:12px;">
                <button id="btn-save-access" style="padding:12px 32px;border:none;border-radius:10px;background:linear-gradient(135deg,#8B5CF6,#6366F1);color:#fff;font-size:15px;font-weight:600;cursor:pointer;">
                    💾 Einstellungen speichern
                </button>
            </div>
            <div id="access-feedback" style="display:none;"></div>
        </div>`;

        // Toggle-Interaktivität
        this._bindToggle('acc-free-enabled', () => {
            const det = el.querySelector('#free-details');
            det.style.display = el.querySelector('#acc-free-enabled').checked ? 'grid' : 'none';
        });
        this._bindToggle('acc-paid-enabled', () => {
            const det = el.querySelector('#paid-details');
            det.style.display = el.querySelector('#acc-paid-enabled').checked ? 'grid' : 'none';
        });
        ['acc-doi', 'acc-pub-register', 'acc-pub-webinar', 'acc-pub-vsl', 'acc-pub-landing'].forEach(id => this._bindToggle(id));

        // Payment provider switch
        const provSelect = el.querySelector('#acc-payment-provider');
        if (provSelect) {
            provSelect.addEventListener('change', () => {
                el.querySelector('#stripe-fields').style.display = provSelect.value === 'stripe' ? 'block' : 'none';
                el.querySelector('#digi-fields').style.display = provSelect.value === 'digistore24' ? 'block' : 'none';
            });
        }

        // Save
        el.querySelector('#btn-save-access').addEventListener('click', () => this.saveAccess(el));
    },

    async saveAccess(el) {
        const btn = el.querySelector('#btn-save-access');
        const fb = el.querySelector('#access-feedback');
        btn.disabled = true; btn.textContent = '⏳ Speichern...';

        const body = {
            registration_mode: el.querySelector('#acc-reg-mode').value,
            double_opt_in_required: el.querySelector('#acc-doi').checked,
            public_register_page: el.querySelector('#acc-pub-register').checked,
            free_member_enabled: el.querySelector('#acc-free-enabled').checked,
            free_member_chat_limit: parseInt(el.querySelector('#acc-free-chat')?.value) || 5,
            free_member_credits: parseInt(el.querySelector('#acc-free-credits')?.value) || 10,
            public_webinar_pages: el.querySelector('#acc-pub-webinar').checked,
            public_vsl_pages: el.querySelector('#acc-pub-vsl').checked,
            public_landing_pages: el.querySelector('#acc-pub-landing').checked,
            member_paid_enabled: el.querySelector('#acc-paid-enabled').checked,
            member_price_monthly: parseFloat(el.querySelector('#acc-price-monthly')?.value) || null,
            member_premium_price_monthly: parseFloat(el.querySelector('#acc-price-premium')?.value) || null,
            member_payment_provider: el.querySelector('#acc-payment-provider')?.value || null,
            member_stripe_price_id: el.querySelector('#acc-stripe-price')?.value || null,
            member_digistore_product_id: el.querySelector('#acc-digi-product')?.value || null,
        };

        try {
            const r = await fetch('/api/v1/admin/plan/access', {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('token') },
                body: JSON.stringify(body),
            });
            const d = await r.json();
            fb.style.display = 'block';
            fb.style.cssText = `padding:12px 16px;border-radius:8px;margin-top:4px;font-size:14px;${d.success ? 'background:rgba(16,185,129,.15);color:#10b981;border:1px solid rgba(16,185,129,.3);' : 'background:rgba(239,68,68,.15);color:#ef4444;border:1px solid rgba(239,68,68,.3);'}`;
            fb.textContent = d.success ? `✅ Gespeichert! (${d.data?.updated_fields || 0} Felder aktualisiert)` : `❌ Fehler: ${d.error || 'Unbekannt'}`;
            if (d.success) this.accessData = body; // Update local cache
        } catch (e) {
            fb.style.display = 'block';
            fb.style.cssText = 'padding:12px 16px;border-radius:8px;margin-top:4px;font-size:14px;background:rgba(239,68,68,.15);color:#ef4444;border:1px solid rgba(239,68,68,.3);';
            fb.textContent = '❌ Netzwerkfehler: ' + e.message;
        }
        btn.disabled = false; btn.innerHTML = '💾 Einstellungen speichern';
        setTimeout(() => { fb.style.display = 'none'; }, 5000);
    },

    // ─── TAB 3: FEATURES ──────────────────────────────────
    renderFeatures(el) {
        const data = this.featuresData;
        if (!data) { el.innerHTML = '<p style="color:#ef4444;padding:20px;">Features konnten nicht geladen werden.</p>'; return; }

        const iconMap = { users: '👥', 'book-open': '📚', cpu: '🤖', briefcase: '💼', settings: '⚙️' };

        el.innerHTML = `
        <div style="display:flex;flex-direction:column;gap:16px;">
            <div style="background:rgba(139,92,246,.1);border:1px solid rgba(139,92,246,.3);border-radius:12px;padding:16px;display:flex;align-items:center;gap:12px;">
                <span style="font-size:20px;">💡</span>
                <div>
                    <p style="color:#c4b5fd;margin:0;font-size:14px;"><strong>Feature-Overrides:</strong> Hier kannst du einzelne Features für deine Community ein- oder ausschalten, unabhängig vom Plan-Standard.</p>
                </div>
            </div>
            ${data.groups.map(g => `
                <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;overflow:hidden;">
                    <div style="padding:16px 20px;border-bottom:1px solid rgba(255,255,255,.06);display:flex;align-items:center;gap:10px;">
                        <span style="font-size:18px;">${iconMap[g.icon] || '📦'}</span>
                        <h3 style="color:#fff;font-size:15px;margin:0;font-weight:600;">${g.label}</h3>
                        <span style="color:#64748b;font-size:12px;margin-left:auto;">${g.features.filter(f => f.enabled).length}/${g.features.length} aktiv</span>
                    </div>
                    <div style="padding:12px 20px;display:flex;flex-direction:column;gap:8px;">
                        ${g.features.map(f => `
                            <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;${f !== g.features[g.features.length-1] ? 'border-bottom:1px solid rgba(255,255,255,.04);' : ''}">
                                <div style="display:flex;align-items:center;gap:10px;flex:1;">
                                    <span style="font-size:13px;color:${f.enabled ? '#10b981' : '#ef4444'};">${f.enabled ? '●' : '○'}</span>
                                    <span style="color:#e2e8f0;font-size:14px;">${f.name}</span>
                                    ${f.overridden ? '<span style="font-size:10px;padding:2px 6px;border-radius:4px;background:rgba(245,158,11,.2);color:#f59e0b;">Override</span>' : ''}
                                    ${f.limit !== null ? `<span style="font-size:11px;color:#64748b;">(Limit: ${f.limit}${f.usage !== null ? ', Nutzung: ' + f.usage : ''})</span>` : ''}
                                    ${f.sidebar_route ? `<a href="#${f.sidebar_route}" onclick="event.preventDefault();window.router?.navigate('${f.sidebar_route}')" style="font-size:11px;color:#6366f1;text-decoration:none;margin-left:4px;">→ öffnen</a>` : ''}
                                </div>
                                <label style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer;">
                                    <input type="checkbox" data-feature="${f.feature}" ${f.enabled ? 'checked' : ''} style="opacity:0;width:0;height:0;">
                                    <span style="position:absolute;inset:0;background:${f.enabled ? '#8B5CF6' : '#374151'};border-radius:12px;transition:all .3s;">
                                        <span style="position:absolute;top:2px;left:${f.enabled ? '22px' : '2px'};width:20px;height:20px;background:#fff;border-radius:50%;transition:all .3s;"></span>
                                    </span>
                                </label>
                            </div>
                        `).join('')}
                    </div>
                </div>
            `).join('')}
        </div>`;

        // Feature Toggle Events
        el.querySelectorAll('input[data-feature]').forEach(input => {
            input.addEventListener('change', async () => {
                const feature = input.dataset.feature;
                const enabled = input.checked;
                const track = input.nextElementSibling;
                const knob = track?.querySelector('span');
                
                // Optimistic UI
                track.style.background = enabled ? '#8B5CF6' : '#374151';
                if (knob) knob.style.left = enabled ? '22px' : '2px';
                const dot = input.closest('div[style*="display:flex"]')?.querySelector('span[style*="font-size:13px"]');
                if (dot) { dot.textContent = enabled ? '●' : '○'; dot.style.color = enabled ? '#10b981' : '#ef4444'; }

                try {
                    const r = await fetch(`/api/v1/admin/plan/features/${feature}`, {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('token') },
                        body: JSON.stringify({ enabled }),
                    });
                    const d = await r.json();
                    if (!d.success) {
                        // Revert
                        input.checked = !enabled;
                        track.style.background = !enabled ? '#8B5CF6' : '#374151';
                        if (knob) knob.style.left = !enabled ? '22px' : '2px';
                        this._toast('❌ ' + (d.error || 'Fehler'), 'error');
                    } else {
                        this._toast(`✅ ${feature} ${enabled ? 'aktiviert' : 'deaktiviert'}`, 'success');
                        window.PlanCheck.invalidate();
                    }
                } catch (e) {
                    input.checked = !enabled;
                    this._toast('❌ Netzwerkfehler', 'error');
                }
            });
        });
    },

    // ─── TAB 4: UPGRADE ───────────────────────────────────
    renderUpgrade(el) {
        const upgrades = this.planData?.upgrades || [];
        const currentPlan = this.planData?.plan?.key || 'free';
        const plans = this.featuresData?.plans || {};

        if (!upgrades.length && currentPlan === 'business') {
            el.innerHTML = '<div style="text-align:center;padding:40px;"><span style="font-size:48px;">🎉</span><h3 style="color:#fff;margin:16px 0 8px;">Du hast den höchsten Plan!</h3><p style="color:#94a3b8;">Alle Features sind freigeschaltet.</p></div>';
            return;
        }

        el.innerHTML = `
        <div style="display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));">
            ${upgrades.map(u => `
                <div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:24px;display:flex;flex-direction:column;">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
                        <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:${u.badge_color};"></span>
                        <h3 style="color:#fff;font-size:18px;margin:0;">${u.name}</h3>
                    </div>
                    <p style="color:#94a3b8;font-size:13px;margin:0 0 16px;flex:1;">${u.description}</p>
                    <div style="margin-bottom:16px;">
                        <span style="color:#fff;font-size:28px;font-weight:700;">${u.price_monthly}€</span>
                        <span style="color:#94a3b8;font-size:13px;">/Monat</span>
                        ${u.price_yearly ? `<br><span style="color:#64748b;font-size:12px;">${u.price_yearly}€/Jahr (spare ${Math.round((1 - u.price_yearly / (u.price_monthly * 12)) * 100)}%)</span>` : ''}
                    </div>
                    <div style="font-size:13px;color:#94a3b8;margin-bottom:20px;">
                        <div style="padding:4px 0;">👥 Bis ${u.member_limit} Mitglieder</div>
                        <div style="padding:4px 0;">⚡ ${u.credits} Credits/Monat</div>
                    </div>
                    <button onclick="window.PageAdminUpgrade.startUpgrade('${u.plan}')" style="padding:12px;border:none;border-radius:10px;background:linear-gradient(135deg,${u.badge_color},${u.badge_color}dd);color:#fff;font-size:14px;font-weight:600;cursor:pointer;text-align:center;">
                        Auf ${u.name} upgraden
                    </button>
                </div>
            `).join('')}
        </div>`;
    },

    async startUpgrade(plan) {
        try {
            const r = await fetch('/api/v1/admin/billing/checkout', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('token') },
                body: JSON.stringify({ plan }),
            });
            const d = await r.json();
            if (d.success && d.data?.checkout_url) {
                window.location.href = d.data.checkout_url;
            } else {
                this._toast('Stripe Checkout ist noch nicht konfiguriert. Kontaktiere den Support.', 'error');
            }
        } catch (e) {
            this._toast('Fehler beim Starten des Checkouts: ' + e.message, 'error');
        }
    },

    // ─── HELPERS ───────────────────────────────────────────
    _card(title, value, extra) {
        return `<div style="background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:16px;">
            <div style="color:#94a3b8;font-size:13px;margin-bottom:6px;">${title}</div>
            <div style="color:#fff;font-size:20px;font-weight:600;margin-bottom:8px;">${value}</div>
            ${extra || ''}
        </div>`;
    },

    _progressBar(percent, color) {
        return `<div style="height:6px;background:rgba(255,255,255,.1);border-radius:3px;overflow:hidden;">
            <div style="height:100%;width:${Math.min(percent, 100)}%;background:${color};border-radius:3px;transition:width .5s;"></div>
        </div>`;
    },

    _toggle(id, label, checked) {
        return `<div style="display:flex;align-items:center;justify-content:space-between;padding:4px 0;">
            <span style="color:#e2e8f0;font-size:14px;">${label}</span>
            <label style="position:relative;display:inline-block;width:44px;height:24px;cursor:pointer;">
                <input type="checkbox" id="${id}" ${checked ? 'checked' : ''} style="opacity:0;width:0;height:0;">
                <span class="tog-track" style="position:absolute;inset:0;background:${checked ? '#8B5CF6' : '#374151'};border-radius:12px;transition:all .3s;">
                    <span style="position:absolute;top:2px;left:${checked ? '22px' : '2px'};width:20px;height:20px;background:#fff;border-radius:50%;transition:all .3s;"></span>
                </span>
            </label>
        </div>`;
    },

    _bindToggle(id, extraFn) {
        const input = document.getElementById(id);
        if (!input) return;
        input.addEventListener('change', () => {
            const track = input.nextElementSibling;
            const knob = track?.querySelector('span');
            track.style.background = input.checked ? '#8B5CF6' : '#374151';
            if (knob) knob.style.left = input.checked ? '22px' : '2px';
            if (extraFn) extraFn();
        });
    },

    _inputStyle() {
        return 'width:100%;padding:10px 12px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:8px;color:#fff;font-size:14px;outline:none;box-sizing:border-box;';
    },

    _selectStyle() {
        return 'width:100%;padding:10px 12px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:8px;color:#fff;font-size:14px;outline:none;box-sizing:border-box;appearance:auto;';
    },

    _toast(msg, type) {
        const t = document.createElement('div');
        t.style.cssText = `position:fixed;bottom:24px;right:24px;padding:14px 20px;border-radius:10px;font-size:14px;z-index:10001;animation:fadeIn .3s;max-width:400px;
            ${type === 'success' ? 'background:rgba(16,185,129,.9);color:#fff;' : 'background:rgba(239,68,68,.9);color:#fff;'}`;
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 3000);
    },
};

// Route registrieren
if (window.routes) {
    window.routes['/admin/upgrade'] = {
        title: 'Plan & Einstellungen',
        render: (c) => window.PageAdminUpgrade.render(c),
    };
}
