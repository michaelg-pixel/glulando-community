/**
 * glulando — Admin Coaching Setup v1.1
 * Tabs: KI-Agent | Voice Clone | Sessions
 * Überschreibt die einfache Sessions-Liste aus coaching-room.js
 * Max 300 Zeilen — mobil optimiert
 */

const COACHING_LLM_OPTIONS = [
    { value: 'gemini', model: 'gemini-2.0-flash', label: 'Gemini Flash', desc: 'Günstig & schnell', icon: '⚡' },
    { value: 'gemini', model: 'gemini-1.5-pro', label: 'Gemini Pro', desc: 'Höhere Qualität', icon: '🧠' },
    { value: 'claude', model: 'claude-sonnet-4', label: 'Claude Sonnet', desc: 'Premium-Qualität', icon: '✨' },
    { value: 'openai', model: 'gpt-4o-mini', label: 'GPT-4o Mini', desc: 'OpenAI günstig', icon: '🤖' },
];
const VOICE_OPTIONS = [
    { value: 'elevenlabs', label: 'ElevenLabs', desc: 'Voice Cloning, Premium', credits: '3 Cr/5min', icon: '🎤' },
    { value: 'openai_tts', label: 'OpenAI TTS', desc: 'Gut, kein Clone', credits: '2 Cr/5min', icon: '🔊' },
    { value: 'google_tts', label: 'Google TTS', desc: 'Günstig, mehrsprachig', credits: '1 Cr/5min', icon: '🌐' },
];
const STYLE_OPTIONS = [
    { value: 'motivierend', label: '🔥 Motivierend', desc: 'Pusht und begeistert' },
    { value: 'sachlich', label: '📊 Sachlich', desc: 'Faktenbasiert und klar' },
    { value: 'empathisch', label: '💛 Empathisch', desc: 'Verständnisvoll und warm' },
    { value: 'direkt', label: '🎯 Direkt', desc: 'Ehrlich und auf den Punkt' },
    { value: 'provokant', label: '⚡ Provokant', desc: 'Herausfordernd und unbequem' },
];

async function PageAdminCoachingSetup(_, el) {
    Layout.setTitle('Coaching');
    let activeTab = 'agent';
    let config = null;
    el.innerHTML = `<div class="skeleton" style="height:400px"></div>`;
    try { const res = await API.get('/admin/coaching/agent-config'); config = res?.config || {}; } catch { config = {}; }

    function render() {
        el.innerHTML = `
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <h1 class="page-title" style="margin:0">🤖 KI-Coaching</h1>
            <span style="padding:6px 12px;border-radius:20px;font-size:12px;font-weight:600;
                background:${config.agent_enabled ? 'var(--success)' : 'var(--bg-tertiary)'};
                color:${config.agent_enabled ? '#fff' : 'var(--text-muted)'}">
                ${config.agent_enabled ? '● Agent aktiv' : '○ Agent inaktiv'}
            </span>
        </div>
        <div class="flex gap-1 mb-4" style="border-bottom:2px solid var(--border);overflow-x:auto;">
            ${['agent', 'voice', 'sessions'].map(t => `
                <button class="coaching-tab" data-tab="${t}" style="padding:10px 16px;border:none;background:none;
                    font-size:14px;font-weight:${activeTab === t ? '600' : '400'};cursor:pointer;white-space:nowrap;
                    color:${activeTab === t ? 'var(--primary)' : 'var(--text-muted)'};
                    border-bottom:2px solid ${activeTab === t ? 'var(--primary)' : 'transparent'};margin-bottom:-2px;">
                    ${{ agent: '🧠 KI-Agent', voice: '🎤 Voice Clone', sessions: '💬 Sessions' }[t]}
                </button>`).join('')}
        </div>
        <div id="coaching-tab-content"></div>`;
        el.querySelectorAll('.coaching-tab').forEach(b => b.addEventListener('click', () => { activeTab = b.dataset.tab; render(); }));
        const content = document.getElementById('coaching-tab-content');
        if (activeTab === 'agent') renderAgentTab(content, config);
        else if (activeTab === 'voice') renderVoiceTab(content, config);
        else renderSessionsTab(content);
    }
    render();
}

