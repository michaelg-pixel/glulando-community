/**
 * glulando SPA — Core Application
 * Vanilla JS Single Page Application
 * Router + API Client + Auth + Core Pages
 * 
 * FIX 28.02.2026:
 * - Auth: Refresh-Token via Cookie (credentials:include) + localStorage Fallback
 * - Sidebar: Vollständige SuperAdmin + Admin Navigation
 * - Router: superadmin-Route-Schutz
 * - Register: first_name/last_name → name-Kombination
 * - Admin Dashboard: KPI-Mapping an CustomerAdminController angepasst
 */

// ═══════════════════════════════════════════════════
// STATE
// ═══════════════════════════════════════════════════
const State = {
    user: null,
    token: null,
    webapp: null,
    features: {},
    darkMode: localStorage.getItem('gl_dark') === '1',
    sidebarOpen: false,
    unreadCount: 0,
};

// ═══════════════════════════════════════════════════
// API CLIENT
// ═══════════════════════════════════════════════════
const API = {
    base: window.__GLULANDO__?.apiBase || '/api/v1',

    async request(method, path, body = null) {
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (State.token) headers['Authorization'] = `Bearer ${State.token}`;

        const opts = { method, headers, credentials: 'include' };
        if (body && method !== 'GET') opts.body = JSON.stringify(body);

        try {
            const res = await fetch(this.base + path, opts);
            const data = await res.json();

            if (res.status === 401 && State.token) {
                const refreshed = await this.refreshToken();
                if (refreshed) return this.request(method, path, body);
                Auth.logout(); return null;
            }
            if (!res.ok) { Toast.error(data.message || 'Fehler aufgetreten'); return null; }
            return data.data || data;
        } catch (e) { Toast.error('Netzwerkfehler'); return null; }
    },

    get(path) { return this.request('GET', path); },
    post(path, body) { return this.request('POST', path, body); },
    patch(path, body) { return this.request('PATCH', path, body); },
    del(path) { return this.request('DELETE', path); },

    async refreshToken() {
        try {
            // Cookie wird automatisch via credentials:'include' mitgesendet
            // + localStorage-Wert als Fallback im Body
            const res = await fetch(this.base + '/auth/refresh', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ refresh_token: localStorage.getItem('gl_refresh') }),
            });
            if (!res.ok) return false;
            const data = await res.json();
            State.token = data.data.access_token;
            localStorage.setItem('gl_token', State.token);
            // Refresh-Token aus Response für localStorage-Sync
            if (data.data.refresh_token) localStorage.setItem('gl_refresh', data.data.refresh_token);
            return true;
        } catch { return false; }
    },
};

// ═══════════════════════════════════════════════════
// ROUTER
// ═══════════════════════════════════════════════════
const Router = {
    routes: {},
    current: null,

    add(path, handler, opts = {}) { this.routes[path] = { handler, ...opts }; },

    async navigate(path, replace = false) {
        if (replace) history.replaceState(null, '', path);
        else history.pushState(null, '', path);
        await this.resolve();
    },

    async resolve() {
        const path = location.pathname;
        let matched = null, params = {};

        for (const [pattern, route] of Object.entries(this.routes)) {
            const regex = new RegExp('^' + pattern.replace(/:(\w+)/g, '(?<$1>[^/]+)') + '$');
            const m = path.match(regex);
            if (m) { matched = route; params = m.groups || {}; break; }
        }

        if (!matched) { matched = this.routes['/404'] || { handler: () => Page404() }; }
        if (matched.auth && !State.token) { return Router.navigate('/login', true); }

        // SuperAdmin-Schutz: NUR superadmin darf auf /superadmin/* Routen
        if (matched.superadmin && State.user?.role !== 'superadmin') {
            return Router.navigate('/dashboard', true);
        }

        // Admin-Schutz: admin ODER superadmin darf auf /admin/* Routen
        if (matched.admin && State.user?.role !== 'admin' && State.user?.role !== 'superadmin') {
            return Router.navigate('/dashboard', true);
        }

        this.current = path;
        const app = document.getElementById('app');

        if (matched.auth !== false && State.token) {
            app.innerHTML = Layout.shell();
            Layout.bindEvents();
            const content = document.getElementById('page-content');
            if (content) await matched.handler(params, content);
        } else {
            await matched.handler(params, app);
        }
    },

    init() {
        window.addEventListener('popstate', () => this.resolve());
        document.addEventListener('click', (e) => {
            const a = e.target.closest('a[data-link]');
            if (a) { e.preventDefault(); this.navigate(a.getAttribute('href')); }
        });
    },
};

