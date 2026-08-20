/**
 * course-tour-guard-patch.js v1.0 (20.08.2026)
 *
 * PROBLEM: Wer ueber einen Werbelink (/ref/{code}) kommt und nach dem
 * Double-Opt-in direkt im geschenkten Kurs landet (verify-email.js v1.2 ->
 * /courses/{slug}/learn), sah dort eine Willkommenstour mit Spotlight-Boxen.
 * Die Boxen zeigen auf Community-Elemente (Sidebar-Links, Feed, Spaces), die
 * es im Player-Shell nicht gibt: dunkles Overlay ueber dem Video, nichts
 * anklickbar. Das Geschenk-Erlebnis war damit im ersten Moment kaputt.
 *
 * FIX (rein additiv, keine Basisdatei angefasst) — nur auf /courses/...:
 *   1) #gl-tour-overlay   (member-engagement.js, Legacy-Tour, laeuft
 *      routen-unabhaengig 3s nach Load) wird entfernt. Sie zeigt auf
 *      [href="/dashboard"|"/chat"|"/feed"|"/courses"] und kann im Player
 *      grundsaetzlich nicht funktionieren. z-index-Reste der Targets werden
 *      wie in community-widget-tour-conflict-patch.js zurueckgesetzt.
 *      Es wird KEIN tour-complete gesendet -> die richtige Tour bleibt offen.
 *   2) #gl-onbtour-overlay (grosse Community-Tour) wird auf Kurs-Routen
 *      entfernt, falls sie dort je auftaucht. Sie gehoert ins Dashboard.
 *   3) #gl-cptour-overlay (course-player-tour-patch.js) bleibt fuer Kaeufer
 *      unveraendert — sie ist genau fuer den Player gebaut. NUR fuer
 *      Werbelink-Geworbene mit Willkommensgeschenk wird sie deaktiviert
 *      (localStorage gl_cptour_done), damit sie ausschliesslich ihr Video
 *      sehen. Erkennung ueber die vom ReferralGiftGrantService erzeugte
 *      Benachrichtigung type='welcome_gift' (1 Request pro Session).
 *
 * Die grosse Willkommenstour geht NICHT verloren: sie startet regulaer beim
 * ersten Besuch des Dashboards (member-onboarding-tour.js v2.5 +
 * member-onboarding-tour-ref-patch.js v2.1).
 *
 * KEIN MutationObserver (CPU-Guard), Polling via setInterval.
 */
(function () {
'use strict';

if (window.__glCourseTourGuard) return;
window.__glCourseTourGuard = '1.0';

var COURSE_RX = /^\/courses(\/|$)/;
var SS_GIFT   = 'gl_gift_recv';      // '1' = Geschenk-Empfaenger, '0' = nein
var LS_CPT    = 'gl_cptour_done';
var asked     = false;

function onCourse() {
    try { return COURSE_RX.test(location.pathname || ''); } catch (e) { return false; }
}
function ssGet(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
function ssSet(k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} }
function cptDone() { try { return localStorage.getItem(LS_CPT) === '1'; } catch (e) { return false; } }
function setCptDone() { try { localStorage.setItem(LS_CPT, '1'); } catch (e) {} }

function isMember() {
    try {
        return typeof State !== 'undefined' && State.user &&
            (State.user.role === 'member' || State.user.role === 'free');
    } catch (e) { return false; }
}

/** Legacy-Tour: z-index/position der hervorgehobenen Links zuruecksetzen. */
function resetLegacyTargets() {
    var sel = 'a[href="/dashboard"],a[href="/chat"],a[href="/feed"],a[href="/courses"]';
    var list = document.querySelectorAll(sel);
    for (var i = 0; i < list.length; i++) {
        var el = list[i];
        if (el.style && el.style.zIndex === '10001') {
            el.style.zIndex = '';
            el.style.position = '';
        }
    }
}

function killLegacy() {
    var ov = document.getElementById('gl-tour-overlay');
    if (!ov) return;
    resetLegacyTargets();
    try { ov.remove(); } catch (e) {}
    // Bewusst KEIN /engagement/tour-complete: der Member soll die richtige
    // Tour spaeter im Dashboard noch bekommen.
}

function killBigTour() {
    var ov = document.getElementById('gl-onbtour-overlay');
    if (ov) { try { ov.remove(); } catch (e) {} }
}

function killPlayerTour() {
    var ov = document.getElementById('gl-cptour-overlay');
    if (ov) { try { ov.remove(); } catch (e) {} }
}

/**
 * Einmal pro Session: Ist der eingeloggte User ein Werbelink-Geworbener mit
 * Willkommensgeschenk? Beleg ist die In-App-Benachrichtigung 'welcome_gift'.
 * Fail-silent: im Zweifel wird NICHTS deaktiviert.
 */
function checkGift() {
    if (asked || ssGet(SS_GIFT) !== null) return;
    if (typeof API === 'undefined' || typeof API.get !== 'function') return;
    if (!isMember()) return;
    asked = true;

    API.get('/notifications?limit=20').then(function (r) {
        var list = (r && r.notifications) || [];
        var hit = false;
        for (var i = 0; i < list.length; i++) {
            if (list[i] && list[i].type === 'welcome_gift') { hit = true; break; }
        }
        ssSet(SS_GIFT, hit ? '1' : '0');
        if (hit) { setCptDone(); killPlayerTour(); }
    }).catch(function () { asked = false; });
}

function tick() {
    if (!onCourse()) return;
    killLegacy();
    killBigTour();
    if (ssGet(SS_GIFT) === '1') {
        if (!cptDone()) setCptDone();
        killPlayerTour();
        return;
    }
    checkGift();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', tick);
} else {
    tick();
}
setInterval(tick, 700);
})();
