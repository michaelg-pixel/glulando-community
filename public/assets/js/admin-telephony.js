/**
 * glulando SPA — Admin Telephony UI v2.0
 * Multi-Provider: Retell AI, Vapi AI, Bland AI.
 * Tab in Settings + eigenstaendige renderTelephony() Funktion.
 */

const TEL_PROVIDERS = {
    retell: { icon: '📞', color: '#6366F1', desc: 'Premium Voice Agents' },
    vapi:   { icon: '🤖', color: '#8B5CF6', desc: 'Flexible AI Assistants' },
    bland:  { icon: '📱', color: '#EC4899', desc: 'Einfache KI-Anrufe' },
};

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
// HAUPTFUNKTION: renderTelephony
// ═══════════════════════════════════════════════════
async function renderTelephony(area) {
    if (!area) return;
    area.innerHTML = '<div class="skeleton" style="height:300px"></div>';

    const [cfgRes, provRes] = await Promise.all([
        API.get('/admin/telephony/config'),
        API.get('/admin/telephony/providers'),
    ]);
    const config = cfgRes?.config || {};
    const providers = provRes?.providers || [];
    const active = config.provider || '';

    area.innerHTML = `
    <div class="card mb-4"><div class="card-body">
        <h3 style="margin:0 0 4px;font-size:16px;">📞 KI-Telefonie — Provider</h3>
        <p class="text-sm text-muted mb-3">Waehle deinen Telefonie-Anbieter. Du kannst jederzeit wechseln.</p>
        <div id="tel-provs" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;">
            ${providers.map(p => {
                const i = TEL_PROVIDERS[p.key] || { icon: '📞', color: '#6B7280', desc: '' };
                const sel = active === p.key;
                return `<div class="tel-pcard" data-key="${p.key}" style="border:2px solid ${sel ? i.color : 'var(--border)'};border-radius:12px;padding:14px;cursor:pointer;transition:all 0.2s;background:${sel ? i.color+'10' : 'var(--bg-primary)'};">
                    <div style="font-size:22px;margin-bottom:6px;">${i.icon}</div>
                    <div style="font-weight:600;font-size:14px;">${p.name}</div>
                    <div class="text-sm text-muted" style="margin:4px 0;">${i.desc}</div>
                    ${p.configured ? '<span class="badge badge-success" style="font-size:11px;">✅ Aktiv</span>' : '<span class="badge" style="font-size:11px;">Nicht konfiguriert</span>'}
                </div>`;
            }).join('')}
        </div>
    </div></div>
    <div id="tel-cfg-area">${active ? '' : '<div class="card"><div class="card-body text-sm text-muted" style="text-align:center;padding:32px;">Waehle oben einen Provider.</div></div>'}</div>
    <div id="tel-hist" style="margin-top:16px;"></div>`;

    document.getElementById('tel-provs')?.addEventListener('click', e => {
        const c = e.target.closest('.tel-pcard');
        if (!c) return;
        const prov = providers.find(p => p.key === c.dataset.key);
        if (prov) showProviderConfig(c.dataset.key, prov, config, area);
    });

    if (active) {
        const prov = providers.find(p => p.key === active);
        if (prov) showProviderConfig(active, prov, config, area);
    }
    loadHistory();
}