// ═══════════════════════════════════════════════════
// AUTH
// ═══════════════════════════════════════════════════
const Auth = {
    async init() {
        State.token = localStorage.getItem('gl_token');
        if (!State.token) return false;
        const data = await API.get('/users/me');
        if (!data) { this.logout(); return false; }
        State.user = data.user || data;
        State.webapp = data.webapp || null;
        State.features = data.features || {};
        return true;
    },

    async login(email, password) {
        const res = await fetch(API.base + '/auth/login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include', // Cookie empfangen
            body: JSON.stringify({ email, password }),
        });
        const data = await res.json();
        if (!res.ok) { Toast.error(data.message || 'Login fehlgeschlagen'); return false; }
        State.token = data.data.access_token;
        State.user = data.data.user;
        localStorage.setItem('gl_token', State.token);
        // Refresh-Token auch in localStorage als Fallback
        if (data.data.refresh_token) localStorage.setItem('gl_refresh', data.data.refresh_token);
        return true;
    },

    async register(formData) {
        // first_name + last_name → name kombinieren
        const payload = { ...formData };
        if (payload.first_name && !payload.name) {
            payload.name = (payload.first_name + ' ' + (payload.last_name || '')).trim();
        }

        const res = await fetch(API.base + '/auth/register', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include', // Cookie empfangen
            body: JSON.stringify(payload),
        });
        const data = await res.json();
        if (!res.ok) { Toast.error(data.message || 'Registrierung fehlgeschlagen'); return false; }
        State.token = data.data.access_token;
        State.user = data.data.user;
        localStorage.setItem('gl_token', State.token);
        if (data.data.refresh_token) localStorage.setItem('gl_refresh', data.data.refresh_token);
        return true;
    },

    logout() {
        // Server-Logout (Cookie löschen)
        fetch(API.base + '/auth/logout', { method: 'POST', credentials: 'include' }).catch(() => {});
        State.token = null; State.user = null;
        localStorage.removeItem('gl_token');
        localStorage.removeItem('gl_refresh');
        Router.navigate('/login', true);
    },
};

// ═══════════════════════════════════════════════════
// TOAST
// ═══════════════════════════════════════════════════
const Toast = {
    container: null,
    init() {
        this.container = document.createElement('div');
        this.container.className = 'toast-container';
        document.body.appendChild(this.container);
    },
    show(msg, type = 'info') {
        if (!this.container) this.init();
        const icons = { success: '✓', error: '✕', info: 'ℹ' };
        const t = document.createElement('div');
        t.className = `toast toast-${type}`;
        t.innerHTML = `<span>${icons[type] || ''}</span><span>${msg}</span>`;
        this.container.appendChild(t);
        setTimeout(() => { t.style.opacity = '0'; setTimeout(() => t.remove(), 300); }, 3500);
    },
    success(m) { this.show(m, 'success'); },
    error(m) { this.show(m, 'error'); },
    info(m) { this.show(m, 'info'); },
};

// ═══════════════════════════════════════════════════
// HELPERS
// ═══════════════════════════════════════════════════
const H = {
    esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; },
    ago(date) {
        const s = Math.floor((Date.now() - new Date(date)) / 1000);
        if (s < 60) return 'gerade eben';
        if (s < 3600) return Math.floor(s / 60) + ' Min.';
        if (s < 86400) return Math.floor(s / 3600) + ' Std.';
        if (s < 604800) return Math.floor(s / 86400) + ' Tage';
        return new Date(date).toLocaleDateString('de-DE');
    },
    initials(user) {
        if (!user) return '?';
        const f = (user.first_name || user.name || user.email || '?')[0];
        const l = (user.last_name || '')[0] || '';
        return (f + l).toUpperCase();
    },
    truncate(s, n = 100) { return s && s.length > n ? s.slice(0, n) + '…' : s || ''; },
    formatEur(n) { return new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' }).format(n || 0); },
};

// ═══════════════════════════════════════════════════
// SVG ICONS (inline, kein External-Dependency)
// ═══════════════════════════════════════════════════
const Icons = {
    home: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12l9-9 9 9"/><path d="M9 21V9h6v12"/></svg>',
    chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>',
    users: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>',
    book: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>',
    video: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>',
    credit: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v12M8 10h8M8 14h8"/></svg>',
    settings: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>',
    bell: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 01-3.46 0"/></svg>',
    support: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    calendar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
    chart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
    target: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>',
    logout: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
    menu: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>',
    send: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>',
    plus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
    heart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 00-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 00-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 000-7.78z"/></svg>',
    comment: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>',
    admin: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
    robot: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M12 11V3"/><circle cx="12" cy="3" r="1"/><path d="M7 15h.01M17 15h.01M7 19h10"/></svg>',
    zap: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
    globe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>',
    dollar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>',
    file: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>',
    search: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
    link: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/></svg>',
    list: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
};

const icon = (name, cls = '') => `<span class="icon ${cls}">${Icons[name] || ''}</span>`;

