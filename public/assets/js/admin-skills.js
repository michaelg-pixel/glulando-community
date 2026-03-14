/**
 * glulando SPA — Admin Custom Skill Builder
 * Coaching-Skills erstellen, importieren, per Interview generieren.
 * Tabs: Meine Skills | Vorlagen | Interview | Analytics
 */

window.PageAdminSkills = async function(params, el) {
    Layout.setTitle('Skill Builder');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4 flex-wrap gap-2">
        <h1 class="page-title" style="margin:0">🧠 Custom Skill Builder</h1>
        <div class="flex gap-2">
            <button class="btn btn-secondary btn-sm" id="sk-interview">🎤 Interview</button>
            <button class="btn btn-primary btn-sm" id="sk-new">${icon('plus')} Neu</button>
        </div>
    </div>
    <div class="tabs mb-4" id="sk-tabs" style="overflow-x:auto;flex-wrap:nowrap;">
        <button class="tab active" data-tab="skills">📋 Skills</button>
        <button class="tab" data-tab="templates">📦 Vorlagen</button>
        <button class="tab" data-tab="analytics">📊 Analytics</button>
        <button class="tab" data-tab="gaps">💡 Vorschläge</button>
    </div>
    <div id="sk-content"><div class="skeleton" style="height:300px"></div></div>`;

    const catLabels = { boundaries:'🚫 Grenzen', orientation:'🧭 Orientierung', execution:'🎯 Umsetzung', motivation:'💪 Motivation', recommendation:'🛒 Empfehlung', knowledge_rules:'📚 Wissens-Regeln' };
    const catBadge = { boundaries:'badge-danger', orientation:'badge-info', execution:'badge-success', motivation:'badge-warning', recommendation:'badge-neutral', knowledge_rules:'badge-info' };
    let allTemplates = [], allNiches = [];

    async function loadTab(tab) {
        const tc = document.getElementById('sk-content');
        if (!tc) return;
        switch(tab) {
            case 'skills': return renderSkills(tc);
            case 'templates': return renderTemplates(tc);
            case 'analytics': return renderAnalytics(tc);
            case 'gaps': return renderGaps(tc);
        }
    }

    async function renderSkills(tc) {
        const data = await API.get('/admin/skills');
        const skills = data?.skills || [];
        if (!skills.length) {
            tc.innerHTML = '<div class="empty-state"><div class="icon">🧠</div><h3>Noch keine Skills</h3><p>Erstelle deinen ersten Skill oder starte das Interview!</p></div>';
            return;
        }
        const grouped = {};
        skills.forEach(s => { if (!grouped[s.category]) grouped[s.category] = []; grouped[s.category].push(s); });

        tc.innerHTML = `<div class="card mb-3" style="border-left:4px solid #8B5CF6;"><div class="card-body"><div class="text-sm">${skills.length} Skills — ${Object.keys(grouped).length} Kategorien. Werden automatisch in den KI-Coach integriert.</div></div></div>` +
            Object.entries(grouped).map(([cat, items]) => `
            <div class="card mb-3"><div class="card-header"><h3>${catLabels[cat] || cat} <span class="badge badge-neutral text-sm">${items.length}</span></h3></div><div class="card-body">
            ${items.map(s => `
                <div class="flex justify-between items-start mb-3 pb-3" style="border-bottom:1px solid var(--border,#E5E7EB);gap:8px;">
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold">${H.esc(s.name)}</div>
                        ${s.situation_hint ? `<div class="text-sm text-muted">📍 ${H.esc(s.situation_hint)}</div>` : ''}
                        <div class="text-sm mt-1">${H.truncate(s.instruction || '', 120)}</div>
                        <div class="flex gap-1 mt-1 flex-wrap"><span class="badge ${catBadge[s.category] || 'badge-neutral'}" style="font-size:10px;">${s.source || 'manual'}</span><span class="badge badge-neutral" style="font-size:10px;">Prio: ${s.priority}</span></div>
                    </div>
                    <div class="flex gap-1" style="flex-shrink:0;">
                        <button class="btn btn-ghost btn-sm sk-toggle" data-id="${s.id}" title="${s.active ? 'Deaktivieren' : 'Aktivieren'}">${s.active ? '✅' : '⬜'}</button>
                        <button class="btn btn-ghost btn-sm sk-edit" data-id="${s.id}" title="Bearbeiten">✏️</button>
                        <button class="btn btn-ghost btn-sm sk-del" data-id="${s.id}" title="Löschen">🗑️</button>
                    </div>
                </div>
            `).join('')}
            </div></div>`).join('');

        tc.querySelectorAll('.sk-toggle').forEach(b => b.addEventListener('click', async () => { await API.patch(`/admin/skills/${b.dataset.id}/toggle`); loadTab('skills'); }));
        tc.querySelectorAll('.sk-edit').forEach(b => b.addEventListener('click', () => openSkillEditor(b.dataset.id)));
        tc.querySelectorAll('.sk-del').forEach(b => b.addEventListener('click', async () => { if (!confirm('Skill löschen?')) return; await API.del(`/admin/skills/${b.dataset.id}`); Toast.success('Gelöscht!'); loadTab('skills'); }));
    }

    async function renderTemplates(tc, filterNiche) {
        if (!allTemplates.length) {
            const data = await API.get('/admin/skills/templates');
            allTemplates = data?.templates || [];
            allNiches = data?.niches || [];
        }
        const filtered = filterNiche ? allTemplates.filter(t => t.niche === filterNiche) : allTemplates;
        if (!allTemplates.length) { tc.innerHTML = '<div class="empty-state"><div class="icon">📦</div><h3>Keine Vorlagen verfügbar</h3></div>'; return; }

        tc.innerHTML = `<div class="flex gap-2 flex-wrap mb-4">
            <button class="btn btn-sm ${!filterNiche ? 'btn-primary' : 'btn-secondary'} sk-niche" data-niche="">Alle</button>
            ${allNiches.map(n => `<button class="btn btn-sm ${filterNiche === n ? 'btn-primary' : 'btn-secondary'} sk-niche" data-niche="${n}">${n}</button>`).join('')}
        </div>` +
            `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px;">${filtered.map(t => `
            <div class="card"><div class="card-body">
                <div class="flex justify-between items-start mb-2 gap-2"><div class="font-semibold" style="flex:1;min-width:0;">${H.esc(t.name)}</div><span class="badge ${catBadge[t.category] || 'badge-neutral'}" style="font-size:10px;flex-shrink:0;">${catLabels[t.category] || t.category}</span></div>
                <div class="text-sm mb-2">${H.truncate(t.instruction || '', 100)}</div>
                <div class="flex justify-between items-center gap-2"><span class="text-sm text-muted">${t.import_count || 0}x importiert</span><button class="btn btn-primary btn-sm sk-import" data-id="${t.id}" data-name="${H.esc(t.name)}">📥 Import</button></div>
            </div></div>`).join('')}</div>`;

        tc.querySelectorAll('.sk-niche').forEach(b => b.addEventListener('click', () => renderTemplates(tc, b.dataset.niche || null)));
        tc.querySelectorAll('.sk-import').forEach(b => b.addEventListener('click', async () => {
            b.disabled = true;
            await API.post('/admin/skills/import', { template_id: parseInt(b.dataset.id), name: b.dataset.name });
            Toast.success('Vorlage importiert!');
            loadTab('skills'); document.querySelector('#sk-tabs .tab[data-tab="skills"]')?.click();
        }));
    }

    async function renderAnalytics(tc) {
        const data = await API.get('/admin/skills/analytics');
        const top = data?.top_skills || [];
        tc.innerHTML = `<div class="card kpi-card mb-4"><div class="kpi-label">Aktivierungen (30 Tage)</div><div class="kpi-value">${data?.total_activations_30d ?? 0}</div></div>` +
            `<div class="card"><div class="card-header"><h3>Top Skills</h3></div><div class="card-body">` +
            (top.length ? top.map(s => `<div class="flex justify-between items-center mb-2 pb-2" style="border-bottom:1px solid var(--border,#E5E7EB);gap:8px;"><div style="min-width:0;flex:1;"><div class="font-semibold text-sm">${H.esc(s.name)}</div><span class="badge ${catBadge[s.category] || 'badge-neutral'}" style="font-size:10px;">${catLabels[s.category] || s.category}</span></div><div class="flex gap-3 text-sm" style="flex-shrink:0;"><span>📊 ${s.usage_count || 0}</span><span style="color:var(--success);">👍 ${s.positive || 0}</span><span style="color:var(--danger);">👎 ${s.negative || 0}</span></div></div>`).join('') : '<div class="text-muted text-sm">Noch keine Aktivierungen.</div>') +
            `</div></div>`;
    }

    async function renderGaps(tc) {
        const data = await API.get('/admin/skills/gaps');
        const gaps = data?.gaps || [];
        if (!gaps.length) { tc.innerHTML = '<div class="empty-state"><div class="icon">💡</div><h3>Keine Skill-Lücken erkannt</h3><p>Alles abgedeckt — gut gemacht!</p></div>'; return; }
        tc.innerHTML = '<div class="card"><div class="card-header"><h3>💡 Vorgeschlagene Skills</h3></div><div class="card-body">' +
            gaps.map(g => `<div class="flex justify-between items-start mb-3 pb-3" style="border-bottom:1px solid var(--border);gap:8px;"><div style="flex:1;min-width:0;"><div class="font-semibold">${H.esc(g.suggested_name || g.topic || '')}</div><div class="text-sm text-muted mt-1">${g.occurrence_count || 0}x aufgetreten · ${g.gap_type || ''}</div></div><button class="btn btn-secondary btn-sm sk-gap-add" data-name="${H.esc(g.suggested_name || g.topic || '')}" data-cat="${g.suggested_category || 'execution'}" data-instr="${H.esc(g.suggested_instruction || '')}">+ Erstellen</button></div>`).join('') +
            '</div></div>';
        tc.querySelectorAll('.sk-gap-add').forEach(b => b.addEventListener('click', () => openSkillEditor(null, { name: b.dataset.name, category: b.dataset.cat, instruction: b.dataset.instr })));
    }

    // Tab-Handler
    document.getElementById('sk-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#sk-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        loadTab(e.target.dataset.tab);
    });
    document.getElementById('sk-new').addEventListener('click', () => openSkillEditor(null));
    document.getElementById('sk-interview').addEventListener('click', () => startInterview());
    loadTab('skills');

    // ─── Skill Editor Modal (lädt Daten bei Edit) ───────────
    async function openSkillEditor(skillId, prefill) {
        let d = prefill || {};
        // ★ Bei Edit: Skill-Daten laden
        if (skillId) {
            const all = await API.get('/admin/skills');
            const found = (all?.skills || []).find(s => String(s.id) === String(skillId));
            if (found) d = found;
        }
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `
        <div class="modal" style="max-width:550px;max-height:90vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center"><h2 style="margin:0;">${skillId ? '✏️ Bearbeiten' : '🧠 Neuer Skill'}</h2><button class="btn btn-ghost" id="sk-m-close">✕</button></div>
            <div class="modal-body" style="padding:16px;">
                <div class="form-group"><label class="form-label">Name *</label><input class="form-input" id="sk-m-name" value="${H.esc(d.name || '')}" placeholder="z.B. Motivations-Boost"></div>
                <div class="form-group"><label class="form-label">Kategorie</label><select class="form-select" id="sk-m-cat">${Object.entries(catLabels).map(([k,v]) => `<option value="${k}" ${k === (d.category || 'execution') ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
                <div class="form-group"><label class="form-label">Anweisung (Prompt) *</label><textarea class="form-textarea" id="sk-m-instruction" rows="5" placeholder="Beschreibe die Coaching-Haltung oder Methode...">${H.esc(d.instruction || '')}</textarea></div>
                <div class="form-group"><label class="form-label">Wann soll der Skill aktiv werden?</label><input class="form-input" id="sk-m-hint" value="${H.esc(d.situation_hint || '')}" placeholder="z.B. Bei neuen Mitgliedern"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div class="form-group"><label class="form-label">Priorität (1-100)</label><input class="form-input" type="number" id="sk-m-prio" value="${d.priority || 50}" min="1" max="100"></div>
                    <div class="form-group"><label class="form-label">Beschreibung</label><input class="form-input" id="sk-m-desc" value="${H.esc(d.description || '')}"></div>
                </div>
                <div class="flex justify-end gap-2 mt-4"><button class="btn btn-ghost" id="sk-m-cancel">Abbrechen</button><button class="btn btn-primary" id="sk-m-save">💾 Speichern</button></div>
            </div></div>`;
        document.body.appendChild(overlay);

        document.getElementById('sk-m-save').addEventListener('click', async () => {
            const payload = {
                name: document.getElementById('sk-m-name').value.trim(),
                category: document.getElementById('sk-m-cat').value,
                instruction: document.getElementById('sk-m-instruction').value.trim(),
                situation_hint: document.getElementById('sk-m-hint').value.trim(),
                priority: parseInt(document.getElementById('sk-m-prio').value) || 50,
                description: document.getElementById('sk-m-desc').value.trim()
            };
            if (!payload.name || !payload.instruction) { Toast.error('Name und Anweisung erforderlich'); return; }
            const btn = document.getElementById('sk-m-save');
            btn.disabled = true; btn.textContent = '⏳ Speichern...';
            const res = skillId ? await API.patch(`/admin/skills/${skillId}`, payload) : await API.post('/admin/skills', payload);
            if (res) { Toast.success('Skill gespeichert!'); overlay.remove(); loadTab('skills'); }
            else { btn.disabled = false; btn.textContent = '💾 Speichern'; }
        });
        const close = () => overlay.remove();
        document.getElementById('sk-m-close').addEventListener('click', close);
        document.getElementById('sk-m-cancel').addEventListener('click', close);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
    }

    // ─── Interview Flow ─────────────────────────────────────
    function startInterview() {
        const questions = [
            { q: 'Was ist die Nische deiner Community?', key: 'niche', placeholder: 'z.B. Fitness, Online-Marketing, Finanzen...' },
            { q: 'Was soll dein KI-Coach NIEMALS empfehlen oder sagen?', key: 'boundaries', placeholder: 'z.B. Keine unrealistischen Versprechen...' },
            { q: 'Wie soll dein Coach auf Rückschläge reagieren?', key: 'motivation', placeholder: 'z.B. Empathisch aber bestimmt...' },
            { q: 'Was ist der wichtigste erste Schritt für neue Members?', key: 'orientation', placeholder: 'z.B. Zielgruppe definieren...' },
            { q: 'Welche Produkte/Services darf der Coach empfehlen?', key: 'recommendation', placeholder: 'z.B. Nur eigene Kurse...' },
        ];
        let step = 0; const answers = [];
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';

        function renderStep() {
            if (step >= questions.length) {
                overlay.querySelector('.modal').innerHTML = `
                    <div class="modal-body" style="text-align:center;padding:32px;">
                        <div style="font-size:48px;margin-bottom:16px;">🎉</div>
                        <h3>Interview abgeschlossen!</h3>
                        <p class="text-muted mb-4">Skills werden generiert aus ${answers.length} Antworten...</p>
                        <button class="btn btn-primary" id="sk-iv-gen">🚀 Skills generieren</button>
                    </div>`;
                document.getElementById('sk-iv-gen').addEventListener('click', async () => {
                    const btn = document.getElementById('sk-iv-gen');
                    btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Generiere...';
                    const res = await API.post('/admin/skills/interview', { answers, niche: answers[0]?.answer || 'allgemein' });
                    if (res) { Toast.success(`${res.count || 0} Skills erstellt!`); overlay.remove(); loadTab('skills'); }
                    else { btn.disabled = false; btn.textContent = '🚀 Skills generieren'; }
                });
                return;
            }
            const q = questions[step];
            overlay.innerHTML = `
            <div class="modal" style="max-width:500px;">
                <div class="modal-header flex justify-between items-center"><h2 style="margin:0;">🎤 Interview (${step+1}/${questions.length})</h2><button class="btn btn-ghost sk-iv-close">✕</button></div>
                <div class="modal-body" style="padding:20px;">
                    <div class="mb-4" style="font-size:17px;font-weight:600;">${q.q}</div>
                    <textarea class="form-textarea" id="sk-iv-answer" rows="4" placeholder="${q.placeholder}"></textarea>
                    <div class="flex justify-between mt-4">
                        <button class="btn btn-ghost" id="sk-iv-skip">Überspringen</button>
                        <button class="btn btn-primary" id="sk-iv-next">Weiter →</button>
                    </div>
                    <div style="background:var(--border,#E5E7EB);height:4px;border-radius:2px;margin-top:16px;"><div style="background:var(--primary,#1E40AF);height:4px;border-radius:2px;width:${((step+1)/questions.length)*100}%;transition:width .3s;"></div></div>
                </div></div>`;
            overlay.querySelector('.sk-iv-close')?.addEventListener('click', () => overlay.remove());
            document.getElementById('sk-iv-next').addEventListener('click', () => {
                const ans = document.getElementById('sk-iv-answer').value.trim();
                if (ans) answers.push({ question: q.q, answer: ans, key: q.key });
                step++; renderStep();
            });
            document.getElementById('sk-iv-skip').addEventListener('click', () => { step++; renderStep(); });
            setTimeout(() => document.getElementById('sk-iv-answer')?.focus(), 100);
        }
        document.body.appendChild(overlay);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
        renderStep();
    }
};

if (typeof Router !== 'undefined') {
    Router.add('/admin/skills', window.PageAdminSkills, { auth: true, admin: true });
}
