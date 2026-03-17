/**
 * glulando — Web Push Notification Client
 * Registriert Service Worker, fragt Permission, sendet Subscription ans Backend.
 * 20260317-v003
 */
(function() {
    'use strict';

    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;

    const PUSH_KEY = 'gl_push_asked';
    const API_BASE = '/api/v1/push';
    const ADMIN_BASE = '/api/v1/admin/push';

    function authHeaders() {
        const h = { 'Content-Type': 'application/json' };
        const token = typeof State !== 'undefined' ? State.token : localStorage.getItem('gl_token');
        if (token) h['Authorization'] = 'Bearer ' + token;
        return h;
    }

    async function registerSW() {
        try {
            const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            console.log('[Push] SW registered');
            return reg;
        } catch (e) {
            console.warn('[Push] SW registration failed:', e);
            return null;
        }
    }

    async function getVapidKey() {
        try {
            const res = await fetch(API_BASE + '/vapid-key');
            const data = await res.json();
            return data.publicKey || null;
        } catch (e) {
            return null;
        }
    }

    function urlB64ToUint8(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const raw = atob(base64);
        const arr = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
        return arr;
    }

    async function sendSubscription(sub) {
        try {
            const json = sub.toJSON();
            await fetch(API_BASE + '/subscribe', {
                method: 'POST',
                headers: authHeaders(),
                body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys })
            });
            console.log('[Push] Subscription gespeichert');
        } catch (e) {
            console.warn('[Push] Subscribe fehlgeschlagen:', e);
        }
    }

    async function subscribePush(reg, vapidKey) {
        try {
            const sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlB64ToUint8(vapidKey)
            });
            await sendSubscription(sub);
            return true;
        } catch (e) {
            console.warn('[Push] Subscribe error:', e);
            return false;
        }
    }

    function showSoftAsk() {
        if (localStorage.getItem(PUSH_KEY)) return;

        const bar = document.createElement('div');
        bar.id = 'gl-push-bar';
        bar.innerHTML = `
            <div style="position:fixed;bottom:0;left:0;right:0;z-index:99999;
                background:#1e293b;color:#fff;padding:14px 20px;
                display:flex;align-items:center;justify-content:space-between;
                gap:12px;font-size:14px;box-shadow:0 -2px 12px rgba(0,0,0,.2)">
                <span style="flex:1">Benachrichtigungen aktivieren, damit du nichts verpasst?</span>
                <button id="gl-push-yes" style="background:#6366f1;color:#fff;border:none;
                    padding:8px 18px;border-radius:6px;cursor:pointer;font-size:14px;
                    white-space:nowrap">Ja, aktivieren</button>
                <button id="gl-push-no" style="background:transparent;color:#94a3b8;border:none;
                    cursor:pointer;font-size:13px;white-space:nowrap">Sp&auml;ter</button>
            </div>`;
        document.body.appendChild(bar);

        document.getElementById('gl-push-yes').onclick = async () => {
            bar.remove();
            localStorage.setItem(PUSH_KEY, 'yes');
            const reg = await registerSW();
            const key = await getVapidKey();
            if (reg && key) await subscribePush(reg, key);
        };
        document.getElementById('gl-push-no').onclick = () => {
            bar.remove();
            localStorage.setItem(PUSH_KEY, 'later');
            setTimeout(() => localStorage.removeItem(PUSH_KEY), 7 * 86400000);
        };
    }

    function isLoggedIn() {
        if (typeof State !== 'undefined' && State.user?.id) return true;
        if (window.GL_USER?.id) return true;
        return !!localStorage.getItem('gl_token');
    }

    async function init() {
        if (!isLoggedIn()) return;

        if (Notification.permission === 'granted') {
            const reg = await registerSW();
            const key = await getVapidKey();
            if (reg && key) {
                const existing = await reg.pushManager.getSubscription();
                if (!existing) await subscribePush(reg, key);
            }
            return;
        }

        if (Notification.permission === 'default') {
            setTimeout(showSoftAsk, 5000);
        }
    }

    function waitForAuth() {
        let attempts = 0;
        const check = () => {
            attempts++;
            if (isLoggedIn()) {
                init();
            } else if (attempts < 20) {
                setTimeout(check, 500);
            }
        };
        setTimeout(check, 2000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', waitForAuth);
    } else {
        waitForAuth();
    }

    window.GlPush = {
        async testPush(title, body) {
            const res = await fetch(ADMIN_BASE + '/test', {
                method: 'POST',
                headers: authHeaders(),
                body: JSON.stringify({ title, body })
            });
            return res.json();
        },
        async broadcast(title, body, url) {
            const res = await fetch(ADMIN_BASE + '/broadcast', {
                method: 'POST',
                headers: authHeaders(),
                body: JSON.stringify({ title, body, url })
            });
            return res.json();
        },
        async stats() {
            const res = await fetch(ADMIN_BASE + '/stats', {
                headers: authHeaders()
            });
            return res.json();
        }
    };
})();