// ═══════════════════════════════════════════════════
// LAYOUT
// ═══════════════════════════════════════════════════
const Layout = {
    shell() {
        const u = State.user;
        const isAdmin = u && (u.role === 'admin' || u.role === 'superadmin');
        const isSuperAdmin = u && u.role === 'superadmin';
        const cur = Router.current || '';

        const navLink = (href, iconName, label) => {
            const active = cur === href || (href !== '/dashboard' && cur.startsWith(href));
            return `<a href="${href}" data-link class="${active ? 'active' : ''}">${icon(iconName)} ${label}</a>`;
        };

        return `
        <div class="layout">
            <nav class="sidebar ${State.sidebarOpen ? 'open' : ''}" id="sidebar">
                <div class="sidebar-logo">
                    <span>glu</span>lando
                </div>
                <div class="sidebar-nav">
                    ${navLink('/dashboard', 'home', 'Dashboard')}
                    ${navLink('/chat', 'chat', 'KI-Coach')}
                    ${navLink('/feed', 'users', 'Community')}
                    ${navLink('/courses', 'book', 'Kurse')}
                    ${navLink('/webinars', 'video', 'Webinare')}
                    ${navLink('/content', 'calendar', 'ContentFlow')}
                    ${navLink('/crm', 'target', 'SmartCRM')}
                    ${navLink('/credits', 'credit', 'Credits')}
                    ${navLink('/support', 'support', 'Support')}

                    ${isAdmin ? `
                    <div class="sidebar-section">
                        <span>${icon('admin')} Admin</span>
                    </div>
                    ${navLink('/admin', 'chart', 'Übersicht')}
                    ${navLink('/admin/members', 'users', 'Mitglieder')}
                    ${navLink('/admin/courses', 'book', 'Kurse')}
                    ${navLink('/admin/webinars', 'video', 'Webinare')}
                    ${navLink('/admin/vsls', 'video', 'VSLs')}
                    ${navLink('/admin/support', 'support', 'Support')}
                    ${navLink('/admin/analytics', 'chart', 'Analytics')}
                    ${navLink('/admin/settings', 'settings', 'Einstellungen')}
                    ${navLink('/admin/booking', 'calendar', 'Termine')}
                    ` : ''}

                    ${isSuperAdmin ? `
                    <div class="sidebar-section">
                        <span>${icon('zap')} SuperAdmin</span>
                    </div>
                    ${navLink('/superadmin', 'globe', 'Dashboard')}
                    ${navLink('/superadmin/tenants', 'users', 'Kunden')}
                    ${navLink('/superadmin/webapps', 'link', 'WebApps')}
                    ${navLink('/superadmin/contracts', 'file', 'Verträge')}
                    ${navLink('/superadmin/credits', 'credit', 'Credits')}
                    ${navLink('/superadmin/revenue', 'dollar', 'Revenue')}
                    ${navLink('/superadmin/settings', 'settings', 'System')}
                    ${navLink('/superadmin/audit', 'list', 'Audit-Log')}
                    ${navLink('/superadmin/launch', 'zap', 'Launch-Check')}
                    ` : ''}
                </div>
                <div class="sidebar-footer">
                    <a href="/profile" data-link style="text-decoration:none;color:inherit;">
                        <div class="flex items-center gap-3">
                            <div class="avatar" style="width:32px;height:32px;font-size:13px;">${H.initials(u)}</div>
                            <div class="truncate" style="flex:1;">
                                <div class="text-sm font-semibold" style="color:#fff;">${H.esc(u?.first_name || u?.name?.split(' ')[0] || '')} ${H.esc(u?.last_name || '')}</div>
                                <div class="text-sm" style="color:#64748B;">${H.esc(u?.email || '')}</div>
                            </div>
                        </div>
                    </a>
                    <span class="badge badge-${u?.role === 'superadmin' ? 'warning' : u?.role === 'admin' ? 'info' : 'neutral'}" style="margin-top:8px;">${u?.role || 'member'}</span>
                </div>
            </nav>
            <div class="main-content">
                <header class="topbar">
                    <div class="topbar-left">
                        <button class="menu-toggle btn-icon" id="menu-toggle">${icon('menu')}</button>
                        <h2 style="font-size:16px;font-weight:600;" id="page-title"></h2>
                    </div>
                    <div class="topbar-right">
                        <div class="dark-toggle" id="dark-toggle" title="Dark Mode"></div>
                        <a href="/notifications" data-link class="notif-bell btn-icon btn-ghost">
                            ${icon('bell')}
                            ${State.unreadCount > 0 ? `<span class="notif-count">${State.unreadCount}</span>` : ''}
                        </a>
                        ${isAdmin ? `<a href="/admin" data-link class="btn btn-ghost btn-sm" title="Admin">${icon('admin')}</a>` : ''}
                        <button class="btn btn-ghost btn-sm" id="logout-btn">${icon('logout')} Logout</button>
                    </div>
                </header>
                <div class="page-content" id="page-content"></div>
            </div>
        </div>`;
    },

    bindEvents() {
        document.getElementById('menu-toggle')?.addEventListener('click', () => {
            State.sidebarOpen = !State.sidebarOpen;
            document.getElementById('sidebar')?.classList.toggle('open');
        });
        document.getElementById('dark-toggle')?.addEventListener('click', () => {
            State.darkMode = !State.darkMode;
            document.body.classList.toggle('dark', State.darkMode);
            localStorage.setItem('gl_dark', State.darkMode ? '1' : '0');
        });
        document.getElementById('logout-btn')?.addEventListener('click', () => Auth.logout());
    },

    setTitle(t) { const el = document.getElementById('page-title'); if (el) el.textContent = t; },
};

// ═══════════════════════════════════════════════════
// PAGES
// ═══════════════════════════════════════════════════

// ─── Login ──────────────────────────────────────
async function PageLogin(_, el) {
    el.innerHTML = `
    <div class="auth-page">
        <div class="auth-card">
            <div class="logo"><span>glu</span>lando</div>
            <h1>Willkommen zurück</h1>
            <p>Melde dich an, um fortzufahren</p>
            <form id="login-form">
                <div class="form-group">
                    <label class="form-label">E-Mail</label>
                    <input class="form-input" type="email" name="email" required placeholder="deine@email.de" autofocus>
                </div>
                <div class="form-group">
                    <label class="form-label">Passwort</label>
                    <input class="form-input" type="password" name="password" required placeholder="••••••••">
                </div>
                <button class="btn btn-primary btn-block btn-lg" type="submit">Anmelden</button>
            </form>
            <div class="auth-divider">oder</div>
            <p style="text-align:center;"><a href="/register" data-link>Noch kein Konto? Registrieren</a></p>
        </div>
    </div>`;

    document.getElementById('login-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        const btn = e.target.querySelector('button[type=submit]');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird angemeldet...';
        const ok = await Auth.login(fd.get('email'), fd.get('password'));
        if (ok) { Toast.success('Willkommen!'); Router.navigate('/dashboard'); }
        else { btn.disabled = false; btn.textContent = 'Anmelden'; }
    });
}

