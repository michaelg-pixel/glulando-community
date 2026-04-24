/**
 * glulando — Admin Community AI v1.6
 * v1.6: + Ton-Schalter fuer KI-Experten (friendly/professional/direct)
 * v1.5: Umlaute korrigiert (ae/oe/ue → ä/ö/ü)
 * Route: /admin/community-ai
 * Max 300 Zeilen, mobil optimiert
 */

const REPLY_MODES = {
    questions: {label:'Bei Fragen',desc:'KI antwortet wenn Member eine Frage stellen',icon:'❓'},
    all:       {label:'Alle Kommentare',desc:'KI antwortet auf jeden Kommentar',icon:'💬'},
    tagged:    {label:'Nur bei @mention',desc:'KI antwortet nur wenn sie erwähnt wird',icon:'📌'},
    off:       {label:'Nur manuell',desc:'Kein Auto-Reply — du steuerst per 🤖-Button',icon:'✋'},
};

const EXPERT_TONES = {
    friendly:     {label:'Freundlich',   desc:'Hilfsbereit, wie ein Kollege',        icon:'🤝'},
    professional: {label:'Professionell',desc:'Sachlich, neutral, beratend',         icon:'💼'},
    direct:       {label:'Direkt',       desc:'Auf den Punkt, ergebnisfokussiert',   icon:'🎯'},
};

