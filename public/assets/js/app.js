/**
 * glulando SPA — Core Application v2.11 — + Login-Nachweis in SuperAdmin-Sidebar
 * FIX v2.11 30.05.2026:
 * - SuperAdmin Sidebar: "Login-Nachweis" direkt nach "Kunden" (Mitgliederbereich-Logins)
 * FIX v2.10 21.04.2026:
 * - SuperAdmin Sidebar: "Affiliate-Partner" direkt nach "Kunden" (ohne Wrapper, nativ)
 * FIX v2.9 07.03.2026:
 * - State.isGuest Flag für Gastmodus
 * - /guest als publicPath registriert
 * FIX v2.8 02.03.2026:
 * - Login: Credential Management API für Chrome PW-Speicherung
 * - Login: Hidden-iframe Fallback für ältere Browser
 * FIX v2.7 02.03.2026:
 * - SuperAdmin Sidebar: neue Kategorie "TUTORIAL VIDEOS"
 * - Alle Admin-Pages: initAdminTutorialBanner() Integration
 * FIX v2.6 02.03.2026:
 * - Login/Register: autocomplete-Attribute für Chrome PW-Manager
 * FIX v2.5 02.03.2026:
 * - Auth.login/register: try/catch um res.json() (verhindert Endlos-Spinner)
 * AUTH-FIX 01.03.2026:
 * - Auto-Refresh Timer (erneuert Token 1 Min vor Ablauf)
 * - Graceful Session-Expiry (Warnung statt harter Logout)
 * - Dual-Auth: Cookie (primary) + localStorage (fallback)
 * - Route-Absicherung: superadmin-Flag korrekt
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
    refreshTimer: null,
    tokenExpiresAt: null,
    isGuest: false,
};

// ═══════════════════════════════════════════════════
// MOBILE DETECTION
// ═══════════════════════════════════════════════════
const isMobile = () => window.innerWidth <= 768;

// ═══════════════════════════════════════════════════
// API CLIENT
// ═══════════════════════════════════════════════════
const API = {
    base: window.__GLULANDO__?.apiBase || '/api/v1',
    _refreshing: null,
    lastError: '',

    async request(method, path, body = null) {
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (State.token) headers['Authorization'] = `Bearer ${State.token}`;
        const opts = { method, headers, credentials: 'include' };
        if (body && method !== 'GET') opts.body = JSON.stringify(body);
        try {
            const res = await fetch(this.base + path, opts);
            // Eine Proxy-Fehlerseite (502/504) ist kein JSON. Ohne diese
            // Pruefung hiess es nur "Netzwerkfehler" statt Zeitueberschreitung.
            let data;
            try { data = await res.json(); } catch (_) {
                data = { message: res.status >= 500 ? `Der Server hat nicht rechtzeitig geantwortet (HTTP ${res.status}). Bitte erneut versuchen.` : 'Fehler aufgetreten' };
            }
            if (res.status === 401 && State.token) {
                const refreshed = await this.refreshToken();
                if (refreshed) return this.request(method, path, body);
                Auth.handleSessionExpired();
                return null;
            }
            if (!res.ok) { this.lastError = data.message || 'Fehler aufgetreten'; Toast.error(this.lastError); return null; }
            return data.data || data;
        } catch (e) { this.lastError = 'Netzwerkfehler — keine Verbindung zum Server.'; Toast.error('Netzwerkfehler'); return null; }
    },

    get(path) { return this.request('GET', path); },
    post(path, body) { return this.request('POST', path, body); },
    patch(path, body) { return this.request('PATCH', path, body); },
    del(path) { return this.request('DELETE', path); },

    async refreshToken() {
        if (this._refreshing) return this._refreshing;
        this._refreshing = (async () => {
            try {
                const res = await fetch(this.base + '/auth/refresh', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    credentials: 'include',
                    body: JSON.stringify({
                        refresh_token: localStorage.getItem('gl_refresh'),
                    }),
                });
                if (!res.ok) return false;
                const data = await res.json();
                State.token = data.data.access_token;
                localStorage.setItem('gl_token', State.token);
                if (data.data.refresh_token) {
                    localStorage.setItem('gl_refresh', data.data.refresh_token);
                }
                Auth.scheduleRefresh();
                return true;
            } catch {
                return false;
            } finally {
                this._refreshing = null;
            }
        })();
        return this._refreshing;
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
        if (isMobile()) Layout.closeSidebar();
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

        if (matched.superadmin && State.user?.role !== 'superadmin') {
            Toast.error('Zugriff nur fuer SuperAdmin');
            return Router.navigate(this.homeForRole(), true);
        }
        if (matched.admin && State.user?.role !== 'admin' && State.user?.role !== 'superadmin') {
            return Router.navigate(this.homeForRole(), true);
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

    homeForRole() {
        if (State.user?.role === 'superadmin') return '/superadmin';
        if (State.user?.role === 'admin') return '/admin';
        return '/dashboard';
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
// AUTH (v2.5 — try/catch fix)
// ═══════════════════════════════════════════════════
const Auth = {
    async init() {
        State.token = localStorage.getItem('gl_token');
        if (!State.token) return false;
        const data = await API.get('/users/me');
        if (!data) { this.clearState(); return false; }
        State.user = data.user || data;
        State.webapp = data.webapp || null;
        State.features = data.features || {};
        this.scheduleRefresh();
        return true;
    },

    async login(email, password, rememberMe = false) {
        try {
            const res = await fetch(API.base + '/auth/login', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ email, password, remember_me: rememberMe }),
            });
            const data = await res.json();
            if (!res.ok) { Toast.error(data.message || 'Login fehlgeschlagen'); return false; }
            State.token = data.data.access_token;
            State.user = data.data.user;
            localStorage.setItem('gl_token', State.token);
            if (data.data.refresh_token) {
                localStorage.setItem('gl_refresh', data.data.refresh_token);
            }
            this.scheduleRefresh();
            try {
                if (window.PasswordCredential) {
                    const cred = new PasswordCredential({ id: email, password: password });
                    await navigator.credentials.store(cred);
                }
            } catch (credErr) {
                console.log('Credential store skipped:', credErr);
            }
            return true;
        } catch (e) {
            console.error('Login error:', e);
            Toast.error('Serverfehler — bitte versuche es erneut');
            return false;
        }
    },

    async register(formData) {
        try {
            const payload = { ...formData };
            if (payload.first_name && !payload.name) {
                payload.name = (payload.first_name + ' ' + (payload.last_name || '')).trim();
            }
            const res = await fetch(API.base + '/auth/register', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (!res.ok) { Toast.error(data.message || 'Registrierung fehlgeschlagen'); return false; }
            State.token = data.data.access_token;
            State.user = data.data.user;
            localStorage.setItem('gl_token', State.token);
            if (data.data.refresh_token) {
                localStorage.setItem('gl_refresh', data.data.refresh_token);
            }
            this.scheduleRefresh();
            try {
                if (window.PasswordCredential) {
                    const cred = new PasswordCredential({ id: payload.email, password: payload.password });
                    await navigator.credentials.store(cred);
                }
            } catch (credErr) {
                console.log('Credential store skipped:', credErr);
            }
            return true;
        } catch (e) {
            console.error('Register error:', e);
            Toast.error('Serverfehler — bitte versuche es erneut');
            return false;
        }
    },

    logout() {
        this.clearTimer();
        fetch(API.base + '/auth/logout', {
            method: 'POST', credentials: 'include',
        }).catch(() => {});
        this.clearState();
        if (navigator.credentials && navigator.credentials.preventSilentAccess) {
            navigator.credentials.preventSilentAccess();
        }
        Router.navigate('/login', true);
    },

    handleSessionExpired() {
        this.clearTimer();
        this.clearState();
        Toast.error('Deine Sitzung ist abgelaufen. Bitte melde dich erneut an.');
        Router.navigate('/login', true);
    },

    scheduleRefresh() {
        this.clearTimer();
        const refreshIn = 840 * 1000;
        State.refreshTimer = setTimeout(async () => {
            const ok = await API.refreshToken();
            if (!ok) {
                this.handleSessionExpired();
            }
        }, refreshIn);
    },

    clearTimer() {
        if (State.refreshTimer) {
            clearTimeout(State.refreshTimer);
            State.refreshTimer = null;
        }
    },

    clearState() {
        State.token = null;
        State.user = null;
        State.tokenExpiresAt = null;
        State.isGuest = false;
        localStorage.removeItem('gl_token');
        localStorage.removeItem('gl_refresh');
        localStorage.removeItem('gl_guest');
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
    esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; },
    ago(date) {
        if (!date) return '-';
        const s = Math.floor((Date.now() - new Date(date)) / 1000);
        if (s < 60) return 'gerade eben';
        if (s < 3600) return Math.floor(s / 60) + ' Min.';
        if (s < 86400) return Math.floor(s / 3600) + ' Std.';
        if (s < 604800) return Math.floor(s / 86400) + ' Tage';
        return new Date(date).toLocaleDateString('de-DE');
    },
    userName(user) {
        if (!user) return '';
        if (user.first_name) return user.first_name;
        if (user.name) return user.name.split(' ')[0];
        if (user.email) return user.email.split('@')[0];
        return '';
    },
    fullName(user) {
        if (!user) return '';
        if (user.first_name) return (user.first_name + ' ' + (user.last_name || '')).trim();
        return user.name || user.email || '';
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
// SVG ICONS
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
    headset: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 18v-6a9 9 0 0118 0v6"/><path d="M21 19a2 2 0 01-2 2h-1a2 2 0 01-2-2v-3a2 2 0 012-2h3zM3 19a2 2 0 002 2h1a2 2 0 002-2v-3a2 2 0 00-2-2H3z"/></svg>',
    calendar: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
    chart: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
    target: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>',
    logout: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
    menu: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>',
    close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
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
    list: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>',
    link: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/></svg>',
    eye: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
    eyeOff: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>',
    share: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>',
    shield: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>',
    plug: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/><path d="M8 12h8M12 8v8"/></svg>',
};
const icon = (name, cls = '') => `<span class="icon ${cls}">${Icons[name] || ''}</span>`;

// ═══════════════════════════════════════════════════
// PASSWORD TOGGLE HELPER
// ═══════════════════════════════════════════════════
function setupPasswordToggle(inputId, toggleId) {
    const toggle = document.getElementById(toggleId);
    const input = document.getElementById(inputId);
    if (!toggle || !input) return;
    toggle.addEventListener('click', () => {
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        toggle.innerHTML = isPassword ? icon('eyeOff') : icon('eye');
        toggle.title = isPassword ? 'Passwort verbergen' : 'Passwort anzeigen';
    });
}

// ═══════════════════════════════════════════════════
// LAYOUT
// ═══════════════════════════════════════════════════
const Layout = {
    shell() {
        const u = State.user;
        const role = u?.role || 'member';
        const isSuperAdmin = role === 'superadmin';
        const isAdmin = role === 'admin' || isSuperAdmin;
        const cur = Router.current || '';
        const nav = (href, ico, label) => {
            const active = cur === href || (href.length > 1 && cur.startsWith(href) && !Object.keys(Router.routes).some(r => r !== href && r.startsWith(href) && cur.startsWith(r)));
            return `<a href="${href}" data-link class="${active ? 'active' : ''}">${icon(ico)} ${label}</a>`;
        };

        let sidebarNav = '';

        if (isSuperAdmin) {
            sidebarNav = `
                <div class="sidebar-section"><span>${icon('zap')} PLATTFORM</span></div>
                ${nav('/superadmin','chart','Dashboard')}
                ${nav('/superadmin/tenants','users','Kunden')}
                ${nav('/superadmin/member-logins','eye','Login-Nachweis')}
                ${nav('/superadmin/partners','share','Affiliate-Partner')}
                ${nav('/superadmin/contracts','file','Vertraege')}
                ${nav('/superadmin/revenue','dollar','Revenue')}
                ${nav('/superadmin/credits','credit','Credits')}

                <div class="sidebar-section"><span>${icon('headset')} SUPPORT</span></div>
                ${nav('/superadmin/support','headset','Support-Center')}

                <div class="sidebar-section"><span>${icon('plug')} API & KOSTEN</span></div>
                ${nav('/admin/credits','credit','Marge-Kalkulator')}
                ${nav('/admin/integrations','plug','Integrationen')}
                ${nav('/superadmin/providers','plug','Provider-Katalog')}

                <div class="sidebar-section"><span>${icon('video')} TUTORIAL VIDEOS</span></div>
                ${nav('/superadmin/tutorial-videos','video','Admin-Tutorials')}

                <div class="sidebar-section"><span>${icon('settings')} SYSTEM</span></div>
                ${nav('/superadmin/settings','settings','Einstellungen')}
                ${nav('/superadmin/audit','list','Audit-Log')}
            `;
        } else if (isAdmin) {
            sidebarNav = `
                <div class="sidebar-section"><span>${icon('admin')} ADMIN</span></div>
                ${nav('/admin','chart','Dashboard')}
                ${nav('/admin/members','users','Mitglieder')}
                ${nav('/admin/courses','book','Kurse')}
                ${nav('/admin/webinars','video','Webinare')}
                ${nav('/admin/vsls','video','VSLs')}
                ${nav('/admin/analytics','chart','Analytics')}
                ${nav('/admin/support','support','Support')}
                ${nav('/admin/domains','globe','Domains')}
                ${nav('/admin/legal','shield','Legal/DSGVO')}
                ${nav('/admin/booking','calendar','Booking')}
                ${nav('/admin/settings','settings','Einstellungen')}
                <div class="sidebar-section"><span>${icon('home')} COMMUNITY</span></div>
                ${nav('/dashboard','home','Dashboard')}
                ${nav('/chat','chat','KI-Coach')}
                ${nav('/feed','users','Community')}
                ${nav('/courses','book','Kurse')}
                ${nav('/credits','credit','Credits')}
                ${nav('/support','support','Support')}
            `;
        } else {
            sidebarNav = `
                ${nav('/dashboard','home','Dashboard')}
                ${nav('/chat','chat','KI-Coach')}
                ${nav('/feed','users','Community')}
                ${nav('/courses','book','Kurse')}
                ${nav('/webinars','video','Webinare')}
                ${nav('/content','calendar','ContentFlow')}
                ${nav('/crm','target','SmartCRM')}
                ${nav('/affiliate','share','Affiliate')}
                ${nav('/booking','calendar','Booking')}
                ${nav('/credits','credit','Credits')}
                ${nav('/support','support','Support')}
            `;
        }

        return `
        <div class="layout">
            <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
            <nav class="sidebar ${State.sidebarOpen ? 'open' : ''}" id="sidebar">
                <button class="sidebar-close" id="sidebar-close" aria-label="Menue schliessen">${icon('close')}</button>
                <div class="sidebar-logo"><span>glu</span>lando</div>
                <div class="sidebar-nav">${sidebarNav}</div>
                <div class="sidebar-footer">
                    <a href="/profile" data-link style="text-decoration:none;color:inherit;">
                        <div class="flex items-center gap-3">
                            <div class="avatar" style="width:32px;height:32px;font-size:13px;">${H.initials(u)}</div>
                            <div class="truncate" style="flex:1;">
                                <div class="text-sm font-semibold" style="color:#fff;">${H.esc(H.fullName(u))}</div>
                                <div class="text-sm" style="color:#64748B;">${H.esc(u?.email || '')}</div>
                            </div>
                        </div>
                    </a>
                    <span class="badge badge-${isSuperAdmin ? 'warning' : isAdmin ? 'info' : 'neutral'}" style="margin-top:8px;font-size:11px;">${State.isGuest ? '👀 Gast' : role}</span>
                </div>
            </nav>
            <div class="main-content">
                <header class="topbar">
                    <div class="topbar-left">
                        <button class="menu-toggle btn-icon" id="menu-toggle" aria-label="Menue oeffnen">${icon('menu')}</button>
                        <h2 id="page-title"></h2>
                    </div>
                    <div class="topbar-right">
                        <div class="dark-toggle" id="dark-toggle" title="Dark Mode" role="switch" aria-label="Dark Mode umschalten"></div>
                        <button class="btn btn-ghost btn-sm" id="logout-btn">${icon('logout')} <span>${State.isGuest ? 'Registrieren' : 'Logout'}</span></button>
                    </div>
                </header>
                <div class="page-content" id="page-content"></div>
            </div>
        </div>`;
    },

    openSidebar() { State.sidebarOpen = true; const sidebar = document.getElementById('sidebar'); const backdrop = document.getElementById('sidebar-backdrop'); sidebar?.classList.add('open'); if (backdrop) { backdrop.style.display = 'block'; requestAnimationFrame(() => backdrop.classList.add('visible')); } document.body.style.overflow = 'hidden'; },
    closeSidebar() { State.sidebarOpen = false; const sidebar = document.getElementById('sidebar'); const backdrop = document.getElementById('sidebar-backdrop'); sidebar?.classList.remove('open'); backdrop?.classList.remove('visible'); setTimeout(() => { if (backdrop) backdrop.style.display = 'none'; }, 300); document.body.style.overflow = ''; },
    toggleSidebar() { if (State.sidebarOpen) this.closeSidebar(); else this.openSidebar(); },

    bindEvents() {
        document.getElementById('menu-toggle')?.addEventListener('click', () => this.toggleSidebar());
        document.getElementById('sidebar-close')?.addEventListener('click', () => this.closeSidebar());
        document.getElementById('sidebar-backdrop')?.addEventListener('click', () => this.closeSidebar());
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && State.sidebarOpen) this.closeSidebar(); });
        document.getElementById('dark-toggle')?.addEventListener('click', () => { State.darkMode = !State.darkMode; document.body.classList.toggle('dark', State.darkMode); document.documentElement.classList.toggle('dark', State.darkMode); localStorage.setItem('gl_dark', State.darkMode ? '1' : '0'); });
        const logoutBtn = document.getElementById('logout-btn');
        if (logoutBtn) {
            if (State.isGuest) {
                logoutBtn.addEventListener('click', () => {
                    Auth.clearState();
                    Router.navigate('/register', true);
                });
            } else {
                logoutBtn.addEventListener('click', () => Auth.logout());
            }
        }
        let touchStartX = 0, touchStartY = 0, swiping = false;
        document.addEventListener('touchstart', (e) => { if (!isMobile()) return; touchStartX = e.touches[0].clientX; touchStartY = e.touches[0].clientY; swiping = touchStartX < 20 && !State.sidebarOpen; }, { passive: true });
        document.addEventListener('touchmove', (e) => { if (!swiping) return; const dx = e.touches[0].clientX - touchStartX; const dy = Math.abs(e.touches[0].clientY - touchStartY); if (dx > 50 && dy < 30) { this.openSidebar(); swiping = false; } }, { passive: true });
        document.addEventListener('touchend', () => { swiping = false; }, { passive: true });
        window.addEventListener('resize', () => { if (!isMobile() && State.sidebarOpen) this.closeSidebar(); });
    },

    setTitle(t) { const el = document.getElementById('page-title'); if (el) el.textContent = t; },
};

// ═══════════════════════════════════════════════════
// PAGES — AUTH (v2.8 — Chrome PW-Manager Credential API)
// ═══════════════════════════════════════════════════
async function PageLogin(_, el) { el.innerHTML = `<div class="auth-page"><div class="auth-card"><div class="logo"><span>glu</span>lando</div><h1>Willkommen zurueck</h1><p>Melde dich an, um fortzufahren</p><form id="login-form" action="/login" method="post"><div class="form-group"><label class="form-label" for="login-email">E-Mail</label><input class="form-input" type="email" name="email" id="login-email" required placeholder="deine@email.de" autofocus autocomplete="username"></div><div class="form-group"><label class="form-label" for="login-password">Passwort</label><div style="position:relative;"><input class="form-input" type="password" name="password" id="login-password" required placeholder="Dein Passwort" style="padding-right:44px;" autocomplete="current-password"><button type="button" id="toggle-login-pw" title="Passwort anzeigen" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;display:flex;align-items:center;">${icon('eye')}</button></div></div><div class="flex justify-between items-center" style="margin:-4px 0 16px;"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;color:var(--text-secondary);"><input type="checkbox" name="remember_me" id="login-remember" style="width:16px;height:16px;accent-color:#1E40AF;">Angemeldet bleiben</label><a href="/forgot-password" data-link style="font-size:14px;">Passwort vergessen?</a></div><button class="btn btn-primary btn-block btn-lg" type="submit">Anmelden</button></form><div class="auth-divider">oder</div><p style="text-align:center;margin-bottom:8px;"><a href="/register" data-link>Noch kein Konto? Registrieren</a></p><p style="text-align:center;"><a href="/guest" data-link style="color:var(--text-secondary);font-size:14px;">👀 Erstmal nur umschauen</a></p></div></div>`; setupPasswordToggle('login-password', 'toggle-login-pw'); document.getElementById('login-form').addEventListener('submit', async (e) => { e.preventDefault(); const fd = new FormData(e.target); const email = fd.get('email'); const password = fd.get('password'); const rememberMe = document.getElementById('login-remember').checked; const btn = e.target.querySelector('button[type=submit]'); btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird angemeldet...'; const ok = await Auth.login(email, password, rememberMe); if (ok) { Toast.success('Willkommen!'); Router.navigate(Router.homeForRole()); } else { btn.disabled = false; btn.textContent = 'Anmelden'; } }); }
async function PageRegister(_, el) { el.innerHTML = `<div class="auth-page"><div class="auth-card"><div class="logo"><span>glu</span>lando</div><h1>Konto erstellen</h1><form id="register-form" action="/register" method="post"><div class="form-row"><div class="form-group"><label class="form-label" for="reg-first">Vorname</label><input class="form-input" name="first_name" id="reg-first" required placeholder="Max" autocomplete="given-name"></div><div class="form-group"><label class="form-label" for="reg-last">Nachname</label><input class="form-input" name="last_name" id="reg-last" required placeholder="Mustermann" autocomplete="family-name"></div></div><div class="form-group"><label class="form-label" for="reg-email">E-Mail</label><input class="form-input" type="email" name="email" id="reg-email" required placeholder="deine@email.de" autocomplete="email"></div><div class="form-group"><label class="form-label" for="register-password">Passwort</label><div style="position:relative;"><input class="form-input" type="password" name="password" id="register-password" required minlength="8" placeholder="Mind. 8 Zeichen" style="padding-right:44px;" autocomplete="new-password"><button type="button" id="toggle-register-pw" title="Passwort anzeigen" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;display:flex;align-items:center;">${icon('eye')}</button></div></div><button class="btn btn-primary btn-block btn-lg" type="submit">Registrieren</button></form><p style="text-align:center;margin-top:16px;"><a href="/login" data-link>Bereits ein Konto? Anmelden</a></p></div></div>`; setupPasswordToggle('register-password', 'toggle-register-pw'); document.getElementById('register-form').addEventListener('submit', async (e) => { e.preventDefault(); const fd = new FormData(e.target); const btn = e.target.querySelector('button[type=submit]'); btn.disabled = true; const ok = await Auth.register(Object.fromEntries(fd)); if (ok) { Toast.success('Konto erstellt!'); Router.navigate(Router.homeForRole()); } else { btn.disabled = false; btn.textContent = 'Registrieren'; } }); }
async function PageForgotPassword(_, el) { el.innerHTML = `<div class="auth-page"><div class="auth-card"><div class="logo"><span>glu</span>lando</div><h1>Passwort vergessen?</h1><p style="margin-bottom:24px;">Kein Problem. Gib deine E-Mail-Adresse ein und wir senden dir einen Link zum Zuruecksetzen.</p><form id="forgot-form"><div class="form-group"><label class="form-label">E-Mail</label><input class="form-input" type="email" name="email" id="forgot-email" required placeholder="deine@email.de" autofocus autocomplete="username"></div><button class="btn btn-primary btn-block btn-lg" type="submit">Link senden</button></form><div id="forgot-success" class="hidden" style="text-align:center;padding:24px 0;"><div style="font-size:48px;margin-bottom:16px;">📧</div><h2 style="font-size:20px;margin-bottom:8px;">E-Mail gesendet!</h2><p class="text-muted">Falls ein Konto mit dieser E-Mail existiert, erhaeltst du in Kuerze einen Link zum Zuruecksetzen.</p><p class="text-sm text-muted" style="margin-top:12px;">Nicht erhalten? Pruefe deinen Spam-Ordner oder <a href="#" id="retry-forgot" style="color:var(--primary);">versuche es erneut</a>.</p></div><p style="text-align:center;margin-top:16px;"><a href="/login" data-link>Zurueck zum Login</a></p></div></div>`; const form = document.getElementById('forgot-form'); const success = document.getElementById('forgot-success'); form.addEventListener('submit', async (e) => { e.preventDefault(); const btn = form.querySelector('button[type=submit]'); const email = document.getElementById('forgot-email').value.trim(); if (!email) return; btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird gesendet...'; try { const res = await fetch(API.base + '/auth/forgot-password', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email }) }); const data = await res.json(); if (res.status === 429) { Toast.error(data.message || 'Zu viele Anfragen.'); btn.disabled = false; btn.textContent = 'Link senden'; return; } } catch (e) {} form.classList.add('hidden'); success.classList.remove('hidden'); }); document.getElementById('retry-forgot')?.addEventListener('click', (e) => { e.preventDefault(); form.classList.remove('hidden'); success.classList.add('hidden'); form.querySelector('button[type=submit]').disabled = false; form.querySelector('button[type=submit]').textContent = 'Link senden'; }); }
async function PageResetPassword(_, el) { const params = new URLSearchParams(location.search); const token = params.get('token'); const email = params.get('email'); if (!token || !email) { el.innerHTML = `<div class="auth-page"><div class="auth-card" style="text-align:center;"><div style="font-size:48px;margin-bottom:16px;">⚠️</div><h1>Ungueltiger Link</h1><p class="text-muted">Dieser Link ist ungueltig oder abgelaufen.</p><a href="/forgot-password" data-link class="btn btn-primary mt-4">Neuen Link anfordern</a></div></div>`; return; } el.innerHTML = `<div class="auth-page"><div class="auth-card"><div class="logo"><span>glu</span>lando</div><h1>Neues Passwort waehlen</h1><p style="margin-bottom:24px;">Gib dein neues Passwort fuer <strong>${H.esc(email)}</strong> ein.</p><form id="reset-form"><div class="form-group"><label class="form-label">Neues Passwort</label><div style="position:relative;"><input class="form-input" type="password" id="reset-pw" name="password" required minlength="8" placeholder="Mind. 8 Zeichen" style="padding-right:44px;" autocomplete="new-password"><button type="button" id="toggle-reset-pw" title="Passwort anzeigen" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;display:flex;align-items:center;">${icon('eye')}</button></div></div><div class="form-group"><label class="form-label">Passwort bestaetigen</label><div style="position:relative;"><input class="form-input" type="password" id="reset-pw2" name="password_confirmation" required minlength="8" placeholder="Nochmal eingeben" style="padding-right:44px;" autocomplete="new-password"><button type="button" id="toggle-reset-pw2" title="Passwort anzeigen" style="position:absolute;right:8px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;display:flex;align-items:center;">${icon('eye')}</button></div></div><button class="btn btn-primary btn-block btn-lg" type="submit">Passwort speichern</button></form><div id="reset-success" class="hidden" style="text-align:center;padding:24px 0;"><div style="font-size:48px;margin-bottom:16px;">✅</div><h2 style="font-size:20px;margin-bottom:8px;">Passwort geaendert!</h2><p class="text-muted">Dein Passwort wurde erfolgreich zurueckgesetzt.</p><a href="/login" data-link class="btn btn-primary btn-block mt-4">Jetzt anmelden</a></div></div></div>`; setupPasswordToggle('reset-pw', 'toggle-reset-pw'); setupPasswordToggle('reset-pw2', 'toggle-reset-pw2'); document.getElementById('reset-form').addEventListener('submit', async (e) => { e.preventDefault(); const pw = document.getElementById('reset-pw').value; const pw2 = document.getElementById('reset-pw2').value; const btn = e.target.querySelector('button[type=submit]'); if (pw !== pw2) { Toast.error('Passwoerter stimmen nicht ueberein'); return; } if (pw.length < 8) { Toast.error('Passwort muss mindestens 8 Zeichen lang sein'); return; } btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird gespeichert...'; try { const res = await fetch(API.base + '/auth/reset-password', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ token, email, password: pw, password_confirmation: pw2 }) }); const data = await res.json(); if (!res.ok) { Toast.error(data.message || 'Fehler'); btn.disabled = false; btn.textContent = 'Passwort speichern'; return; } document.getElementById('reset-form').classList.add('hidden'); document.getElementById('reset-success').classList.remove('hidden'); } catch (err) { Toast.error('Netzwerkfehler'); btn.disabled = false; btn.textContent = 'Passwort speichern'; } }); }

// ═══════════════════════════════════════════════════
// PAGES — MEMBER (komprimiert)
// ═══════════════════════════════════════════════════
async function PageDashboard(_, el) { Layout.setTitle('Dashboard'); el.innerHTML = '<div class="kpi-grid">' + Array(4).fill('<div class="card kpi-card skeleton" style="height:100px"></div>').join('') + '</div>'; const [stats, credits] = await Promise.all([API.get('/webapp/stats'), API.get('/credits/balance')]); el.innerHTML = `<h1 class="page-title">Willkommen, ${H.esc(H.userName(State.user))}! 👋</h1><div class="kpi-grid"><div class="card kpi-card"><div class="kpi-label">Credits</div><div class="kpi-value">${credits?.balance ?? 0}</div></div><div class="card kpi-card"><div class="kpi-label">Mitglieder</div><div class="kpi-value">${stats?.members_count ?? 0}</div></div><div class="card kpi-card"><div class="kpi-label">Beitraege</div><div class="kpi-value">${stats?.posts_count ?? 0}</div></div><div class="card kpi-card"><div class="kpi-label">Ungelesen</div><div class="kpi-value">${State.unreadCount}</div></div></div><div class="grid-2"><div class="card"><div class="card-header"><h3>Schnellstart</h3></div><div class="card-body flex flex-col gap-3"><a href="/chat" data-link class="btn btn-primary btn-block">${icon('chat')} KI-Coach starten</a><a href="/feed" data-link class="btn btn-secondary btn-block">${icon('users')} Community Feed</a><a href="/courses" data-link class="btn btn-secondary btn-block">${icon('book')} Kurse entdecken</a></div></div><div class="card"><div class="card-header"><h3>Letzte Aktivitaet</h3></div><div class="card-body"><p class="text-muted text-sm">Starte deinen ersten Chat mit dem KI-Coach, um personalisierte Empfehlungen zu erhalten.</p></div></div></div>`; }
async function PageChat(_, el) { Layout.setTitle('KI-Coach'); el.innerHTML = `<div class="chat-container"><div class="chat-messages" id="chat-messages"><div class="chat-bubble ai"><div class="agent-name">🤖 KI-Coach</div>Hallo! Ich bin dein persoenlicher Business-Coach. Wie kann ich dir helfen?</div></div><div class="chat-typing hidden" id="chat-typing">KI-Coach schreibt...</div><div class="chat-input-bar"><input class="form-input" id="chat-input" placeholder="Nachricht eingeben..." autocomplete="off"><button class="btn btn-primary" id="chat-send">${icon('send')}</button></div></div>`; const history = await API.get('/chat/history'); if (history?.messages?.length) { const msgs = document.getElementById('chat-messages'); msgs.innerHTML = ''; history.messages.forEach(m => { msgs.innerHTML += `<div class="chat-bubble ${m.role === 'user' ? 'user' : 'ai'}">${m.role !== 'user' ? '<div class="agent-name">🤖 ' + H.esc(m.agent_type || 'KI-Coach') + '</div>' : ''}${H.esc(m.content)}</div>`; }); msgs.scrollTop = msgs.scrollHeight; } const sendMsg = async () => { const input = document.getElementById('chat-input'); const msg = input.value.trim(); if (!msg) return; input.value = ''; const msgs = document.getElementById('chat-messages'); msgs.innerHTML += `<div class="chat-bubble user">${H.esc(msg)}</div>`; msgs.scrollTop = msgs.scrollHeight; document.getElementById('chat-typing').classList.remove('hidden'); const res = await API.post('/chat/message', { message: msg, agent_type: 'coach' }); document.getElementById('chat-typing').classList.add('hidden'); if (res?.response) { msgs.innerHTML += `<div class="chat-bubble ai"><div class="agent-name">🤖 KI-Coach</div>${H.esc(res.response)}</div>`; msgs.scrollTop = msgs.scrollHeight; } }; document.getElementById('chat-send').addEventListener('click', sendMsg); document.getElementById('chat-input').addEventListener('keydown', (e) => { if (e.key === 'Enter') sendMsg(); }); }
async function PageFeed(_, el) { Layout.setTitle('Community'); el.innerHTML = `<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">Community Feed</h1><button class="btn btn-primary" id="new-post-btn">${icon('plus')} Neuer Beitrag</button></div><div id="post-form" class="card mb-4 hidden"><div class="card-body"><textarea class="form-textarea" id="post-content" placeholder="Was beschaeftigt dich gerade?"></textarea><div class="flex justify-between items-center mt-4"><span class="text-sm text-muted">Teile deine Gedanken</span><button class="btn btn-primary btn-sm" id="submit-post">Posten</button></div></div></div><div id="feed-list"><div class="card"><div class="card-body skeleton" style="height:120px"></div></div></div>`; document.getElementById('new-post-btn').addEventListener('click', () => { document.getElementById('post-form').classList.toggle('hidden'); }); document.getElementById('submit-post').addEventListener('click', async () => { const content = document.getElementById('post-content').value.trim(); if (!content) return; const res = await API.post('/posts', { content }); if (res) { Toast.success('Gepostet!'); loadFeed(); } document.getElementById('post-content').value = ''; document.getElementById('post-form').classList.add('hidden'); }); async function loadFeed() { const data = await API.get('/feed?page=1&limit=20'); const list = document.getElementById('feed-list'); if (!data?.posts?.length) { list.innerHTML = '<div class="empty-state"><div class="icon">📝</div><h3>Noch keine Beitraege</h3></div>'; return; } list.innerHTML = data.posts.map(p => `<div class="card feed-post"><div class="card-body"><div class="post-header"><div class="avatar">${H.initials(p)}</div><div><div class="font-semibold">${H.esc(H.fullName(p))}</div><div class="post-meta">${H.ago(p.created_at)}</div></div></div><div class="post-content">${H.esc(p.content)}</div><div class="post-actions"><button class="btn btn-ghost btn-sm like-btn" data-id="${p.id}">${icon('heart')} ${p.likes_count || 0}</button><button class="btn btn-ghost btn-sm">${icon('comment')} ${p.comments_count || 0}</button></div></div></div>`).join(''); list.querySelectorAll('.like-btn').forEach(b => { b.addEventListener('click', async () => { await API.post(`/posts/${b.dataset.id}/like`); loadFeed(); }); }); } loadFeed(); }
async function PageCourses(_, el) { Layout.setTitle('Kurse'); const data = await API.get('/courses'); el.innerHTML = '<h1 class="page-title">Videokurse</h1>'; if (!data?.courses?.length) { el.innerHTML += '<div class="empty-state"><div class="icon">📚</div><h3>Noch keine Kurse</h3></div>'; return; } el.innerHTML += '<div class="kpi-grid">' + data.courses.map(c => `<div class="card" style="cursor:pointer;" onclick="Router.navigate('/courses/${c.id}')"><div class="card-body"><h3>${H.esc(c.title)}</h3><p class="text-sm text-muted mb-3">${H.truncate(c.description, 120)}</p><div class="flex gap-2"><span class="badge badge-info">${c.video_count || 0} Videos</span>${c.access_level === 'premium' ? '<span class="badge badge-warning">Premium</span>' : '<span class="badge badge-success">Frei</span>'}</div></div></div>`).join('') + '</div>'; }
async function PageCredits(_, el) { Layout.setTitle('Credits'); el.innerHTML = '<h1 class="page-title">Credits</h1><div class="skeleton" id="credits-area" style="height:300px"></div>'; const [balance, packages, history] = await Promise.all([API.get('/credits/balance'), API.get('/credits/packages'), API.get('/credits/history?limit=20')]); document.getElementById('credits-area').outerHTML = `<div id="credits-area"><div class="card kpi-card mb-6" style="text-align:center;padding:32px;"><div class="kpi-label">Dein Guthaben</div><div class="kpi-value" style="font-size:48px;">${balance?.balance ?? 0} Credits</div></div><h2 class="font-semibold mb-3">Pakete</h2><div class="kpi-grid mb-6">${(packages?.packages || []).map(p => `<div class="card" style="text-align:center;padding:24px;">${p.badge_text ? `<span class="badge badge-warning mb-2">${H.esc(p.badge_text)}</span>` : ''}<h3>${H.esc(p.name)}</h3><div style="font-size:32px;font-weight:700;margin:12px 0;">${p.credits}</div><div class="text-muted mb-3">${H.formatEur(p.price_eur)}</div><button class="btn btn-primary btn-block buy-credits" data-id="${p.id}">Kaufen</button></div>`).join('')}</div></div>`; el.querySelectorAll('.buy-credits').forEach(b => { b.addEventListener('click', async () => { b.disabled = true; const res = await API.post('/credits/purchase', { package_id: parseInt(b.dataset.id) }); if (res?.checkout_url) window.location.href = res.checkout_url; else { b.disabled = false; b.textContent = 'Kaufen'; } }); }); }
async function PageSupport(_, el) { Layout.setTitle('Support'); el.innerHTML = `<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">Support</h1><button class="btn btn-primary" id="new-ticket-btn">${icon('plus')} Neues Ticket</button></div><div id="tickets-list"><div class="skeleton" style="height:200px"></div></div>`; const data = await API.get('/support/tickets'); const list = document.getElementById('tickets-list'); if (!data?.tickets?.length) { list.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Keine Tickets</h3></div>'; } else { list.innerHTML = data.tickets.map(t => `<div class="card mb-3" style="cursor:pointer;" onclick="Router.navigate('/support/${t.id}')"><div class="card-body flex justify-between items-center"><div style="min-width:0;flex:1;"><div class="font-semibold truncate">${H.esc(t.subject)}</div><div class="text-sm text-muted">${H.ago(t.created_at)}</div></div><span class="badge ${t.status === 'resolved' ? 'badge-success' : t.status === 'open' ? 'badge-warning' : 'badge-neutral'}">${t.status}</span></div></div>`).join(''); } document.getElementById('new-ticket-btn').addEventListener('click', () => { const subject = prompt('Betreff:'); if (!subject) return; const message = prompt('Nachricht:'); if (!message) return; API.post('/support/tickets', { subject, message }).then(res => { if (res) { Toast.success('Ticket erstellt!'); Router.navigate('/support'); } }); }); }
async function PageContent(_, el) { Layout.setTitle('ContentFlow'); el.innerHTML = `<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">Content-Kalender</h1><div class="flex gap-2"><button class="btn btn-secondary btn-sm" id="ai-ideas-btn">🤖 KI-Ideen</button><button class="btn btn-primary btn-sm" id="new-content-btn">${icon('plus')} Neu</button></div></div><div id="content-list"><div class="skeleton" style="height:200px"></div></div>`; async function loadContent() { const data = await API.get('/content-calendar'); const list = document.getElementById('content-list'); if (!data?.items?.length) { list.innerHTML = '<div class="empty-state"><div class="icon">📅</div><h3>Kein Content</h3></div>'; return; } list.innerHTML = data.items.map(i => `<div class="card mb-3"><div class="card-body flex justify-between items-center"><div style="min-width:0;flex:1;"><div class="font-semibold truncate">${H.esc(i.title)}</div><div class="flex gap-2 mt-2"><span class="badge badge-info">${i.platform}</span><span class="badge ${i.status === 'published' ? 'badge-success' : 'badge-neutral'}">${i.status}</span></div></div></div></div>`).join(''); } document.getElementById('new-content-btn').addEventListener('click', () => { const title = prompt('Titel:'); if (!title) return; API.post('/content-calendar', { title, platform: 'instagram', status: 'idea' }).then(res => { if (res) { Toast.success('Erstellt!'); loadContent(); } }); }); document.getElementById('ai-ideas-btn').addEventListener('click', async () => { Toast.info('KI generiert Ideen...'); const res = await API.post('/content-calendar/ai-ideas', { niche: 'Online-Business', platform: 'instagram', count: 10 }); if (res?.ideas) { Toast.success('Neue Ideen!'); loadContent(); } }); loadContent(); }
async function PageCRM(_, el) { Layout.setTitle('SmartCRM'); el.innerHTML = `<div class="flex justify-between items-center mb-4"><h1 class="page-title" style="margin:0">Pipeline</h1><button class="btn btn-primary" id="new-lead-btn">${icon('plus')} Neuer Lead</button></div><div id="pipeline"><div class="skeleton" style="height:400px"></div></div>`; const data = await API.get('/crm/pipeline'); const pipeline = document.getElementById('pipeline'); if (!data?.pipeline) { pipeline.innerHTML = '<div class="empty-state"><div class="icon">🎯</div><h3>Noch keine Leads</h3></div>'; return; } const stageNames = { new: 'Neu', contacted: 'Kontaktiert', qualified: 'Qualifiziert', proposal: 'Angebot', won: 'Gewonnen ✅', lost: 'Verloren ❌' }; pipeline.innerHTML = '<div class="pipeline">' + Object.entries(data.pipeline).map(([stage, d]) => `<div class="pipeline-col"><h4>${stageNames[stage] || stage} (${d.count})</h4>${d.leads.map(l => `<div class="pipeline-card"><div class="font-semibold text-sm">${H.esc(H.fullName(l))}</div><div class="text-sm text-muted truncate">${H.esc(l.email || '')}</div></div>`).join('')}</div>`).join('') + '</div>'; document.getElementById('new-lead-btn').addEventListener('click', () => { const email = prompt('Lead E-Mail:'); if (!email) return; API.post('/crm/leads', { email, source: 'manual' }).then(res => { if (res) { Toast.success('Lead erstellt!'); Router.navigate('/crm'); } }); }); }

// ═══════════════════════════════════════════════════
// PAGES — ADMIN (mit Tutorial-Banner)
// ═══════════════════════════════════════════════════
async function PageAdmin(_, el) {
    Layout.setTitle('Admin-Panel');
    el.innerHTML = '<h1 class="page-title">Admin Dashboard</h1><div id="admin-area"><div class="skeleton" style="height:300px"></div></div>';
    await initAdminTutorialBanner(el);
    const data = await API.get('/admin/dashboard');
    const area = document.getElementById('admin-area');
    const m = data?.members || {}; const c = data?.content || {}; const eng = data?.engagement || {}; const cr = data?.credits || {};
    area.innerHTML = `<div class="kpi-grid"><div class="card kpi-card"><div class="kpi-label">Mitglieder</div><div class="kpi-value">${m.total ?? 0}</div><div class="text-sm text-muted">${m.new_today ?? 0} heute neu</div></div><div class="card kpi-card"><div class="kpi-label">Aktiv (7 Tage)</div><div class="kpi-value">${m.active_7d ?? 0}</div><div class="text-sm text-muted">${m.premium ?? 0} Premium</div></div><div class="card kpi-card"><div class="kpi-label">Chats (24h)</div><div class="kpi-value">${eng.chats_24h ?? 0}</div><div class="text-sm text-muted">${eng.posts_24h ?? 0} Posts</div></div><div class="card kpi-card"><div class="kpi-label">Credits</div><div class="kpi-value">${cr.balance ?? 0}</div><div class="text-sm text-muted">${cr.usage_30d ?? 0} verbraucht (30T)</div></div></div><div class="kpi-grid mb-6"><div class="card kpi-card"><div class="kpi-label">Kurse</div><div class="kpi-value">${c.courses ?? 0}</div></div><div class="card kpi-card"><div class="kpi-label">Webinare</div><div class="kpi-value">${c.webinars ?? 0}</div></div><div class="card kpi-card"><div class="kpi-label">VSLs</div><div class="kpi-value">${c.vsls ?? 0}</div></div><div class="card kpi-card"><div class="kpi-label">Aktiv heute</div><div class="kpi-value">${m.active_today ?? 0}</div></div></div><h2 class="font-semibold mb-3">Schnellzugriff</h2><div class="kpi-grid"><a href="/admin/settings#ai" data-link class="card" style="text-decoration:none;"><div class="card-body flex items-center gap-3">${icon('robot')} <div><div class="font-semibold">KI-Agent konfigurieren</div><div class="text-sm text-muted">Provider, Persona, Skills</div></div></div></a><a href="/admin/domains" data-link class="card" style="text-decoration:none;"><div class="card-body flex items-center gap-3">${icon('globe')} <div><div class="font-semibold">Custom Domains</div><div class="text-sm text-muted">White-Label</div></div></div></a><a href="/admin/members" data-link class="card" style="text-decoration:none;"><div class="card-body flex items-center gap-3">${icon('users')} <div><div class="font-semibold">Mitglieder</div><div class="text-sm text-muted">Verwalten & Rollen</div></div></div></a><a href="/admin/analytics" data-link class="card" style="text-decoration:none;"><div class="card-body flex items-center gap-3">${icon('chart')} <div><div class="font-semibold">Analytics</div><div class="text-sm text-muted">30-Tage Uebersicht</div></div></div></a></div>`;
}

async function PageAdminMembers(_, el) {
    Layout.setTitle('Mitglieder');
    el.innerHTML = '<h1 class="page-title">Mitglieder</h1><div id="members-list"><div class="skeleton" style="height:300px"></div></div>';
    await initAdminTutorialBanner(el);
    const data = await API.get('/admin/members?limit=50');
    const list = document.getElementById('members-list');
    list.innerHTML = `<div class="card"><div class="table-wrap"><table><thead><tr><th>Name</th><th>E-Mail</th><th>Level</th><th>Status</th><th>Registriert</th></tr></thead><tbody>${(data?.members || []).map(m => `<tr><td class="font-semibold">${H.esc(H.fullName(m))}</td><td>${H.esc(m.email)}</td><td><span class="badge badge-neutral">${m.access_level || 'free'}</span></td><td><span class="badge ${m.status === 'active' ? 'badge-success' : 'badge-danger'}">${m.status || 'active'}</span></td><td class="text-muted text-sm">${m.created_at ? new Date(m.created_at).toLocaleDateString('de-DE') : '-'}</td></tr>`).join('') || '<tr><td colspan="5" style="text-align:center;padding:32px;" class="text-muted">Keine Mitglieder</td></tr>'}</tbody></table></div></div>`;
}

function Page404(_, el) { (el || document.getElementById('app')).innerHTML = `<div class="auth-page"><div class="auth-card" style="text-align:center;"><div style="font-size:64px;">🔍</div><h1>Seite nicht gefunden</h1><a href="${Router.homeForRole()}" data-link class="btn btn-primary mt-4">Zum Dashboard</a></div></div>`; }

// ═══════════════════════════════════════════════════
// ROUTES
// ═══════════════════════════════════════════════════
Router.add('/login', PageLogin, { auth: false });
Router.add('/register', PageRegister, { auth: false });
Router.add('/forgot-password', PageForgotPassword, { auth: false });
Router.add('/reset-password', PageResetPassword, { auth: false });
Router.add('/dashboard', PageDashboard, { auth: true });
Router.add('/chat', PageChat, { auth: true });
Router.add('/feed', PageFeed, { auth: true });
Router.add('/courses', PageCourses, { auth: true });
Router.add('/credits', PageCredits, { auth: true });
Router.add('/support', PageSupport, { auth: true });
Router.add('/content', PageContent, { auth: true });
Router.add('/crm', PageCRM, { auth: true });
Router.add('/admin', PageAdmin, { auth: true, admin: true });
Router.add('/admin/members', PageAdminMembers, { auth: true, admin: true });
Router.add('/404', Page404);

// ═══════════════════════════════════════════════════
// BOOT
// ═══════════════════════════════════════════════════
(async () => {
    if (State.darkMode) { document.body.classList.add('dark'); document.documentElement.classList.add('dark'); }
    Toast.init(); Router.init();
    const loggedIn = await Auth.init();
    const path = location.pathname;
    const publicPaths = ['/login', '/register', '/forgot-password', '/reset-password', '/signup', '/guest'];
    if (loggedIn) {
        if (path === '/' || publicPaths.includes(path)) Router.navigate(Router.homeForRole(), true);
        else Router.resolve();
    } else {
        if (!publicPaths.includes(path) && !path.startsWith('/booking/')) Router.navigate('/login', true);
        else Router.resolve();
    }
    if (loggedIn) {
        setInterval(async () => {
            const data = await API.get('/notifications/unread-count');
            if (data) State.unreadCount = data.unread_count || 0;
        }, 60000);
    }
    document.addEventListener('visibilitychange', async () => {
        if (document.visibilityState === 'visible' && State.token) {
            const ok = await API.refreshToken();
            if (!ok) Auth.handleSessionExpired();
        }
    });
})();