// ─── Register ───────────────────────────────────
async function PageRegister(_, el) {
    el.innerHTML = `
    <div class="auth-page">
        <div class="auth-card">
            <div class="logo"><span>glu</span>lando</div>
            <h1>Konto erstellen</h1>
            <p>Starte jetzt dein KI-Business</p>
            <form id="register-form">
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Vorname</label>
                        <input class="form-input" name="first_name" required placeholder="Max"></div>
                    <div class="form-group"><label class="form-label">Nachname</label>
                        <input class="form-input" name="last_name" required placeholder="Mustermann"></div>
                </div>
                <div class="form-group"><label class="form-label">E-Mail</label>
                    <input class="form-input" type="email" name="email" required placeholder="max@email.de"></div>
                <div class="form-group"><label class="form-label">Passwort</label>
                    <input class="form-input" type="password" name="password" required minlength="8" placeholder="Mind. 8 Zeichen"></div>
                <button class="btn btn-primary btn-block btn-lg" type="submit">Registrieren</button>
            </form>
            <div class="auth-divider">oder</div>
            <p style="text-align:center;"><a href="/login" data-link>Bereits ein Konto? Anmelden</a></p>
        </div>
    </div>`;

    document.getElementById('register-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        const btn = e.target.querySelector('button[type=submit]');
        btn.disabled = true;
        const ok = await Auth.register(Object.fromEntries(fd));
        if (ok) { Toast.success('Konto erstellt!'); Router.navigate('/dashboard'); }
        else { btn.disabled = false; btn.textContent = 'Registrieren'; }
    });
}

// ─── Dashboard ──────────────────────────────────
async function PageDashboard(_, el) {
    Layout.setTitle('Dashboard');
    const isAdmin = State.user?.role === 'admin' || State.user?.role === 'superadmin';
    el.innerHTML = '<div class="kpi-grid"><div class="card kpi-card skeleton" style="height:100px"></div><div class="card kpi-card skeleton" style="height:100px"></div><div class="card kpi-card skeleton" style="height:100px"></div><div class="card kpi-card skeleton" style="height:100px"></div></div>';

    const [stats, credits, notifs] = await Promise.all([
        API.get('/webapp/stats'),
        API.get('/credits/balance'),
        API.get('/notifications/unread-count'),
    ]);

    State.unreadCount = notifs?.unread_count || 0;

    el.innerHTML = `
    <h1 class="page-title">Willkommen, ${H.esc(State.user?.first_name || State.user?.name?.split(' ')[0] || '')}! 👋</h1>
    ${isAdmin ? `
    <div class="card mb-4" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;border:none;">
        <div class="card-body flex items-center gap-4">
            <div style="font-size:32px;">🛡️</div>
            <div>
                <div class="font-semibold">Admin-Bereich verfügbar</div>
                <div style="opacity:.8;font-size:14px;">Du hast Zugriff auf alle Admin-Funktionen. Konfiguriere deinen KI-Agent, verwalte Mitglieder und Einstellungen.</div>
            </div>
            <div class="flex gap-2" style="margin-left:auto;">
                <a href="/admin/settings#ai" data-link class="btn btn-sm" style="background:#fff;color:#1E40AF;font-weight:600;">⚙️ KI-Agent einrichten</a>
                <a href="/admin" data-link class="btn btn-sm" style="background:rgba(255,255,255,.2);color:#fff;">Admin-Panel →</a>
            </div>
        </div>
    </div>
    ` : ''}
    <div class="kpi-grid">
        <div class="card kpi-card">
            <div class="kpi-label">Credits</div>
            <div class="kpi-value">${credits?.balance ?? 0}</div>
            <a href="/credits" data-link class="text-sm">Credits kaufen →</a>
        </div>
        <div class="card kpi-card">
            <div class="kpi-label">Mitglieder</div>
            <div class="kpi-value">${stats?.members_count ?? 0}</div>
        </div>
        <div class="card kpi-card">
            <div class="kpi-label">Beiträge</div>
            <div class="kpi-value">${stats?.posts_count ?? 0}</div>
        </div>
        <div class="card kpi-card">
            <div class="kpi-label">Ungelesen</div>
            <div class="kpi-value">${State.unreadCount}</div>
            <a href="/notifications" data-link class="text-sm">Benachrichtigungen →</a>
        </div>
    </div>
    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h3>Schnellstart</h3></div>
            <div class="card-body">
                <div class="flex flex-col gap-3">
                    <a href="/chat" data-link class="btn btn-primary btn-block">${icon('chat')} KI-Coach starten</a>
                    <a href="/feed" data-link class="btn btn-secondary btn-block">${icon('users')} Community Feed</a>
                    <a href="/courses" data-link class="btn btn-secondary btn-block">${icon('book')} Kurse entdecken</a>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Letzte Aktivität</h3></div>
            <div class="card-body">
                <p class="text-muted text-sm">Starte deinen ersten Chat mit dem KI-Coach, um personalisierte Empfehlungen zu erhalten.</p>
            </div>
        </div>
    </div>`;
}

