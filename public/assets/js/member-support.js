/**
 * glulando — Member Support v3.2
 * Bessere UX: Formular statt prompt(), Chat-Detail, Kategorien, mobil-optimiert
 * v3.2: Bulletproof Load — try/catch um API-Call; Seite haengt nie mehr im
 *       Skeleton, auch wenn /support/tickets fehlschlaegt. FAQ ohne H.esc.
 */

async function PageSupportV2(_, el) {
    Layout.setTitle('Support');

    let currentView = 'list'; // list | new | detail
    let tickets = [];
    let selectedId = null;

    el.innerHTML = '<div id="support-root"><div class="skeleton" style="height:400px"></div></div>';
    await loadTickets();
    // Sicherstellen, dass IMMER gerendert wird (auch wenn loadTickets nichts rendert)
    if (currentView === 'list') renderList();

    async function loadTickets() {
        try {
            const data = await API.get('/support/tickets');
            tickets = (data && data.tickets) ? data.tickets : [];
        } catch (e) {
            tickets = []; // Fehler ignorieren, Seite trotzdem anzeigen
        }
        if (currentView === 'list') renderList();
    }

    // ─── FAQ DATA (Lite-Modell, keine Credits) ───
    // Statische Texte (keine User-Eingaben) -> kein H.esc noetig.
    const FAQS = [
        { q: 'Wie kontaktiere ich meinen Coach?', a: 'Im KI-Coach Chat oder direkt ueber einen Beitrag in der Community.' },
        { q: 'Wo finde ich meine Kurse?', a: 'Unter "Kurse" im Menue findest du alle fuer dich freigeschalteten Inhalte und kannst dort weiterlernen.' },
        { q: 'Wie sammle ich Punkte?', a: 'Durch Aktivitaet in der Community: Beitraege schreiben, kommentieren und reagieren. Deinen Punktestand siehst du unter "Belohnungen".' },
        { q: 'Wofuer kann ich meine Punkte einloesen?', a: 'Unter "Belohnungen" siehst du alle verfuegbaren Praemien und Perks, die du mit deinen Punkten freischalten kannst.' },
        { q: 'Wie aktiviere ich Push-Benachrichtigungen?', a: 'Unter "Profil" - Benachrichtigungen kannst du Push aktivieren und auswaehlen, worueber du informiert werden moechtest.' },
        { q: 'Wie aendere ich mein Passwort?', a: 'Unter "Profil" in den Einstellungen findest du die Option zum Aendern deines Passworts.' },
        { q: 'Wie aendere ich meine Profildaten?', a: 'Unter "Profil" kannst du Name, Avatar und weitere Angaben jederzeit anpassen.' },
        { q: 'Wie exportiere ich meine Daten?', a: 'Unter "Profil" kannst du einen Export deiner persoenlichen Daten anfordern (DSGVO).' },
        { q: 'Wie loesche ich mein Konto?', a: 'Unter "Profil" - Konto loeschen. Der Vorgang ist DSGVO-konform; nach einer kurzen Bedenkzeit werden deine Daten entfernt.' },
        { q: 'Warum sehe ich KI-Hinweise an Beitraegen?', a: 'Inhalte unserer KI-Experten werden transparent gekennzeichnet, so erfuellen wir die Vorgaben des EU AI Act.' },
        { q: 'Was bedeutet der Werbehinweis?', a: 'Beitraege mit Produkt- oder Affiliate-Links werden als Werbung markiert, damit alles transparent bleibt.' },
        { q: 'Meine Frage ist nicht dabei - was tun?', a: 'Erstelle einfach oben eine neue Anfrage. Unsere KI antwortet meist sofort, bei Bedarf uebernimmt das Support-Team.' }
    ];

    function faqAccordion() {
        const items = FAQS.map((f, i) => `
            <div class="faq-item" style="border-bottom:1px solid #DBEAFE;">
                <button class="faq-q" data-faq="${i}" style="width:100%;text-align:left;background:none;border:none;cursor:pointer;padding:14px 4px;display:flex;justify-content:space-between;align-items:center;gap:10px;font-family:inherit;color:inherit;">
                    <span class="font-semibold text-sm">${f.q}</span>
                    <span class="faq-chevron text-muted" style="flex-shrink:0;transition:transform .2s;">&#9662;</span>
                </button>
                <div class="faq-a text-sm text-muted" style="display:none;padding:0 4px 14px;line-height:1.65;">${f.a}</div>
            </div>`).join('');

        return `
        <div class="card mt-6" style="background:linear-gradient(135deg,#F8FAFC,#EFF6FF);border:1px solid #DBEAFE;">
            <div style="padding:18px 20px;">
                <h3 style="margin:0 0 6px;font-size:15px;">💡 Häufige Fragen</h3>
                <div id="faq-list">${items}</div>
            </div>
        </div>`;
    }

    function bindFaq(root) {
        root.querySelectorAll('.faq-q').forEach(btn => {
            btn.addEventListener('click', () => {
                const item = btn.closest('.faq-item');
                const ans = item.querySelector('.faq-a');
                const chev = btn.querySelector('.faq-chevron');
                const isOpen = ans.style.display === 'block';
                ans.style.display = isOpen ? 'none' : 'block';
                if (chev) chev.style.transform = isOpen ? 'rotate(0deg)' : 'rotate(180deg)';
            });
        });
    }

    // ─── LIST VIEW ───
    function renderList() {
        currentView = 'list';
        const root = document.getElementById('support-root');
        if (!root) return;
        const open = tickets.filter(t => t.status !== 'closed' && t.status !== 'resolved');
        const closed = tickets.filter(t => t.status === 'closed' || t.status === 'resolved');

        root.innerHTML = `
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
            <h1 class="page-title" style="margin:0">${icon('support')} Hilfe & Support</h1>
            <button class="btn btn-primary" id="new-ticket-btn">${icon('plus')} Neue Anfrage</button>
        </div>

        ${!tickets.length ? `
        <div class="card" style="text-align:center;padding:48px 24px;">
            <div style="font-size:56px;margin-bottom:16px;opacity:.6;">💬</div>
            <h3 style="margin-bottom:8px;">Noch keine Anfragen</h3>
            <p class="text-muted text-sm" style="max-width:360px;margin:0 auto 20px;">
                Hast du eine Frage oder ein Problem? Erstelle eine Anfrage und wir helfen dir schnell weiter.
            </p>
            <button class="btn btn-primary" id="new-ticket-btn2">${icon('plus')} Erste Anfrage erstellen</button>
        </div>` : `
        ${open.length ? `
        <div class="mb-4">
            <h3 class="text-sm font-semibold text-muted mb-2" style="text-transform:uppercase;letter-spacing:.5px;">Offene Anfragen (${open.length})</h3>
            ${open.map(t => ticketCard(t)).join('')}
        </div>` : ''}
        ${closed.length ? `
        <div>
            <h3 class="text-sm font-semibold text-muted mb-2" style="text-transform:uppercase;letter-spacing:.5px;">Erledigt (${closed.length})</h3>
            ${closed.map(t => ticketCard(t)).join('')}
        </div>` : ''}
        `}

        ${faqAccordion()}`;

        root.querySelectorAll('.support-ticket-card').forEach(c => {
            c.addEventListener('click', () => { selectedId = parseInt(c.dataset.id); renderDetail(); });
        });
        document.getElementById('new-ticket-btn')?.addEventListener('click', renderNewForm);
        document.getElementById('new-ticket-btn2')?.addEventListener('click', renderNewForm);
        bindFaq(root);
    }

    function ticketCard(t) {
        const hasNew = !t.is_read_by_user;
        const stColors = { open:'#F59E0B', in_progress:'#3B82F6', waiting:'#8B5CF6', resolved:'#22C55E', closed:'#94A3B8' };
        const stLabels = { open:'Offen', in_progress:'In Bearbeitung', waiting:'Wartet auf dich', resolved:'Gelöst', closed:'Geschlossen' };
        const catIcons = { technical:'🔧', billing:'💳', content:'📝', account:'👤', general:'💬' };

        return `<div class="card mb-2 support-ticket-card" data-id="${t.id}" style="cursor:pointer;transition:all .15s;${hasNew ? 'border-left:3px solid #3B82F6;' : ''}">
            <div style="padding:14px 16px;">
                <div class="flex justify-between items-start gap-3 mb-2">
                    <div style="min-width:0;flex:1;">
                        <div class="font-semibold text-sm" style="display:flex;align-items:center;gap:6px;">
                            ${hasNew ? '<span style="width:8px;height:8px;border-radius:50%;background:#3B82F6;flex-shrink:0;"></span>' : ''}
                            ${H.esc(t.subject || 'Kein Betreff')}
                        </div>
                    </div>
                    <span class="text-sm text-muted" style="white-space:nowrap;">${H.ago(t.last_message_at || t.created_at)}</span>
                </div>
                <div class="flex gap-2 items-center flex-wrap">
                    <span class="badge" style="background:${stColors[t.status] || '#94A3B8'}20;color:${stColors[t.status] || '#94A3B8'};font-size:11px;">${stLabels[t.status] || t.status}</span>
                    ${t.category ? `<span class="text-sm text-muted">${catIcons[t.category] || '💬'} ${t.category}</span>` : ''}
                    ${t.message_count > 1 ? `<span class="text-sm text-muted" style="margin-left:auto;">${t.message_count} Nachrichten</span>` : ''}
                </div>
            </div>
        </div>`;
    }

    // ─── NEW TICKET FORM ───
    function renderNewForm() {
        currentView = 'new';
        const root = document.getElementById('support-root');

        root.innerHTML = `
        <button class="btn btn-ghost btn-sm mb-3" id="back-to-list" style="display:inline-flex;align-items:center;gap:4px;">← Zurück</button>
        <div class="card">
            <div style="padding:24px;">
                <h2 style="margin:0 0 4px;font-size:18px;">${icon('support')} Neue Anfrage</h2>
                <p class="text-sm text-muted mb-4">Beschreibe dein Anliegen und wir helfen dir so schnell wie möglich.</p>

                <div class="form-group mb-3">
                    <label class="form-label">Kategorie</label>
                    <div class="flex gap-2 flex-wrap" id="cat-chips">
                        <button class="btn btn-sm cat-chip active" data-cat="general" style="border-radius:20px;">💬 Allgemein</button>
                        <button class="btn btn-sm cat-chip" data-cat="technical" style="border-radius:20px;">🔧 Technisch</button>
                        <button class="btn btn-sm cat-chip" data-cat="billing" style="border-radius:20px;">💳 Abrechnung</button>
                        <button class="btn btn-sm cat-chip" data-cat="content" style="border-radius:20px;">📝 Inhalte</button>
                        <button class="btn btn-sm cat-chip" data-cat="account" style="border-radius:20px;">👤 Account</button>
                    </div>
                </div>

                <div class="form-group mb-3">
                    <label class="form-label">Betreff *</label>
                    <input class="form-input" id="st-subject" placeholder="z.B. Video lädt nicht, Kurs-Frage..." maxlength="200" autofocus>
                </div>

                <div class="form-group mb-4">
                    <label class="form-label">Nachricht *</label>
                    <textarea class="form-textarea" id="st-message" placeholder="Beschreibe dein Anliegen möglichst genau. Je mehr Details, desto schneller können wir helfen." style="min-height:120px;"></textarea>
                    <div class="text-sm text-muted" style="margin-top:4px;text-align:right;"><span id="char-count">0</span> / 2000</div>
                </div>

                <div class="flex justify-between items-center" style="flex-wrap:wrap;gap:12px;">
                    <p class="text-sm text-muted" style="margin:0;">⚡ Unsere KI antwortet meist sofort</p>
                    <button class="btn btn-primary" id="submit-ticket">${icon('send')} Anfrage senden</button>
                </div>
            </div>
        </div>`;

        let selectedCat = 'general';

        // Category chips
        root.querySelectorAll('.cat-chip').forEach(c => {
            c.addEventListener('click', () => {
                root.querySelectorAll('.cat-chip').forEach(x => x.classList.remove('active'));
                c.classList.add('active');
                selectedCat = c.dataset.cat;
            });
        });

        // Char counter
        document.getElementById('st-message')?.addEventListener('input', (e) => {
            document.getElementById('char-count').textContent = e.target.value.length;
        });

        // Back
        document.getElementById('back-to-list')?.addEventListener('click', renderList);

        // Submit
        document.getElementById('submit-ticket')?.addEventListener('click', async () => {
            const subject = document.getElementById('st-subject')?.value?.trim();
            const message = document.getElementById('st-message')?.value?.trim();
            if (!subject) { Toast.error('Bitte Betreff eingeben.'); document.getElementById('st-subject').focus(); return; }
            if (!message) { Toast.error('Bitte Nachricht eingeben.'); document.getElementById('st-message').focus(); return; }

            const btn = document.getElementById('submit-ticket');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-sm"></span> Wird gesendet...';

            const res = await API.post('/support/tickets', { subject, message, category: selectedCat });
            if (res) {
                Toast.success('Anfrage gesendet! Du erhältst gleich eine Antwort.');
                selectedId = res.ticket?.id || res.id;
                await loadTickets();
                if (selectedId) renderDetail();
                else renderList();
            } else {
                btn.disabled = false;
                btn.innerHTML = `${icon('send')} Anfrage senden`;
            }
        });
    }

    // ─── DETAIL VIEW (Chat-Style) ───
    async function renderDetail() {
        currentView = 'detail';
        const root = document.getElementById('support-root');
        root.innerHTML = '<div class="skeleton" style="height:400px"></div>';

        let res = null;
        try {
            res = await API.get(`/support/tickets/${selectedId}`);
        } catch (e) {
            res = null;
        }
        if (!res) { renderList(); return; }

        const t = res.ticket;
        const messages = res.messages || [];
        const isClosed = t.status === 'closed' || t.status === 'resolved';
        const stLabels = { open:'Offen', in_progress:'In Bearbeitung', waiting:'Wartet', resolved:'Gelöst', closed:'Geschlossen' };

        root.innerHTML = `
        <button class="btn btn-ghost btn-sm mb-3" id="back-to-list" style="display:inline-flex;align-items:center;gap:4px;">← Alle Anfragen</button>

        <div class="card" style="display:flex;flex-direction:column;height:calc(100vh - 200px);min-height:400px;max-height:700px;">
            <!-- Header -->
            <div style="padding:14px 16px;border-bottom:1px solid var(--border);flex-shrink:0;">
                <div class="flex justify-between items-start gap-3">
                    <div style="min-width:0;flex:1;">
                        <h3 style="margin:0 0 4px;font-size:15px;">${H.esc(t.subject || 'Kein Betreff')}</h3>
                        <div class="flex gap-2 items-center flex-wrap">
                            <span class="badge badge-${isClosed ? 'success' : 'warning'}" style="font-size:11px;">${stLabels[t.status] || t.status}</span>
                            <span class="text-sm text-muted">#${t.id} · ${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : ''}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Messages -->
            <div id="msg-scroll" style="flex:1;overflow-y:auto;padding:16px;">
                ${messages.length ? messages.map(m => {
                    const isUser = m.sender_type === 'user';
                    const isAI = m.sender_type === 'ai';
                    const align = isUser ? 'flex-end' : 'flex-start';
                    const bg = isUser ? 'var(--primary, #1E40AF)' : isAI ? '#F0FDF4' : '#EFF6FF';
                    const color = isUser ? '#fff' : 'inherit';
                    const label = isAI ? '🤖 KI-Support' : (!isUser ? '🛡️ Support-Team' : '');
                    const radius = isUser ? '16px 16px 4px 16px' : '16px 16px 16px 4px';

                    return `<div style="display:flex;justify-content:${align};margin-bottom:12px;">
                        <div style="max-width:85%;background:${bg};color:${color};border-radius:${radius};padding:10px 14px;">
                            ${label ? `<div class="text-sm font-semibold" style="margin-bottom:4px;${isAI ? 'color:#16A34A;' : 'color:#3B82F6;'}">${label}</div>` : ''}
                            <div class="text-sm" style="line-height:1.6;white-space:pre-wrap;">${H.esc(m.message || '')}</div>
                            ${m.media_url && m.media_type === 'voice' ? `<audio controls src="${H.esc(m.media_url)}" style="height:28px;width:100%;margin-top:6px;"></audio>` : ''}
                            <div class="text-sm" style="opacity:.6;margin-top:4px;font-size:11px;text-align:right;">${H.ago(m.created_at)}</div>
                        </div>
                    </div>`;
                }).join('') : '<div class="text-sm text-muted" style="text-align:center;padding:24px;">Noch keine Nachrichten</div>'}
            </div>

            <!-- Input -->
            ${!isClosed ? `
            <div style="padding:12px 16px;border-top:1px solid var(--border);flex-shrink:0;">
                <div class="flex gap-2 items-end">
                    <textarea class="form-textarea" id="reply-msg" placeholder="Nachricht schreiben..." style="flex:1;min-height:44px;max-height:120px;resize:none;border-radius:22px;padding:10px 16px;"></textarea>
                    <button class="btn btn-primary" id="send-reply" style="border-radius:50%;width:44px;height:44px;padding:0;display:flex;align-items:center;justify-content:center;flex-shrink:0;">${icon('send')}</button>
                </div>
            </div>` : `
            <div style="padding:16px;text-align:center;border-top:1px solid var(--border);">
                <span class="badge badge-success">✅ Dieses Ticket wurde gelöst</span>
            </div>`}
        </div>`;

        // Scroll to bottom
        const scroll = document.getElementById('msg-scroll');
        if (scroll) scroll.scrollTop = scroll.scrollHeight;

        // Back
        document.getElementById('back-to-list')?.addEventListener('click', () => { loadTickets(); renderList(); });

        // Auto-resize textarea
        const textarea = document.getElementById('reply-msg');
        textarea?.addEventListener('input', () => {
            textarea.style.height = 'auto';
            textarea.style.height = Math.min(textarea.scrollHeight, 120) + 'px';
        });

        // Send on Enter (without Shift)
        textarea?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); document.getElementById('send-reply')?.click(); }
        });

        // Send reply
        document.getElementById('send-reply')?.addEventListener('click', async () => {
            const msg = document.getElementById('reply-msg')?.value?.trim();
            if (!msg) return;

            const btn = document.getElementById('send-reply');
            btn.disabled = true;

            const r = await API.post(`/support/tickets/${selectedId}/messages`, { message: msg });
            if (r) {
                renderDetail(); // Reload to show new message + AI response
            } else {
                btn.disabled = false;
            }
        });
    }
}

// Override the basic PageSupport route
Router.add('/support', PageSupportV2, { auth: true });
