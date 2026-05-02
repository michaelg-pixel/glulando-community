/**
 * glulando — Admin Platform Support v1.0
 *
 * Admin-Käufer (Tenant-Admin) öffnet ein Ticket an Michael (SuperAdmin).
 * KI antwortet zuerst (delayed via Cron, ~20 Min) mit Glulando-Plattform-Wissen.
 * Eskalation an Michael bei keywords/low-confidence/zu vielen KI-Antworten.
 *
 * Routes:
 *   POST /admin/platform-support/tickets             → createTicket
 *   GET  /admin/platform-support/tickets             → myTickets
 *   GET  /admin/platform-support/tickets/{id}        → showTicket
 *   POST /admin/platform-support/tickets/{id}/messages → sendMessage
 *   POST /admin/platform-support/tickets/{id}/close  → closeTicket
 */

async function PageAdminPlatformSupport(_, el) {
    Layout.setTitle('Plattform-Support');
    el.innerHTML = '<div id="psup-root"><div class="skeleton" style="height:500px"></div></div>';
    const root = () => document.getElementById('psup-root');

    const stsBadge = (s) => {
        const m = { open:['Offen','#F59E0B'], in_progress:['In Arbeit','#3B82F6'], waiting:['Wartend','#F97316'], resolved:['Gelöst','#22C55E'], closed:['Geschlossen','#6B7280'] };
        const [l,c] = m[s] || [s||'—','#6B7280'];
        return `<span style="background:${c};color:#fff;padding:2px 10px;border-radius:4px;font-size:12px;font-weight:600;white-space:nowrap;">${l}</span>`;
    };

    function intro() {
        return `<div class="card mb-3" style="padding:14px;background:linear-gradient(135deg,rgba(99,102,241,.08),rgba(139,92,246,.08));border-left:3px solid #6366f1;">
            <div style="font-size:13px;line-height:1.6;">
                <strong>📨 Direkter Draht zum Glulando-Team</strong><br>
                <span class="text-muted">Frage zu deinem Plan, AI-Key, Logo, Affiliate-Pool oder einem Bug? Schreib uns &mdash; unsere KI antwortet sofort zu Standardthemen, knifflige Fälle landen direkt bei Michael.</span>
            </div>
        </div>`;
    }

    async function renderList() {
        const r = root();
        r.innerHTML = '<div class="skeleton" style="height:400px"></div>';
        const data = await API.get('/admin/platform-support/tickets');
        const tickets = data?.tickets || [];

        r.innerHTML = `
        ${intro()}
        <div class="flex justify-between items-center flex-wrap gap-2 mb-3">
            <h3 style="margin:0;font-size:15px;">Deine Anfragen</h3>
            <button class="btn btn-primary" id="new-ticket-btn">＋ Neue Anfrage</button>
        </div>
        <div id="ticket-list">
            ${tickets.length ? tickets.map(t => {
                const unread = t.is_read_by_user == 0 || t.is_read_by_user === false ? '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#EF4444;margin-right:6px;vertical-align:middle;"></span>' : '';
                return `<div class="card mb-2 ticket-row" data-id="${t.id}" style="cursor:pointer;padding:14px;">
                    <div class="flex justify-between items-center mb-1 flex-wrap gap-2">
                        <span style="color:#6366f1;font-weight:700;font-family:monospace;font-size:12px;">PSUP-${String(t.id).padStart(5,'0')}</span>
                        ${stsBadge(t.status)}
                    </div>
                    <div class="font-semibold mb-1" style="font-size:14px;">${unread}${H.esc(t.subject||'Kein Betreff')}</div>
                    <div class="text-sm text-muted">${H.ago(t.last_message_at||t.created_at)} · ${t.message_count||0} Nachrichten</div>
                </div>`;
            }).join('') : `<div class="card" style="padding:30px;text-align:center;"><div style="font-size:38px;margin-bottom:8px;">💬</div><p class="text-muted" style="margin:0;">Noch keine Anfragen.</p></div>`}
        </div>`;

        document.getElementById('new-ticket-btn').addEventListener('click', renderForm);
        r.querySelectorAll('.ticket-row').forEach(row => {
            row.addEventListener('click', () => renderDetail(parseInt(row.dataset.id)));
        });
    }

    function renderForm() {
        const r = root();
        r.innerHTML = `
        ${intro()}
        <a href="#" id="back-btn" style="color:var(--text-muted);text-decoration:none;display:inline-flex;align-items:center;gap:4px;margin-bottom:12px;">← Zurück</a>
        <div class="card" style="padding:18px;">
            <h3 style="margin:0 0 12px;font-size:15px;">Neue Anfrage an das Glulando-Team</h3>
            <label class="form-label">Kategorie</label>
            <select class="form-select mb-3" id="ps-category">
                <option value="general">Allgemein</option>
                <option value="technical">Technisch / Bug</option>
                <option value="billing">Abrechnung / Plan</option>
                <option value="account">Account / Zugang</option>
                <option value="content">Inhalte / KI-Posts</option>
            </select>
            <label class="form-label">Betreff (optional)</label>
            <input class="form-input mb-3" id="ps-subject" placeholder="z.B. AI-Key wird nicht akzeptiert">
            <label class="form-label">Deine Nachricht</label>
            <textarea class="form-textarea mb-3" id="ps-message" placeholder="Beschreibe dein Anliegen so genau wie möglich…" style="min-height:140px;"></textarea>
            <button class="btn btn-primary btn-block" id="ps-send-btn">📨 Anfrage senden</button>
        </div>`;

        document.getElementById('back-btn').addEventListener('click', e => { e.preventDefault(); renderList(); });
        document.getElementById('ps-send-btn').addEventListener('click', async () => {
            const message = document.getElementById('ps-message').value.trim();
            const subject = document.getElementById('ps-subject').value.trim();
            const category = document.getElementById('ps-category').value;
            if (!message) { Toast.error('Bitte Nachricht eingeben.'); return; }
            const btn = document.getElementById('ps-send-btn');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Sende…';
            const res = await API.post('/admin/platform-support/tickets', { message, subject, category });
            if (res?.ticket_id) {
                Toast.success('Anfrage erstellt — Antwort folgt in Kürze.');
                renderDetail(res.ticket_id);
            } else {
                btn.disabled = false; btn.innerHTML = '📨 Anfrage senden';
            }
        });
    }

    async function renderDetail(ticketId) {
        const r = root();
        r.innerHTML = '<div class="skeleton" style="height:500px"></div>';
        const res = await API.get(`/admin/platform-support/tickets/${ticketId}`);
        if (!res) { r.innerHTML = '<div class="card" style="padding:24px;"><p class="text-muted">Ticket nicht gefunden.</p></div>'; return; }
        const t = res.ticket, messages = res.messages || [];
        const isClosed = t.status === 'closed';

        r.innerHTML = `
        <a href="#" id="back-btn" style="color:var(--text-muted);text-decoration:none;display:inline-flex;align-items:center;gap:4px;margin-bottom:12px;">← Zurück zu allen Anfragen</a>
        <div class="card mb-3" style="padding:16px;">
            <div class="flex items-center gap-2 flex-wrap mb-1">
                <span style="color:#6366f1;font-weight:700;font-family:monospace;font-size:12px;">PSUP-${String(t.id).padStart(5,'0')}</span>
                ${stsBadge(t.status)}
            </div>
            <h2 style="margin:4px 0 0;font-size:17px;">${H.esc(t.subject||'Kein Betreff')}</h2>
        </div>

        <div id="msg-area" style="max-height:60vh;overflow-y:auto;-webkit-overflow-scrolling:touch;margin-bottom:16px;">
            ${messages.map(m => renderMessage(m)).join('') || '<div class="text-muted text-sm" style="padding:20px;text-align:center;">Noch keine Nachrichten.</div>'}
        </div>

        ${isClosed ? `<div class="card" style="padding:14px;text-align:center;background:rgba(107,114,128,.08);"><span class="text-muted text-sm">Dieses Ticket ist geschlossen.</span></div>`
        : `<div class="card" style="padding:14px;">
            <textarea class="form-textarea mb-2" id="reply-text" placeholder="Antwort schreiben…" style="min-height:90px;width:100%;resize:vertical;"></textarea>
            <div class="flex justify-between gap-2 flex-wrap">
                <button class="btn btn-ghost btn-sm" id="close-btn">Ticket schließen</button>
                <button class="btn btn-primary" id="send-btn">✈ Senden</button>
            </div>
        </div>`}`;

        const msgArea = document.getElementById('msg-area');
        if (msgArea) msgArea.scrollTop = msgArea.scrollHeight;

        document.getElementById('back-btn').addEventListener('click', e => { e.preventDefault(); renderList(); });

        if (!isClosed) {
            document.getElementById('send-btn').addEventListener('click', async () => {
                const text = document.getElementById('reply-text').value.trim();
                if (!text) { Toast.error('Bitte Nachricht eingeben.'); return; }
                const btn = document.getElementById('send-btn');
                btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
                const r2 = await API.post(`/admin/platform-support/tickets/${ticketId}/messages`, { message: text });
                if (r2) { Toast.success('Gesendet!'); renderDetail(ticketId); }
                else { btn.disabled = false; btn.innerHTML = '✈ Senden'; }
            });
            document.getElementById('close-btn').addEventListener('click', async () => {
                if (!confirm('Ticket wirklich schließen?')) return;
                const r2 = await API.post(`/admin/platform-support/tickets/${ticketId}/close`, {});
                if (r2) { Toast.success('Geschlossen.'); renderList(); }
            });
        }
    }

    function renderMessage(m) {
        const isUser = m.sender_type === 'user';
        const isAI   = m.sender_type === 'ai';
        const sN = isUser ? 'Du' : isAI ? 'Glulando KI-Support' : 'Michael (Glulando-Team)';
        const sI = isUser ? '👤' : isAI ? '🤖' : '🛡️';
        const bg = isUser ? 'var(--bg-secondary)' : isAI ? 'rgba(34,197,94,.08)' : 'rgba(99,102,241,.08)';
        const bd = isUser ? 'var(--border)' : isAI ? '#22C55E' : '#6366f1';
        const tm = m.created_at ? new Date(m.created_at).toLocaleString('de-DE') : '';
        return `<div class="card mb-2" style="padding:12px 14px;border-left:3px solid ${bd};background:${bg};">
            <div class="flex justify-between items-center flex-wrap gap-2" style="margin-bottom:4px;">
                <span class="font-semibold text-sm">${sI} ${H.esc(sN)}</span>
                <span class="text-sm text-muted">${tm}</span>
            </div>
            <div class="text-sm" style="line-height:1.7;white-space:pre-wrap;">${H.esc(m.message||'')}</div>
        </div>`;
    }

    renderList();
}

Router.add('/admin/platform-support', PageAdminPlatformSupport, { auth: true, admin: true });