// ─── KI-Chat ────────────────────────────────────
async function PageChat(_, el) {
    Layout.setTitle('KI-Coach');
    el.innerHTML = `
    <div class="chat-container">
        <div class="chat-messages" id="chat-messages">
            <div class="chat-bubble ai">
                <div class="agent-name">🤖 KI-Coach</div>
                Hallo! Ich bin dein persönlicher Business-Coach. Wie kann ich dir helfen?
            </div>
        </div>
        <div class="chat-typing hidden" id="chat-typing">KI-Coach schreibt...</div>
        <div class="chat-input-bar">
            <input class="form-input" id="chat-input" placeholder="Nachricht eingeben..." autocomplete="off">
            <button class="btn btn-primary" id="chat-send">${icon('send')}</button>
        </div>
    </div>`;

    const history = await API.get('/chat/history');
    if (history?.messages?.length) {
        const msgs = document.getElementById('chat-messages');
        msgs.innerHTML = '';
        history.messages.forEach(m => {
            msgs.innerHTML += `<div class="chat-bubble ${m.role === 'user' ? 'user' : 'ai'}">
                ${m.role !== 'user' ? '<div class="agent-name">🤖 ' + H.esc(m.agent_type || 'KI-Coach') + '</div>' : ''}
                ${H.esc(m.content)}
            </div>`;
        });
        msgs.scrollTop = msgs.scrollHeight;
    }

    const sendMsg = async () => {
        const input = document.getElementById('chat-input');
        const msg = input.value.trim();
        if (!msg) return;
        input.value = '';

        const msgs = document.getElementById('chat-messages');
        msgs.innerHTML += `<div class="chat-bubble user">${H.esc(msg)}</div>`;
        msgs.scrollTop = msgs.scrollHeight;

        document.getElementById('chat-typing').classList.remove('hidden');
        const res = await API.post('/chat/message', { message: msg, agent_type: 'coach' });
        document.getElementById('chat-typing').classList.add('hidden');

        if (res?.response) {
            msgs.innerHTML += `<div class="chat-bubble ai"><div class="agent-name">🤖 KI-Coach</div>${H.esc(res.response)}</div>`;
            msgs.scrollTop = msgs.scrollHeight;
        }
    };

    document.getElementById('chat-send').addEventListener('click', sendMsg);
    document.getElementById('chat-input').addEventListener('keydown', (e) => { if (e.key === 'Enter') sendMsg(); });
}

