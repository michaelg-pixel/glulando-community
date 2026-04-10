/**
 * glulando — Notification Bell Widget v1.0
 * Injects bell icon into topbar for admin/superadmin
 * Shows unread count + dropdown with latest notifications
 * Polls every 60s for new SuperAdmin broadcasts
 */
(function () {
    const POLL_MS = 60000;
    let bellEl = null;
    let dropOpen = false;
    let cachedItems = [];

    function shouldShow() {
        const r = State.user?.role;
        return r === 'admin' || r === 'superadmin';
    }

    function bellHTML(count) {
        return `<button class="gl-bell-btn" id="gl-bell-btn" aria-label="Benachrichtigungen" title="Benachrichtigungen">
            <span class="gl-bell-icon">${Icons.bell}</span>
            ${count > 0 ? `<span class="gl-bell-badge">${count > 99 ? '99+' : count}</span>` : ''}
        </button>`;
    }

    function dropdownHTML(items) {
        if (!items.length) {
            return `<div class="gl-bell-drop" id="gl-bell-drop">
                <div class="gl-bell-drop-header">Benachrichtigungen</div>
                <div class="gl-bell-empty">Keine neuen Benachrichtigungen</div>
            </div>`;
        }
        const typeIcons = {
            superadmin_broadcast: '\u{1F4E2}',
            video: '\u{1F3A5}',
            push: '\u{1F514}',
            community: '\u{1F4AC}',
            system: '\u2699\uFE0F',
            announcement: '\u{1F4E3}',
        };
        return `<div class="gl-bell-drop" id="gl-bell-drop">
            <div class="gl-bell-drop-header">
                <span>Benachrichtigungen</span>
                <button class="gl-bell-readall" id="gl-bell-readall">Alle gelesen</button>
            </div>
            ${items.slice(0, 5).map(n => `
                <div class="gl-bell-item ${n.is_read ? 'read' : ''}" data-id="${n.id}" data-link-to="${n.link || ''}">
                    <div class="gl-bell-item-icon">${typeIcons[n.type] || '\u{1F514}'}</div>
                    <div class="gl-bell-item-body">
                        <div class="gl-bell-item-title">${H.esc(n.title || '')}</div>
                        <div class="gl-bell-item-msg">${H.truncate(n.message || '', 60)}</div>
                    </div>
                    <div class="gl-bell-item-time">${H.ago(n.created_at)}</div>
                </div>`).join('')}
            <a href="${State.user?.role === 'superadmin' ? '/superadmin/notifications' : '/admin/notifications'}" data-link class="gl-bell-all">Alle anzeigen &rarr;</a>
        </div>`;
    }

    function injectStyles() {
        if (document.getElementById('gl-bell-css')) return;
        const s = document.createElement('style');
        s.id = 'gl-bell-css';
        s.textContent = `
.gl-bell-wrap{position:relative;display:inline-flex}
.gl-bell-btn{background:none;border:none;cursor:pointer;position:relative;padding:6px;border-radius:8px;display:flex;align-items:center;justify-content:center;transition:background .15s}
.gl-bell-btn:hover{background:var(--bg-hover,rgba(0,0,0,.06))}
.gl-bell-btn .icon{width:20px;height:20px;color:var(--text-secondary,#64748b)}
.gl-bell-badge{position:absolute;top:2px;right:2px;min-width:16px;height:16px;border-radius:8px;background:#ef4444;color:#fff;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;padding:0 4px;line-height:1;pointer-events:none;animation:gl-bell-pop .3s ease}
@keyframes gl-bell-pop{0%{transform:scale(0)}60%{transform:scale(1.3)}100%{transform:scale(1)}}
.gl-bell-drop{position:absolute;top:calc(100% + 8px);right:0;width:320px;max-width:90vw;background:var(--card-bg,#fff);border:1px solid var(--border,#e2e8f0);border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,.12);z-index:9999;overflow:hidden}
.gl-bell-drop-header{display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-bottom:1px solid var(--border,#e2e8f0);font-weight:600;font-size:14px;color:var(--text-primary,#1e293b)}
.gl-bell-readall{background:none;border:none;color:var(--primary,#1E40AF);font-size:12px;cursor:pointer;font-weight:500}
.gl-bell-readall:hover{text-decoration:underline}
.gl-bell-item{display:flex;gap:10px;padding:10px 16px;cursor:pointer;transition:background .1s;border-bottom:1px solid var(--border-light,#f1f5f9)}
.gl-bell-item:hover{background:var(--bg-hover,rgba(0,0,0,.03))}
.gl-bell-item.read{opacity:.55}
.gl-bell-item:last-of-type{border-bottom:none}
.gl-bell-item-icon{font-size:18px;flex-shrink:0;width:24px;text-align:center;line-height:24px}
.gl-bell-item-body{flex:1;min-width:0}
.gl-bell-item-title{font-size:13px;font-weight:600;color:var(--text-primary,#1e293b);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gl-bell-item-msg{font-size:12px;color:var(--text-muted,#94a3b8);margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gl-bell-item-time{font-size:11px;color:var(--text-muted,#94a3b8);white-space:nowrap;flex-shrink:0}
.gl-bell-empty{padding:24px 16px;text-align:center;color:var(--text-muted,#94a3b8);font-size:13px}
.gl-bell-all{display:block;text-align:center;padding:10px;font-size:13px;color:var(--primary,#1E40AF);text-decoration:none;border-top:1px solid var(--border,#e2e8f0);font-weight:500}
.gl-bell-all:hover{background:var(--bg-hover,rgba(0,0,0,.03))}
@media(max-width:768px){.gl-bell-drop{width:calc(100vw - 24px);right:-60px}}`;
        document.head.appendChild(s);
    }

    function toggleDrop() {
        dropOpen = !dropOpen;
        const existing = document.getElementById('gl-bell-drop');
        if (existing) { existing.remove(); dropOpen = false; return; }
        if (!dropOpen) return;
        const wrap = document.querySelector('.gl-bell-wrap');
        if (!wrap) return;
        wrap.insertAdjacentHTML('beforeend', dropdownHTML(cachedItems));
        document.getElementById('gl-bell-readall')?.addEventListener('click', async (e) => {
            e.stopPropagation();
            await API.post('/notifications/read-all');
            cachedItems.forEach(n => n.is_read = true);
            State.unreadCount = 0;
            refreshBell();
            toggleDrop();
            Toast.success('Alle als gelesen markiert');
        });
        document.querySelectorAll('.gl-bell-item').forEach(item => {
            item.addEventListener('click', async () => {
                const id = item.dataset.id;
                const link = item.dataset.linkTo;
                await API.patch(`/notifications/${id}/read`);
                const n = cachedItems.find(x => String(x.id) === id);
                if (n) n.is_read = true;
                State.unreadCount = Math.max(0, State.unreadCount - 1);
                refreshBell();
                toggleDrop();
                if (link) Router.navigate(link);
            });
        });
    }

    function refreshBell() {
        const btn = document.getElementById('gl-bell-btn');
        if (!btn) return;
        const wrap = btn.parentElement;
        wrap.innerHTML = bellHTML(State.unreadCount);
        document.getElementById('gl-bell-btn')?.addEventListener('click', (e) => {
            e.stopPropagation();
            toggleDrop();
        });
    }

    async function fetchNotifications() {
        if (!State.token || !shouldShow()) return;
        const data = await API.get('/notifications?limit=5');
        if (data?.notifications) cachedItems = data.notifications;
        const countData = await API.get('/notifications/unread-count');
        if (countData) State.unreadCount = countData.unread_count || 0;
        refreshBell();
    }

    function inject() {
        if (!shouldShow()) return;
        const topRight = document.querySelector('.topbar-right');
        if (!topRight || document.querySelector('.gl-bell-wrap')) return;
        const darkToggle = document.getElementById('dark-toggle');
        const wrap = document.createElement('div');
        wrap.className = 'gl-bell-wrap';
        wrap.innerHTML = bellHTML(State.unreadCount);
        if (darkToggle) darkToggle.after(wrap);
        else topRight.prepend(wrap);
        document.getElementById('gl-bell-btn')?.addEventListener('click', (e) => {
            e.stopPropagation();
            toggleDrop();
        });
        document.addEventListener('click', (e) => {
            if (dropOpen && !e.target.closest('.gl-bell-wrap')) {
                const d = document.getElementById('gl-bell-drop');
                if (d) d.remove();
                dropOpen = false;
            }
        });
    }

    injectStyles();

    // Re-inject after each route change
    const origResolve = Router.resolve.bind(Router);
    Router.resolve = async function () {
        await origResolve();
        setTimeout(() => { inject(); fetchNotifications(); }, 100);
    };

    // Poll
    setInterval(fetchNotifications, POLL_MS);
})();
