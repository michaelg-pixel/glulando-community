/**
 * glulando — SuperAdmin Settings v4.0
 * v4.0: Komplett-Relaunch:
 *   - Credit-Modell entfernt (Credit-Einstellungen, Credit-Pakete raus)
 *   - Staffelpreis-Modell entfernt (PLANS/MEMBER_TIERS nicht mehr angezeigt)
 *   - EIN Abo-Plan (default 69€ netto) mit Live-Brutto-Berechnung
 *   - Founders Lifetime Deal Modul mit Slot-Counter
 *   - Digistore24 als primärer Zahlungsanbieter, Stripe optional
 *   - Audit-Footer (letzte 5 Änderungen inline)
 *   - System-Einstellungen, Audit-Log, Affiliates, Domains, DSGVO bleiben erhalten
 */

// ═══════════════════════════════════════════════════
// HELPER: Netto ↔ Brutto
// ═══════════════════════════════════════════════════
const __taxCalc = (net, rate = 19) => {
    const n = parseFloat(net) || 0;
    const r = parseFloat(rate) || 0;
    return {
        net: n,
        gross: Math.round(n * (1 + r / 100) * 100) / 100,
        tax: Math.round(n * r / 100 * 100) / 100,
        rate: r,
    };
};
const __fmtEur = (v) => new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(parseFloat(v) || 0);

