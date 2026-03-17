/**
 * glulando — Web Push Notification Client
 * Registriert Service Worker, fragt Permission, sendet Subscription ans Backend.
 * 20260317-v001
 */
(function() {
    'use strict';

    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;

    const PUSH_KEY = 'gl_push_asked';
    const API_BASE = '/api/v1/push';

    // ── Service Worker registrieren ──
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

    // ── VAPID Key holen ──
    async function getVapidKey() {
        try {
            const res = await fetch(API_BASE + '/vapid-key');
            const data = await res.json();
            return data.publicKey || null;
        } catch (e) {
            return null;
        }
    }

    // ── Base64URL zu Uint8Array ──
    function urlB64ToUint8(base64String) {
        const padding = '='.repeat((4 - base64String.length % 4) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const raw = atob(base64);
        const arr = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
        return arr;
    }

    // ── Subscription ans Backend senden ──
    async function sendSubscription(sub) {
        try {
            const json = sub.toJSON();
            await fetch(API_BASE + '/subscribe', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    endpoint: json.endpoint,
                    keys: json.keys
                })
            });
            console.log('[Push] Subscription gespeichert');
        } catch (e) {
            console.warn('[Push] Subscribe fehlgeschlagen:', e);
        }
    }

    // ── Push abonnieren ──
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

    // ── Permission-Dialog (soft ask) ──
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
            // Nach 7 Tagen erneut fragen
            setTimeout(() => localStorage.removeItem(PUSH_KEY), 7 * 86400000);
        };
    }

    // ── Init ──
    async function init() {
        // Nur fuer eingeloggte User
        if (!window.GL_USER?.id) return;

        // Bereits berechtigt? Dann nur SW registrieren + ggf. neu subscriben
        if (Notification.permission === 'granted') {
            const reg = await registerSW();
            const key = await getVapidKey();
            if (reg && key) {
                const existing = await reg.pushManager.getSubscription();
                if (!existing) await subscribePush(reg, key);
            }
            return;
        }

        // Noch nicht gefragt oder "spaeter" abgelaufen
        if (Notification.permission === 'default') {
            // Soft-Ask nach 5 Sekunden (nicht sofort nerven)
            setTimeout(showSoftAsk, 5000);
        }
    }

    // Starten wenn DOM bereit
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        setTimeout(init, 1000);
    }

    // ── Global API fuer Admin-Bereich ──
    window.GlPush = {
        async testPush(title, body) {
            const res = await fetch('/admin/api/push/test', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ title, body })
            });
            return res.json();
        },
        async broadcast(title, body, url) {
            const res = await fetch('/admin/api/push/broadcast', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ title, body, url })
            });
            return res.json();
        },
        async stats() {
            const res = await fetch('/admin/api/push/stats');
            return res.json();
        }
    };
})();
