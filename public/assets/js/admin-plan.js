/**
 * glulando SPA — Plan & Upgrade v1
 * Feature-Gating UI fuer Admin-Dashboard
 *
 * - Aktueller Plan + Usage
 * - Feature-Gruppen mit Lock/Unlock Status
 * - Upgrade-Flow mit Preisvergleich
 * - PlanGuard Frontend-Utility (window.PlanCheck)
 */

// ═══════════════════════════════════════════════════
// PLAN CHECK UTILITY (global verfuegbar)
// ═══════════════════════════════════════════════════
window.PlanCheck = {
    _cache: null,
    _cacheTime: 0,

    /** Laedt alle Features (cached fuer 60s) */
    async loadFeatures() {
        const now = Date.now();
        if (this._cache && (now - this._cacheTime) < 60000) return this._cache;
        try {
            const data = await API.get('/admin/plan/features');
            this._cache = data;
            this._cacheTime = now;
            return data;
        } catch (e) {
            console.warn('PlanCheck: Features konnten nicht geladen werden', e);
            return null;
        }
    },

    /** Prueft ob ein Feature freigeschaltet ist */
    async isEnabled(feature) {
        const data = await this.loadFeatures();
        if (!data?.groups) return true; // Fallback: erlauben
        for (const g of data.groups) {
            const f = g.features.find(f => f.feature === feature);
            if (f) return f.enabled;
        }
        return true;
    },

    /** Zeigt Upgrade-Modal wenn Feature gesperrt */
    async requireFeature(feature) {
        const enabled = await this.isEnabled(feature);
        if (enabled) return true;
        try {
            const res = await API.post('/admin/plan/check', { feature });
            if (res?.allowed) return true;
            this.showUpgradeModal(feature, res);
            return false;
        } catch (e) {
            return true; // Fallback: erlauben
        }
    },

    /** Upgrade-Modal anzeigen */
    showUpgradeModal(feature, checkResult) {
        const planNames = { free: 'Free', starter: 'Starter', pro: 'Professional', business: 'Business' };
        const featureNames = {
            community_feed: 'Community Feed', video_courses: 'Video-Kurse', webinars: 'Webinare',
            vsl: 'Video Sales Letters', landing_pages: 'Landing Pages', ki_coach: 'KI-Coach',
            ai_agent: 'KI-Agent', voice_clone: 'Voice Clone', auto_pilot: 'Auto-Pilot',
            contentflow: 'ContentFlow', smart_crm: 'SmartCRM', smart_booking: 'SmartBooking',
            email_automation: 'E-Mail Automatisierung', affiliate_system: 'Affiliate System',
            custom_domain: 'Eigene Domain', rag_knowledge: 'Wissensdatenbank',
            advanced_analytics: 'Erweiterte Analytics', support_system: 'Support-System',
            buddy_system: 'Buddy System', gamification: 'Gamification', onboarding_flow: 'Onboarding',
            white_label: 'White-Label',
        };
        const fName = featureNames[feature] || feature;
        const reqPlan = checkResult?.required_plan || 'starter';
        const pName = planNames[reqPlan] || reqPlan;
        const price = checkResult?.upgrade?.price_monthly || 199;
        const color = checkResult?.upgrade?.badge_color || '#3B82F6';

        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay active';
        overlay.innerHTML = `
        <div class="modal" style="max-width:480px;">
            <div class="modal-header" style="border-bottom:3px solid ${color};">
                <h3 style="margin:0;">🔒 Feature gesperrt</h3>
                <button class="btn btn-ghost btn-sm modal-close">&times;</button>
            </div>
            <div class="modal-body" style="text-align:center;padding:32px 24px;">
                <div style="font-size:48px;margin-bottom:16px;">🚀</div>
                <h2 style="margin:0 0 8px;">${H.esc(fName)}</h2>
                <p class="text-muted" style="margin:0 0 24px;">
                    Dieses Feature ist ab dem <span class="badge" style="background:${color};color:#fff;">${H.esc(pName)}</span> Plan verfuegbar.
                </p>
                <div class="card" style="background:var(--bg-secondary);text-align:left;padding:20px;margin-bottom:24px;">
                    <div class="flex justify-between items-center mb-2">
                        <span class="font-semibold">${H.esc(pName)} Plan</span>
                        <span class="font-semibold" style="font-size:20px;color:${color};">ab ${price > 0 ? price + ' EUR/Mo' : 'Kostenlos'}</span>
                    </div>
                    <div class="text-sm text-muted">${checkResult?.upgrade?.description || 'Alle Features inklusive + mehr Kapazitaet'}</div>
                </div>
                <div class="flex gap-3 justify-center">
                    <button class="btn btn-primary" onclick="Router.navigate('/admin/upgrade');this.closest('.modal-overlay').remove();">
                        Alle Plaene vergleichen
                    </button>
                    <button class="btn btn-secondary modal-close">Spaeter</button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(overlay);
        overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => overlay.remove()));
        overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
    },

    /** Cache invalidieren (nach Plan-Wechsel) */
    invalidate() { this._cache = null; this._cacheTime = 0; }
};

// ═══════════════════════════════════════════════════
// ADMIN: PLAN & FEATURES SEITE
// ═══════════════════════════════════════════════════
async function PageAdminUpgrade(_, el) {
    Layout.setTitle('Plan & Features');
    el.innerHTML = '<div class="skeleton" style="height:500px"></div>';

    const [planData, featureData] = await Promise.all([
        API.get('/admin/plan/current'),
        API.get('/admin/plan/features'),
    ]);

    if (!planData?.plan) {
        el.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Plan-Daten nicht verfuegbar</h3></div>';
        return;
    }

    const plan = planData.plan;
    const usage = planData.usage;
    const upgrades = planData.upgrades || [];
    const groups = featureData?.groups || [];
    const allPlans = featureData?.plans || {};

    // Plan-Badge Farben
    const planBadge = (key, name) => {
        const colors = { free: '#6B7280', starter: '#3B82F6', pro: '#8B5CF6', business: '#F59E0B', enterprise: '#EF4444' };
        return `<span class="badge" style="background:${colors[key] || '#6B7280'};color:#fff;font-size:13px;padding:4px 12px;">${H.esc(name)}</span>`;
    };

    // Progress Bar Helper
    const progressBar = (percent, color) => {
        const c = percent >= 90 ? 'var(--danger)' : percent >= 70 ? 'var(--warning)' : (color || 'var(--primary)');
        return `<div style="height:8px;background:var(--border);border-radius:4px;overflow:hidden;"><div style="height:100%;width:${Math.min(percent, 100)}%;background:${c};border-radius:4px;transition:width 0.5s;"></div></div>`;
    };

    // Feature Icon Helper
    const featureIcon = (enabled, locked) => {
        if (locked) return '<span style="font-size:18px;opacity:0.4;">🔒</span>';
        if (enabled) return '<span style="font-size:18px;">✅</span>';
        return '<span style="font-size:18px;opacity:0.4;">⬜</span>';
    };

    const groupIcons = { community: '👥', content: '📚', ki: '🤖', business: '💼', advanced: '⚙️' };

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0;">📋 Plan & Features</h1>
        ${planBadge(plan.key, plan.name)}
    </div>

    <!-- Usage Overview -->
    <div class="grid-3 mb-4">
        <div class="card kpi-card">
            <div class="kpi-label">Mitglieder</div>
            <div class="kpi-value">${usage.members} <span class="text-sm text-muted font-normal">/ ${usage.member_limit}</span></div>
            <div style="margin-top:8px;">${progressBar(usage.member_percent)}</div>
        </div>
        <div class="card kpi-card">
            <div class="kpi-label">Features aktiv</div>
            <div class="kpi-value">${usage.features_enabled} <span class="text-sm text-muted font-normal">/ ${usage.features_total}</span></div>
            <div style="margin-top:8px;">${progressBar((usage.features_enabled / Math.max(usage.features_total, 1)) * 100, '#10B981')}</div>
        </div>
        <div class="card kpi-card">
            <div class="kpi-label">Credits</div>
            <div class="kpi-value">${usage.credits_balance.toLocaleString('de-DE')}</div>
            <div class="text-sm text-muted" style="margin-top:4px;">${plan.credits_monthly > 0 ? plan.credits_monthly + ' / Monat inkl.' : 'Credits separat'}</div>
        </div>
    </div>

    <!-- Feature Groups -->
    <h2 style="font-size:18px;margin:24px 0 12px;">Feature-Uebersicht</h2>
    <div id="feature-groups"></div>

    <!-- Upgrade Section -->
    ${upgrades.length > 0 ? `
    <h2 style="font-size:18px;margin:32px 0 12px;">🚀 Upgrade-Optionen</h2>
    <div class="grid-${Math.min(upgrades.length, 3)} mb-4" id="upgrade-cards"></div>
    ` : '<div class="card mb-4" style="border-left:4px solid #10B981;"><div class="card-body"><strong>✅ Du nutzt den hoechsten verfuegbaren Plan!</strong></div></div>'}
    `;

    // Render Feature Groups
    const fgEl = document.getElementById('feature-groups');
    fgEl.innerHTML = groups.map(g => {
        const enabledCount = g.features.filter(f => f.enabled).length;
        const totalCount = g.features.length;
        return `
        <div class="card mb-3">
            <div class="card-header" style="cursor:pointer;" data-toggle-group="${g.key}">
                <div class="flex justify-between items-center">
                    <h3 style="margin:0;">${groupIcons[g.key] || '📦'} ${H.esc(g.label)}</h3>
                    <div class="flex items-center gap-2">
                        <span class="badge badge-${enabledCount === totalCount ? 'success' : 'neutral'}">${enabledCount}/${totalCount}</span>
                        <span class="text-muted" id="chevron-${g.key}">▼</span>
                    </div>
                </div>
            </div>
            <div class="card-body" id="group-body-${g.key}">
                ${g.features.map(f => {
                    const planNames = { free: 'Free', starter: 'Starter', pro: 'Pro', business: 'Business', enterprise: 'Enterprise' };
                    return `
                    <div class="flex justify-between items-center" style="padding:10px 0;border-bottom:1px solid var(--border);">
                        <div class="flex items-center gap-3">
                            ${featureIcon(f.enabled, f.locked)}
                            <div>
                                <div class="font-semibold text-sm">${H.esc(f.name)}</div>
                                ${f.limit !== null && f.usage !== null ? `<div class="text-xs text-muted">${f.usage}/${f.limit} genutzt</div>` : ''}
                                ${f.overridden ? '<span class="badge badge-info" style="font-size:10px;padding:1px 6px;">Override</span>' : ''}
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            ${f.locked ? `<span class="badge badge-neutral text-xs">ab ${planNames[f.required_plan] || f.required_plan}</span>` : '<span class="badge badge-success text-xs">Aktiv</span>'}
                            ${f.sidebar_route && f.enabled ? `<a href="${f.sidebar_route}" data-link class="btn btn-ghost btn-sm" style="padding:2px 6px;font-size:11px;">→</a>` : ''}
                        </div>
                    </div>`;
                }).join('')}
            </div>
        </div>`;
    }).join('');

    // Collapsible Groups
    fgEl.querySelectorAll('[data-toggle-group]').forEach(header => {
        header.addEventListener('click', () => {
            const key = header.dataset.toggleGroup;
            const body = document.getElementById(`group-body-${key}`);
            const chevron = document.getElementById(`chevron-${key}`);
            if (body.style.display === 'none') {
                body.style.display = ''; chevron.textContent = '▼';
            } else {
                body.style.display = 'none'; chevron.textContent = '▶';
            }
        });
    });

    // Render Upgrade Cards
    if (upgrades.length > 0) {
        const ucEl = document.getElementById('upgrade-cards');
        ucEl.innerHTML = upgrades.map((u, i) => `
            <div class="card" style="border-top:4px solid ${u.badge_color};${i === 0 ? 'box-shadow:0 4px 12px rgba(0,0,0,0.1);' : ''}">
                <div class="card-body" style="text-align:center;padding:28px 20px;">
                    <div class="badge" style="background:${u.badge_color};color:#fff;font-size:14px;padding:4px 16px;margin-bottom:12px;">${H.esc(u.name)}</div>
                    <div style="font-size:32px;font-weight:800;margin:8px 0;">${u.price_monthly} EUR<span class="text-sm text-muted font-normal">/Mo</span></div>
                    <div class="text-sm text-muted mb-3">${u.price_yearly > 0 ? 'oder ' + u.price_yearly + ' EUR/Jahr' : ''}</div>
                    <div class="text-sm" style="margin-bottom:16px;line-height:1.5;">
                        <div>bis zu <strong>${u.member_limit.toLocaleString('de-DE')}</strong> Mitglieder</div>
                        <div><strong>${u.credits.toLocaleString('de-DE')}</strong> Credits/Monat</div>
                        <div class="text-muted" style="margin-top:4px;">${H.esc(u.description || '')}</div>
                    </div>
                    <button class="btn btn-primary" style="width:100%;background:${u.badge_color};border-color:${u.badge_color};" onclick="PlanCheck._startUpgrade('${u.plan}')">
                        Upgrade auf ${H.esc(u.name)}
                    </button>
                </div>
            </div>
        `).join('');
    }
}

// Upgrade starten (Stripe Checkout)
PlanCheck._startUpgrade = async function(plan) {
    try {
        Toast.info('Checkout wird vorbereitet...');
        const res = await API.post('/admin/billing/checkout', { plan });
        if (res?.url) {
            window.location.href = res.url;
        } else if (res?.message) {
            Toast.info(res.message);
        } else {
            Toast.error('Checkout konnte nicht gestartet werden. Bitte kontaktiere den Support.');
        }
    } catch (e) {
        Toast.error('Fehler beim Checkout: ' + (e.message || 'Unbekannt'));
    }
};

// ═══════════════════════════════════════════════════
// REGISTER ROUTE
// ═══════════════════════════════════════════════════
Router.add('/admin/upgrade', PageAdminUpgrade, { auth: true, admin: true });
