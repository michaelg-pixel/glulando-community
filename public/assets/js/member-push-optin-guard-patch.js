/**
 * member-push-optin-guard-patch.js v2.0 (23.07.2026)
 *
 * v2.0: KOMPLETT-REWRITE. v1.0 war falsch angesetzt und hat den Banner
 *       ganz unterdrueckt (Punkte weg UND Banner weg).
 *
 * Analyse der echten Mechanik (push-notifications.js v2.2, init()):
 *
 *     if (Notification.permission === 'granted') {
 *         ...pushManager.subscribe() + /push/subscribe...
 *         return;                      // <-- Banner wird NIE gezeigt
 *     }
 *     if (Notification.permission === 'default') setTimeout(showSoftAsk, 5000);
 *
 *   -> Der Soft-Ask-Banner haengt AUSSCHLIESSLICH an permission==='default'.
 *      Der Key 'gl_push_asked' steuert ihn NICHT (er wird in showSoftAsk nur
 *      zusaetzlich geprueft). v1.0 hat deshalb ins Leere gegriffen.
 *   -> Bei permission==='granted' legt init() voellig eigenstaendig eine
 *      Subscription an — ohne jede Zustimmung des Members. Genau das ist
 *      die Wurzel des Bugs: Notification.permission haengt an der ORIGIN
 *      (community.glulando.de), nicht am User. Ein ueber /ref/{code}
 *      geworbener Member landet auf einem Browser, der die Community-URL
 *      schon kannte -> 'granted' -> Auto-Subscribe -> consent_log 'push'
 *      -> rewardOptin() findet die Subscription -> Punkte ohne Opt-in.
 *      Beim DS24-Kauf steht die Permission frisch auf 'default' -> korrekt.
 *
 * Fix (additiv, Basisdateien bleiben unangetastet):
 *   1) Hat der Member serverseitig KEIN push_optin, aber die Origin-Permission
 *      steht auf 'granted', wird eine bereits automatisch angelegte
 *      Subscription wieder entfernt (lokal + /push/unsubscribe) und der
 *      Auto-Award geblockt.
 *   2) In genau diesem Fall wird ein EIGENER Opt-in-Banner gezeigt (die
 *      Basis-Funktion showSoftAsk() ist nicht exportiert und wuerde wegen
 *      permission!=='default' ohnehin nie laufen). Klickt der Member auf
 *      "Aktivieren", wird bewusst subscribed, der Award freigegeben und
 *      /push/reward-optin gerufen -> Punkte wie beim DS24-Flow.
 *   3) Hat der Member ein echtes push_optin, passiert nichts — bestehender
 *      Ablauf bleibt unveraendert.
 *
 * Mobile-first: Banner unten, grosse Touch-Targets (min 44px), safe-area.
 * Laedt NACH push-notifications.js und member-push-reward-patch.js.
 */
(function () {
'use strict';

if (!('Notification' in window)) return;
if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;

var LS_REWARD = 'gl_push_reward_done_';   // + userId (Guard aus reward-patch)
var BAR_ID    = 'gl-push-optin-bar';
var _done     = false;

function uid() {
    try {
        return (typeof State !== 'undefined' && State.user && State.user.id)
            ? State.user.id : 0;
    } catch (e) { return 0; }
}

function isMember() {
    try {
        return typeof State !== 'undefined' && State.user &&
            (State.user.role === 'member' || State.user.role === 'free');
    } catch (e) { return false; }
}

function token() {
    try {
        return (typeof State !== 'undefined' && State.token)
            || localStorage.getItem('gl_token') || '';
    } catch (e) { return ''; }
}

function authHeaders() {
    var h = { 'Content-Type': 'application/json' };
    var t = token();
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
}

function blockAward(id) { try { localStorage.setItem(LS_REWARD + id, '1'); } catch (e) {} }
function freeAward(id)  { try { localStorage.removeItem(LS_REWARD + id); } catch (e) {} }

async function getSub() {
    try {
        var reg = await navigator.serviceWorker.getRegistration('/');
        if (!reg) return null;
        return await reg.pushManager.getSubscription();
    } catch (e) { return null; }
}

/** Entfernt eine ohne Zustimmung angelegte Subscription (lokal + Server). */
async function dropSub(sub) {
    if (!sub) return;
    try {
        await fetch('/api/v1/push/unsubscribe', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ endpoint: sub.endpoint })
        });
    } catch (e) { /* fail-silent */ }
    try { await sub.unsubscribe(); } catch (e) { /* fail-silent */ }
}

