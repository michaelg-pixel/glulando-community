/**
 * member-push-resubscribe-patch.js v1.1 (20.08.2026)
 *
 * PROBLEM: Meldet FCM/APNs eine Subscription als abgelaufen (410), loescht der
 * Server die Zeile. Der Browser behaelt sein lokales Abo und push-notifications.js
 * (v2.2, init) schickt genau dieses tote Abo beim naechsten Login wieder hoch:
 *
 *     let sub = await reg.pushManager.getSubscription();
 *     if (!sub) sub = await reg.pushManager.subscribe({...});
 *     if (sub) await sendSubscription(sub);
 *
 *   -> Die Zeile ist wieder da, der Versand meldet "sent", angezeigt wird nie
 *      etwas. Genau so verliert ein Member still seine Push-Zustellung.
 *
 * FIX (additiv, Basisdatei unangetastet):
 *   1) Server fragen, ob das eigene Endpoint als tot markiert ist
 *      (POST /api/v1/push/endpoint-status).
 *   2) Ist es tot -> lokales Abo verwerfen (unsubscribe) und ein frisches
 *      anlegen + hochschicken.
 *   3) Zusaetzlich: VAPID-Key-Abgleich. Wurde der Server-Key rotiert, ist jedes
 *      alte Abo unbrauchbar -> ebenfalls neu anlegen.
 *   4) Kennt der Server das Abo gar nicht (known=false), einmal nachreichen.
 *
 * v1.1: KEIN Auto-Subscribe mehr, wenn gar kein lokales Abo existiert. Das ist
 *       der Zustand nach einem bewussten "Alle aus" im Profil und darf nicht
 *       ueberschrieben werden. Der Patch repariert nur, er wirbt nicht.
 *
 * Laeuft einmal pro Tab-Session, nur bei erteilter Permission, nur eingeloggt.
 * Kein UI, keine Nachfrage — der Member merkt nichts ausser dass Push wieder geht.
 */
(function () {
'use strict';

if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
if (!('Notification' in window)) return;

var SESSION_FLAG = 'gl_push_resub_done';

function authHeaders() {
    var h = { 'Content-Type': 'application/json' };
    var t = '';
    try {
        t = (typeof State !== 'undefined' && State.token)
            || localStorage.getItem('gl_token') || '';
    } catch (e) {}
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
}

function isLoggedIn() {
    try {
        if (typeof State !== 'undefined' && State.user && State.user.id) return true;
        if (window.GL_USER && window.GL_USER.id) return true;
        return !!localStorage.getItem('gl_token');
    } catch (e) { return false; }
}

function urlB64ToUint8(b64) {
    var pad = '='.repeat((4 - b64.length % 4) % 4);
    var s = (b64 + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(s);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
}

function u8ToB64Url(buf) {
    try {
        var bytes = new Uint8Array(buf);
        var bin = '';
        for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
        return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    } catch (e) { return ''; }
}

/** Vergleicht den Key des bestehenden Abos mit dem aktuellen Server-Key. */
function keyMatches(sub, serverKey) {
    try {
        var opt = sub.options && sub.options.applicationServerKey;
        if (!opt) return true; // nicht ermittelbar -> nicht anfassen
        var local = u8ToB64Url(opt);
        if (!local) return true;
        return local === String(serverKey).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    } catch (e) { return true; }
}

async function pushSubscriptionToServer(sub) {
    var j = sub.toJSON();
    var res = await fetch('/api/v1/push/subscribe', {
        method: 'POST', headers: authHeaders(),
        body: JSON.stringify({ endpoint: j.endpoint, keys: j.keys })
    });
    return res.ok;
}

async function endpointStatus(endpoint) {
    try {
        var res = await fetch('/api/v1/push/endpoint-status', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ endpoint: endpoint })
        });
        if (!res.ok) return null;
        return await res.json();
    } catch (e) { return null; }
}

async function run() {
    if (!isLoggedIn()) return;
    if (Notification.permission !== 'granted') return;
    try { if (sessionStorage.getItem(SESSION_FLAG)) return; } catch (e) {}

    var reg = await navigator.serviceWorker.getRegistration('/');
    if (!reg) {
        try { reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' }); }
        catch (e) { return; }
    }
    if (!reg) return;

    var vd;
    try {
        var vr = await fetch('/api/v1/push/vapid-key');
        vd = await vr.json();
    } catch (e) { return; }
    if (!vd || !vd.publicKey) return;

    var sub = await reg.pushManager.getSubscription();

    // v1.1: Kein lokales Abo -> NICHT anlegen. Das waere der Zustand nach einem
    // bewussten "Alle aus" in den Profil-Einstellungen (member-push-settings.js
    // ruft dort sub.unsubscribe()). Dieser Patch repariert nur kaputte Abos.
    if (!sub) {
        try { sessionStorage.setItem(SESSION_FLAG, '1'); } catch (e) {}
        return;
    }

    var needsFresh = !keyMatches(sub, vd.publicKey);
    var status = null;

    if (!needsFresh) {
        status = await endpointStatus(sub.endpoint);
        if (status && status.dead === true) needsFresh = true;
    }

    if (needsFresh) {
        try { await sub.unsubscribe(); } catch (e) {}
        try {
            var fresh = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlB64ToUint8(vd.publicKey)
            });
            await pushSubscriptionToServer(fresh);
            console.log('[Push] Abgelaufenes Abo ersetzt.');
        } catch (e) { console.warn('[Push] Re-Subscribe fehlgeschlagen', e); }
    } else if (status && status.known === false) {
        // Server kennt das Abo nicht -> einmal nachreichen
        try { await pushSubscriptionToServer(sub); } catch (e) {}
    }

    try { sessionStorage.setItem(SESSION_FLAG, '1'); } catch (e) {}
}

function waitForAuth() {
    var attempts = 0;
    var check = function () {
        attempts++;
        if (isLoggedIn()) { run(); }
        else if (attempts < 20) { setTimeout(check, 500); }
    };
    setTimeout(check, 3000);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', waitForAuth);
} else {
    waitForAuth();
}

window.__glPushResubscribe = '1.1';
})();
