/**
 * gl-push-softask-timing.js v1.0 (20.08.2026)
 *
 * Verschiebt den Push-Soft-Ask vom Login-Moment auf einen Erfolgsmoment.
 *
 * PROBLEM (push-notifications.js v2.2, init()):
 *     if (Notification.permission === 'default') setTimeout(showSoftAsk, 5000);
 *   Der Banner erscheint ~7 Sekunden nach dem Login — bevor der Member
 *   irgendeinen Grund hat, Geraetezugriff zu geben. Sagt er Nein, greift zwar
 *   der 7-Tage-Snooze aus member-push-reask-patch.js. Tippt er aber im
 *   Browser-Dialog auf "Blockieren", ist die Permission dauerhaft 'denied' —
 *   der Dialog laesst sich NIE wieder oeffnen, kein Patch der Welt holt das
 *   zurueck. Jeder zu frueh gezeigte Prompt ist also potenziell ein
 *   permanent verlorener Member.
 *
 * FIX (additiv, Basisdatei unangetastet):
 *   1) DEFER — beim Laden wird 'gl_push_asked' auf 'later' gesetzt (mit
 *      Zeitstempel, sonst raeumt member-push-reask-patch.js ihn als Altlast
 *      wieder weg). showSoftAsk() steigt dadurch oben sofort aus, der
 *      5-Sekunden-Banner erscheint nicht. Ein eigener Marker
 *      'gl_push_deferred' merkt sich, dass dieses 'later' von uns kommt und
 *      keine echte Ablehnung des Members war.
 *   2) TRIGGER — auf 'glPointsRefresh' (feuert in
 *      gamification-post-refresh-patch.js nach POST /posts bzw. /comments)
 *      wird der Banner gezeigt: der Member hat gerade selbst gepostet oder
 *      kommentiert, die Punkte-Toast laeuft, die Zustimmungsbereitschaft ist
 *      am hoechsten. 2,5 s Nachlauf, damit die Toast zuerst sichtbar ist.
 *   3) FALLBACK — laeuft der Member 7 Tage, ohne je etwas beizutragen,
 *      verfaellt der Snooze ueber die bestehende Logik in
 *      member-push-reask-patch.js und der Original-Banner uebernimmt wieder.
 *      Bewusst so: lieber spaet fragen als die Permission verbrennen.
 *
 * Der Banner benutzt absichtlich die IDs der Basisdatei (gl-push-bar /
 * gl-push-yes / gl-push-no):
 *   - member-push-reward-patch.js haengt seinen "+X Punkte"-Chip daran,
 *   - pwa-install-prompt.js weicht ihm aus (prueft auf #gl-push-bar),
 *   - der Klick laeuft ueber window.GlPushOptin() aus
 *     member-push-reask-patch.js v1.1 (Permission + Subscribe + Punkte),
 *     das auf iOS ueber gl-push-ios-bridge.js zur Install-Anleitung fuehrt.
 * Kein doppelter Code, kein zweiter Opt-in-Pfad.
 *
 * Mobile-first: Touch-Targets min. 44px, safe-area-inset, umbruchfaehig.
 */
