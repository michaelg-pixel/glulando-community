/**
 * gl-push-banner-fix-patch.js v1.0 (21.08.2026)
 *
 * PROBLEM 1 — Banner bei blockierter Permission:
 *   push-notifications.js showSoftAsk() prueft nur localStorage, nicht
 *   Notification.permission. Steht die Permission auf 'denied', erscheint der
 *   Banner trotzdem. Ein Klick auf "Aktivieren" fuehrt dann ins Leere:
 *   pushManager.subscribe() wirft, der Browser-Dialog laesst sich nicht mehr
 *   oeffnen. Ergebnis: Banner weg, keine Subscription, 0 Punkte.
 *
 * PROBLEM 2 — Endlos-Loop:
 *   member-push-reask-patch.js cleanup() loescht 'gl_push_asked' wenn der Wert
 *   'yes' ist, die Permission aber nicht 'granted'. Bei 'denied' trifft das bei
 *   JEDEM Seitenaufruf zu -> der Banner kommt dauerhaft wieder.
 *
 * PROBLEM 3 — Award-Pfad:
 *   Der Original-Handler ruft registerSW + subscribePush, aber nie
 *   /push/reward-optin. Die Punkte haengen allein am Auto-Award-Polling in
 *   member-push-reward-patch.js. Faellt das durch (Retry-Fenster abgelaufen,
 *   Tab-Wechsel), gibt es keine Punkte.
 *
 * FIX (additiv):
 *   1) DENIED-GUARD — bei 'denied' wird 'gl_push_asked' sofort auf 'denied'
 *      gesetzt (eigener Wert, den cleanup() nicht anfasst) und ein evtl. schon
 *      gerenderter Banner entfernt. Kein Banner mehr fuer blockierte Browser.
 *   2) CLICK-REWIRE — Klick auf #gl-push-yes laeuft ueber window.GlPushOptin()
 *      aus member-push-reask-patch.js v1.1: Permission -> Subscribe ->
 *      /push/reward-optin -> Toast. Ein Pfad, garantierter Award.
 *   3) Der "+X Punkte"-Chip aus member-push-reward-patch.js bleibt unberuehrt.
 *
 * Mobile-first: keine eigene UI, nur Verhalten. Kein MutationObserver.
 */
(function () {
'use strict';

if (!('Notification' in window)) return;

var KEY    = 'gl_push_asked';
var TS_KEY = 'gl_push_asked_ts';
var BAR_ID = 'gl-push-bar';
var YES_ID = 'gl-push-yes';

var _rewired = false;

function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
function set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }

function removeBar() {
    var bar = document.getElementById(BAR_ID);
    if (bar && bar.parentNode) bar.parentNode.removeChild(bar);
}

/** 1) Permission dauerhaft blockiert -> Banner hat keinen Zweck mehr. */
function deniedGuard() {
    if (Notification.permission !== 'denied') return false;
    if (get(KEY) !== 'denied') {
        set(KEY, 'denied');
        set(TS_KEY, String(Date.now()));
    }
    removeBar();
    return true;
}

/**
 * 2) Klick auf "Aktivieren" ueber den einheitlichen Opt-in-Pfad fuehren.
 * Capture + stopImmediatePropagation verhindert, dass der Original-onclick
 * einen zweiten, punktelosen Subscribe-Versuch startet.
 */
async function onYesClick(e) {
    var t = e.target;
    if (!t) return;
    var btn = (t.id === YES_ID) ? t : (t.closest ? t.closest('#' + YES_ID) : null);
    if (!btn) return;
    if (typeof window.GlPushOptin !== 'function') return; // Fallback: Original

    e.preventDefault();
    e.stopImmediatePropagation();

    btn.disabled = true;
    btn.style.opacity = '.6';

    var ok = false;
    try { ok = await window.GlPushOptin(); } catch (err) {}

    removeBar();

    if (ok) {
        set(KEY, 'yes');
        try { localStorage.removeItem(TS_KEY); } catch (err) {}
        try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (err) {}
    } else if (Notification.permission === 'denied') {
        set(KEY, 'denied');
        set(TS_KEY, String(Date.now()));
        if (typeof Toast !== 'undefined' && Toast.info) {
            Toast.info('Benachrichtigungen sind im Browser blockiert \u2014 bitte in den Website-Einstellungen erlauben.');
        }
    } else {
        // Abbruch oder Fehlschlag -> Snooze, Original-Logik uebernimmt
        set(KEY, 'later');
        set(TS_KEY, String(Date.now()));
    }
}

function rewire() {
    if (_rewired) return;
    _rewired = true;
    document.addEventListener('click', onYesClick, true);
}

// Sofort beim Laden: blockierte Browser gar nicht erst fragen lassen.
if (!deniedGuard()) rewire();

// Guard-Flag-Interval statt MutationObserver (CPU-Schutz).
setInterval(function () {
    if (deniedGuard()) return;
    rewire();
}, 1000);

window.__glPushBannerFix = '1.0';
})();