// ─── Community Feed ─────────────────────────────
async function PageFeed(_, el) {
    Layout.setTitle('Community');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Community Feed</h1>
        <button class="btn btn-primary" id="new-post-btn">${icon('plus')} Neuer Beitrag</button>
    </div>
    <div id="post-form" class="card mb-4 hidden">
        <div class="card-body">
            <textarea class="form-textarea" id="post-content" placeholder="Was beschäftigt dich gerade?"></textarea>
            <div class="flex justify-between items-center mt-4">
                <span class="text-sm text-muted">Teile deine Gedanken mit der Community</span>
                <button class="btn btn-primary btn-sm" id="submit-post">Posten</button>
            </div>
        </div>
    </div>
    <div id="feed-list"><div class="card"><div class="card-body skeleton" style="height:120px"></div></div></div>`;

    document.getElementById('new-post-btn').addEventListener('click', () => {
        document.getElementById('post-form').classList.toggle('hidden');
        document.getElementById('post-content').focus();
    });

    document.getElementById('submit-post').addEventListener('click', async () => {
        const content = document.getElementById('post-content').value.trim();
        if (!content) return;
        const res = await API.post('/posts', { content });
        if (res) { Toast.success('Beitrag veröffentlicht!'); loadFeed(); }
        document.getElementById('post-content').value = '';
        document.getElementById('post-form').classList.add('hidden');
    });

    async function loadFeed() {
        const data = await API.get('/feed?page=1&limit=20');
        const list = document.getElementById('feed-list');
        if (!data?.posts?.length) {
            list.innerHTML = '<div class="empty-state"><div class="icon">📝</div><h3>Noch keine Beiträge</h3><p>Sei der Erste und teile etwas mit der Community!</p></div>';
            return;
        }
        list.innerHTML = data.posts.map(p => `
            <div class="card feed-post">
                <div class="card-body">
                    <div class="post-header">
                        <div class="avatar">${H.initials(p)}</div>
                        <div>
                            <div class="font-semibold">${H.esc(p.first_name || p.name || '')} ${H.esc(p.last_name || '')}</div>
                            <div class="post-meta">${H.ago(p.created_at)}</div>
                        </div>
                    </div>
                    <div class="post-content">${H.esc(p.content)}</div>
                    <div class="post-actions">
                        <button class="btn btn-ghost btn-sm like-btn" data-id="${p.id}">${icon('heart')} ${p.likes_count || 0}</button>
                        <button class="btn btn-ghost btn-sm">${icon('comment')} ${p.comments_count || 0}</button>
                    </div>
                </div>
            </div>
        `).join('');

        list.querySelectorAll('.like-btn').forEach(b => {
            b.addEventListener('click', async () => {
                await API.post(`/posts/${b.dataset.id}/like`);
                loadFeed();
            });
        });
    }
    loadFeed();
}

// ─── Kurse ──────────────────────────────────────
async function PageCourses(_, el) {
    Layout.setTitle('Kurse');
    el.innerHTML = '<h1 class="page-title">Videokurse</h1><div id="course-list" class="skeleton" style="height:200px"></div>';

    const data = await API.get('/courses');
    const list = document.getElementById('course-list');
    list.className = '';

    if (!data?.courses?.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">📚</div><h3>Noch keine Kurse</h3><p>Bald verfügbar — dein Admin arbeitet daran!</p></div>';
        return;
    }

    list.innerHTML = '<div class="kpi-grid">' + data.courses.map(c => `
        <div class="card" style="cursor:pointer;" onclick="Router.navigate('/courses/${c.id}')">
            <div class="card-body">
                <h3 style="margin-bottom:8px;">${H.esc(c.title)}</h3>
                <p class="text-sm text-muted mb-3">${H.truncate(c.description, 120)}</p>
                <div class="flex items-center gap-2">
                    <span class="badge badge-info">${c.video_count || 0} Videos</span>
                    ${c.access_level === 'premium' ? '<span class="badge badge-warning">Premium</span>' : '<span class="badge badge-success">Frei</span>'}
                </div>
            </div>
        </div>
    `).join('') + '</div>';
}

// ─── Credits ────────────────────────────────────
async function PageCredits(_, el) {
    Layout.setTitle('Credits');
    el.innerHTML = '<h1 class="page-title">Credits</h1><div class="skeleton" style="height:300px" id="credits-area"></div>';

    const [balance, packages, history] = await Promise.all([
        API.get('/credits/balance'),
        API.get('/credits/packages'),
        API.get('/credits/history?limit=20'),
    ]);

    document.getElementById('credits-area').className = '';
    document.getElementById('credits-area').innerHTML = `
    <div class="card kpi-card mb-6" style="text-align:center;padding:32px;">
        <div class="kpi-label">Dein Guthaben</div>
        <div class="kpi-value" style="font-size:48px;">${balance?.balance ?? 0} Credits</div>
    </div>
    <h2 class="font-semibold mb-3">Pakete kaufen</h2>
    <div class="kpi-grid mb-6">
        ${(packages?.packages || []).map(p => `
            <div class="card" style="text-align:center;padding:24px;">
                ${p.badge_text ? `<span class="badge badge-warning mb-2">${H.esc(p.badge_text)}</span>` : ''}
                <h3>${H.esc(p.name)}</h3>
                <div style="font-size:32px;font-weight:700;margin:12px 0;">${p.credits} Credits</div>
                <div class="text-muted mb-3">${H.formatEur(p.price_eur)}</div>
                <button class="btn btn-primary btn-block buy-credits" data-id="${p.id}">Kaufen</button>
            </div>
        `).join('')}
    </div>
    <h2 class="font-semibold mb-3">Verlauf</h2>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Datum</th><th>Typ</th><th>Betrag</th><th>Beschreibung</th></tr></thead>
        <tbody>
            ${(history?.transactions || []).map(t => `
                <tr>
                    <td>${new Date(t.created_at).toLocaleDateString('de-DE')}</td>
                    <td><span class="badge ${t.type === 'credit' ? 'badge-success' : 'badge-danger'}">${t.type}</span></td>
                    <td class="font-semibold">${t.type === 'credit' ? '+' : ''}${t.amount}</td>
                    <td class="text-muted">${H.esc(t.description || '')}</td>
                </tr>
            `).join('') || '<tr><td colspan="4" class="text-muted" style="text-align:center;padding:32px;">Noch keine Transaktionen</td></tr>'}
        </tbody>
    </table></div></div>`;

    el.querySelectorAll('.buy-credits').forEach(b => {
        b.addEventListener('click', async () => {
            b.disabled = true; b.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/credits/purchase', { package_id: parseInt(b.dataset.id) });
            if (res?.checkout_url) window.location.href = res.checkout_url;
            else { b.disabled = false; b.textContent = 'Kaufen'; }
        });
    });
}

// ─── Support ────────────────────────────────────
async function PageSupport(_, el) {
    Layout.setTitle('Support');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Support</h1>
        <button class="btn btn-primary" id="new-ticket-btn">${icon('plus')} Neues Ticket</button>
    </div>
    <div id="tickets-list"><div class="skeleton" style="height:200px"></div></div>`;

    const data = await API.get('/support/tickets');
    const list = document.getElementById('tickets-list');

    if (!data?.tickets?.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Keine Tickets</h3><p>Alles in Ordnung? Erstelle ein Ticket wenn du Hilfe brauchst.</p></div>';
    } else {
        list.innerHTML = data.tickets.map(t => `
            <div class="card mb-3" style="cursor:pointer;" onclick="Router.navigate('/support/${t.id}')">
                <div class="card-body flex justify-between items-center">
                    <div>
                        <div class="font-semibold">${H.esc(t.subject)}</div>
                        <div class="text-sm text-muted">${H.ago(t.created_at)}</div>
                    </div>
                    <span class="badge ${t.status === 'resolved' ? 'badge-success' : t.status === 'open' ? 'badge-warning' : 'badge-neutral'}">${t.status}</span>
                </div>
            </div>
        `).join('');
    }

    document.getElementById('new-ticket-btn').addEventListener('click', () => {
        const subject = prompt('Betreff:');
        if (!subject) return;
        const message = prompt('Deine Nachricht:');
        if (!message) return;
        API.post('/support/tickets', { subject, message }).then(res => {
            if (res) { Toast.success('Ticket erstellt!'); Router.navigate('/support'); }
        });
    });
}

