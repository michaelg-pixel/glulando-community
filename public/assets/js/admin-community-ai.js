/**
 * glulando — Admin Community AI v1.1
 * Route: /admin/community-ai
 * Config, Credit-Preise (live Marge), Verbrauch, Flow-Erklaerung
 * Max 300 Zeilen, mobil optimiert
 */

const REPLY_MODES = {off:'Aus',tagged:'Nur bei @mention',questions:'Bei Fragen',all:'Alle Kommentare'};
const MARGIN_CLR = p => p >= 30 ? 'var(--success)' : p >= 15 ? 'var(--warning)' : 'var(--danger)';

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

    el.innerHTML = `
    <div style="max-width:780px;margin:0 auto;padding:0 16px;">
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <h1 class="page-title" style="margin:0">🤖 Community KI</h1>
            <span id="cai-status" style="padding:6px 14px;border-radius:20px;font-size:12px;font-weight:600;
                background:${c.enabled ? 'var(--success)' : 'var(--bg-tertiary)'};
                color:${c.enabled ? '#fff' : 'var(--text-muted)'}">
                ${c.enabled ? '● Aktiv' : '○ Inaktiv'}
            </span>
        </div>

        <!-- KPI -->
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:10px;margin-bottom:20px;">
            <div class="card" style="padding:14px;text-align:center"><div class="text-xs text-muted">💎 Guthaben</div><div style="font-size:22px;font-weight:700">${balance}</div></div>
            <div class="card" style="padding:14px;text-align:center"><div class="text-xs text-muted">🤖 KI-Kommentare 30T</div><div style="font-size:22px;font-weight:700">${usage.reduce((s,f)=>s+(parseInt(f.call_count)||0),0)}</div></div>
            <div class="card" style="padding:14px;text-align:center"><div class="text-xs text-muted">💎 Verbrauch 30T</div><div style="font-size:22px;font-weight:700">${usage.reduce((s,f)=>s+(parseInt(f.total_credits)||0),0)}</div></div>
        </div>

        <!-- HAUPTSCHALTER -->
        <div class="card mb-4"><div class="card-body">
            <div class="flex justify-between items-center mb-3">
                <div><h3 style="margin:0">KI-Kommentare aktivieren</h3>
                <p class="text-sm text-muted" style="margin:4px 0 0">Die KI antwortet automatisch auf Community-Posts und Kommentare</p></div>
                <label class="switch"><input type="checkbox" id="cai-enabled" ${c.enabled?'checked':''}><span class="slider round"></span></label>
            </div>
            <div class="flex justify-between items-center">
                <div><span class="text-sm">Auto-Kommentare auf neue Posts</span></div>
                <label class="switch"><input type="checkbox" id="cai-auto" ${c.auto_comment?'checked':''}><span class="slider round"></span></label>
            </div>
        </div></div>

        <!-- AUTO-REPLY MODUS -->
        <div class="card mb-4"><div class="card-header"><h3>Auto-Reply Modus</h3></div><div class="card-body">
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:8px;" id="cai-modes">
                ${Object.entries(REPLY_MODES).map(([k,v]) => `
                    <div class="cai-mode-card" data-mode="${k}" style="padding:12px;border-radius:10px;cursor:pointer;text-align:center;
                        border:2px solid ${c.auto_reply_mode===k?'var(--primary)':'var(--border)'};
                        background:${c.auto_reply_mode===k?'var(--primary-bg)':'var(--bg-secondary)'};transition:all .15s;">
                        <div style="font-size:13px;font-weight:${c.auto_reply_mode===k?'600':'400'}">${v}</div>
                    </div>`).join('')}
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:16px;">
                <div class="form-group" style="margin:0"><label class="form-label" style="font-size:13px">Cooldown (Min.)</label>
                    <input class="form-input" type="number" id="cai-cooldown" value="${c.auto_reply_cooldown_minutes||60}" min="1" max="1440" style="width:100%"></div>
                <div class="form-group" style="margin:0"><label class="form-label" style="font-size:13px">Max. Kommentare/Tag</label>
                    <input class="form-input" type="number" id="cai-max" value="${c.max_comments_per_day||10}" min="1" max="500" style="width:100%"></div>
            </div>
        </div></div>

        <!-- STIL & PROMPT -->
        <div class="card mb-4"><div class="card-header"><h3>Stil & Persoenlichkeit</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Tonalitaet</label>
                <input class="form-input" id="cai-style" value="${H.esc(c.comment_style||'')}" placeholder="z.B. freundlich, hilfsbereit, motivierend"></div>
            <div class="form-group" style="margin-bottom:0"><label class="form-label">System-Prompt</label>
                <textarea class="form-textarea" id="cai-prompt" rows="4" placeholder="Beschreibe wie die KI antworten soll...">${H.esc(c.comment_prompt||'')}</textarea>
                <p class="text-sm text-muted" style="margin-top:4px">Je detaillierter, desto authentischer die Antworten.</p></div>
        </div></div>

        <!-- OPTIONEN -->
        <div class="card mb-4"><div class="card-header"><h3>Erweitert</h3></div><div class="card-body">
            <div style="display:flex;flex-direction:column;gap:12px;">
                <label class="flex items-center gap-3" style="cursor:pointer"><input type="checkbox" id="cai-rag" ${c.use_rag?'checked':''} style="width:18px;height:18px;accent-color:var(--primary)"><div><span class="text-sm font-semibold">📚 RAG-Wissensbasis nutzen</span><br><span class="text-xs text-muted">Antworten basieren auf deiner Wissensbasis</span></div></label>
                <label class="flex items-center gap-3" style="cursor:pointer"><input type="checkbox" id="cai-products" ${c.recommend_products?'checked':''} style="width:18px;height:18px;accent-color:var(--primary)"><div><span class="text-sm font-semibold">🛒 Produkt-Empfehlungen</span><br><span class="text-xs text-muted">KI kann passende Produkte aus dem Katalog empfehlen</span></div></label>
            </div>
        </div></div>

        <!-- CREDIT-PREISE -->
        <div class="card mb-4"><div class="card-header"><h3>💎 Credit-Preise</h3></div><div class="card-body">
            <p class="text-sm text-muted mb-3">1 Credit = €${creditValue.toFixed(2)} · Credits werden von deinem WebApp-Guthaben abgezogen. Marge aendern = Preis anpassen.</p>
            <div id="cai-costs">
                ${costs.length ? costs.map(f => `
                <div style="display:flex;align-items:center;gap:12px;padding:12px;background:var(--bg-secondary);border-radius:10px;margin-bottom:8px;flex-wrap:wrap;">
                    <div style="flex:1;min-width:140px;">
                        <div class="text-sm font-semibold">${H.esc(f.description)}</div>
                        <div class="text-xs text-muted">${f.feature_key}${f.has_override?' ✏️':''} · API: €${f.api_cost_eur.toFixed(3)}</div>
                    </div>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <div style="text-align:center">
                            <div class="text-xs text-muted">Credits</div>
                            <input type="number" class="cai-credit-inp" data-key="${f.feature_key}" data-min="${f.min_credits}" data-cost="${f.api_cost_eur}"
                                value="${f.credits}" min="${f.min_credits}" max="99"
                                style="width:56px;text-align:center;padding:4px;border:1px solid var(--border);border-radius:6px;font-size:15px;font-weight:600">
                        </div>
                        <div style="text-align:center">
                            <div class="text-xs text-muted">Einnahme</div>
                            <div class="cai-rev text-sm font-semibold">€${f.revenue_eur.toFixed(2)}</div>
                        </div>
                        <div style="text-align:center">
                            <div class="text-xs text-muted">Marge</div>
                            <span class="cai-margin badge" style="background:${MARGIN_CLR(f.margin_pct)};color:#fff;font-size:11px">${f.margin_pct}%</span>
                        </div>
                        <button class="btn btn-ghost btn-sm cai-save-cost" data-key="${f.feature_key}" disabled style="font-size:14px;padding:4px 8px">💾</button>
                    </div>
                </div>`).join('') : '<span class="text-muted text-sm">Keine Community-Features konfiguriert</span>'}
            </div>
        </div></div>

        <!-- SO FUNKTIONIERT'S -->
        <div class="card mb-4"><div class="card-header"><h3>⚡ So funktioniert der Agent</h3></div><div class="card-body">
            <div style="display:flex;flex-direction:column;gap:8px;">
                ${[
                    ['1','Member postet oder kommentiert','💬','#3B82F6'],
                    ['2','Cronjob prueft neue Beitraege','⏱️','#8B5CF6'],
                    ['3','KI generiert personalisierte Antwort','🧠','#F59E0B'],
                    ['4','Antwort wird als Coach-Kommentar gepostet','✅','#10B981'],
                    ['5','Credits werden vom WebApp-Guthaben abgezogen','💎','#EF4444'],
                ].map(([n,t,i,clr]) => `<div style="display:flex;align-items:center;gap:12px;padding:10px 14px;background:var(--bg-secondary);border-radius:8px;border-left:3px solid ${clr}">
                    <span style="font-size:20px">${i}</span><div><span style="font-weight:600;color:var(--text-muted);font-size:12px">Schritt ${n}</span><div class="text-sm">${t}</div></div></div>`).join('')}
            </div>
            <p class="text-sm text-muted" style="margin-top:12px">Die KI nutzt: System-Prompt + Tonalitaet + Member-Kontext (Kursfortschritt, Nische) + RAG-Wissen + Produkt-Katalog</p>
        </div></div>

        <!-- SPEICHERN -->
        <button class="btn btn-primary" id="cai-save" style="width:100%;padding:14px;font-size:16px;margin-bottom:24px">💾 Community-KI Einstellungen speichern</button>
    </div>`;

    // ── Mode-Karten ──
    let selMode = c.auto_reply_mode || 'off';
    el.querySelectorAll('.cai-mode-card').forEach(card => {
        card.addEventListener('click', () => {
            el.querySelectorAll('.cai-mode-card').forEach(x => { x.style.borderColor='var(--border)'; x.style.background='var(--bg-secondary)'; x.querySelector('div').style.fontWeight='400'; });
            card.style.borderColor='var(--primary)'; card.style.background='var(--primary-bg)'; card.querySelector('div').style.fontWeight='600';
            selMode = card.dataset.mode;
        });
    });

    // ── Credit-Inputs live Marge-Rechner ──
    el.querySelectorAll('.cai-credit-inp').forEach(inp => {
        inp.addEventListener('input', () => {
            const row = inp.closest('[style*="background:var(--bg-secondary)"]');
            if (!row) return;
            const val = parseInt(inp.value)||0, min = parseInt(inp.dataset.min), cost = parseFloat(inp.dataset.cost);
            const rev = val * creditValue, margin = rev > 0 ? Math.round((rev - cost) / rev * 100) : 0;
            row.querySelector('.cai-rev').textContent = '€' + rev.toFixed(2);
            const mb = row.querySelector('.cai-margin'); mb.textContent = margin+'%'; mb.style.background = MARGIN_CLR(margin);
            inp.style.borderColor = val < min ? 'var(--danger)' : 'var(--border)';
            row.querySelector('.cai-save-cost').disabled = val < min;
        });
    });

    el.querySelectorAll('.cai-save-cost').forEach(btn => {
        btn.addEventListener('click', async () => {
            const key = btn.dataset.key, inp = el.querySelector(`.cai-credit-inp[data-key="${key}"]`);
            btn.disabled = true; btn.textContent = '⏳';
            const res = await API.post(`/admin/credits/costs/${key}`, { credits: parseInt(inp.value) });
            if (res) { if (res.corrected) Toast.info(`Marge-Schutz: auf ${res.credits} Credits angehoben`); else Toast.success(`${key}: ${res.credits} Credits gespeichert!`); inp.value = res.credits; }
            btn.textContent = '💾'; btn.disabled = true;
        });
    });

    // ── Config speichern ──
    document.getElementById('cai-save').addEventListener('click', async () => {
        const btn = document.getElementById('cai-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const payload = {
            enabled: document.getElementById('cai-enabled').checked ? 1 : 0,
            auto_comment: document.getElementById('cai-auto').checked ? 1 : 0,
            auto_reply_mode: selMode,
            auto_reply_cooldown_minutes: parseInt(document.getElementById('cai-cooldown').value) || 60,
            max_comments_per_day: parseInt(document.getElementById('cai-max').value) || 10,
            comment_style: document.getElementById('cai-style').value.trim(),
            comment_prompt: document.getElementById('cai-prompt').value.trim(),
            use_rag: document.getElementById('cai-rag').checked ? 1 : 0,
            recommend_products: document.getElementById('cai-products').checked ? 1 : 0,
        };
        const res = await API.post('/admin/community-ai/config', payload);
        btn.disabled = false; btn.textContent = '💾 Community-KI Einstellungen speichern';
        if (res) {
            Toast.success('Community-KI gespeichert!');
            const st = document.getElementById('cai-status');
            st.style.background = payload.enabled ? 'var(--success)' : 'var(--bg-tertiary)';
            st.style.color = payload.enabled ? '#fff' : 'var(--text-muted)';
            st.textContent = payload.enabled ? '● Aktiv' : '○ Inaktiv';
        }
    });

}, { auth: true, admin: true });
