/**
 * glulando SPA — Admin Telephony UI v3.1 (2-Stufen-Architektur)
 * v3.1: Credit-Kosten-Info-Box
 * Admin sieht: Agent-Auswahl, Prompt, Persona, Telefonnummer, Credit-Kosten
 */

// ─── Settings-Tab einfuegen ─────────────────────────
setInterval(() => {
    if (location.pathname !== '/admin/settings') return;
    const tabs = document.getElementById('settings-tabs');
    if (!tabs || tabs.dataset.telPatched) return;
    tabs.dataset.telPatched = '1';
    const btn = document.createElement('button');
    btn.className = 'tab'; btn.dataset.tab = 'telephony'; btn.textContent = '📞 Telefonie';
    tabs.appendChild(btn);
    btn.addEventListener('click', () => {
        tabs.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
        btn.classList.add('active');
        renderTelephony(document.getElementById('tab-content'));
    });
}, 500);

// ═══════════════════════════════════════════════════
// Legal Notice bei Erstaktivierung
// ═══════════════════════════════════════════════════
function showLegalNotice(providerName) {
    return new Promise((resolve) => {
        if (document.getElementById('tel-legal-dialog')) { resolve(false); return; }
        const overlay = document.createElement('div');
        overlay.id = 'tel-legal-dialog';
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:1rem;';
        overlay.innerHTML = `
        <div style="background:var(--bg-card,#fff);border-radius:16px;padding:1.75rem;max-width:520px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.25);max-height:90vh;overflow-y:auto;">
            <div style="font-size:28px;text-align:center;margin-bottom:8px;">⚖️</div>
            <h3 style="margin:0 0 12px;font-size:1.1rem;text-align:center;">Rechtliche Hinweise — KI-Telefonie</h3>
            <div style="font-size:.82rem;color:var(--text-secondary,#555);line-height:1.6;">
                <div style="background:var(--bg-secondary,#f8fafc);border-radius:10px;padding:12px;margin-bottom:12px;">
                    <strong>📋 DSGVO-Pflichten</strong>
                    <ul style="margin:6px 0 0;padding-left:18px;">
                        <li>Explizite Einwilligungen vor Outbound-Anrufen (Art. 6 DSGVO)</li>
                        <li>Angerufene werden informiert, dass sie mit einer KI sprechen (EU AI Act)</li>
                        <li>Aufzeichnungen: 30 Tage, Transkripte: 90 Tage Löschfrist</li>
                    </ul>
                </div>
                <div style="background:#fef3c7;border-radius:10px;padding:12px;">
                    <strong>⚠️</strong> Du bist als Verantwortlicher für die DSGVO-Einhaltung zuständig.
                </div>
            </div>
            <label style="display:flex;align-items:flex-start;gap:8px;margin:16px 0 12px;cursor:pointer;font-size:.85rem;">
                <input type="checkbox" id="tel-legal-check" style="margin-top:3px;accent-color:var(--primary);flex-shrink:0;">
                <span>Ich habe die Hinweise gelesen und bestätige die Einhaltung.</span>
            </label>
            <div style="display:flex;gap:8px;justify-content:flex-end;">
                <button class="btn btn-ghost btn-sm" id="tel-legal-cancel">Abbrechen</button>
                <button class="btn btn-primary btn-sm" id="tel-legal-accept" disabled>Verstanden & Aktivieren</button>
            </div>
        </div>`;
        document.body.appendChild(overlay);
        document.getElementById('tel-legal-cancel').onclick = () => { overlay.remove(); resolve(false); };
        overlay.addEventListener('click', (e) => { if (e.target === overlay) { overlay.remove(); resolve(false); } });
        const chk = document.getElementById('tel-legal-check');
        const acc = document.getElementById('tel-legal-accept');
        chk.onchange = () => { acc.disabled = !chk.checked; };
        acc.onclick = () => { overlay.remove(); resolve(true); };
    });
}