// ─── ContentFlow ────────────────────────────────
async function PageContent(_, el) {
    Layout.setTitle('ContentFlow');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Content-Kalender</h1>
        <div class="flex gap-2">
            <button class="btn btn-secondary btn-sm" id="ai-ideas-btn">🤖 KI-Ideen</button>
            <button class="btn btn-primary" id="new-content-btn">${icon('plus')} Neuer Content</button>
        </div>
    </div>
    <div class="tabs" id="content-tabs">
        <button class="tab active" data-status="">Alle</button>
        <button class="tab" data-status="idea">💡 Ideen</button>
        <button class="tab" data-status="draft">📝 Entwürfe</button>
        <button class="tab" data-status="scheduled">📅 Geplant</button>
        <button class="tab" data-status="published">✅ Veröffentlicht</button>
    </div>
    <div id="content-list"><div class="skeleton" style="height:200px"></div></div>`;

    let currentStatus = '';

    async function loadContent() {
        const data = await API.get(`/content-calendar?status=${currentStatus}`);
        const list = document.getElementById('content-list');
        if (!data?.items?.length) {
            list.innerHTML = '<div class="empty-state"><div class="icon">📅</div><h3>Kein Content</h3><p>Erstelle deinen ersten Content oder lass die KI Ideen generieren!</p></div>';
            return;
        }
        list.innerHTML = data.items.map(i => `
            <div class="card mb-3">
                <div class="card-body flex justify-between items-center">
                    <div>
                        <div class="font-semibold">${H.esc(i.title)}</div>
                        <div class="flex gap-2 mt-2">
                            <span class="badge badge-info">${i.platform}</span>
                            <span class="badge badge-neutral">${i.post_type}</span>
                            <span class="badge ${i.status === 'published' ? 'badge-success' : i.status === 'scheduled' ? 'badge-warning' : 'badge-neutral'}">${i.status}</span>
                        </div>
                    </div>
                    <div class="text-sm text-muted">${i.scheduled_at ? new Date(i.scheduled_at).toLocaleDateString('de-DE') : H.ago(i.created_at)}</div>
                </div>
            </div>
        `).join('');
    }

    document.getElementById('content-tabs').addEventListener('click', (e) => {
        if (e.target.classList.contains('tab')) {
            document.querySelectorAll('#content-tabs .tab').forEach(t => t.classList.remove('active'));
            e.target.classList.add('active');
            currentStatus = e.target.dataset.status;
            loadContent();
        }
    });

    document.getElementById('new-content-btn').addEventListener('click', () => {
        const title = prompt('Titel:');
        if (!title) return;
        API.post('/content-calendar', { title, platform: 'instagram', status: 'idea' }).then(res => {
            if (res) { Toast.success('Content erstellt!'); loadContent(); }
        });
    });

    document.getElementById('ai-ideas-btn').addEventListener('click', async () => {
        Toast.info('KI generiert Ideen...');
        const res = await API.post('/content-calendar/ai-ideas', { niche: 'Online-Business', platform: 'instagram', count: 10 });
        if (res?.ideas) { Toast.success('10 neue Ideen generiert!'); loadContent(); }
    });

    loadContent();
}

// ─── CRM ────────────────────────────────────────
async function PageCRM(_, el) {
    Layout.setTitle('SmartCRM');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Pipeline</h1>
        <button class="btn btn-primary" id="new-lead-btn">${icon('plus')} Neuer Lead</button>
    </div>
    <div id="pipeline"><div class="skeleton" style="height:400px"></div></div>`;

    const data = await API.get('/crm/pipeline');
    const pipeline = document.getElementById('pipeline');

    if (!data?.pipeline) { pipeline.innerHTML = '<div class="empty-state"><div class="icon">🎯</div><h3>Noch keine Leads</h3></div>'; return; }

    const stageNames = { new: 'Neu', contacted: 'Kontaktiert', qualified: 'Qualifiziert', proposal: 'Angebot', negotiation: 'Verhandlung', won: 'Gewonnen ✅', lost: 'Verloren ❌' };

    pipeline.innerHTML = '<div class="pipeline">' + Object.entries(data.pipeline).map(([stage, d]) => `
        <div class="pipeline-col">
            <h4>${stageNames[stage] || stage} (${d.count}) ${d.total_value > 0 ? `— ${H.formatEur(d.total_value)}` : ''}</h4>
            ${d.leads.map(l => `
                <div class="pipeline-card">
                    <div class="font-semibold text-sm">${H.esc(l.first_name || '')} ${H.esc(l.last_name || '')}</div>
                    <div class="text-sm text-muted">${H.esc(l.company || l.email || '')}</div>
                    ${l.score ? `<div class="text-sm mt-2">Score: <strong>${l.score}</strong>/100</div>` : ''}
                    ${l.value_eur > 0 ? `<div class="text-sm">${H.formatEur(l.value_eur)}</div>` : ''}
                </div>
            `).join('')}
        </div>
    `).join('') + '</div>';

    document.getElementById('new-lead-btn').addEventListener('click', () => {
        const email = prompt('Lead E-Mail:');
        if (!email) return;
        const name = prompt('Name:') || '';
        API.post('/crm/leads', { email, first_name: name, source: 'manual' }).then(res => {
            if (res) { Toast.success('Lead erstellt!'); Router.navigate('/crm'); }
        });
    });
}

// ─── Notifications ──────────────────────────────
async function PageNotifications(_, el) {
    Layout.setTitle('Benachrichtigungen');
    el.innerHTML = '<h1 class="page-title">Benachrichtigungen</h1><div id="notif-list"><div class="skeleton" style="height:200px"></div></div>';

    const data = await API.get('/notifications?limit=50');
    const list = document.getElementById('notif-list');

    if (!data?.notifications?.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">🔔</div><h3>Keine Benachrichtigungen</h3></div>';
        return;
    }

    list.innerHTML = data.notifications.map(n => `
        <div class="card mb-2" style="opacity:${n.is_read ? '.6' : '1'}">
            <div class="card-body flex justify-between items-center">
                <div>
                    <div class="font-semibold text-sm">${H.esc(n.title)}</div>
                    <div class="text-sm text-muted">${H.esc(n.body || '')}</div>
                </div>
                <div class="text-sm text-muted">${H.ago(n.created_at)}</div>
            </div>
        </div>
    `).join('');

    API.post('/notifications/read-all');
    State.unreadCount = 0;
}

