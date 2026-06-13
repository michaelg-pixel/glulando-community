/**
 * glulando — Admin Community AI v2.2
 * v2.2 (2026-06-13): + Hinweis-Box "Community-First" in der Karte
 *      "Automatische Antworten". Erklaert Admins das neue Auto-Reply-Verhalten:
 *      KI wartet 2-4 Std, damit Member zuerst antworten koennen; haelt sich
 *      zurueck wenn ein echter Member substanziell ODER der Coach manuell
 *      antwortet; reiner Smalltalk ("hab das auch") stoppt die KI nicht;
 *      direktes @ki/@coach wird immer beantwortet. Verhindert, dass die
 *      Verzoegerung als Bug wahrgenommen wird.
 * v2.1 (2026-05-08): + 'smart'-Mode als erste Option und Default-Empfehlung.
 *      Smart = Fragen + Hilfegesuche (DE/EN) — der natuerliche Default.
 * v2.0 (Lite-Cleanup): RAG-Toggle/Experten-Ton entfernt, Backend-kompatibel.
 * Route: /admin/community-ai
 * Mobil optimiert
 */

const REPLY_MODES = {
    smart:     {label:'Smart',desc:'Bei Fragen UND Hilfegesuchen reagieren (empfohlen)',icon:'🧠'},
    questions: {label:'Nur Fragen',desc:'Nur wenn Member eine Frage stellen',icon:'❓'},
    all:       {label:'Alle Kommentare',desc:'KI antwortet auf jeden Kommentar',icon:'💬'},
    tagged:    {label:'Nur bei @mention',desc:'KI antwortet nur wenn sie erwähnt wird',icon:'📌'},
    off:       {label:'Nur manuell',desc:'Kein Auto-Reply — du steuerst per 🤖-Button',icon:'✋'},
};

Router.add('/admin/community-ai', async function PageAdminCommunityAi(_, el) {
    Layout.setTitle('Community KI');
    el.innerHTML = '<div class="skeleton" style="height:500px"></div>';

    const cfgRes = await API.get('/admin/community-ai/config');
    const c = cfgRes?.config || {};

    el.innerHTML = `
    <div style="max-width:780px;margin:0 auto;padding:0 16px;">
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <h1 class="page-title" style="margin:0">🤖 Community KI</h1>
            <span style="padding:6px 14px;border-radius:20px;font-size:12px;font-weight:600;background:var(--success);color:#fff">● Immer aktiv</span>
        </div>

        <div class="card mb-4" style="border-left:4px solid var(--primary)"><div class="card-body" style="padding:14px 16px">
            <p class="text-sm" style="margin:0">Hier steuerst du, <strong>wie</strong> die KI automatisch auf Kommentare deiner Member reagiert. Die Verwaltung deiner KI-Experten findest du unter <a href="/admin/community-autopost" style="color:var(--primary);font-weight:600">Autopost</a>.</p>
        </div></div>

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
            <div class="gl-cai-cf-hint" style="margin-top:14px;padding:12px 14px;border-radius:10px;background:var(--bg-secondary);border:1px solid var(--border)">
                <div style="display:flex;align-items:flex-start;gap:10px">
                    <span style="font-size:18px;line-height:1.2;flex-shrink:0">💡</span>
                    <div style="flex:1;min-width:0">
                        <div class="text-sm font-semibold" style="margin-bottom:4px">So funktioniert die KI-Antwort (Community First)</div>
                        <ul class="text-xs text-muted" style="margin:0;padding-left:16px;line-height:1.55">
                            <li>Die KI wartet ca. <strong>2–4 Stunden</strong>, damit echte Member zuerst antworten können.</li>
                            <li>Antwortet ein Member mit echtem Inhalt <strong>oder du selbst</strong>, hält sich die KI zurück.</li>
                            <li>Kurzer Smalltalk („hab ich auch", „+1") stoppt die KI <strong>nicht</strong> — die Frage wird trotzdem beantwortet.</li>
                            <li>Wird die KI direkt mit <strong>@ki</strong> oder <strong>@coach</strong> angesprochen, antwortet sie sofort.</li>
                            <li>Antwortet niemand, springt die KI nach Ablauf der Wartezeit ein.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h3>Stil & Persönlichkeit</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Tonalität</label>
                <input class="form-input" id="cai-style" value="${H.esc(c.comment_style||'')}" placeholder="z.B. freundlich, hilfsbereit, motivierend"></div>
            <div class="form-group" style="margin-bottom:0"><label class="form-label">System-Prompt</label>
                <textarea class="form-textarea" id="cai-prompt" rows="4" placeholder="Beschreibe wie die KI antworten soll...">${H.esc(c.comment_prompt||'')}</textarea>
                <p class="text-sm text-muted" style="margin-top:4px">Je detaillierter, desto authentischer. Die KI nutzt zusätzlich den Member-Kontext.</p></div>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h3>Empfehlungen & Sales</h3></div><div class="card-body">
            <label class="flex items-center gap-3" style="cursor:pointer;padding:10px 0">
                <input type="checkbox" id="cai-products" ${c.recommend_products?'checked':''} style="width:18px;height:18px;accent-color:var(--primary);flex-shrink:0">
                <div><span class="text-sm font-semibold">🛒 Produkt-Empfehlungen</span><br>
                <span class="text-xs text-muted">KI empfiehlt passende Affiliate-Produkte in Antworten</span></div>
            </label>
            <div style="padding:12px 0;border-top:1px solid var(--border)">
                <div class="flex justify-between items-center" style="gap:12px;">
                    <div style="display:flex;align-items:center;gap:12px;flex:1;min-width:0">
                        <span style="font-size:24px;flex-shrink:0">💰</span>
                        <div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:600">Sales-Replies</div>
                            <div class="text-xs text-muted">KI erkennt Kaufsignale und antwortet mit Angebot · Max ${c.sales_user_rate_limit_7d||3}/User/7 Tage</div></div>
                    </div>
                    <label class="switch"><input type="checkbox" id="cai-sales" ${c.sales_replies_enabled?'checked':''}><span class="slider round"></span></label>
                </div>
            </div>
        </div></div>

        <button class="btn btn-primary" id="cai-save" style="width:100%;padding:14px;font-size:16px;margin-bottom:24px">💾 Einstellungen speichern</button>
    </div>`;

    let selMode = c.auto_reply_mode || 'smart';
    el.querySelectorAll('.cai-mode-card').forEach(card => {
        card.addEventListener('click', () => {
            el.querySelectorAll('.cai-mode-card').forEach(x => {
                x.style.borderColor='var(--border)';
                x.style.background='var(--bg-secondary)';
                x.querySelector('[style*="font-size:13px"]').style.fontWeight='500';
            });
            card.style.borderColor='var(--primary)';
            card.style.background='var(--primary-bg)';
            card.querySelector('[style*="font-size:13px"]').style.fontWeight='600';
            selMode = card.dataset.mode;
        });
    });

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
            recommend_products: document.getElementById('cai-products').checked ? 1 : 0,
            sales_replies_enabled: document.getElementById('cai-sales').checked ? 1 : 0,
        };
        const res = await API.post('/admin/community-ai/config', payload);
        btn.disabled = false; btn.textContent = '💾 Einstellungen speichern';
        if (res) Toast.success('Community-KI Einstellungen gespeichert!');
    });

}, { auth: true, admin: true });