// ═══════════════════════════════════════════════════
// Credit-Info-Box rendern
// ═══════════════════════════════════════════════════
function renderCreditBox(costs) {
    if (!costs || !costs.length) return '';
    // Wichtigste Kosten herausfiltern (die der Admin am häufigsten braucht)
    const highlights = [
        { key: 'phone_call_inbound',  icon: '📥', label: 'Inbound / Min' },
        { key: 'phone_call_outbound', icon: '📤', label: 'Outbound / Min' },
        { key: 'phone_lead_qualify',  icon: '🎯', label: 'Lead-Qualifizierung' },
        { key: 'phone_followup',      icon: '🔄', label: 'Follow-up Call' },
        { key: 'phone_appointment',   icon: '📅', label: 'Termin-Buchung' },
        { key: 'phone_batch_10',      icon: '📋', label: 'Batch (10 Leads)' },
    ];
    const costMap = {};
    costs.forEach(c => { costMap[c.feature_key] = c; });
    const mainItems = highlights.filter(h => costMap[h.key]).map(h => {
        const c = costMap[h.key];
        return `<div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid var(--border,#e5e7eb);">
            <span style="font-size:13px;">${h.icon} ${h.label}</span>
            <span style="font-weight:700;font-size:13px;color:var(--primary);">${c.credits_required} Cr</span>
        </div>`;
    }).join('');

    const allItems = costs.map(c => `<div style="display:flex;justify-content:space-between;align-items:center;padding:4px 0;font-size:12px;">
        <span style="color:var(--text-secondary);">${H.esc(c.description)}</span>
        <span style="font-weight:600;white-space:nowrap;margin-left:8px;">${c.credits_required} Cr</span>
    </div>`).join('');

    return `<div class="card mb-4"><div class="card-body">
        <h3 style="margin:0 0 10px;font-size:16px;">💰 Credit-Kosten</h3>
        <div style="margin-bottom:8px;">${mainItems}</div>
        <details style="margin-top:4px;">
            <summary style="font-size:12px;color:var(--text-secondary);cursor:pointer;user-select:none;">
                Alle ${costs.length} Preise anzeigen ▾
            </summary>
            <div style="margin-top:8px;padding-top:8px;border-top:1px solid var(--border,#e5e7eb);">
                ${allItems}
            </div>
        </details>
    </div></div>`;
}

// ═══════════════════════════════════════════════════
// HAUPTFUNKTION: renderTelephony
// ═══════════════════════════════════════════════════
async function renderTelephony(area) {
    if (!area) return;
    area.innerHTML = '<div class="skeleton" style="height:300px"></div>';

    const cfgRes = await API.get('/admin/telephony/config');
    const cfg = cfgRes || {};

    if (!cfg.available) {
        area.innerHTML = `
        <div class="card"><div class="card-body" style="text-align:center;padding:48px;">
            <div style="font-size:48px;margin-bottom:12px;">📞</div>
            <h3>KI-Telefonie nicht verfügbar</h3>
            <p class="text-muted">${cfg.message || 'Der Plattform-Betreiber hat die Telefonie noch nicht aktiviert.'}</p>
        </div></div>`;
        return;
    }

    const agents = cfg.agents || [];
    const isFirstTime = !cfg.selected_agent;

    area.innerHTML = `
    <div class="card mb-4" style="border-left:3px solid var(--primary);background:var(--bg-secondary);">
        <div class="card-body" style="padding:12px 16px;">
            <div class="text-sm">📞 Provider: <strong>${H.esc(cfg.provider||'—')}</strong> — vom Plattform-Betreiber bereitgestellt.</div>
        </div>
    </div>

    ${renderCreditBox(cfg.credit_costs)}

    <div class="card mb-4"><div class="card-body">
        <h3 style="margin:0 0 12px;font-size:16px;">🤖 Agent & Persona</h3>
        <div class="form-group">
            <label class="form-label">Agent wählen</label>
            <select class="form-select" id="tel-agent">
                <option value="">— Agent wählen —</option>
                ${agents.map(a => `<option value="${a.id}" ${cfg.selected_agent===a.id?'selected':''}>${H.esc(a.name||a.id)}</option>`).join('')}
            </select>
            <div class="form-hint">${agents.length} Agent(s) verfügbar</div>
        </div>
        <div class="form-group">
            <label class="form-label">Agent-Name (sichtbar für Members)</label>
            <input class="form-input" id="tel-name" value="${H.esc(cfg.agent_name||'KI-Coach')}" placeholder="z.B. Max, dein KI-Coach">
        </div>
        <div class="form-group">
            <label class="form-label">Persona / Rolle</label>
            <textarea class="form-textarea" id="tel-persona" rows="3" placeholder="Beschreibe die Persönlichkeit des KI-Agents...">${H.esc(cfg.persona||'')}</textarea>
            <div class="form-hint">z.B. "Du bist ein motivierender Fitness-Coach mit Humor."</div>
        </div>
        <div class="form-group">
            <label class="form-label">Custom Prompt (wird vor jeden Anruf gesetzt)</label>
            <textarea class="form-textarea" id="tel-prompt" rows="4" placeholder="Zusätzliche Anweisungen für den Agent...">${H.esc(cfg.prompt||'')}</textarea>
        </div>
        <div class="form-group">
            <label class="form-label">Absender-Telefonnummer</label>
            <input class="form-input" id="tel-from" type="tel" value="${H.esc(cfg.from_number||'')}" placeholder="+4915112345678">
            <div class="form-hint">Für Outbound-Anrufe. Muss beim Provider verifiziert sein.</div>
        </div>
        <button class="btn btn-primary" id="tel-save">📞 Einstellungen speichern</button>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h4 style="margin:0 0 12px;font-size:15px;">📲 Test-Anruf</h4>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div class="form-group"><label class="form-label">Telefonnummer</label>
                <input class="form-input" id="call-nr" type="tel" placeholder="+4915112345678"></div>
            <div class="form-group"><label class="form-label">Lead-Name</label>
                <input class="form-input" id="call-name" placeholder="Max Mustermann"></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div class="form-group"><label class="form-label">Zweck</label>
                <select class="form-select" id="call-purpose">
                    <option value="lead_qualify">Lead-Qualifizierung</option>
                    <option value="followup">Follow-up</option>
                    <option value="appointment">Termin buchen</option>
                </select></div>
            <div class="form-group"><label class="form-label">Kontext</label>
                <input class="form-input" id="call-ctx" placeholder="Optional..."></div>
        </div>
        <button class="btn btn-primary w-full" id="call-go">📞 Anruf starten</button>
        <div id="call-res" class="mt-2"></div>
    </div></div>

    <div id="tel-hist"></div>`;

    // ── Save ──
    document.getElementById('tel-save')?.addEventListener('click', async () => {
        if (isFirstTime) {
            const ok = await showLegalNotice(cfg.provider || 'KI-Telefonie');
            if (!ok) return;
        }
        const b = document.getElementById('tel-save');
        b.disabled = true; b.textContent = 'Speichere...';
        await API.post('/admin/telephony/config', {
            telephony_agent_id:     document.getElementById('tel-agent')?.value || '',
            telephony_agent_name:   document.getElementById('tel-name')?.value || '',
            telephony_persona:      document.getElementById('tel-persona')?.value || '',
            telephony_prompt:       document.getElementById('tel-prompt')?.value || '',
            telephony_from_number:  document.getElementById('tel-from')?.value || '',
        });
        b.disabled = false; b.textContent = '📞 Einstellungen speichern';
        Toast.success('Gespeichert!');
    });

    // ── Call ──
    document.getElementById('call-go')?.addEventListener('click', async () => {
        const nr = document.getElementById('call-nr')?.value?.trim();
        if (!nr) { Toast.error('Nummer eingeben'); return; }
        const b = document.getElementById('call-go');
        b.disabled = true; b.textContent = 'Starte...';
        const r = await API.post('/admin/telephony/call', {
            to_number: nr, lead_name: document.getElementById('call-name')?.value || 'Lead',
            purpose: document.getElementById('call-purpose')?.value, context: document.getElementById('call-ctx')?.value,
        });
        b.disabled = false; b.textContent = '📞 Anruf starten';
        if (r?.call_id) {
            document.getElementById('call-res').innerHTML = `<div class="alert alert-success" style="font-size:13px;">✅ Anruf gestartet! Credits: ${r.credits_used} | Rest: ${r.balance_after}</div>`;
            loadHistory();
        }
    });

    loadHistory();
}

