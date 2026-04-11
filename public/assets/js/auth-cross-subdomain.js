/**
 * glulando — Cross-Subdomain Auto-Refresh v1.0
 * If no access token in localStorage but refresh cookie exists (.glulando.de),
 * auto-refresh to get a new access token. Enables seamless cross-subdomain auth.
 * 20260411-v001
 */
(function() {
    'use strict';

    const TOKEN_KEY = 'gl_token';
    const USER_KEY = 'gl_user';
    const REFRESH_URL = '/api/v1/auth/refresh';
    const TRIED_KEY = 'gl_cross_refresh_tried';

    function hasLocalToken() {
        const t = localStorage.getItem(TOKEN_KEY);
        return t && t.length > 20;
    }

    function isAuthPage() {
        const h = location.hash.replace('#', '');
        return ['login', 'register', 'signup', 'reset-password', 'forgot-password'].some(p => h.startsWith(p));
    }

    function isPublicPage() {
        const h = location.hash.replace('#', '');
        return h === '' || h === '/' || h.startsWith('join/') || h.startsWith('landing/');
    }

    async function tryAutoRefresh() {
        // Don't retry more than once per 30 seconds
        const lastTry = sessionStorage.getItem(TRIED_KEY);
        if (lastTry && Date.now() - parseInt(lastTry) < 30000) return;
        sessionStorage.setItem(TRIED_KEY, String(Date.now()));

        try {
            const res = await fetch(REFRESH_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include'
            });

            if (!res.ok) return;

            const data = await res.json();
            if (data?.data?.access_token && data?.data?.user) {
                localStorage.setItem(TOKEN_KEY, data.data.access_token);
                localStorage.setItem(USER_KEY, JSON.stringify(data.data.user));

                if (data.data.refresh_token) {
                    localStorage.setItem('gl_refresh', data.data.refresh_token);
                }

                console.log('[CrossAuth] Auto-refresh successful for', data.data.user.email);

                // Update State if available
                if (typeof State !== 'undefined') {
                    State.token = data.data.access_token;
                    State.user = data.data.user;
                }

                // Trigger app re-init if on auth page
                if (isAuthPage()) {
                    const role = data.data.user.role;
                    if (role === 'admin' || role === 'superadmin') {
                        location.hash = '#admin-home';
                    } else {
                        location.hash = '#dashboard';
                    }
                }
            }
        } catch (e) {
            console.log('[CrossAuth] Auto-refresh failed:', e.message);
        }
    }

    function init() {
        // Only run if no local token exists
        if (hasLocalToken()) return;

        // Don't auto-refresh on public/landing pages
        if (isPublicPage()) return;

        // Try auto-refresh (the refresh cookie might be present cross-subdomain)
        tryAutoRefresh();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(init, 500));
    } else {
        setTimeout(init, 500);
    }
})();