// ─── Admin Dashboard ────────────────────────────
// FIX: KPI-Mapping an CustomerAdminController::dashboard() angepasst
async function PageAdmin(_, el) {
    Layout.setTitle('Admin-Panel');
    el.innerHTML = '<h1 class="page-title">Admin Dashboard</h1><div id="admin-area"><div class="skeleton" style="height:300px"></div></div>';

    const data = await API.get('/admin/dashboard');
    const area = document.getElementById('admin-area');

    area.innerHTML = `
    <div class="kpi-grid">
        <div class="card kpi-card"><div class="kpi-label">Mitglieder</div><div class="kpi-value">${data?.members?.total ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktiv (7 Tage)</div><div class="kpi-value">${data?.members?.active_7d ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Beiträge (24h)</div><div class="kpi-value">${data?.engagement?.posts_24h ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Credit-Balance</div><div class="kpi-value">${data?.credits?.balance ?? 0}</div></div>
    </div>
    <div class="grid-2 mb-4">
        <div class="card kpi-card"><div class="kpi-label">Kurse</div><div class="kpi-value">${data?.content?.courses ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Webinare</div><div class="kpi-value">${data?.content?.webinars ?? 0}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Schnellzugriff</h2>
    <div class="kpi-grid">
        <a href="/admin/settings#ai" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('robot')} <div><div class="font-semibold">KI-Agent</div><div class="text-sm text-muted">Provider, Persona, Skills</div></div></div>
        </a>
        <a href="/admin/members" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('users')} <div><div class="font-semibold">Mitglieder</div><div class="text-sm text-muted">Verwalten & Rollen</div></div></div>
        </a>
        <a href="/admin/courses" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('book')} <div><div class="font-semibold">Kurse</div><div class="text-sm text-muted">Erstellen & Bearbeiten</div></div></div>
        </a>
        <a href="/admin/settings" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('settings')} <div><div class="font-semibold">Einstellungen</div><div class="text-sm text-muted">API-Keys, Design, E-Mail</div></div></div>
        </a>
    </div>`;
}

// ─── Admin Members ──────────────────────────────
async function PageAdminMembers(_, el) {
    Layout.setTitle('Mitglieder');
    el.innerHTML = '<h1 class="page-title">Mitglieder</h1><div id="members-list"><div class="skeleton" style="height:300px"></div></div>';

    const data = await API.get('/admin/members?limit=50');
    const list = document.getElementById('members-list');

    list.innerHTML = `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>E-Mail</th><th>Level</th><th>Status</th><th>Registriert</th></tr></thead>
        <tbody>
            ${(data?.members || []).map(m => `
                <tr>
                    <td class="font-semibold">${H.esc(m.first_name || m.name || '')} ${H.esc(m.last_name || '')}</td>
                    <td>${H.esc(m.email)}</td>
                    <td><span class="badge badge-neutral">${m.access_level || 'free'}</span></td>
                    <td><span class="badge ${m.status === 'active' ? 'badge-success' : m.status === 'banned' ? 'badge-danger' : 'badge-warning'}">${m.status || 'active'}</span></td>
                    <td class="text-muted text-sm">${new Date(m.created_at).toLocaleDateString('de-DE')}</td>
                </tr>
            `).join('') || '<tr><td colspan="5" style="text-align:center;padding:32px;" class="text-muted">Keine Mitglieder</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ─── 404 ────────────────────────────────────────
function Page404(_, el) {
    (el || document.getElementById('app')).innerHTML = `
    <div class="auth-page">
        <div class="auth-card" style="text-align:center;">
            <div style="font-size:64px;margin-bottom:16px;">🔍</div>
            <h1>Seite nicht gefunden</h1>
            <p>Die angeforderte Seite existiert nicht.</p>
            <a href="/dashboard" data-link class="btn btn-primary mt-4">Zum Dashboard</a>
        </div>
    </div>`;
}

// ═══════════════════════════════════════════════════
// ROUTES
// ═══════════════════════════════════════════════════
Router.add('/login', PageLogin, { auth: false });
Router.add('/register', PageRegister, { auth: false });
Router.add('/dashboard', PageDashboard, { auth: true });
Router.add('/chat', PageChat, { auth: true });
Router.add('/feed', PageFeed, { auth: true });
Router.add('/courses', PageCourses, { auth: true });
Router.add('/credits', PageCredits, { auth: true });
Router.add('/support', PageSupport, { auth: true });
Router.add('/content', PageContent, { auth: true });
Router.add('/crm', PageCRM, { auth: true });
Router.add('/notifications', PageNotifications, { auth: true });
Router.add('/admin', PageAdmin, { auth: true, admin: true });
Router.add('/admin/members', PageAdminMembers, { auth: true, admin: true });
Router.add('/404', Page404);

// ═══════════════════════════════════════════════════
// BOOT
// ═══════════════════════════════════════════════════
(async () => {
    // Dark Mode (inline im Head wäre besser, aber hier als Fallback)
    if (State.darkMode) document.body.classList.add('dark');

    Toast.init();
    Router.init();

    const loggedIn = await Auth.init();
    const path = location.pathname;

    if (loggedIn) {
        if (path === '/' || path === '/login' || path === '/register') {
            Router.navigate('/dashboard', true);
        } else {
            Router.resolve();
        }
    } else {
        if (path !== '/login' && path !== '/register' && !path.startsWith('/booking/')) {
            Router.navigate('/login', true);
        } else {
            Router.resolve();
        }
    }

    // Unread Count Polling (alle 60s)
    if (loggedIn) {
        setInterval(async () => {
            const data = await API.get('/notifications/unread-count');
            if (data) State.unreadCount = data.unread_count || 0;
        }, 60000);
    }
})();
