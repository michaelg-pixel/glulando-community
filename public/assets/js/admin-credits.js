/**
 * glulando SPA — SuperAdmin Credit-Kalkulator v2.1
 * Marge-Schutz Dashboard + Pakete-Verwaltung — NUR SuperAdmin.
 *
 * Features:
 * - Übersicht: Guthaben, Verbrauch, Marge-Warnungen
 * - Pakete: Credit-Pakete verwalten (CRUD) + Gebühren Stripe/DS24
 * - Feature-Kosten nach Kategorie mit Marge-Anzeige
 * - Inline-Editor: Credits pro Feature anpassen
 * - API-Provider Kosten-Übersicht
 * - Telefonie: Retell AI KI-Telefon-Agent
 *
 * REGEL: Dateien unter 300 Zeilen!
 */

const CATEGORY_LABELS = {
    web: '🌐 Web-Generierung', webinar: '🎥 Webinar', course: '📚 Videokurs',
    vsl: '🎬 VSL', voice: '🎧 Voice & Audio', image: '🖼️ Bild',
    content: '📝 Content', analysis: '📊 Analyse', affiliate: '🤝 Affiliate',
    chat: '💬 Chat', business: '💼 Business', media: '🎨 Media',
    telephony: '📞 Telefonie',
};

const MARGIN_COLOR = pct => pct >= 30 ? 'var(--success)' : pct >= 15 ? 'var(--warning)' : 'var(--danger)';

// ═══════════════════════════════════════════════════
// SUPERADMIN: CREDIT-KALKULATOR HAUPTSEITE
// ═══════════════════════════════════════════════════
async function PageAdminCredits(_, el) {
    Layout.setTitle('Credits & Pakete');
    el.innerHTML = `
    <h1 class="page-title">💎 Credits & Pakete</h1>
    <div class="tabs mb-4" id="credit-tabs">
        <button class="tab active" data-tab="overview">Uebersicht</button>
        <button class="tab" data-tab="packages">Pakete</button>
        <button class="tab" data-tab="costs">Feature-Preise</button>
        <button class="tab" data-tab="providers">API-Kosten</button>
        <button class="tab" data-tab="telephony">📞 Telefonie</button>
    </div>
    <div id="credit-tab-content"><div class="skeleton" style="height:400px"></div></div>`;

    const tabsEl = document.getElementById('credit-tabs');
    let currentTab = 'overview';

    tabsEl.addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        tabsEl.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        currentTab = e.target.dataset.tab;
        loadTab(currentTab);
    });

    async function loadTab(tab) {
        const area = document.getElementById('credit-tab-content');
        area.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        if (tab === 'overview') await renderOverview(area);
        else if (tab === 'packages') await renderPackages(area);
        else if (tab === 'costs') await renderCosts(area);
        else if (tab === 'providers') await renderProviders(area);
        else if (tab === 'telephony') await renderTelephony(area);
    }

    loadTab('overview');
}

