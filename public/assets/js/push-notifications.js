/**
 * glulando — Web Push Notification Client v2.2
 * v2.2: GlPush.testPush/broadcast accept full payload (image, actions)
 * 20260319-v007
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
            return await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        } catch (e) { console.warn('[Push] SW register failed', e); return null; }
    }

    async function getVapidKey() {
        try {
            const res = await fetch(API_BASE + '/vapid-key');
            const data = await res.json();
            return data.publicKey || null;
        } catch (e) { return null; }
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
            const res = await fetch(API_BASE + '/subscribe', {
                method: 'POST', headers: authHeaders(),
                body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys })
            });
            const data = await res.json();
            console.log('[Push] subscribe response:', res.status, data);
            return res.ok;
        } catch (e) { console.warn('[Push] subscribe error', e); return false; }
    }

    async function subscribePush(reg, vapidKey) {
        try {
            const sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlB64ToUint8(vapidKey)
            });
            await sendSubscription(sub);
            return true;
        } catch (e) { console.warn('[Push] subscribePush error', e); return false; }
    }

    async function loadBannerConfig() {
        try {
            const res = await fetch('/api/v1/webapp/branding', { headers: authHeaders() });
            const d = await res.json();
            return d?.data?.push_banner || null;
        } catch (e) { return null; }
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

    async function showSoftAsk() {
        if (localStorage.getItem(PUSH_KEY)) return;
        const cfg = await loadBannerConfig();
        if (cfg && cfg.enabled === false) return;

        const title    = cfg?.title      || 'Verpasse keine wichtigen Updates mehr!';
        const text     = cfg?.text       || 'Neue Kurse, Webinare & exklusive Angebote \u2014 direkt auf dein Ger\u00e4t. Kostenlos & jederzeit abschaltbar.';
        const btnText  = cfg?.btn_text   || 'Jetzt aktivieren';
        const btnEmoji = cfg?.btn_emoji  || '\u2705';
        const bgColor  = cfg?.bg_color   || '#4f46e5';
        const txtColor = cfg?.text_color || '#FFFFFF';
        const btnColor = cfg?.btn_color  || '#FFFFFF';
        const btnTxtC  = cfg?.btn_text_color || '#4f46e5';
        const iconEmoji= cfg?.icon       || '\uD83D\uDD14';
        const imageUrl = cfg?.image_url  || '';

        const bar = document.createElement('div');
        bar.id = 'gl-push-bar';
        bar.innerHTML = `
            <div style="
                position:fixed;bottom:0;left:0;right:0;z-index:99999;
                background:${bgColor};
                color:${txtColor};padding:18px 24px;
                display:flex;align-items:center;gap:16px;
                box-shadow:0 -4px 24px rgba(0,0,0,.3);
                border-top:2px solid rgba(255,255,255,.2);
                flex-wrap:wrap;">
                ${imageUrl
                    ? `<img src="${esc(imageUrl)}" style="height:48px;width:48px;object-fit:cover;border-radius:8px;flex-shrink:0;" alt="">`
                    : `<div style="font-size:28px;flex-shrink:0">${iconEmoji}</div>`
                }
                <div style="flex:1;min-width:200px">
                    <div style="font-weight:700;font-size:15px;margin-bottom:3px;color:${txtColor}">
                        ${esc(title)}
                    </div>
                    <div style="font-size:13px;opacity:.85;color:${txtColor}">
                        ${esc(text)}
                    </div>
                </div>
                <button id="gl-push-yes" style="
                    background:${btnColor};color:${btnTxtC};border:none;
                    padding:10px 22px;border-radius:8px;cursor:pointer;
                    font-size:14px;font-weight:700;white-space:nowrap;
                    box-shadow:0 2px 8px rgba(0,0,0,.2);flex-shrink:0;">
                    ${btnEmoji} ${esc(btnText)}</button>
                <button id="gl-push-no" style="
                    background:transparent;color:${txtColor};opacity:.6;
                    border:none;cursor:pointer;font-size:12px;
                    white-space:nowrap;flex-shrink:0;">Nein danke</button>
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
                let sub = await reg.pushManager.getSubscription();
                if (!sub) sub = await reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlB64ToUint8(key)
                });
                if (sub) await sendSubscription(sub);
            }
            return;
        }
        if (Notification.permission === 'default') setTimeout(showSoftAsk, 5000);
    }

    function waitForAuth() {
        let attempts = 0;
        const check = () => {
            attempts++;
            if (isLoggedIn()) { init(); }
            else if (attempts < 20) { setTimeout(check, 500); }
        };
        setTimeout(check, 2000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', waitForAuth);
    } else {
        waitForAuth();
    }

    // Admin API — payload = { title, body, url, image, actions, actionUrls }
    window.GlPush = {
        async testPush(payload) {
            const res = await fetch(ADMIN_BASE + '/test', {
                method: 'POST', headers: authHeaders(),
                body: JSON.stringify(typeof payload === 'string'
                    ? { title: payload, body: arguments[1] || '' }
                    : payload)
            });
            return res.json();
        },
        async broadcast(payload) {
            const res = await fetch(ADMIN_BASE + '/broadcast', {
                method: 'POST', headers: authHeaders(),
                body: JSON.stringify(typeof payload === 'string'
                    ? { title: payload, body: arguments[1] || '', url: arguments[2] || '/' }
                    : payload)
            });
            return res.json();
        },
        async stats() {
            const res = await fetch(ADMIN_BASE + '/stats', { headers: authHeaders() });
            return res.json();
        }
    };
})();
