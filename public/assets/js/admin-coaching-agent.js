/**
 * glulando — Admin Coaching Agent Config v1.1
 * Route: /admin/coaching/agent
 * FIX: API.post statt API.patch (Route ist POST)
 */

async function PageAdminCoachingAgent(_, el) {
    Layout.setTitle('KI-Agent Einstellungen');

    el.innerHTML = `
        <div class="flex items-center gap-3 mb-4">
            <a href="/admin/coaching" data-link class="btn btn-ghost btn-sm">←</a>
            <h1 class="page-title" style="margin:0">KI-Coaching Agent</h1>
        </div>
        <div id="agent-form"><div class="skeleton" style="height:400px"></div></div>`;

    const data = await API.get('/admin/coaching/agent-config');
    const c = data?.config || {};
    const container = document.getElementById('agent-form');

    container.innerHTML = `
        <div class="card mb-4">
            <div class="card-header"><h3>Allgemein</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="flex items-center gap-2" style="cursor:pointer;">
                        <input type="checkbox" id="ac-enabled" ${c.agent_enabled ? 'checked' : ''}>
                        <span class="font-semibold">KI-Agent aktivieren</span>
                    </label>
                    <div class="form-hint">Wenn aktiv, antwortet die KI automatisch auf Member-Nachrichten.</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Agent-Name</label>
                    <input class="form-input" id="ac-name" value="${H.esc(c.agent_name || 'KI-Coach')}" placeholder="z.B. Coach Lisa">
                </div>
                <div class="form-group">
                    <label class="form-label">Begrüßungsnachricht</label>
                    <textarea class="form-textarea" id="ac-greeting" rows="3" placeholder="Wird beim Session-Start gesendet...">${H.esc(c.greeting_message || '')}</textarea>
                    <div class="form-hint">Leer = keine automatische Begrüßung</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Fallback-Nachricht</label>
                    <input class="form-input" id="ac-fallback" value="${H.esc(c.fallback_message || 'Ich verbinde dich mit deinem Coach.')}">
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3>Persönlichkeit & Stil</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Coaching-Stil</label>
                    <select class="form-select" id="ac-style">
                        ${['motivierend','sachlich','empathisch','direkt','provokant'].map(s =>
                            `<option value="${s}" ${c.coaching_style === s ? 'selected' : ''}>${s[0].toUpperCase()+s.slice(1)}</option>`
                        ).join('')}
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Energie-Level</label>
                    <select class="form-select" id="ac-energy">
                        ${['hoch','mittel','ruhig'].map(e =>
                            `<option value="${e}" ${c.energy_level === e ? 'selected' : ''}>${e[0].toUpperCase()+e.slice(1)}</option>`
                        ).join('')}
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Persönlichkeits-Prompt</label>
                    <textarea class="form-textarea" id="ac-personality" rows="5" placeholder="z.B. Du bist ein erfahrener Business-Coach...">${H.esc(c.personality_prompt || '')}</textarea>
                    <div class="form-hint">Je detaillierter, desto besser.</div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3>KI-Modell</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Provider</label>
                    <select class="form-select" id="ac-provider">
                        <option value="gemini" ${c.llm_provider === 'gemini' ? 'selected' : ''}>Gemini (günstig)</option>
                        <option value="anthropic" ${c.llm_provider === 'anthropic' ? 'selected' : ''}>Claude (Premium)</option>
                        <option value="openai" ${c.llm_provider === 'openai' ? 'selected' : ''}>OpenAI GPT-4o</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Modell</label>
                    <select class="form-select" id="ac-model">
                        <optgroup label="Gemini">
                            <option value="gemini-2.0-flash" ${c.llm_model==='gemini-2.0-flash'?'selected':''}>Gemini 2.0 Flash ⭐</option>
                            <option value="gemini-1.5-pro" ${c.llm_model==='gemini-1.5-pro'?'selected':''}>Gemini 1.5 Pro</option>
                        </optgroup>
                        <optgroup label="Claude">
                            <option value="claude-sonnet-4" ${c.llm_model==='claude-sonnet-4'?'selected':''}>Claude Sonnet 4</option>
                            <option value="claude-haiku" ${c.llm_model==='claude-haiku'?'selected':''}>Claude Haiku</option>
                        </optgroup>
                        <optgroup label="OpenAI">
                            <option value="gpt-4o" ${c.llm_model==='gpt-4o'?'selected':''}>GPT-4o</option>
                            <option value="gpt-4o-mini" ${c.llm_model==='gpt-4o-mini'?'selected':''}>GPT-4o Mini</option>
                        </optgroup>
                    </select>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3>Erweitert</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="flex items-center gap-2" style="cursor:pointer;">
                        <input type="checkbox" id="ac-rag" ${c.rag_enabled!==0&&c.rag_enabled!=='0' ? 'checked' : ''}>
                        <span>Wissensbasis (RAG) nutzen</span>
                    </label>
                </div>
                <div class="form-group">
                    <label class="flex items-center gap-2" style="cursor:pointer;">
                        <input type="checkbox" id="ac-escalation" ${c.auto_escalation!==0&&c.auto_escalation!=='0' ? 'checked' : ''}>
                        <span>Auto-Eskalation bei kritischen Themen</span>
                    </label>
                </div>
                <div class="form-group">
                    <label class="form-label">Max. Nachrichten/Tag</label>
                    <input class="form-input" type="number" id="ac-max-msg" value="${c.max_messages_per_day||50}" min="1" max="500" style="width:120px;">
                </div>
            </div>
        </div>

        <div class="flex gap-2">
            <button class="btn btn-primary" id="save-agent">Einstellungen speichern</button>
        </div>`;

    // Save — POST (nicht PATCH, Route ist POST)
    document.getElementById('save-agent').addEventListener('click', async () => {
        const btn = document.getElementById('save-agent');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const payload = {
            agent_enabled: document.getElementById('ac-enabled').checked ? 1 : 0,
            agent_name: document.getElementById('ac-name').value.trim(),
            greeting_message: document.getElementById('ac-greeting').value.trim(),
            fallback_message: document.getElementById('ac-fallback').value.trim(),
            coaching_style: document.getElementById('ac-style').value,
            energy_level: document.getElementById('ac-energy').value,
            personality_prompt: document.getElementById('ac-personality').value.trim(),
            llm_provider: document.getElementById('ac-provider').value,
            llm_model: document.getElementById('ac-model').value,
            rag_enabled: document.getElementById('ac-rag').checked ? 1 : 0,
            auto_escalation: document.getElementById('ac-escalation').checked ? 1 : 0,
            max_messages_per_day: parseInt(document.getElementById('ac-max-msg').value) || 50,
        };
        const res = await API.post('/admin/coaching/agent-config', payload);
        btn.disabled = false; btn.textContent = 'Einstellungen speichern';
        if (res) Toast.success('KI-Agent gespeichert!');
    });
}

Router.add('/admin/coaching/agent', PageAdminCoachingAgent, { auth: true, admin: true });