// ═══════════════════════════════════════════════════
// TAB 1: ÜBERSICHT
// ═══════════════════════════════════════════════════
async function renderOverview(area) {
    const data = await API.get('/admin/credits/overview');
    if (!data) { area.innerHTML = '<div class="text-muted">Fehler beim Laden.</div>'; return; }
    const b = data.balance || {};
    const u = data.usage_30d || {};
    const warnings = data.margin_warnings || [];
    const overrides = data.custom_prices || [];

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">💎 Guthaben</div><div class="kpi-value">${b.current ?? 0}</div><div class="kpi-sub">Credits</div></div>
        <div class="card kpi-card"><div class="kpi-label">📉 Verbrauch 30T</div><div class="kpi-value">${u.total_credits ?? 0}</div><div class="kpi-sub">Credits</div></div>
        <div class="card kpi-card"><div class="kpi-label">💰 Umsatz 30T</div><div class="kpi-value">€${u.estimated_revenue ?? '0.00'}</div><div class="kpi-sub">geschaetzt</div></div>
        <div class="card kpi-card"><div class="kpi-label">📊 Marge 30T</div><div class="kpi-value" style="color:${MARGIN_COLOR(u.estimated_revenue > 0 ? (u.estimated_margin / u.estimated_revenue * 100) : 100)}">€${u.estimated_margin ?? '0.00'}</div><div class="kpi-sub">API-Kosten: €${u.estimated_cost ?? '0.00'}</div></div>
    </div>

    ${warnings.length ? `
    <div class="card mb-4" style="border-left:4px solid var(--danger);">
        <div class="card-header"><h3>⚠️ Marge-Warnungen (${warnings.length})</h3></div>
        <div class="card-body">
            ${warnings.map(w => `
                <div class="flex justify-between items-center mb-2">
                    <span class="text-sm">${H.esc(w.description)} <span class="text-muted">(${w.feature_key})</span></span>
                    <span class="badge" style="background:${MARGIN_COLOR(w.margin_pct)};color:#fff;">${w.margin_pct}% Marge</span>
                </div>
            `).join('')}
            <div class="text-sm text-muted mt-3">💡 Features mit weniger als 15% Marge — Preis erhoehen empfohlen.</div>
        </div>
    </div>` : ''}

    ${overrides.length ? `
    <div class="card mb-4">
        <div class="card-header"><h3>✏️ Eigene Preise (${overrides.length})</h3></div>
        <div class="card-body">
            ${overrides.map(o => `
                <div class="flex justify-between items-center mb-2">
                    <span class="text-sm">${H.esc(o.description)} <span class="text-muted">(${o.feature_key})</span></span>
                    <span class="text-sm">${o.credits_override} Credits <span class="text-muted">(Default: ${o.default_credits})</span></span>
                </div>
            `).join('')}
        </div>
    </div>` : ''}

    <div class="card">
        <div class="card-header"><h3>📊 Top-Features 30 Tage</h3></div>
        <div class="card-body">
            ${(u.by_feature || []).length ? u.by_feature.map(f => `
                <div class="flex justify-between items-center mb-2">
                    <span class="text-sm">${H.esc(f.description || f.feature_key)}</span>
                    <span class="text-sm font-semibold">${f.total_credits} Credits <span class="text-muted">(${f.call_count}x)</span></span>
                </div>
            `).join('') : '<span class="text-muted text-sm">Noch keine Daten</span>'}
        </div>
    </div>`;
}

// ═══════════════════════════════════════════════════
// TAB 2: PAKETE → in admin-credit-packages.js
// ═══════════════════════════════════════════════════
// renderPackages() ist in admin-credit-packages.js definiert

// ═══════════════════════════════════════════════════
// TAB 3: FEATURE-PREISE MIT INLINE-EDITOR
// ═══════════════════════════════════════════════════
async function renderCosts(area) {
    const data = await API.get('/admin/credits/costs');
    if (!data) { area.innerHTML = '<div class="text-muted">Fehler beim Laden.</div>'; return; }
    const costs = data.costs || {};
    const summary = data.summary || {};

    area.innerHTML = `
    <div class="flex justify-between items-center mb-3">
        <div class="text-sm text-muted">
            ${summary.total_features} Features | ${summary.custom_prices} eigene Preise | 
            <span style="color:${summary.margin_warnings > 0 ? 'var(--danger)' : 'var(--success)'}">
                ${summary.margin_warnings} Warnungen
            </span> | 1 Credit = €${summary.credit_value}
        </div>
        <select class="form-select" id="cost-category-filter" style="width:auto;padding:4px 8px;font-size:13px;">
            <option value="">Alle Kategorien</option>
            ${Object.keys(costs).map(c => `<option value="${c}">${CATEGORY_LABELS[c] || c}</option>`).join('')}
        </select>
    </div>
    <div id="costs-list"></div>`;

    function renderCategory(category, items) {
        return `
        <div class="card mb-4">
            <div class="card-header"><h3>${CATEGORY_LABELS[category] || category}</h3></div>
            <div class="card-body" style="padding:0;">
                <table style="width:100%;border-collapse:collapse;">
                    <thead><tr style="background:var(--bg-secondary);">
                        <th style="padding:8px 12px;text-align:left;font-size:12px;">Feature</th>
                        <th style="padding:8px 12px;text-align:center;font-size:12px;">Credits</th>
                        <th style="padding:8px 12px;text-align:center;font-size:12px;">Min</th>
                        <th style="padding:8px 12px;text-align:right;font-size:12px;">API-Kosten</th>
                        <th style="padding:8px 12px;text-align:right;font-size:12px;">Einnahme</th>
                        <th style="padding:8px 12px;text-align:center;font-size:12px;">Marge</th>
                        <th style="padding:8px 12px;text-align:center;font-size:12px;">Aktion</th>
                    </tr></thead>
                    <tbody>
                        ${items.map(f => `
                        <tr style="border-bottom:1px solid var(--border);" data-key="${f.feature_key}">
                            <td style="padding:8px 12px;">
                                <div class="text-sm font-semibold">${H.esc(f.description)}</div>
                                <div class="text-xs text-muted">${f.feature_key}${f.has_override ? ' ✏️' : ''}</div>
                            </td>
                            <td style="padding:8px 12px;text-align:center;">
                                <input type="number" class="credit-input" data-key="${f.feature_key}" data-min="${f.min_credits}" 
                                       value="${f.credits}" min="${f.min_credits}" max="999" 
                                       style="width:60px;text-align:center;padding:4px;border:1px solid var(--border);border-radius:4px;font-size:14px;font-weight:600;">
                            </td>
                            <td style="padding:8px 12px;text-align:center;font-size:12px;color:var(--text-secondary);">${f.min_credits}</td>
                            <td style="padding:8px 12px;text-align:right;font-size:13px;">€${f.api_cost_eur.toFixed(2)}</td>
                            <td style="padding:8px 12px;text-align:right;font-size:13px;">€${f.revenue_eur.toFixed(2)}</td>
                            <td style="padding:8px 12px;text-align:center;">
                                <span class="badge" style="background:${MARGIN_COLOR(f.margin_pct)};color:#fff;font-size:11px;">
                                    ${f.margin_pct}%
                                </span>
                            </td>
                            <td style="padding:8px 12px;text-align:center;">
                                <button class="btn btn-ghost btn-sm save-credit" data-key="${f.feature_key}" style="font-size:12px;padding:2px 8px;" disabled>💾</button>
                                ${f.has_override ? `<button class="btn btn-ghost btn-sm reset-credit" data-key="${f.feature_key}" style="font-size:12px;padding:2px 8px;" title="Zuruecksetzen">↩️</button>` : ''}
                            </td>
                        </tr>`).join('')}
                    </tbody>
                </table>
            </div>
        </div>`;
    }

    function renderAll(filter) {
        const list = document.getElementById('costs-list');
        let html = '';
        for (const [cat, items] of Object.entries(costs)) {
            if (filter && cat !== filter) continue;
            html += renderCategory(cat, items);
        }
        list.innerHTML = html;
        attachCostHandlers();
    }

    function attachCostHandlers() {
        document.querySelectorAll('.credit-input').forEach(inp => {
            inp.addEventListener('input', () => {
                const row = inp.closest('tr');
                const saveBtn = row.querySelector('.save-credit');
                const min = parseInt(inp.dataset.min);
                const val = parseInt(inp.value) || 0;
                const apiCost = parseFloat(row.querySelector('td:nth-child(4)').textContent.replace('€',''));
                const revenue = val * 0.09;
                const margin = revenue > 0 ? Math.round((revenue - apiCost) / revenue * 100) : 0;
                const marginBadge = row.querySelector('td:nth-child(6) .badge');
                if (marginBadge) { marginBadge.textContent = margin + '%'; marginBadge.style.background = MARGIN_COLOR(margin); }
                row.querySelector('td:nth-child(5)').textContent = '€' + revenue.toFixed(2);
                if (val < min) { inp.style.borderColor = 'var(--danger)'; saveBtn.disabled = true; }
                else { inp.style.borderColor = 'var(--border)'; saveBtn.disabled = false; }
            });
        });

        document.querySelectorAll('.save-credit').forEach(btn => {
            btn.addEventListener('click', async () => {
                const key = btn.dataset.key;
                const inp = document.querySelector(`.credit-input[data-key="${key}"]`);
                const credits = parseInt(inp.value);
                btn.disabled = true; btn.textContent = '⏳';
                const res = await API.post(`/admin/credits/costs/${key}`, { credits });
                if (res) {
                    if (res.corrected) Toast.info(`Marge-Schutz: auf ${res.credits} Credits angehoben.`);
                    else if (res.warning) Toast.info(res.warning);
                    else Toast.success(`${key}: ${res.credits} Credits gespeichert!`);
                    inp.value = res.credits;
                }
                btn.textContent = '💾'; btn.disabled = true;
            });
        });

        document.querySelectorAll('.reset-credit').forEach(btn => {
            btn.addEventListener('click', async () => {
                const key = btn.dataset.key;
                if (!confirm(`"${key}" auf Plattform-Default zuruecksetzen?`)) return;
                await API.del(`/admin/credits/costs/${key}`);
                Toast.success('Zurueckgesetzt!');
                renderCosts(document.getElementById('credit-tab-content'));
            });
        });
    }

    document.getElementById('cost-category-filter').addEventListener('change', (e) => renderAll(e.target.value));
    renderAll('');
}

// ═══════════════════════════════════════════════════
// TAB 4: API-PROVIDER KOSTEN
// ═══════════════════════════════════════════════════
async function renderProviders(area) {
    const data = await API.get('/admin/credits/providers');
    if (!data) { area.innerHTML = '<div class="text-muted">Fehler beim Laden.</div>'; return; }
    const providers = data.providers || {};
    const providerLabels = {
        gemini: '🟢 Google Gemini', openai: '🟣 OpenAI', anthropic: '🟠 Anthropic Claude',
        elevenlabs: '🎤 ElevenLabs', fal: '🎨 Fal.ai', bunny: '🐰 Bunny.net',
        ffmpeg: '🎬 FFmpeg (Server)', google_slides: '📊 Google Slides', remotion: '🎞️ Remotion',
    };

    area.innerHTML = `
    <div class="text-sm text-muted mb-3">Echte API-Kosten der integrierten Provider. 1 Credit = €${data.credit_value}</div>
    ${Object.entries(providers).map(([provider, actions]) => `
        <div class="card mb-3">
            <div class="card-header"><h3>${providerLabels[provider] || provider}</h3></div>
            <div class="card-body" style="padding:0;">
                <table style="width:100%;border-collapse:collapse;">
                    <thead><tr style="background:var(--bg-secondary);">
                        <th style="padding:6px 12px;text-align:left;font-size:12px;">Aktion</th>
                        <th style="padding:6px 12px;text-align:right;font-size:12px;">Kosten</th>
                        <th style="padding:6px 12px;text-align:left;font-size:12px;">Einheit</th>
                        <th style="padding:6px 12px;text-align:left;font-size:12px;">Hinweis</th>
                    </tr></thead>
                    <tbody>
                        ${actions.map(a => `
                        <tr style="border-bottom:1px solid var(--border);">
                            <td style="padding:6px 12px;font-size:13px;">${H.esc(a.description)}</td>
                            <td style="padding:6px 12px;text-align:right;font-weight:600;font-size:13px;">€${a.cost_eur.toFixed(4)}</td>
                            <td style="padding:6px 12px;font-size:12px;color:var(--text-secondary);">${a.cost_unit}</td>
                            <td style="padding:6px 12px;font-size:11px;color:var(--text-secondary);">${H.esc(a.notes || '')}</td>
                        </tr>`).join('')}
                    </tbody>
                </table>
            </div>
        </div>
    `).join('')}`;
}

// ═══════════════════════════════════════════════════
// TAB 5: TELEFONIE → in admin-telephony.js
// ═══════════════════════════════════════════════════
// renderTelephony() ist in admin-telephony.js definiert

// ═══════════════════════════════════════════════════
// ROUTE REGISTRIEREN — NUR SUPERADMIN
// ═══════════════════════════════════════════════════
Router.add('/superadmin/credits', PageAdminCredits, { auth: true, superadmin: true });