// ═══════════════════════════════════════════════════
// SUPERADMIN: SYSTEM-EINSTELLUNGEN v4.0
// ═══════════════════════════════════════════════════
async function PageSASettings(_, el) {
    Layout.setTitle('System');
    el.innerHTML = `<h1 class="page-title">⚙️ System-Einstellungen</h1>
        <div id="sa-settings"><div class="skeleton" style="height:600px"></div></div>`;

    // Parallel laden
    const [settingsRes, slotsRes, auditRes] = await Promise.all([
        API.get('/superadmin/settings'),
        API.get('/launch/slots').catch(() => ({ total: 100, sold: 0, remaining: 100, pct: 0 })),
        API.get('/superadmin/audit-log?page=1&limit=5').catch(() => ({ logs: [] })),
    ]);

    const s = settingsRes?.settings || {};
    const slots = slotsRes || { total: 100, sold: 0, remaining: 100, pct: 0 };
    const audit = auditRes?.logs || [];
    const area = document.getElementById('sa-settings');
    const mask = (v) => v && v.length > 4 ? '●'.repeat(Math.min(20, v.length - 4)) + v.slice(-4) : v || '';

    // Defaults
    const planNet = parseFloat(s.plan_price_net ?? 69);
    const planTax = parseFloat(s.plan_tax_rate ?? 19);
    const planGross = __taxCalc(planNet, planTax).gross;
    const foundersEnabled = s.founders_deal_enabled === 'true' || s.founders_deal_enabled === '1';
    const foundersNet = parseFloat(s.founders_deal_price_net ?? 199);
    const foundersGross = __taxCalc(foundersNet, planTax).gross;
    const foundersSavings = Math.max(0, (planNet * 24) - foundersNet);

    area.innerHTML = `
    <!-- ═══ BLOCK 1: PLATTFORM ═══ -->
    <div class="card mb-4">
        <div class="card-header"><h3>🌐 Plattform</h3></div>
        <div class="card-body">
            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label">Plattform-Name</label>
                    <input class="form-input" id="ss-name" value="${H.esc(s.platform_name || 'glulando')}">
                </div>
                <div class="form-group">
                    <label class="form-label">Support-E-Mail</label>
                    <input class="form-input" type="email" id="ss-email" value="${H.esc(s.support_email || '')}">
                </div>
            </div>
            <div class="form-group">
                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                    <input type="checkbox" id="ss-maint" ${s.maintenance_mode === 'true' ? 'checked' : ''} style="width:18px;height:18px;">
                    <span class="form-label" style="margin:0;">Maintenance-Mode aktivieren</span>
                </label>
                <div class="form-hint">Alle Nicht-Superadmins sehen eine Wartungsseite.</div>
            </div>
            <button class="btn btn-primary" id="save-platform">💾 Plattform speichern</button>
        </div>
    </div>

    <!-- ═══ BLOCK 2: DER ABO-PLAN ═══ -->
    <div class="card mb-4" style="border-left:4px solid var(--color-primary, #1E40AF);">
        <div class="card-header">
            <h3>💎 Abo-Plan</h3>
            <span class="badge badge-success" style="margin-left:auto;">Aktiv</span>
        </div>
        <div class="card-body">
            <p class="text-sm text-muted mb-4">
                Ein Plan, ein Preis. Kein Credits-System, keine Staffel. Abrechnung monatlich über Digistore24.
            </p>
            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label">Plan-Name</label>
                    <input class="form-input" id="plan-name" value="${H.esc(s.plan_name || 'Glulando Pro')}">
                </div>
                <div class="form-group">
                    <label class="form-label">Digistore24 Produkt-ID</label>
                    <input class="form-input" id="plan-ds-id" value="${H.esc(s.plan_digistore_product_id || '')}" placeholder="z.B. 612345">
                    <div class="form-hint">Aus Digistore24 → Produkt → Einstellungen</div>
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label class="form-label">Preis netto (EUR/Monat)</label>
                    <input class="form-input" type="number" step="0.01" min="0" id="plan-net" value="${planNet.toFixed(2)}">
                </div>
                <div class="form-group">
                    <label class="form-label">USt-Satz (%)</label>
                    <input class="form-input" type="number" step="0.1" min="0" id="plan-tax" value="${planTax}">
                </div>
                <div class="form-group">
                    <label class="form-label">Brutto (live berechnet)</label>
                    <div id="plan-gross-display" style="padding:10px 14px;background:var(--bg-secondary);border-radius:6px;font-weight:600;font-size:16px;">${__fmtEur(planGross)}</div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Kurzbeschreibung (Checkout + Landingpage)</label>
                <textarea class="form-input" id="plan-desc" rows="2" placeholder="z.B. Voller Zugang zur KI-Community-Plattform — ohne Limit.">${H.esc(s.plan_description || '')}</textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Enthaltene Features <span class="text-muted text-sm">(eine pro Zeile)</span></label>
                <textarea class="form-input" id="plan-features" rows="6" placeholder="Unbegrenzte Community-Mitglieder&#10;KI-Agent für Content-Automatisierung&#10;Eigene Subdomain inkl. SSL&#10;Digistore24-Affiliate-Anbindung&#10;Push-Benachrichtigungen&#10;Alle zukünftigen Features inklusive">${H.esc(s.plan_features || '')}</textarea>
            </div>

            <div class="form-group">
                <label class="form-label">Preisanzeige auf Checkout</label>
                <select class="form-input" id="plan-display-mode">
                    <option value="both" ${(s.price_display_mode === 'both' || !s.price_display_mode) ? 'selected' : ''}>Beide (€69 netto · €82,11 brutto)</option>
                    <option value="net" ${s.price_display_mode === 'net' ? 'selected' : ''}>Nur Netto (€69)</option>
                    <option value="gross" ${s.price_display_mode === 'gross' ? 'selected' : ''}>Nur Brutto (€82,11)</option>
                </select>
            </div>

            <div class="flex gap-2 mt-4">
                <button class="btn btn-primary" id="save-plan">💾 Plan speichern</button>
            </div>
        </div>
    </div>

    <!-- ═══ BLOCK 3: FOUNDERS LIFETIME DEAL ═══ -->
    <div class="card mb-4" style="border-left:4px solid #F59E0B;background:linear-gradient(135deg,rgba(245,158,11,0.06) 0%, transparent 60%);">
        <div class="card-header">
            <h3>🚀 Founders Lifetime Deal</h3>
            <label style="margin-left:auto;display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="checkbox" id="founders-enabled" ${foundersEnabled ? 'checked' : ''} style="width:18px;height:18px;">
                <span id="founders-status-label" class="text-sm font-semibold">${foundersEnabled ? '🟢 Aktiv' : '⚪ Inaktiv'}</span>
            </label>
        </div>
        <div class="card-body">
            <p class="text-sm text-muted mb-4">
                <strong>Einmalig zahlen — lebenslang nutzen.</strong> Limitiertes Kontingent für die ersten Kunden. 
                Wenn alle Plätze weg sind, verschwindet das Angebot automatisch.
            </p>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label">Name des Deals</label>
                    <input class="form-input" id="founders-name" value="${H.esc(s.founders_deal_name || 'Founders Lifetime Deal')}">
                </div>
                <div class="form-group">
                    <label class="form-label">Digistore24 Produkt-ID (Lifetime)</label>
                    <input class="form-input" id="founders-ds-id" value="${H.esc(s.founders_deal_digistore_product_id || '')}" placeholder="z.B. 612346">
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label class="form-label">Preis netto (einmalig)</label>
                    <input class="form-input" type="number" step="1" min="0" id="founders-net" value="${foundersNet.toFixed(2)}">
                </div>
                <div class="form-group">
                    <label class="form-label">Brutto (live)</label>
                    <div id="founders-gross-display" style="padding:10px 14px;background:var(--bg-secondary);border-radius:6px;font-weight:600;font-size:16px;">${__fmtEur(foundersGross)}</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Ersparnis vs. Abo (24 Mo)</label>
                    <div id="founders-savings" style="padding:10px 14px;background:#FEF3C7;color:#92400E;border-radius:6px;font-weight:600;font-size:16px;">${__fmtEur(foundersSavings)}</div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Kurzbeschreibung</label>
                <textarea class="form-input" id="founders-desc" rows="2" placeholder="z.B. Einmalig zahlen — für immer dabei. Kein Abo, keine monatlichen Kosten.">${H.esc(s.founders_deal_description || '')}</textarea>
            </div>

            <!-- Slot-Counter -->
            <div style="background:var(--bg-secondary);padding:16px;border-radius:8px;margin:16px 0;">
                <div class="flex justify-between items-center mb-2">
                    <strong style="font-size:14px;">📊 Kontingent-Tracker</strong>
                    <span class="text-sm">
                        <strong id="slots-sold-display">${slots.sold || 0}</strong>
                        von <strong id="slots-total-display">${slots.total || 100}</strong> verkauft ·
                        <span class="text-muted"><span id="slots-remaining-display">${slots.remaining || 100}</span> frei</span>
                    </span>
                </div>
                <div style="background:rgba(0,0,0,0.08);height:10px;border-radius:5px;overflow:hidden;">
                    <div id="slots-progress-bar" style="background:linear-gradient(90deg,#F59E0B,#EF4444);height:100%;width:${slots.pct || 0}%;transition:width 0.4s ease;"></div>
                </div>
                <div class="grid-3" style="margin-top:12px;">
                    <div class="form-group" style="margin:0;">
                        <label class="form-label text-sm">Gesamt-Plätze</label>
                        <input class="form-input" type="number" min="1" id="slots-total" value="${slots.total || 100}">
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label text-sm">Bereits verkauft</label>
                        <input class="form-input" type="number" min="0" id="slots-sold" value="${slots.sold || 0}">
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label class="form-label text-sm">&nbsp;</label>
                        <button class="btn btn-secondary" id="save-slots" style="width:100%;">Counter speichern</button>
                    </div>
                </div>
                <div class="form-hint" style="margin-top:10px;">
                    💡 Der Counter erhöht sich automatisch bei jedem Digistore24-Kauf (IPN-Webhook). Manuelles Anpassen nur bei Korrekturen.
                </div>
            </div>

            <button class="btn btn-warning" id="save-founders">💾 Founders Deal speichern</button>
        </div>
    </div>

    <!-- ═══ BLOCK 4: ZAHLUNGSANBIETER ═══ -->
    <div class="card mb-4">
        <div class="card-header"><h3>💳 Zahlungsanbieter</h3></div>
        <div class="card-body">
            <!-- Digistore24 (primär) -->
            <div style="border:2px solid var(--color-primary,#1E40AF);border-radius:8px;padding:16px;margin-bottom:16px;">
                <div class="flex justify-between items-center mb-3">
                    <div>
                        <strong style="font-size:16px;">🇩🇪 Digistore24</strong>
                        <span class="badge badge-primary" style="margin-left:8px;">Primär · DACH</span>
                    </div>
                    <span class="badge badge-${s.digistore_vendor_id ? 'success' : 'warning'}">
                        ${s.digistore_vendor_id ? 'Konfiguriert' : 'Nicht konfiguriert'}
                    </span>
                </div>
                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label">Vendor-ID</label>
                        <input class="form-input" id="ds-vendor" value="${H.esc(s.digistore_vendor_id || '')}" placeholder="z.B. mustermann">
                    </div>
                    <div class="form-group">
                        <label class="form-label">IPN-Passphrase</label>
                        <input class="form-input" type="password" id="ds-passphrase" value="${H.esc(mask(s.digistore_ipn_passphrase))}" placeholder="••••••••">
                    </div>
                </div>
                <div class="form-hint" style="margin-bottom:12px;">
                    IPN-URL in Digistore24 eintragen: 
                    <code style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">https://glulando.de/api/webhooks/digistore24</code>
                </div>
                <button class="btn btn-primary" id="save-ds">💾 Digistore24 speichern</button>
            </div>

            <!-- Stripe (sekundär, eingeklappt) -->
            <details style="margin-top:12px;">
                <summary style="cursor:pointer;padding:12px;background:var(--bg-secondary);border-radius:6px;font-weight:600;list-style:none;">
                    🌐 Stripe <span class="text-muted text-sm">(optional · Internationale Zahlungen)</span>
                    <span class="badge badge-${s.stripe_secret_key ? 'success' : 'neutral'}" style="margin-left:8px;">${s.stripe_secret_key ? 'Aktiv' : 'Inaktiv'}</span>
                </summary>
                <div style="padding:16px 4px 0 4px;">
                    <div class="grid-2">
                        <div class="form-group">
                            <label class="form-label">Publishable Key</label>
                            <input class="form-input" id="ss-stripe-pk" placeholder="pk_live_..." value="${H.esc(mask(s.stripe_publishable_key))}">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Secret Key</label>
                            <input class="form-input" id="ss-stripe-sk" type="password" placeholder="sk_live_..." value="${H.esc(mask(s.stripe_secret_key))}">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Webhook Secret</label>
                        <input class="form-input" id="ss-stripe-wh" type="password" placeholder="whsec_..." value="${H.esc(mask(s.stripe_webhook_secret))}">
                        <div class="form-hint">Webhook-URL: <code>https://glulando.de/api/webhooks/stripe</code></div>
                    </div>
                    <button class="btn btn-secondary" id="save-stripe">💾 Stripe-Keys speichern</button>
                </div>
            </details>
        </div>
    </div>

    <!-- ═══ BLOCK 5: AUDIT-FOOTER ═══ -->
    <div class="card mb-4">
        <div class="card-header">
            <h3>📋 Letzte Änderungen</h3>
            <a href="/superadmin/audit" class="btn btn-secondary btn-sm" style="margin-left:auto;">Volles Audit-Log →</a>
        </div>
        <div class="card-body" style="padding:0;">
            <table style="width:100%;font-size:13px;">
                <tbody>
                    ${audit.slice(0, 5).map(e => `
                        <tr style="border-top:1px solid var(--border-color,#e5e7eb);">
                            <td style="padding:10px 16px;color:var(--text-muted,#6b7280);width:140px;">
                                ${e.created_at ? new Date(e.created_at).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '-'}
                            </td>
                            <td style="padding:10px 16px;"><span class="badge badge-neutral">${H.esc(e.action || '')}</span></td>
                            <td style="padding:10px 16px;color:var(--text-muted,#6b7280);">${H.esc(e.admin_email || e.admin_name || 'System')}</td>
                        </tr>
                    `).join('') || '<tr><td colspan="3" style="padding:24px;text-align:center;color:var(--text-muted,#6b7280);">Keine Einträge.</td></tr>'}
                </tbody>
            </table>
        </div>
    </div>
    `;

    // ═══════════════════════════════════════════════════
    // LIVE-BERECHNUNG: Brutto + Ersparnis
    // ═══════════════════════════════════════════════════
    const recalcAll = () => {
        const pn = parseFloat(document.getElementById('plan-net').value) || 0;
        const pt = parseFloat(document.getElementById('plan-tax').value) || 0;
        const fn = parseFloat(document.getElementById('founders-net').value) || 0;
        document.getElementById('plan-gross-display').textContent = __fmtEur(__taxCalc(pn, pt).gross);
        document.getElementById('founders-gross-display').textContent = __fmtEur(__taxCalc(fn, pt).gross);
        document.getElementById('founders-savings').textContent = __fmtEur(Math.max(0, (pn * 24) - fn));
    };
    ['plan-net', 'plan-tax', 'founders-net'].forEach(id => {
        document.getElementById(id).addEventListener('input', recalcAll);
    });

    // Founders-Toggle Label
    document.getElementById('founders-enabled').addEventListener('change', (e) => {
        document.getElementById('founders-status-label').textContent = e.target.checked ? '🟢 Aktiv' : '⚪ Inaktiv';
    });

    // Slot-Progress-Bar live
    const recalcSlotProgress = () => {
        const total = parseInt(document.getElementById('slots-total').value) || 1;
        const sold = parseInt(document.getElementById('slots-sold').value) || 0;
        const pct = Math.min(100, Math.round((sold / total) * 100));
        const rem = Math.max(0, total - sold);
        document.getElementById('slots-progress-bar').style.width = pct + '%';
        document.getElementById('slots-sold-display').textContent = sold;
        document.getElementById('slots-total-display').textContent = total;
        document.getElementById('slots-remaining-display').textContent = rem;
    };
    ['slots-total', 'slots-sold'].forEach(id => {
        document.getElementById(id).addEventListener('input', recalcSlotProgress);
    });

    // ═══════════════════════════════════════════════════
    // SAVE-HANDLER
    // ═══════════════════════════════════════════════════
    document.getElementById('save-platform').addEventListener('click', async () => {
        await API.patch('/superadmin/settings', {
            platform_name: document.getElementById('ss-name').value,
            support_email: document.getElementById('ss-email').value,
            maintenance_mode: document.getElementById('ss-maint').checked ? 'true' : 'false',
        });
        Toast.success('Plattform gespeichert!');
    });

    document.getElementById('save-plan').addEventListener('click', async () => {
        await API.patch('/superadmin/settings', {
            plan_name: document.getElementById('plan-name').value,
            plan_digistore_product_id: document.getElementById('plan-ds-id').value,
            plan_price_net: document.getElementById('plan-net').value,
            plan_tax_rate: document.getElementById('plan-tax').value,
            plan_description: document.getElementById('plan-desc').value,
            plan_features: document.getElementById('plan-features').value,
            price_display_mode: document.getElementById('plan-display-mode').value,
        });
        Toast.success('Abo-Plan gespeichert!');
    });

    document.getElementById('save-founders').addEventListener('click', async () => {
        await API.patch('/superadmin/settings', {
            founders_deal_enabled: document.getElementById('founders-enabled').checked ? 'true' : 'false',
            founders_deal_name: document.getElementById('founders-name').value,
            founders_deal_digistore_product_id: document.getElementById('founders-ds-id').value,
            founders_deal_price_net: document.getElementById('founders-net').value,
            founders_deal_description: document.getElementById('founders-desc').value,
        });
        Toast.success('Founders Deal gespeichert!');
    });

    document.getElementById('save-slots').addEventListener('click', async () => {
        const total = parseInt(document.getElementById('slots-total').value) || 100;
        const sold = parseInt(document.getElementById('slots-sold').value) || 0;
        await API.patch('/admin/launch/slots', { total, sold });
        Toast.success('Slot-Counter gespeichert!');
        recalcSlotProgress();
    });

    document.getElementById('save-ds').addEventListener('click', async () => {
        const pass = document.getElementById('ds-passphrase').value;
        const payload = { digistore_vendor_id: document.getElementById('ds-vendor').value };
        if (pass && !pass.includes('●')) payload.digistore_ipn_passphrase = pass;
        await API.patch('/superadmin/settings', payload);
        Toast.success('Digistore24 gespeichert!');
    });

    document.getElementById('save-stripe').addEventListener('click', async () => {
        const pk = document.getElementById('ss-stripe-pk').value;
        const sk = document.getElementById('ss-stripe-sk').value;
        const wh = document.getElementById('ss-stripe-wh').value;
        const payload = {};
        if (pk && !pk.includes('●')) payload.stripe_publishable_key = pk;
        if (sk && !sk.includes('●')) payload.stripe_secret_key = sk;
        if (wh && !wh.includes('●')) payload.stripe_webhook_secret = wh;
        if (!Object.keys(payload).length) { Toast.info('Keine Änderungen.'); return; }
        await API.patch('/superadmin/settings', payload);
        Toast.success('Stripe-Keys gespeichert!');
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AUDIT-LOG (unverändert)
// ═══════════════════════════════════════════════════
async function PageSAAudit(_, el) {
    Layout.setTitle('Audit-Log');
    el.innerHTML = '<h1 class="page-title">📋 Audit-Log</h1><div id="sa-audit"><div class="skeleton" style="height:400px"></div></div>';
    let page = 1;
    async function loadAudit() {
        const data = await API.get(`/superadmin/audit-log?page=${page}&limit=50`);
        const area = document.getElementById('sa-audit');
        const logs = data?.logs || [];
        const pagination = data?.pagination || {};
        area.innerHTML = `<div class="flex justify-between items-center mb-4"><span class="text-sm text-muted">Seite ${page} | ${pagination.total ?? logs.length} Einträge</span><div class="flex gap-2"><button class="btn btn-secondary btn-sm" id="audit-prev" ${page <= 1 ? 'disabled' : ''}>←</button><button class="btn btn-secondary btn-sm" id="audit-next" ${logs.length < 50 ? 'disabled' : ''}>→</button></div></div>
        <div class="card"><div class="table-wrap"><table><thead><tr><th>Datum</th><th>Admin</th><th>Aktion</th><th>Entity</th><th>Details</th></tr></thead><tbody>${logs.map(e => `<tr><td class="text-sm">${e.created_at ? new Date(e.created_at).toLocaleString('de-DE') : '-'}</td><td class="text-sm">${H.esc(e.admin_email || e.admin_name || 'System')}</td><td><span class="badge badge-neutral">${H.esc(e.action || '')}</span></td><td class="text-sm">${H.esc(e.entity_type || '')} ${e.entity_id ? '#' + e.entity_id : ''}</td><td class="text-sm text-muted">${H.truncate(typeof e.new_value === 'string' ? e.new_value : JSON.stringify(e.new_value || ''), 60)}</td></tr>`).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Einträge</td></tr>'}</tbody></table></div></div>`;
        document.getElementById('audit-prev')?.addEventListener('click', () => { page = Math.max(1, page - 1); loadAudit(); });
        document.getElementById('audit-next')?.addEventListener('click', () => { page++; loadAudit(); });
    }
    loadAudit();
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AFFILIATES (unverändert)
// ═══════════════════════════════════════════════════
async function PageSAAffiliates(_, el) {
    Layout.setTitle('Affiliates');
    el.innerHTML = '<h1 class="page-title">🤝 Affiliate-Verwaltung</h1><div id="sa-affiliates"><div class="skeleton" style="height:400px"></div></div>';
    const [data, topData] = await Promise.all([API.get('/superadmin/affiliates'), API.get('/superadmin/affiliates/top')]);
    const area = document.getElementById('sa-affiliates');
    const affiliates = data?.affiliates || [];
    const totalClicks = affiliates.reduce((s, a) => s + (a.total_clicks || 0), 0);
    const totalConversions = affiliates.reduce((s, a) => s + (a.total_conversions || 0), 0);
    const totalEarnings = affiliates.reduce((s, a) => s + (a.total_earnings || 0), 0);
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Affiliates</div><div class="kpi-value">${affiliates.length}</div></div><div class="card kpi-card"><div class="kpi-label">Clicks</div><div class="kpi-value">${totalClicks}</div></div><div class="card kpi-card"><div class="kpi-label">Conversions</div><div class="kpi-value">${totalConversions}</div></div><div class="card kpi-card"><div class="kpi-label">Auszahlungen</div><div class="kpi-value">${H.formatEur(totalEarnings)}</div></div></div>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th>Clicks</th><th>Conv.</th><th>Verdienst</th><th>Status</th></tr></thead><tbody>${affiliates.map(a => `<tr><td class="font-semibold">${H.esc(a.name || '')}</td><td class="text-sm">${H.esc(a.email || '')}</td><td><code style="font-size:12px;background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(a.affiliate_code || a.code || '')}</code></td><td class="text-sm">${a.total_clicks || 0}</td><td class="text-sm">${a.total_conversions || 0}</td><td class="text-sm font-semibold">${H.formatEur(a.total_earnings || 0)}</td><td><span class="badge badge-${a.status === 'active' ? 'success' : 'danger'}">${a.status || '-'}</span></td></tr>`).join('') || '<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine Affiliates</td></tr>'}</tbody></table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: DOMAINS (unverändert)
// ═══════════════════════════════════════════════════
async function PageSADomains(_, el) {
    Layout.setTitle('Domains');
    el.innerHTML = '<h1 class="page-title">🌍 Custom Domains</h1><div id="sa-domains"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/domains');
    const area = document.getElementById('sa-domains');
    const domains = data?.domains || [];
    area.innerHTML = `<div class="card"><div class="table-wrap"><table><thead><tr><th>Domain</th><th>WebApp</th><th>DNS</th><th>SSL</th><th>Tenant</th><th>Aktion</th></tr></thead><tbody>${domains.map(d => `<tr><td class="font-semibold">${H.esc(d.domain || '')}</td><td class="text-sm">${H.esc(d.webapp_name || '')}</td><td><span class="badge badge-${d.dns_verified ? 'success' : 'warning'}">${d.dns_verified ? '✓' : '⏳'}</span></td><td><span class="badge badge-${d.ssl_status === 'active' ? 'success' : d.ssl_status === 'failed' ? 'danger' : 'info'}">${d.ssl_status || '—'}</span></td><td class="text-sm text-muted">${H.esc(d.tenant_name || '')}</td><td><button class="btn btn-secondary btn-sm retry-ssl" data-id="${d.id}" ${d.ssl_status === 'active' ? 'disabled' : ''}>🔄</button></td></tr>`).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Domains</td></tr>'}</tbody></table></div></div>`;
    el.querySelectorAll('.retry-ssl').forEach(b => { b.addEventListener('click', async () => { b.disabled = true; await API.post(`/superadmin/domains/${b.dataset.id}/retry-ssl`); Toast.success('SSL-Retry!'); setTimeout(() => Router.navigate('/superadmin/domains'), 2000); }); });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: DSGVO & COMPLIANCE (unverändert)
// ═══════════════════════════════════════════════════
async function PageSACompliance(_, el) {
    Layout.setTitle('DSGVO');
    el.innerHTML = '<h1 class="page-title">🛡️ DSGVO & Datenschutz</h1><div id="sa-compliance"><div class="skeleton" style="height:400px"></div></div>';
    const [deletions, consentStats] = await Promise.all([API.get('/superadmin/compliance/deletions'), API.get('/superadmin/compliance/consent-stats')]);
    const area = document.getElementById('sa-compliance');
    const requests = deletions?.requests || deletions?.deletions || [];
    const stats = consentStats?.stats || consentStats || {};
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Löschanfragen</div><div class="kpi-value">${requests.length}</div></div><div class="card kpi-card"><div class="kpi-label">TOS</div><div class="kpi-value">${stats.tos_accepted ?? 0}</div></div><div class="card kpi-card"><div class="kpi-label">Datenschutz</div><div class="kpi-value">${stats.privacy_accepted ?? 0}</div></div><div class="card kpi-card"><div class="kpi-label">Marketing</div><div class="kpi-value">${stats.marketing_optin ?? 0}</div></div></div>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>User</th><th>E-Mail</th><th>Tenant</th><th>Datum</th><th>Status</th><th>Aktion</th></tr></thead><tbody>${requests.map(r => `<tr><td class="font-semibold">${H.esc(r.user_name || r.name || '')}</td><td class="text-sm">${H.esc(r.email || '')}</td><td class="text-sm text-muted">${H.esc(r.tenant_name || '')}</td><td class="text-sm">${r.created_at ? new Date(r.created_at).toLocaleDateString('de-DE') : '-'}</td><td><span class="badge badge-${r.status === 'pending' ? 'warning' : r.status === 'completed' ? 'success' : 'neutral'}">${r.status || '-'}</span></td><td>${r.status === 'pending' ? `<button class="btn btn-success btn-sm approve-del" data-id="${r.id}">✓</button>` : '-'}</td></tr>`).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Anfragen</td></tr>'}</tbody></table></div></div>`;
    el.querySelectorAll('.approve-del').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Unwiderruflich löschen?')) return; await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`, { status: 'completed' }); Toast.success('Gelöscht.'); Router.navigate('/superadmin/compliance'); }); });
}

// Routes
Router.add('/superadmin/settings', PageSASettings, { auth: true, superadmin: true });
Router.add('/superadmin/audit', PageSAAudit, { auth: true, superadmin: true });
Router.add('/superadmin/affiliates', PageSAAffiliates, { auth: true, superadmin: true });
Router.add('/superadmin/domains', PageSADomains, { auth: true, superadmin: true });
Router.add('/superadmin/compliance', PageSACompliance, { auth: true, superadmin: true });
