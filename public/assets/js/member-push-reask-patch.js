/**
 * member-push-reask-patch.js v1.1 (20.08.2026)
 *
 * v1.1: + window.GlPushOptin() — bewusster Opt-in aus einem Klick heraus
 *       (Onboarding-Checkliste, Task 'push_enabled'). Der Soft-Ask-Banner
 *       ist einmalig und leicht zu uebersehen; die Checkliste ist der
 *       dauerhafte Einstiegspunkt.
 * v1.0: PROBLEM (push-notifications.js v2.2, showSoftAsk):
 *
 *     document.getElementById('gl-push-no').onclick = () => {
 *         localStorage.setItem(PUSH_KEY, 'later');
 *         setTimeout(() => localStorage.removeItem(PUSH_KEY), 7 * 86400000);
 *     };
 *
 *   Der setTimeout laeuft im Tab. Schliesst der Member den Tab — und das tut
 *   er innerhalb von Sekunden, nicht in 7 Tagen — stirbt der Timer. Der Key
 *   'gl_push_asked' bleibt fuer immer stehen, showSoftAsk() steigt beim
 *   naechsten Besuch sofort wieder aus. Ein einziges "Nein danke" sperrt den
 *   Banner dauerhaft. Gleiches gilt fuer 'yes': schlaegt die Subscription
 *   danach fehl (VAPID-Fetch, SW-Register, Permission-Dialog abgebrochen),
 *   ist der Member als "gefragt" markiert, hat aber kein Abo.
 *
 * FIX (additiv, Basisdatei unangetastet):
 *   1) Snooze wird mit echtem Zeitstempel in 'gl_push_asked_ts' gespeichert.
 *      Beim Laden wird geprueft, ob die 7 Tage um sind — dann faellt der Key
 *      weg und der Original-Banner erscheint wieder.
 *   2) Altlasten ohne Zeitstempel (alle bisherigen "Nein danke"-Klicks)
 *      werden einmalig freigegeben.
 *   3) Steht der Key auf 'yes', die Browser-Permission aber nicht auf
 *      'granted', war die Aktivierung nicht erfolgreich -> Key entfernen.
 *
 *   Laeuft VOR push-notifications.js' showSoftAsk (dort 5s Verzoegerung),
 *   daher reicht die Bereinigung beim Laden.
 */
(function () {
'use strict';

if (!('Notification' in window)) return;

var KEY       = 'gl_push_asked';
var TS_KEY    = 'gl_push_asked_ts';
var SNOOZE_MS = 7 * 86400000;

function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
function set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
function del(k) { try { localStorage.removeItem(k); } catch (e) {} }

function clearAsk() { del(KEY); del(TS_KEY); }

/** Bereinigt haengengebliebene Keys, damit showSoftAsk wieder greifen kann. */
function cleanup() {
    var v = get(KEY);
    if (!v) return;

    if (v === 'yes') {
        // "Aktiviert" behaupten, aber keine Permission -> war ein Fehlschlag.
        if (Notification.permission !== 'granted') clearAsk();
        return;
    }

    var ts = parseInt(get(TS_KEY) || '0', 10);
    if (!ts || isNaN(ts)) {
        // Altlast aus der Zeit vor diesem Patch: einmalig wieder freigeben.
        clearAsk();
        return;
    }
    if (Date.now() - ts > SNOOZE_MS) clearAsk();
}

/**
 * Setzt beim "Nein danke"-Klick den Zeitstempel. Der Original-Handler haengt
 * als .onclick am Button; ein Capture-Listener auf document laeuft davor und
 * stoert ihn nicht.
 */
function trackDismiss(e) {
    var t = e.target;
    if (!t || !t.id) return;
    if (t.id === 'gl-push-no') {
        set(TS_KEY, String(Date.now()));
    } else if (t.id === 'gl-push-yes') {
        del(TS_KEY);
    }
}

// ─── v1.1: Opt-in on demand ────────────────────────────────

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

function urlB64ToUint8(b64) {
    var pad = '='.repeat((4 - b64.length % 4) % 4);
    var s = (b64 + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(s);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
}

/**
 * Bewusster Opt-in. MUSS aus einem echten Klick heraus gerufen werden —
 * Notification.requestPermission() verlangt eine User-Geste.
 * Gibt true zurueck, wenn eine Subscription beim Server liegt.
 */
async function optIn() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return false;
    try {
        if (Notification.permission === 'default') {
            var p = await Notification.requestPermission();
            if (p !== 'granted') {
                set(TS_KEY, String(Date.now()));
                return false;
            }
        }
        if (Notification.permission !== 'granted') return false;

        var reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        var vr  = await fetch('/api/v1/push/vapid-key');
        var vd  = await vr.json();
        if (!vd || !vd.publicKey) return false;

        var sub = await reg.pushManager.getSubscription();
        if (!sub) {
            sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlB64ToUint8(vd.publicKey)
            });
        }
        var j = sub.toJSON();
        var res = await fetch('/api/v1/push/subscribe', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ endpoint: j.endpoint, keys: j.keys })
        });
        if (!res.ok) return false;

        set(KEY, 'yes');
        del(TS_KEY);

        // Punkte anstossen (Server ist idempotent)
        try {
            var r = await fetch('/api/v1/push/reward-optin', {
                method: 'POST', headers: authHeaders(), body: '{}'
            });
            var d = await r.json();
            if (typeof Toast !== 'undefined' && Toast.success) {
                Toast.success(d && d.awarded && d.points > 0
                    ? '\uD83D\uDD14 Benachrichtigungen aktiv \u2014 +' + d.points + ' Punkte!'
                    : '\uD83D\uDD14 Benachrichtigungen aktiviert!');
            }
            try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (e) {}
        } catch (e) { /* fail-silent */ }

        return true;
    } catch (e) { return false; }
}

cleanup();
document.addEventListener('click', trackDismiss, true);

window.GlPushOptin = optIn;
window.__glPushReask = '1.1';
})();