function urlB64ToUint8(b64) {
    var pad = '='.repeat((4 - b64.length % 4) % 4);
    var s = (b64 + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(s);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
}

/** Bewusstes Aktivieren nach Klick auf den Opt-in-Banner. */
async function optInNow(id) {
    try {
        var reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        var vr  = await fetch('/api/v1/push/vapid-key');
        var vd  = await vr.json();
        if (!vd || !vd.publicKey) return false;

        var sub = await reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlB64ToUint8(vd.publicKey)
        });
        var j = sub.toJSON();
        var res = await fetch('/api/v1/push/subscribe', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ endpoint: j.endpoint, keys: j.keys })
        });
        if (!res.ok) return false;

        // Award freigeben und anstossen (Server ist idempotent)
        freeAward(id);
        try {
            var r = await fetch('/api/v1/push/reward-optin', {
                method: 'POST', headers: authHeaders(), body: '{}'
            });
            var d = await r.json();
            if (d && d.awarded && d.points > 0) {
                if (typeof Toast !== 'undefined' && Toast.success) {
                    Toast.success('\uD83D\uDD14 Benachrichtigungen aktiv \u2014 +' + d.points + ' Punkte!');
                }
                try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (e) {}
            } else if (typeof Toast !== 'undefined' && Toast.success) {
                Toast.success('\uD83D\uDD14 Benachrichtigungen aktiviert!');
            }
        } catch (e) { /* fail-silent */ }
        return true;
    } catch (e) { return false; }
}

function showBanner(id) {
    if (document.getElementById(BAR_ID)) return;

    var bar = document.createElement('div');
    bar.id = BAR_ID;
    bar.style.cssText =
        'position:fixed;bottom:0;left:0;right:0;z-index:99999;' +
        'background:#4f46e5;color:#fff;' +
        'padding:16px 18px calc(16px + env(safe-area-inset-bottom,0px));' +
        'display:flex;align-items:center;gap:14px;flex-wrap:wrap;' +
        'box-shadow:0 -4px 24px rgba(0,0,0,.3);' +
        'border-top:2px solid rgba(255,255,255,.2)';

    bar.innerHTML =
        '<div style="font-size:26px;flex-shrink:0">\uD83D\uDD14</div>' +
        '<div style="flex:1;min-width:180px">' +
          '<div style="font-weight:700;font-size:15px;margin-bottom:3px">' +
            'Verpasse nichts in der Community!' +
          '</div>' +
          '<div style="font-size:13px;opacity:.85">' +
            'Neue Beitr\u00E4ge & Antworten direkt auf dein Ger\u00E4t. ' +
            'Jederzeit abschaltbar.' +
          '</div>' +
        '</div>' +
        '<button id="gl-optin-yes" style="background:#fff;color:#4f46e5;border:none;' +
          'padding:12px 22px;border-radius:8px;cursor:pointer;font-size:14px;' +
          'font-weight:700;white-space:nowrap;min-height:44px;flex-shrink:0;' +
          '-webkit-tap-highlight-color:transparent">\u2705 Aktivieren</button>' +
        '<button id="gl-optin-no" style="background:transparent;color:#fff;opacity:.6;' +
          'border:none;cursor:pointer;font-size:12px;white-space:nowrap;' +
          'min-height:44px;padding:0 6px;flex-shrink:0;' +
          '-webkit-tap-highlight-color:transparent">Nein danke</button>';

    document.body.appendChild(bar);

    var yes = document.getElementById('gl-optin-yes');
    var no  = document.getElementById('gl-optin-no');

    yes.addEventListener('click', async function () {
        yes.disabled = true;
        yes.textContent = '\u2026';
        var ok = await optInNow(id);
        bar.remove();
        if (!ok && typeof Toast !== 'undefined' && Toast.error) {
            Toast.error('Aktivierung fehlgeschlagen');
        }
    });

    no.addEventListener('click', function () {
        bar.remove();
        // 7 Tage Ruhe
        try { localStorage.setItem('gl_optin_snooze', String(Date.now() + 7 * 86400000)); } catch (e) {}
    });
}

function snoozed() {
    try {
        var v = parseInt(localStorage.getItem('gl_optin_snooze') || '0', 10);
        return v > Date.now();
    } catch (e) { return false; }
}

async function run() {
    if (_done || !isMember()) return;
    var id = uid();
    if (!id) return;
    _done = true;

    // Nur relevant wenn die Origin-Permission bereits 'granted' ist.
    // Bei 'default' zeigt push-notifications.js seinen eigenen Banner,
    // bei 'denied' ist ohnehin nichts moeglich.
    if (Notification.permission !== 'granted') return;

    // Serverseitigen Opt-in-Status holen (Quelle der Wahrheit)
    var optedIn = null;
    try {
        var res = await fetch('/api/v1/push/optin-status', { headers: authHeaders() });
        if (res.ok) {
            var d = await res.json();
            if (d && typeof d.opted_in !== 'undefined') optedIn = !!d.opted_in;
        }
    } catch (e) { /* fail-silent */ }

    // Status unbekannt (Endpoint/Netz) -> konservativ nichts tun,
    // damit korrekte Opt-ins weiter funktionieren.
    if (optedIn === null) return;
    if (optedIn) return;   // echtes Opt-in -> alles wie gehabt

    // Kein Opt-in, aber Permission granted:
    // automatisch angelegte Subscription zuruecknehmen + Award blocken.
    blockAward(id);
    var sub = await getSub();
    if (sub) await dropSub(sub);

    if (snoozed()) return;
    showBanner(id);
}

var tries = 0;
var t = setInterval(function () {
    tries++;
    if (tries > 60 || _done) { clearInterval(t); return; }
    if (uid()) { clearInterval(t); run(); }
}, 500);

window.__glPushOptinGuard = '2.0';
})();