// ═══════════════════════════════════════════════════
// TAB 1: KI-Agent
// ═══════════════════════════════════════════════════
function renderAgentTab(container, cfg) {
    container.innerHTML = `
    <div class="card mb-4"><div class="card-body">
        <div class="flex justify-between items-center mb-3">
            <div><h3 style="margin:0;">KI-Agent aktivieren</h3>
            <p class="text-sm text-muted" style="margin:4px 0 0;">Der Agent antwortet automatisch im Coaching-Chat</p></div>
            <label class="switch"><input type="checkbox" id="cfg-enabled" ${cfg.agent_enabled ? 'checked' : ''}><span class="slider round"></span></label>
        </div>
        <div class="form-group"><label class="form-label">Agent-Name</label>
            <input class="form-input" id="cfg-name" value="${H.esc(cfg.agent_name || 'KI-Coach')}" placeholder="z.B. Coach Lisa"></div>
    </div></div>
    <div class="card mb-4"><div class="card-header"><h3>Coaching-Stil</h3></div><div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px;" id="style-grid">
            ${STYLE_OPTIONS.map(s => `<div class="style-card" data-style="${s.value}" style="padding:12px;border-radius:10px;cursor:pointer;border:2px solid ${cfg.coaching_style === s.value ? 'var(--primary)' : 'var(--border)'};background:${cfg.coaching_style === s.value ? 'var(--primary-bg)' : 'var(--bg-secondary)'};transition:all .15s;">
                <div style="font-size:15px;font-weight:600;">${s.label}</div><div class="text-sm text-muted">${s.desc}</div></div>`).join('')}
        </div></div></div>
    <div class="card mb-4"><div class="card-header"><h3>LLM-Provider</h3></div><div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:8px;" id="llm-grid">
            ${COACHING_LLM_OPTIONS.map(l => `<div class="llm-card" data-provider="${l.value}" data-model="${l.model}" style="padding:12px;border-radius:10px;cursor:pointer;border:2px solid ${cfg.llm_model === l.model ? 'var(--primary)' : 'var(--border)'};background:${cfg.llm_model === l.model ? 'var(--primary-bg)' : 'var(--bg-secondary)'};transition:all .15s;">
                <div style="font-size:20px;">${l.icon}</div><div style="font-weight:600;margin-top:4px;">${l.label}</div><div class="text-sm text-muted">${l.desc}</div></div>`).join('')}
        </div></div></div>
    <div class="card mb-4"><div class="card-header"><h3>Persönlichkeit & Wissen</h3></div><div class="card-body">
        <div class="form-group"><label class="form-label">System-Prompt (Persönlichkeitsprofil)</label>
            <textarea class="form-textarea" id="cfg-prompt" rows="5" placeholder="Beschreibe die Persönlichkeit deines KI-Coaches...">${H.esc(cfg.personality_prompt || '')}</textarea>
            <p class="text-sm text-muted" style="margin-top:4px;">Tipp: Je detaillierter, desto authentischer antwortet dein KI-Clone.</p></div>
        <div class="form-group"><label class="form-label">Begrüßungsnachricht</label>
            <input class="form-input" id="cfg-greeting" value="${H.esc(cfg.greeting_message || '')}" placeholder="Hey! Schön, dass du da bist."></div>
        <div class="flex gap-3" style="flex-wrap:wrap;">
            <label class="flex items-center gap-2" style="cursor:pointer;"><input type="checkbox" id="cfg-rag" ${cfg.rag_enabled !== false ? 'checked' : ''}><span class="text-sm">📚 RAG-Wissensbasis</span></label>
            <label class="flex items-center gap-2" style="cursor:pointer;"><input type="checkbox" id="cfg-proactive" ${cfg.proactive_enabled ? 'checked' : ''}><span class="text-sm">📬 Proaktive Check-ins</span></label>
            <label class="flex items-center gap-2" style="cursor:pointer;"><input type="checkbox" id="cfg-escalation" ${cfg.auto_escalation !== false ? 'checked' : ''}><span class="text-sm">🚨 Auto-Eskalation</span></label>
        </div></div></div>
    <button class="btn btn-primary" id="save-agent" style="width:100%;padding:14px;font-size:16px;">💾 Agent-Konfiguration speichern</button>`;

    const selectCard = (selector, key, valAttr) => container.querySelectorAll(selector).forEach(c => c.addEventListener('click', () => {
        container.querySelectorAll(selector).forEach(x => { x.style.borderColor = 'var(--border)'; x.style.background = 'var(--bg-secondary)'; });
        c.style.borderColor = 'var(--primary)'; c.style.background = 'var(--primary-bg)';
        if (key === 'style') cfg.coaching_style = c.dataset.style;
        else { cfg.llm_provider = c.dataset.provider; cfg.llm_model = c.dataset.model; }
    }));
    selectCard('.style-card', 'style'); selectCard('.llm-card', 'llm');

    document.getElementById('save-agent').addEventListener('click', async () => {
        const body = { agent_enabled: document.getElementById('cfg-enabled').checked?1:0, agent_name: document.getElementById('cfg-name').value.trim(),
            personality_prompt: document.getElementById('cfg-prompt').value.trim(), coaching_style: cfg.coaching_style||'motivierend',
            llm_provider: cfg.llm_provider||'gemini', llm_model: cfg.llm_model||'gemini-2.0-flash',
            greeting_message: document.getElementById('cfg-greeting').value.trim(), rag_enabled: document.getElementById('cfg-rag').checked?1:0,
            proactive_enabled: document.getElementById('cfg-proactive').checked?1:0, auto_escalation: document.getElementById('cfg-escalation').checked?1:0 };
        const res = await API.post('/admin/coaching/agent-config', body);
        if (res) { Toast.success('Agent-Konfiguration gespeichert!'); Object.assign(cfg, body); }
    });
}