// ═══════════════════════════════════════════════════
// PROVIDER CONFIG
// ═══════════════════════════════════════════════════
function showProviderConfig(key, prov, config, parentArea) {
    const area = document.getElementById('tel-cfg-area');
    if (!area) return;
    const info = TEL_PROVIDERS[key] || {};
    const fields = prov.fields || [];

    area.innerHTML = `
    <div class="card"><div class="card-body">
        <h4 style="margin:0 0 12px;font-size:15px;">${info.icon||'📞'} ${prov.name} konfigurieren</h4>
        <div class="form-group">
            <label class="form-label">API-Key</label>
            <input class="form-input" id="tel-apikey" type="password" value="${prov.configured ? '••••••••' : ''}" placeholder="API-Key eingeben" autocomplete="new-password">
            <div class="form-hint">Wird AES-256 verschluesselt gespeichert</div>
        </div>
        ${fields.map(f => `
        <div class="form-group">
            <label class="form-label">${f.label}${f.required?' <span style="color:var(--danger)">*</span>':''}</label>
            ${f.type==='select'&&f.options
                ? `<select class="form-select tel-f" data-key="${f.key}">${f.options.map(o=>`<option value="${o}" ${config[f.key]===o?'selected':''}>${o}</option>`).join('')}</select>`
                : `<input class="form-input tel-f" data-key="${f.key}" type="${f.type||'text'}" value="${H.esc(config[f.key]||'')}" placeholder="${f.hint||''}">`}
        </div>`).join('')}
        <div id="tel-agents"></div>
        <div class="flex gap-2 mt-3">
            <button class="btn btn-primary" id="tel-save">Speichern</button>
            <button class="btn btn-secondary" id="tel-test">Verbindung testen</button>
            <button class="btn btn-secondary" id="tel-load-ag">Agents laden</button>
        </div>
        <div id="tel-st" style="margin-top:8px;"></div>
    </div></div>

    <div class="card mt-4"><div class="card-body">
        <h4 style="margin:0 0 12px;font-size:15px;">📲 Test-Anruf starten</h4>
        <div class="grid grid-2 gap-3">
            <div class="form-group"><label class="form-label">Telefonnummer</label>
                <input class="form-input" id="call-nr" type="tel" placeholder="+4915112345678"></div>
            <div class="form-group"><label class="form-label">Lead-Name</label>
                <input class="form-input" id="call-name" value="" placeholder="Max Mustermann"></div>
        </div>
        <div class="grid grid-2 gap-3">
            <div class="form-group"><label class="form-label">Zweck</label>
                <select class="form-select" id="call-purpose">
                    <option value="lead_qualify">Lead-Qualifizierung</option>
                    <option value="followup">Follow-up</option>
                    <option value="appointment">Termin buchen</option>
                </select></div>
            <div class="form-group"><label class="form-label">Kontext</label>
                <input class="form-input" id="call-ctx" placeholder="Optional..."></div>
        </div>
        <button class="btn btn-primary w-full" id="call-go" ${!prov.configured?'disabled':''}>📞 Anruf starten</button>
        <div id="call-res" style="margin-top:8px;"></div>
    </div></div>`;

    // Save
    document.getElementById('tel-save')?.addEventListener('click', async () => {
        const payload = { provider: key };
        const ak = document.getElementById('tel-apikey')?.value;
        if (ak && !ak.startsWith('•')) payload.api_key = ak;
        document.querySelectorAll('.tel-f').forEach(el => { payload[el.dataset.key] = el.value; });
        const b = document.getElementById('tel-save');
        b.disabled=true; b.textContent='Speichere...';
        const r = await API.post('/admin/telephony/config', payload);
        b.disabled=false; b.textContent='Speichern';
        if (r) { Toast.success('Gespeichert!'); renderTelephony(parentArea); }
    });

    // Test
    document.getElementById('tel-test')?.addEventListener('click', async () => {
        const b = document.getElementById('tel-test');
        b.disabled=true; b.innerHTML='<span class="spinner-sm"></span>';
        const r = await API.post('/admin/telephony/test');
        b.disabled=false; b.textContent='Verbindung testen';
        const st = document.getElementById('tel-st');
        st.innerHTML = r?.success!==false
            ? `<span class="badge badge-success">✅ ${r?.message||'OK'} — ${r?.info||''}</span>`
            : `<span class="badge badge-danger">❌ ${r?.message||'Fehler'}</span>`;
    });

    // Load Agents
    document.getElementById('tel-load-ag')?.addEventListener('click', async () => {
        const b = document.getElementById('tel-load-ag');
        b.disabled=true; b.innerHTML='<span class="spinner-sm"></span>';
        const r = await API.get('/admin/telephony/agents');
        b.disabled=false; b.textContent='Agents laden';
        const agents = r?.agents || [];
        const ag = document.getElementById('tel-agents');
        if (!agents.length) { ag.innerHTML='<p class="text-sm text-muted">Keine Agents gefunden.</p>'; return; }
        const field = document.querySelector('.tel-f[data-key="agent_id"],.tel-f[data-key="assistant_id"]');
        ag.innerHTML=`<div class="form-group"><label class="form-label">Agent waehlen</label>
            <select class="form-select" id="tel-ag-sel"><option value="">—</option>
            ${agents.map(a=>`<option value="${a.id}">${H.esc(a.name)} (${a.id})</option>`).join('')}</select></div>`;
        document.getElementById('tel-ag-sel')?.addEventListener('change', e => { if (field && e.target.value) field.value = e.target.value; });
    });

    // Call
    document.getElementById('call-go')?.addEventListener('click', async () => {
        const nr = document.getElementById('call-nr')?.value?.trim();
        if (!nr) { Toast.error('Nummer eingeben'); return; }
        const b = document.getElementById('call-go');
        b.disabled=true; b.textContent='Starte...';
        const r = await API.post('/admin/telephony/call', {
            to_number: nr, lead_name: document.getElementById('call-name')?.value||'Lead',
            purpose: document.getElementById('call-purpose')?.value, context: document.getElementById('call-ctx')?.value,
        });
        b.disabled=false; b.textContent='📞 Anruf starten';
        if (r) {
            document.getElementById('call-res').innerHTML=`<div class="alert alert-success" style="font-size:13px;">✅ Anruf gestartet! Credits: ${r.credits_used} | Rest: ${r.balance_after}</div>`;
            loadHistory();
        }
    });
}

// ═══════════════════════════════════════════════════
// ANRUF-HISTORIE
// ═══════════════════════════════════════════════════
async function loadHistory() {
    const area = document.getElementById('tel-hist');
    if (!area) return;
    const r = await API.get('/admin/telephony/calls');
    const calls = r?.calls || [];
    if (!calls.length) { area.innerHTML='<div class="card"><div class="card-body text-sm text-muted" style="text-align:center;padding:24px;">Noch keine Anrufe.</div></div>'; return; }
    const badge = s => ({ initiated:'🔵', completed:'🟢', failed:'🔴', 'in-progress':'🟡' }[s]||'⚪') + ' ' + s;
    area.innerHTML=`<div class="card"><div class="card-body" style="padding:0;">
        <div style="padding:12px 16px;font-weight:600;font-size:15px;">📋 Anruf-Historie</div>
        <div class="table-wrap"><table><thead><tr><th>Lead</th><th>Nummer</th><th>Provider</th><th>Status</th><th>Dauer</th><th>Credits</th><th>Datum</th></tr></thead>
        <tbody>${calls.map(c=>`<tr>
            <td>${H.esc(c.lead_name||'—')}</td><td class="text-sm">${H.esc(c.to_number)}</td>
            <td><span class="badge" style="font-size:11px;">${c.provider||'retell'}</span></td>
            <td>${badge(c.status)}</td><td>${c.duration_seconds?Math.round(c.duration_seconds)+'s':'—'}</td>
            <td>${c.credits_used||0}</td><td class="text-sm text-muted">${c.created_at?new Date(c.created_at).toLocaleString('de-DE'):'—'}</td>
        </tr>`).join('')}</tbody></table></div></div></div>`;
}