// ═══════════════════════════════════════════════════
// ANRUF-HISTORIE
// ═══════════════════════════════════════════════════
async function loadHistory() {
    const area = document.getElementById('tel-hist');
    if (!area) return;
    const r = await API.get('/admin/telephony/calls');
    const calls = r?.calls || [];
    if (!calls.length) { area.innerHTML = '<div class="card"><div class="card-body text-sm text-muted" style="text-align:center;padding:24px;">Noch keine Anrufe.</div></div>'; return; }
    const badge = s => ({initiated:'🔵',completed:'🟢',failed:'🔴','in-progress':'🟡'}[s]||'⚪')+' '+s;
    area.innerHTML = `<div class="card"><div class="card-body" style="padding:0;">
        <div style="padding:12px 16px;font-weight:600;font-size:15px;">📋 Anruf-Historie</div>
        <div class="table-wrap"><table><thead><tr><th>Lead</th><th>Nummer</th><th>Status</th><th>Dauer</th><th>Credits</th><th>Datum</th></tr></thead>
        <tbody>${calls.map(c => `<tr>
            <td>${H.esc(c.lead_name||'—')}</td><td class="text-sm">${H.esc(c.to_number)}</td>
            <td>${badge(c.status)}</td><td>${c.duration_seconds?Math.round(c.duration_seconds)+'s':'—'}</td>
            <td>${c.credits_used||0}</td><td class="text-sm text-muted">${c.created_at?new Date(c.created_at).toLocaleString('de-DE'):'—'}</td>
        </tr>`).join('')}</tbody></table></div></div></div>`;
}