// ═══════════════════════════════════════════════════
// TAB 2: Voice Clone
// ═══════════════════════════════════════════════════
function renderVoiceTab(container, cfg) {
    container.innerHTML = `
    <div class="card mb-4"><div class="card-body">
        <div class="flex justify-between items-center mb-3">
            <div><h3 style="margin:0;">Voice-Antworten aktivieren</h3>
            <p class="text-sm text-muted" style="margin:4px 0 0;">KI-Antworten werden als Sprache ausgegeben</p></div>
            <label class="switch"><input type="checkbox" id="vcfg-enabled" ${cfg.voice_enabled ? 'checked' : ''}><span class="slider round"></span></label>
        </div></div></div>
    <div class="card mb-4"><div class="card-header"><h3>Voice-Provider wählen</h3></div><div class="card-body">
        <div style="display:grid;gap:8px;" id="voice-grid">
            ${VOICE_OPTIONS.map(v => `<div class="voice-card" data-provider="${v.value}" style="padding:14px;border-radius:10px;cursor:pointer;
                border:2px solid ${cfg.voice_provider === v.value ? 'var(--primary)' : 'var(--border)'};background:${cfg.voice_provider === v.value ? 'var(--primary-bg)' : 'var(--bg-secondary)'};
                display:flex;align-items:center;gap:12px;transition:all .15s;">
                <span style="font-size:28px;">${v.icon}</span><div style="flex:1;"><div style="font-weight:600;">${v.label}</div><div class="text-sm text-muted">${v.desc}</div></div>
                <span class="badge badge-neutral">${v.credits}</span></div>`).join('')}
        </div></div></div>
    <div class="card mb-4" id="clone-section" style="${cfg.voice_provider==='elevenlabs'?'':'display:none'}">
        <div class="card-header"><h3>🎤 Voice Clone einrichten</h3></div><div class="card-body">
        <div style="padding:16px;border-radius:10px;background:var(--bg-tertiary);margin-bottom:12px;">
            <p class="text-sm" style="margin:0;">Lade eine Audiodatei (1-3 Min) hoch. ElevenLabs erstellt daraus deinen Voice Clone.</p></div>
        ${cfg.voice_clone_id ? `<div style="padding:12px;border-radius:8px;background:#dcfce7;border:1px solid #22c55e;margin-bottom:12px;"><span style="font-weight:600;">✅ Voice Clone aktiv</span> <span class="text-sm text-muted">ID: ${H.esc(cfg.voice_clone_id)}</span></div>` : ''}
        <div class="form-group"><label class="form-label">Audio-Sample hochladen</label>
            <input type="file" class="form-input" id="voice-sample" accept="audio/*" style="padding:10px;">
            <p class="text-sm text-muted" style="margin-top:4px;">MP3, WAV oder M4A · 1-3 Min · Ohne Hintergrundgeräusche</p></div>
        <div class="form-group"><label class="form-label">Oder: ElevenLabs Voice-ID direkt eingeben</label>
            <input class="form-input" id="vcfg-clone-id" value="${H.esc(cfg.voice_clone_id||'')}" placeholder="z.B. pNInz6obpgDQGcFmaJgB"></div>
        <label class="flex items-center gap-2" style="cursor:pointer;margin-top:12px;">
            <input type="checkbox" id="vcfg-consent" ${cfg.voice_consent_given?'checked':''}>
            <span class="text-sm">Ich bestätige, dass ich die Rechte an dieser Stimme besitze (DSGVO)</span></label>
    </div></div>
    <button class="btn btn-primary" id="save-voice" style="width:100%;padding:14px;font-size:16px;">💾 Voice-Einstellungen speichern</button>`;

    container.querySelectorAll('.voice-card').forEach(c => c.addEventListener('click', () => {
        container.querySelectorAll('.voice-card').forEach(x => { x.style.borderColor='var(--border)'; x.style.background='var(--bg-secondary)'; });
        c.style.borderColor='var(--primary)'; c.style.background='var(--primary-bg)';
        cfg.voice_provider = c.dataset.provider;
        document.getElementById('clone-section').style.display = cfg.voice_provider==='elevenlabs' ? '' : 'none';
    }));
    document.getElementById('save-voice').addEventListener('click', async () => {
        const body = { voice_enabled: document.getElementById('vcfg-enabled').checked?1:0, voice_provider: cfg.voice_provider||'elevenlabs',
            voice_clone_id: document.getElementById('vcfg-clone-id')?.value.trim()||null, voice_consent_given: document.getElementById('vcfg-consent')?.checked?1:0 };
        const res = await API.post('/admin/coaching/agent-config', body);
        if (res) { Toast.success('Voice-Einstellungen gespeichert!'); Object.assign(cfg, body); }
    });
}

