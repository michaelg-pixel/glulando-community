/**
 * glulando — Notifications Pages v1.0
 * Admin + SuperAdmin Benachrichtigungs-Verwaltung
 * Routes: /admin/notifications, /superadmin/notifications
 */

// ═══════════════════════════════════════════════════
// ADMIN: NOTIFICATIONS
// ═══════════════════════════════════════════════════
async function PageAdminNotifications(_, el) {
    Layout.setTitle('Benachrichtigungen');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🔔 Benachrichtigungen</h1>
        <div class="flex gap-2">
            <button class="btn btn-secondary btn-sm" id="notif-read-all">Alle gelesen</button>
            <button class="btn btn-primary btn-sm" id="notif-send-btn">+ Senden</button>
        </div>
    </div>
    <div class="tabs mb-4" id="notif-tabs">
        <button class="tab active" data-tab="inbox">📥 Posteingang</button>
        <button class="tab" data-tab="triggers">⚡ E-Mail-Trigger</button>
    </div>
    <div id="notif-content"><div class="skeleton" style="height:300px"></div></div>`;

    let page = 1;

    async function loadInbox() {
        const data = await API.get(`/notifications?page=${page}&limit=30`);
        const area = document.getElementById('notif-content');
        const items = data?.notifications || [];
        const pag = data?.pagination || {};
        const unread = items.filter(n => !n.is_read).length;

        area.innerHTML = `
        ${unread > 0 ? `<div class="card mb-3" style="border-left:4px solid #3B82F6;"><div class="card-body text-sm"><strong>${unread}</strong> ungelesene Benachrichtigungen</div></div>` : ''}
        ${items.length ? items.map(n => `
            <div class="card mb-2 notif-item" data-id="${n.id}" style="cursor:pointer;${n.is_read ? 'opacity:0.7;' : 'border-left:3px solid #3B82F6;'}">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="flex justify-between items-start gap-3">
                        <div style="flex:1;min-width:0;">
                            <div class="font-semibold text-sm">${n.is_read ? '' : '● '}${H.esc(n.title || 'Benachrichtigung')}</div>
                            <div class="text-sm text-muted mt-1">${H.esc(n.message || '')}</div>
                        </div>
                        <div class="text-sm text-muted" style="white-space:nowrap;">${H.ago(n.created_at)}</div>
                    </div>
                    <div class="flex gap-2 mt-2">
                        <span class="badge badge-neutral" style="font-size:11px;">${n.type || 'info'}</span>
                        ${n.link ? `<a href="${H.esc(n.link)}" data-link class="text-sm" style="color:var(--primary);">→ Öffnen</a>` : ''}
                    </div>
                </div>
            </div>`).join('') : '<div class="empty-state"><div class="icon">🔔</div><h3>Keine Benachrichtigungen</h3></div>'}
        ${pag.total_pages > 1 ? `<div class="flex justify-center gap-2 mt-4">
            <button class="btn btn-secondary btn-sm" id="notif-prev" ${page <= 1 ? 'disabled' : ''}>←</button>
            <span class="text-sm text-muted" style="line-height:32px;">Seite ${page} / ${pag.total_pages}</span>
            <button class="btn btn-secondary btn-sm" id="notif-next" ${page >= pag.total_pages ? 'disabled' : ''}>→</button>
        </div>` : ''}`;

        area.querySelectorAll('.notif-item').forEach(item => {
            item.addEventListener('click', async () => {
                const id = item.dataset.id;
                await API.patch(`/notifications/${id}/read`);
                item.style.opacity = '0.7';
                item.style.borderLeft = 'none';
            });
        });
        document.getElementById('notif-prev')?.addEventListener('click', () => { page--; loadInbox(); });
        document.getElementById('notif-next')?.addEventListener('click', () => { page++; loadInbox(); });
    }

    function renderTriggers() {
        const area = document.getElementById('notif-content');
        area.innerHTML = `
        <div class="kpi-grid">
            <div class="card" style="cursor:pointer;" id="trig-welcome">
                <div class="card-body" style="text-align:center;padding:24px;">
                    <div style="font-size:32px;margin-bottom:8px;">👋</div>
                    <h3>Welcome-Mail</h3>
                    <p class="text-sm text-muted">Willkommens-E-Mail manuell senden</p>
                </div>
            </div>
            <div class="card" style="cursor:pointer;" id="trig-nurture">
                <div class="card-body" style="text-align:center;padding:24px;">
                    <div style="font-size:32px;margin-bottom:8px;">📧</div>
                    <h3>Nurture-Sequenz</h3>
                    <p class="text-sm text-muted">Tag 1-7 Onboarding-Mails</p>
                </div>
            </div>
            <div class="card" style="cursor:pointer;" id="trig-credits">
                <div class="card-body" style="text-align:center;padding:24px;">
                    <div style="font-size:32px;margin-bottom:8px;">⚠️</div>
                    <h3>Credit-Warnung</h3>
                    <p class="text-sm text-muted">User mit < 10 Credits warnen</p>
                </div>
            </div>
            <div class="card" style="cursor:pointer;" id="trig-reengage">
                <div class="card-body" style="text-align:center;padding:24px;">
                    <div style="font-size:32px;margin-bottom:8px;">💤</div>
                    <h3>Re-Engagement</h3>
                    <p class="text-sm text-muted">Inaktive User (7+ Tage)</p>
                </div>
            </div>
        </div>`;

        document.getElementById('trig-welcome')?.addEventListener('click', async () => {
            const uid = prompt('User-ID:');
            if (!uid) return;
            const res = await API.post('/admin/mail/welcome', { user_id: parseInt(uid) });
            if (res?.sent) Toast.success('Welcome-Mail gesendet!');
        });
        document.getElementById('trig-nurture')?.addEventListener('click', async () => {
            if (!confirm('Nurture-Mails für alle fälligen User jetzt senden?')) return;
            Toast.info('Wird gesendet...');
            const res = await API.post('/admin/mail/nurture');
            Toast.success(`${res?.sent || 0} Nurture-Mails gesendet`);
        });
        document.getElementById('trig-credits')?.addEventListener('click', async () => {
            if (!confirm('Credit-Warnungen jetzt senden?')) return;
            const res = await API.post('/admin/mail/credit-warning');
            Toast.success(`${res?.sent || 0} Warnungen gesendet`);
        });
        document.getElementById('trig-reengage')?.addEventListener('click', async () => {
            if (!confirm('Re-Engagement-Mails jetzt senden?')) return;
            const res = await API.post('/admin/mail/re-engage');
            Toast.success(`${res?.sent || 0} Mails gesendet`);
        });
    }

    document.getElementById('notif-tabs').addEventListener('click', e => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#notif-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        if (e.target.dataset.tab === 'triggers') renderTriggers();
        else loadInbox();
    });

    document.getElementById('notif-read-all')?.addEventListener('click', async () => {
        await API.post('/notifications/read-all');
        Toast.success('Alle als gelesen markiert');
        loadInbox();
    });

    document.getElementById('notif-send-btn')?.addEventListener('click', () => {
        const title = prompt('Titel:');
        if (!title) return;
        const msg = prompt('Nachricht:');
        if (!msg) return;
        // Broadcast an alle Member
        API.post('/admin/notifications/broadcast', { title, message: msg, type: 'announcement' })
            .then(r => { if (r) Toast.success('Gesendet!'); });
    });

    loadInbox();
}

// SuperAdmin Notifications — gleiche Logik, erweiterte Ansicht
async function PageSANotifications(_, el) {
    Layout.setTitle('Plattform-Benachrichtigungen');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🔔 Plattform-Notifications</h1>
        <button class="btn btn-secondary btn-sm" id="sa-notif-read-all">Alle gelesen</button>
    </div>
    <div id="sa-notif-list"><div class="skeleton" style="height:300px"></div></div>`;

    const data = await API.get('/notifications?limit=50');
    const items = data?.notifications || [];
    const list = document.getElementById('sa-notif-list');

    list.innerHTML = items.length ? items.map(n => `
        <div class="card mb-2" style="${n.is_read ? 'opacity:0.65;' : 'border-left:3px solid #F59E0B;'}">
            <div class="card-body" style="padding:10px 16px;">
                <div class="flex justify-between items-center">
                    <div style="min-width:0;flex:1;">
                        <span class="font-semibold text-sm">${H.esc(n.title || '')}</span>
                        <span class="text-sm text-muted ml-2">${H.esc(n.message || '')}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="badge badge-neutral" style="font-size:10px;">${n.type || ''}</span>
                        <span class="text-sm text-muted">${H.ago(n.created_at)}</span>
                    </div>
                </div>
            </div>
        </div>`).join('') : '<div class="empty-state"><div class="icon">🔔</div><h3>Keine Benachrichtigungen</h3></div>';

    document.getElementById('sa-notif-read-all')?.addEventListener('click', async () => {
        await API.post('/notifications/read-all');
        Toast.success('Alle gelesen');
        Router.navigate('/superadmin/notifications');
    });
}

// Routes
Router.add('/admin/notifications', PageAdminNotifications, { auth: true, admin: true });
Router.add('/superadmin/notifications', PageSANotifications, { auth: true, superadmin: true });
