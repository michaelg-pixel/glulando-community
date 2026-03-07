/**
 * glulando SPA — Admin Telephony UI
 * KI-Telefon-Agent via Retell AI — Credit-basiert.
 *
 * Wird als Tab in admin-credits.js (renderTelephony) eingebunden.
 * REGEL: Datei unter 300 Zeilen!
 */

// ═══════════════════════════════════════════════════
// TAB: TELEFONIE — Retell AI Konfiguration + Anruf
// ═══════════════════════════════════════════════════
async function renderTelephony(area) {
    const [cfg, costs] = await Promise.all([
        API.get('/admin/telephony/config'),
        API.get('/admin/telephony/costs'),
    ]);

    const c = cfg || {};
    const costRows = costs?.costs || [];

    area.innerHTML = `
    <div class="grid grid-2 gap-4 mb-4">

        <!-- Konfiguration -->
        <div class="card">
            <div class="card-header">
                <h3>📞 Retell AI Konfiguration</h3>
                <span class="badge ${c.configured ? 'badge-success' : 'badge-warning'}">
                    ${c.configured ? '✅ Verbunden' : '⚠️ Nicht konfiguriert'}
                </span>
            </div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">API-Key</label>
                    <input type="password" id="tel-api-key" class="form-input" 
                           placeholder="${c.configured ? '●●●●●●●● (gespeichert)' : 'key_xxx...'}"
                           autocomplete="new-password">
                    <div class="form-hint">Unter <a href="https://app.retellai.com" target="_blank">app.retellai.com</a> → API Keys</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Agent ID</label>
                    <input type="text" id="tel-agent-id" class="form-input" 
                           value="${H.esc(c.agent_id || '')}" placeholder="agent_xxx">
                    <div class="form-hint">Retell Dashboard → Agents → Agent ID kopieren</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Absender-Nummer (von)</label>
                    <input type="text" id="tel-from" class="form-input" 
                           value="${H.esc(c.from_number || '')}" placeholder="+4915112345678">
                    <div class="form-hint">Muss in Retell als Phone Number registriert sein</div>
                </div>
                <div class="grid grid-2 gap-3">
                    <div class="form-group">
                        <label class="form-label">LLM</label>
                        <select id="tel-llm" class="form-select">
                            <option value="gemini" ${c.llm === 'gemini' ? 'selected' : ''}>Google Gemini</option>
                            <option value="openai" ${c.llm === 'openai' ? 'selected' : ''}>OpenAI GPT-4o</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Max. Dauer (Min)</label>
                        <input type="number" id="tel-maxdur" class="form-input" 
                               value="${c.max_duration || 5}" min="1" max="30">
                    </div>
                </div>
                <div class="flex gap-2 mt-3">
                    <button class="btn btn-primary flex-1" id="tel-save-btn">💾 Speichern</button>
                    <button class="btn btn-secondary" id="tel-test-btn" ${!c.configured ? 'disabled' : ''}>🔌 Test</button>
                </div>
            </div>
        </div>

        <!-- Anruf starten -->
        <div class="card">
            <div class="card-header"><h3>📲 Anruf starten</h3></div>
            <div class="card-body">
                ${!c.configured ? `
                <div class="text-center text-muted py-4">
                    <div style="font-size:2rem">📞</div>
                    <div class="mt-2">Zuerst API-Key konfigurieren</div>
                </div>` : `
                <div class="form-group">
                    <label class="form-label">Telefonnummer</label>
                    <input type="tel" id="call-number" class="form-input" placeholder="+4915112345678">
                </div>
                <div class="form-group">
                    <label class="form-label">Name des Leads</label>
                    <input type="text" id="call-name" class="form-input" placeholder="Max Mustermann">
                </div>
                <div class="form-group">
                    <label class="form-label">Zweck</label>
                    <select id="call-purpose" class="form-select">
                        <option value="lead_qualify">Lead-Qualifizierung (20 Cr)</option>
                        <option value="followup">Follow-up nach VSL (15 Cr)</option>
                        <option value="appointment">Termin buchen (25 Cr)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Kontext für Agent (optional)</label>
                    <textarea id="call-context" class="form-input" rows="2" 
                              placeholder="Hat das Webinar gesehen, Interesse an High-Ticket Coaching..."></textarea>
                </div>
                <button class="btn btn-primary w-full" id="call-start-btn">📞 Anruf starten</button>
                <div id="call-result" class="mt-3"></div>`}
            </div>
        </div>
    </div>

    <!-- Credit-Kosten Übersicht -->
    <div class="card mb-4">
        <div class="card-header"><h3>💎 Credit-Kosten Telefonie</h3></div>
        <div class="card-body" style="padding:0;">
            <table style="width:100%;border-collapse:collapse;">
                <thead><tr style="background:var(--bg-secondary);">
                    <th style="padding:8px 12px;text-align:left;font-size:12px;">Aktion</th>
                    <th style="padding:8px 12px;text-align:center;font-size:12px;">Credits</th>
                    <th style="padding:8px 12px;text-align:right;font-size:12px;">API-Kosten</th>
                    <th style="padding:8px 12px;text-align:right;font-size:12px;">Deine Marge</th>
                </tr></thead>
                <tbody>
                    ${costRows.map(r => {
                        const revenue = (r.credits_required * 0.09).toFixed(2);
                        const margin = (revenue - r.api_cost_eur).toFixed(2);
                        return `<tr style="border-bottom:1px solid var(--border);">
                            <td style="padding:8px 12px;font-size:13px;">${H.esc(r.description)}</td>
                            <td style="padding:8px 12px;text-align:center;font-weight:600;">${r.credits_required}</td>
                            <td style="padding:8px 12px;text-align:right;font-size:13px;">€${parseFloat(r.api_cost_eur).toFixed(3)}</td>
                            <td style="padding:8px 12px;text-align:right;font-size:13px;color:var(--success);font-weight:600;">€${margin}</td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>
        </div>
    </div>

    <!-- Anruf-Historie -->
    <div class="card">
        <div class="card-header"><h3>📋 Anruf-Historie</h3></div>
        <div id="call-history-body" class="card-body">
            <div class="skeleton" style="height:60px"></div>
        </div>
    </div>`;

    // ── Event Handlers ──────────────────────────────

    // Speichern
    document.getElementById('tel-save-btn')?.addEventListener('click', async () => {
        const btn = document.getElementById('tel-save-btn');
        btn.disabled = true; btn.textContent = '⏳ Speichern...';
        const payload = {
            api_key:      document.getElementById('tel-api-key').value.trim() || undefined,
            agent_id:     document.getElementById('tel-agent-id').value.trim(),
            from_number:  document.getElementById('tel-from').value.trim(),
            llm:          document.getElementById('tel-llm').value,
            max_duration: parseInt(document.getElementById('tel-maxdur').value),
        };
        const res = await API.post('/admin/telephony/config', payload);
        if (res !== null) Toast.success('Konfiguration gespeichert!');
        btn.disabled = false; btn.textContent = '💾 Speichern';
        renderTelephony(area);
    });

    // Verbindungstest
    document.getElementById('tel-test-btn')?.addEventListener('click', async () => {
        const btn = document.getElementById('tel-test-btn');
        btn.disabled = true; btn.textContent = '⏳';
        const res = await API.post('/admin/telephony/test', {});
        if (res) Toast.success(`✅ Verbunden! ${res.agents_found} Agent(s) gefunden.`);
        btn.disabled = false; btn.textContent = '🔌 Test';
    });

    // Anruf starten
    document.getElementById('call-start-btn')?.addEventListener('click', async () => {
        const btn = document.getElementById('call-start-btn');
        const number = document.getElementById('call-number').value.trim();
        const name   = document.getElementById('call-name').value.trim() || 'Lead';
        const purpose = document.getElementById('call-purpose').value;
        const context = document.getElementById('call-context').value.trim();

        if (!number) { Toast.error('Telefonnummer eingeben.'); return; }

        btn.disabled = true; btn.textContent = '⏳ Starte Anruf...';
        const res = await API.post('/admin/telephony/call', {
            to_number: number, lead_name: name, purpose, context,
        });
        const resultEl = document.getElementById('call-result');
        if (res) {
            resultEl.innerHTML = `
            <div class="alert alert-success">
                ✅ Anruf gestartet!<br>
                <small>Credits: ${res.credits_used} | Guthaben: ${res.balance_after} | ID: ${res.call_id}</small>
            </div>`;
            loadCallHistory();
        }
        btn.disabled = false; btn.textContent = '📞 Anruf starten';
    });

    // Historie laden
    async function loadCallHistory() {
        const data = await API.get('/admin/telephony/calls');
        const calls = data?.calls || [];
        const tbody = document.getElementById('call-history-body');
        if (!calls.length) {
            tbody.innerHTML = '<div class="text-muted text-sm text-center py-3">Noch keine Anrufe</div>';
            return;
        }
        const purposeLabel = { lead_qualify: 'Lead-Qualifizierung', followup: 'Follow-up', appointment: 'Terminbuchung', outbound: 'Outbound', inbound: 'Inbound' };
        const statusColor  = { completed: 'var(--success)', initiated: 'var(--warning)', failed: 'var(--danger)', registered: 'var(--text-secondary)' };
        tbody.innerHTML = `<table style="width:100%;border-collapse:collapse;">
            <thead><tr style="background:var(--bg-secondary);">
                <th style="padding:6px 10px;font-size:12px;text-align:left;">Nummer</th>
                <th style="padding:6px 10px;font-size:12px;text-align:left;">Name</th>
                <th style="padding:6px 10px;font-size:12px;text-align:left;">Zweck</th>
                <th style="padding:6px 10px;font-size:12px;text-align:center;">Status</th>
                <th style="padding:6px 10px;font-size:12px;text-align:center;">Dauer</th>
                <th style="padding:6px 10px;font-size:12px;text-align:center;">Credits</th>
                <th style="padding:6px 10px;font-size:12px;text-align:right;">Datum</th>
            </tr></thead>
            <tbody>
                ${calls.map(c => `<tr style="border-bottom:1px solid var(--border);">
                    <td style="padding:6px 10px;font-size:13px;">${H.esc(c.to_number)}</td>
                    <td style="padding:6px 10px;font-size:13px;">${H.esc(c.lead_name || '—')}</td>
                    <td style="padding:6px 10px;font-size:12px;color:var(--text-secondary);">${purposeLabel[c.purpose] || c.purpose}</td>
                    <td style="padding:6px 10px;text-align:center;">
                        <span class="badge" style="background:${statusColor[c.status]||'var(--text-secondary)'};color:#fff;font-size:11px;">${c.status}</span>
                    </td>
                    <td style="padding:6px 10px;text-align:center;font-size:13px;">${c.duration_seconds ? c.duration_seconds + 's' : '—'}</td>
                    <td style="padding:6px 10px;text-align:center;font-size:13px;">${c.credits_used}</td>
                    <td style="padding:6px 10px;text-align:right;font-size:12px;color:var(--text-secondary);">${new Date(c.created_at).toLocaleString('de-DE',{month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit'})}</td>
                </tr>`).join('')}
            </tbody>
        </table>`;
    }

    loadCallHistory();
}
