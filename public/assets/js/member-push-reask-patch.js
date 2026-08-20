/**
 * member-push-reask-patch.js v1.0 (20.08.2026)
 *
 * PROBLEM (push-notifications.js v2.2, showSoftAsk):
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

cleanup();
document.addEventListener('click', trackDismiss, true);

window.__glPushReask = '1.0';
})();