Router.add('/admin/community-ai', async function PageAdminCommunityAi(_, el) {
    Layout.setTitle('Community KI');
    el.innerHTML = '<div class="skeleton" style="height:500px"></div>';

    const [cfgRes, costsRes, overviewRes] = await Promise.all([
        API.get('/admin/community-ai/config'),
        API.get('/admin/credits/costs?category=community'),
        API.get('/admin/credits/overview'),
    ]);

    const c = cfgRes?.config || {};
    const costs = costsRes?.costs || [];
    const creditValue = costsRes?.summary?.credit_value || 0.09;
    const ov = overviewRes || {};
    const usage = (ov.usage_30d?.by_feature || []).filter(f => f.feature_key && f.feature_key.includes('community'));
    const balance = ov.balance?.current ?? '—';
    const totalComments = usage.reduce((s,f) => s + (parseInt(f.call_count)||0), 0);
    const totalCredits = usage.reduce((s,f) => s + (parseInt(f.total_credits)||0), 0);

    el.innerHTML = `
    <div style="max-width:780px;margin:0 auto;padding:0 16px;">
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <h1 class="page-title" style="margin:0">🤖 Community KI</h1>
            <span style="padding:6px 14px;border-radius:20px;font-size:12px;font-weight:600;background:var(--success);color:#fff">● Immer aktiv</span>
        </div>

        <!-- INFO -->
        <div class="card mb-4" style="border-left:4px solid var(--primary)"><div class="card-body" style="padding:14px 16px">
            <p class="text-sm" style="margin:0">Die KI ist fester Bestandteil deiner Community. Deine Member können Posts mit KI verbessern, und du kannst mit dem 🤖-Button jederzeit KI-Kommentare auslösen. Hier steuerst du, <strong>wie</strong> die KI automatisch antwortet.</p>
        </div></div>

        <!-- KPI -->
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:20px;">
            <div class="card" style="padding:14px;text-align:center"><div class="text-xs text-muted">💎 Guthaben</div><div style="font-size:22px;font-weight:700">${balance}</div></div>
            <div class="card" style="padding:14px;text-align:center"><div class="text-xs text-muted">🤖 KI-Kommentare</div><div style="font-size:22px;font-weight:700">${totalComments}</div><div class="text-xs text-muted">letzte 30 Tage</div></div>
            <div class="card" style="padding:14px;text-align:center"><div class="text-xs text-muted">💎 Verbrauch</div><div style="font-size:22px;font-weight:700">${totalCredits}</div><div class="text-xs text-muted">letzte 30 Tage</div></div>
        </div>

        <!-- AUTO-REPLY MODUS -->
        <div class="card mb-4"><div class="card-header"><h3>Automatische Antworten</h3></div><div class="card-body">
            <p class="text-sm text-muted mb-3">Wie soll die KI auf Kommentare deiner Member reagieren?</p>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(155px,1fr));gap:8px;" id="cai-modes">
                ${Object.entries(REPLY_MODES).map(([k,v]) => `
                    <div class="cai-mode-card" data-mode="${k}" style="padding:14px 12px;border-radius:10px;cursor:pointer;
                        border:2px solid ${c.auto_reply_mode===k?'var(--primary)':'var(--border)'};
                        background:${c.auto_reply_mode===k?'var(--primary-bg)':'var(--bg-secondary)'};transition:all .15s;">
                        <div style="font-size:18px;margin-bottom:4px">${v.icon}</div>
                        <div style="font-size:13px;font-weight:${c.auto_reply_mode===k?'600':'500'}">${v.label}</div>
                        <div class="text-xs text-muted" style="margin-top:2px">${v.desc}</div>
                    </div>`).join('')}
            </div>

            <div class="flex justify-between items-center" style="margin-top:16px;padding:10px 0;border-top:1px solid var(--border)">
                <div><span class="text-sm font-semibold">Auch auf neue Posts kommentieren</span>
                <div class="text-xs text-muted">KI postet automatisch einen Kommentar auf neue Member-Posts</div></div>
                <label class="switch"><input type="checkbox" id="cai-auto" ${c.auto_comment?'checked':''}><span class="slider round"></span></label>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:14px;">
                <div class="form-group" style="margin:0"><label class="form-label" style="font-size:13px">Cooldown (Min.)</label>
                    <input class="form-input" type="number" id="cai-cooldown" value="${c.auto_reply_cooldown_minutes||60}" min="1" max="1440" style="width:100%"></div>
                <div class="form-group" style="margin:0"><label class="form-label" style="font-size:13px">Max. Auto-Kommentare/Tag</label>
                    <input class="form-input" type="number" id="cai-max" value="${c.max_comments_per_day||50}" min="1" max="500" style="width:100%"></div>
            </div>
        </div></div>

        <!-- STIL & PERSOENLICHKEIT -->
        <div class="card mb-4"><div class="card-header"><h3>Stil & Persönlichkeit</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Tonalität</label>
                <input class="form-input" id="cai-style" value="${H.esc(c.comment_style||'')}" placeholder="z.B. freundlich, hilfsbereit, motivierend"></div>
            <div class="form-group"><label class="form-label">System-Prompt</label>
                <textarea class="form-textarea" id="cai-prompt" rows="4" placeholder="Beschreibe wie die KI antworten soll...">${H.esc(c.comment_prompt||'')}</textarea>
                <p class="text-sm text-muted" style="margin-top:4px">Je detaillierter, desto authentischer. Die KI nutzt zusätzlich Member-Kontext (Kursfortschritt, Nische) und dein RAG-Wissen.</p></div>

            <!-- v1.6: KI-Experten Ton-Schalter -->
            <div class="form-group" style="margin-bottom:0;padding-top:12px;border-top:1px solid var(--border)">
                <label class="form-label">Ton der KI-Experten</label>
                <p class="text-sm text-muted" style="margin:0 0 10px">Steuert, wie deine Fake-Experten (SEO, Ads, Copy …) antworten. Gilt für alle Experten dieser Community.</p>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(155px,1fr));gap:8px;" id="cai-tones">
                    ${Object.entries(EXPERT_TONES).map(([k,v]) => `
                        <div class="cai-tone-card" data-tone="${k}" style="padding:14px 12px;border-radius:10px;cursor:pointer;
                            border:2px solid ${(c.expert_tone||'friendly')===k?'var(--primary)':'var(--border)'};
                            background:${(c.expert_tone||'friendly')===k?'var(--primary-bg)':'var(--bg-secondary)'};transition:all .15s;">
                            <div style="font-size:18px;margin-bottom:4px">${v.icon}</div>
                            <div style="font-size:13px;font-weight:${(c.expert_tone||'friendly')===k?'600':'500'}">${v.label}</div>
                            <div class="text-xs text-muted" style="margin-top:2px">${v.desc}</div>
                        </div>`).join('')}
                </div>
            </div>
        </div></div>

        <!-- OPTIONEN -->
        <div class="card mb-4"><div class="card-header"><h3>Wissensquellen</h3></div><div class="card-body">
            <div style="display:flex;flex-direction:column;gap:12px;">
                <label class="flex items-center gap-3" style="cursor:pointer"><input type="checkbox" id="cai-rag" ${c.use_rag?'checked':''} style="width:18px;height:18px;accent-color:var(--primary)"><div><span class="text-sm font-semibold">📚 RAG-Wissensbasis</span><br><span class="text-xs text-muted">Antworten basieren auf deinen hochgeladenen Dokumenten</span></div></label>
                <label class="flex items-center gap-3" style="cursor:pointer"><input type="checkbox" id="cai-products" ${c.recommend_products?'checked':''} style="width:18px;height:18px;accent-color:var(--primary)"><div><span class="text-sm font-semibold">🛒 Produkt-Empfehlungen</span><br><span class="text-xs text-muted">KI kann passende Kurse und Produkte aus dem Katalog empfehlen</span></div></label>
            </div>
        </div></div>

        <!-- CREDIT-PREISE -->
        <div class="card mb-4"><div class="card-header"><h3>💎 Credit-Kosten</h3></div><div class="card-body">
            <p class="text-sm text-muted mb-3">1 Credit = €${creditValue.toFixed(2)} · Automatische KI-Kommentare werden von deinem WebApp-Guthaben abgezogen. Member-Features (✨ Post verbessern) vom Member-Guthaben.</p>
            <div id="cai-costs">
                ${costs.length ? costs.map(f => {
                    const priceEur = (f.credits * creditValue).toFixed(2);
                    return `
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:12px;background:var(--bg-secondary);border-radius:10px;margin-bottom:8px;flex-wrap:wrap;gap:8px;">
                        <div style="flex:1;min-width:160px;">
                            <div class="text-sm font-semibold">${H.esc(f.description)}</div>
                            <div class="text-xs text-muted">${f.feature_key}</div>
                        </div>
                        <div style="display:flex;align-items:center;gap:16px;">
                            <div style="text-align:center">
                                <span style="font-size:18px;font-weight:700">${f.credits}</span>
                                <span class="text-xs text-muted"> Cr.</span>
                            </div>
                            <div class="text-sm text-muted" style="min-width:50px;text-align:right">€${priceEur}</div>
                        </div>
                    </div>`;
                }).join('') : '<span class="text-muted text-sm">Keine Community-Features konfiguriert</span>'}
            </div>
        </div></div>

        <!-- SO FUNKTIONIERT'S -->
        <div class="card mb-4"><div class="card-header"><h3>⚡ So funktioniert es</h3></div><div class="card-body">
            <div style="display:flex;flex-direction:column;gap:8px;">
                ${[
                    ['Member postet oder kommentiert','💬','#3B82F6'],
                    ['KI erkennt Kontext: Nische, Kursfortschritt, Fragen','🧠','#8B5CF6'],
                    ['Personalisierte Antwort wird generiert (RAG + Prompt)','✨','#F59E0B'],
                    ['Kommentar erscheint als Coach-Antwort','✅','#10B981'],
                    ['Credits werden automatisch abgezogen','💎','#EF4444'],
                ].map(([t,i,clr]) => `<div style="display:flex;align-items:center;gap:12px;padding:10px 14px;background:var(--bg-secondary);border-radius:8px;border-left:3px solid ${clr}">
                    <span style="font-size:20px;flex-shrink:0">${i}</span><div class="text-sm">${t}</div></div>`).join('')}
            </div>
        </div></div>

        <!-- SPEICHERN -->
        <button class="btn btn-primary" id="cai-save" style="width:100%;padding:14px;font-size:16px;margin-bottom:24px">💾 Einstellungen speichern</button>
    </div>`;

    // ── Mode-Karten ──
    let selMode = c.auto_reply_mode || 'questions';
    el.querySelectorAll('.cai-mode-card').forEach(card => {
        card.addEventListener('click', () => {
            el.querySelectorAll('.cai-mode-card').forEach(x => { x.style.borderColor='var(--border)'; x.style.background='var(--bg-secondary)'; x.querySelector('[style*="font-size:13px"]').style.fontWeight='500'; });
            card.style.borderColor='var(--primary)'; card.style.background='var(--primary-bg)'; card.querySelector('[style*="font-size:13px"]').style.fontWeight='600';
            selMode = card.dataset.mode;
        });
    });

    // ── v1.6: Tone-Karten ──
    let selTone = c.expert_tone || 'friendly';
    el.querySelectorAll('.cai-tone-card').forEach(card => {
        card.addEventListener('click', () => {
            el.querySelectorAll('.cai-tone-card').forEach(x => { x.style.borderColor='var(--border)'; x.style.background='var(--bg-secondary)'; x.querySelector('[style*="font-size:13px"]').style.fontWeight='500'; });
            card.style.borderColor='var(--primary)'; card.style.background='var(--primary-bg)'; card.querySelector('[style*="font-size:13px"]').style.fontWeight='600';
            selTone = card.dataset.tone;
        });
    });

    // ── Speichern — enabled immer 1 ──
    document.getElementById('cai-save').addEventListener('click', async () => {
        const btn = document.getElementById('cai-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const payload = {
            enabled: 1,
            auto_comment: document.getElementById('cai-auto').checked ? 1 : 0,
            auto_reply_mode: selMode,
            auto_reply_cooldown_minutes: parseInt(document.getElementById('cai-cooldown').value) || 60,
            max_comments_per_day: parseInt(document.getElementById('cai-max').value) || 50,
            comment_style: document.getElementById('cai-style').value.trim(),
            comment_prompt: document.getElementById('cai-prompt').value.trim(),
            use_rag: document.getElementById('cai-rag').checked ? 1 : 0,
            recommend_products: document.getElementById('cai-products').checked ? 1 : 0,
            expert_tone: selTone,
        };
        const res = await API.post('/admin/community-ai/config', payload);
        btn.disabled = false; btn.textContent = '💾 Einstellungen speichern';
        if (res) Toast.success('Community-KI Einstellungen gespeichert!');
    });

}, { auth: true, admin: true });