(function () {
'use strict';

if (!('Notification' in window)) return;

var KEY       = 'gl_push_asked';
var TS_KEY    = 'gl_push_asked_ts';
var DEFER_KEY = 'gl_push_deferred';
var BAR_ID    = 'gl-push-bar';
var DELAY_MS  = 2500;

var _shown = false;
var _armed = false;

function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
function set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
function del(k) { try { localStorage.removeItem(k); } catch (e) {} }

function pushSupported() {
    return ('serviceWorker' in navigator) && ('PushManager' in window);
}

function isLoggedIn() {
    try {
        if (typeof State !== 'undefined' && State.user && State.user.id) return true;
    } catch (e) {}
    if (window.GL_USER && window.GL_USER.id) return true;
    return !!get('gl_token');
}

/** 1) Den 5-Sekunden-Banner unterdruecken — aber nur, wenn wirklich offen. */
function defer() {
    if (!pushSupported()) return;                     // iOS ohne Install: uebernimmt die Bridge
    if (Notification.permission !== 'default') return; // granted/denied: nichts zu verschieben
    var cur = get(KEY);
    if (cur && get(DEFER_KEY) !== '1') return;         // echte Entscheidung des Members: respektieren

    set(KEY, 'later');
    set(TS_KEY, String(Date.now()));
    set(DEFER_KEY, '1');
    _armed = true;
}

/** Vom Defer gesetzte Sperre aufheben, damit der Banner erscheinen darf. */
function release() {
    if (get(DEFER_KEY) !== '1') return;
    del(KEY);
    del(TS_KEY);
    del(DEFER_KEY);
}

function showBanner() {
    if (_shown || document.getElementById(BAR_ID)) return;
    if (!pushSupported() || Notification.permission !== 'default') return;
    if (!isLoggedIn()) return;
    // Nicht mit dem Install-Banner kollidieren.
    if (document.getElementById('gl-pwa-bar')) return;
    _shown = true;
    release();

    var bar = document.createElement('div');
    bar.id = BAR_ID;
    bar.innerHTML =
        '<div style="position:fixed;bottom:0;left:0;right:0;z-index:99999;' +
            'background:#4f46e5;color:#fff;' +
            'padding:16px 18px calc(16px + env(safe-area-inset-bottom,0px));' +
            'display:flex;align-items:center;gap:14px;flex-wrap:wrap;' +
            'box-shadow:0 -4px 24px rgba(0,0,0,.3);' +
            'border-top:2px solid rgba(255,255,255,.2)">' +
            '<div style="font-size:26px;flex-shrink:0">\uD83D\uDD14</div>' +
            '<div style="flex:1;min-width:180px">' +
                '<div style="font-weight:700;font-size:15px;margin-bottom:3px">' +
                    'Antwort nicht verpassen?' +
                '</div>' +
                '<div style="font-size:13px;opacity:.85">' +
                    'Wir sagen dir Bescheid, sobald jemand auf deinen Beitrag reagiert. ' +
                    'Jederzeit abschaltbar.' +
                '</div>' +
            '</div>' +
            '<button id="gl-push-yes" style="background:#fff;color:#4f46e5;border:none;' +
                'padding:12px 22px;border-radius:8px;cursor:pointer;font-size:14px;' +
                'font-weight:700;white-space:nowrap;min-height:44px;flex-shrink:0;' +
                '-webkit-tap-highlight-color:transparent">\u2705 Aktivieren</button>' +
            '<button id="gl-push-no" style="background:transparent;color:#fff;opacity:.6;' +
                'border:none;cursor:pointer;font-size:12px;white-space:nowrap;' +
                'min-height:44px;padding:0 6px;flex-shrink:0;' +
                '-webkit-tap-highlight-color:transparent">Sp\u00E4ter</button>' +
        '</div>';
    document.body.appendChild(bar);

    var yes = document.getElementById('gl-push-yes');
    var no  = document.getElementById('gl-push-no');

    if (yes) yes.addEventListener('click', async function () {
        yes.disabled = true;
        var ok = false;
        try {
            if (typeof window.GlPushOptin === 'function') ok = await window.GlPushOptin();
        } catch (e) {}
        if (bar.parentNode) bar.remove();
        if (ok) {
            set(KEY, 'yes');
            del(TS_KEY);
        } else {
            // Fehlschlag oder Abbruch -> in 7 Tagen erneut (reask-patch-Logik)
            set(KEY, 'later');
            set(TS_KEY, String(Date.now()));
        }
    });

    if (no) no.addEventListener('click', function () {
        if (bar.parentNode) bar.remove();
        set(KEY, 'later');
        set(TS_KEY, String(Date.now()));
    });
}

/** 2) Erfolgsmoment: Member hat gerade gepostet oder kommentiert. */
function onSuccessMoment() {
    if (_shown || !_armed) return;
    setTimeout(showBanner, DELAY_MS);
}

defer();
document.addEventListener('glPointsRefresh', onSuccessMoment);

window.__glPushSoftAskTiming = '1.0';
})();