// ═══════════════════════════════════════════════════
// TAB 3: Sessions (eigenes UI statt alte Funktion)
// ═══════════════════════════════════════════════════
async function renderSessionsTab(container) {
    let filter = '';
    container.innerHTML = `
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <div class="flex gap-2" style="overflow-x:auto;">
                <button class="btn btn-sm btn-primary s-filter" data-s="">Alle</button>
                <button class="btn btn-sm btn-ghost s-filter" data-s="active">Aktiv</button>
                <button class="btn btn-sm btn-ghost s-filter" data-s="scheduled">Geplant</button>
                <button class="btn btn-sm btn-ghost s-filter" data-s="completed">Beendet</button>
            </div>
            <button class="btn btn-primary btn-sm" id="new-session-btn2">+ Neue Session</button>
        </div>
        <div id="sessions-list2"><div class="skeleton" style="height:200px"></div></div>`;

    container.querySelectorAll('.s-filter').forEach(b => b.addEventListener('click', () => {
        container.querySelectorAll('.s-filter').forEach(x => x.className='btn btn-sm btn-ghost s-filter');
        b.className='btn btn-sm btn-primary s-filter'; filter=b.dataset.s; loadList();
    }));

    document.getElementById('new-session-btn2').addEventListener('click', async () => {
        const members = await API.get('/admin/members?limit=100');
        if (!members?.members?.length) { Toast.error('Keine Mitglieder vorhanden'); return; }
        const overlay = document.createElement('div'); overlay.className='modal-overlay';
        overlay.innerHTML = `<div class="modal" style="max-width:480px;">
            <div class="modal-header"><h3 style="margin:0;">Neue Coaching-Session</h3>
                <button class="btn btn-ghost btn-sm modal-close">✕</button></div>
            <div class="modal-body">
                <div class="form-group"><label class="form-label">Mitglied auswählen</label>
                    <select class="form-input" id="ns-member" style="padding:10px;">
                        <option value="">— Bitte wählen —</option>
                        ${members.members.map(m => `<option value="${m.id}">${H.esc(m.name||m.email)}</option>`).join('')}
                    </select></div>
                <div class="form-group"><label class="form-label">Titel (optional)</label>
                    <input class="form-input" id="ns-title" placeholder="z.B. Strategie-Session"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-ghost modal-close">Abbrechen</button>
                <button class="btn btn-primary" id="ns-create">Session starten</button></div></div>`;
        document.body.appendChild(overlay);
        overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => overlay.remove()));
        overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
        document.getElementById('ns-create').addEventListener('click', async () => {
            const memberId = parseInt(document.getElementById('ns-member').value);
            if (!memberId) { Toast.error('Bitte Mitglied wählen'); return; }
            const title = document.getElementById('ns-title').value.trim();
            const res = await API.post('/admin/coaching/sessions', { member_id: memberId, title });
            if (res) { overlay.remove(); Toast.success('Session erstellt!'); Router.navigate(`/admin/coaching/${res.session_id}`); }
        });
    });

    async function loadList() {
        const list = document.getElementById('sessions-list2');
        const url = filter ? `/admin/coaching/sessions?status=${filter}` : '/admin/coaching/sessions';
        const data = await API.get(url);
        if (!data?.sessions?.length) {
            list.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Keine Sessions</h3><p class="text-muted">Starte eine neue Coaching-Session mit einem Mitglied.</p></div>';
            return;
        }
        list.innerHTML = data.sessions.map(s => {
            const badge = { active:'badge-success', scheduled:'badge-info', completed:'badge-neutral', cancelled:'badge-danger' }[s.status]||'badge-neutral';
            return `<div class="card mb-3" style="cursor:pointer;" onclick="Router.navigate('/admin/coaching/${s.id}')">
                <div class="card-body flex items-center gap-3">
                    <div class="avatar" style="width:44px;height:44px;font-size:17px;flex-shrink:0;">${(s.member?.name||'?')[0].toUpperCase()}</div>
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold truncate">${H.esc(s.title||'Coaching-Session')}</div>
                        <div class="text-sm text-muted">${H.esc(s.member?.name||'')} · ${H.ago(s.updated_at)}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        ${s.unread>0 ? `<span class="badge badge-danger" style="border-radius:50%;width:24px;height:24px;display:flex;align-items:center;justify-content:center;font-size:11px;">${s.unread}</span>` : ''}
                        <span class="badge ${badge}">${s.status}</span>
                    </div>
                </div></div>`;
        }).join('');
    }
    await loadList();
}

Router.add('/admin/coaching', PageAdminCoachingSetup, { auth: true, admin: true });
