/**
 * member-onboarding-tour-ref-patch.js v2.1 (19.08.2026)
 *
 * v2.1 BUGFIX "Kurs blitzt auf, dann Feed":
 *   Wer ueber /ref/{code} mit Willkommensgeschenk (Kurs/Einblick) kam, wurde
 *   nach dem Double-Opt-in korrekt in den Kurs geleitet — und von GENAU DIESEM
 *   Patch nach ~1 Sekunde per Router.navigate('/dashboard') wieder herausgeholt.
 *   v2.0 kannte nur zwei Zustaende: "auf /dashboard" oder "woanders -> hin
 *   navigieren". Die Kurs-Route ist aber kein Umweg, sondern das eingeloeste
 *   Versprechen des Einladungslinks. Das Geschenk war damit faktisch nicht
 *   erlebbar.
 *   Jetzt: auf /courses/... wird NICHT navigiert und NICHT gestartet — der
 *   Patch wartet nur. Verloren geht nichts:
 *     - im Player uebernimmt course-player-tour-patch.js (4-Schritt-Tour,
 *       letzter Schritt fuehrt selbst in die Community und startet dort die
 *       grosse Tour),
 *     - verlaesst der Member den Kurs innerhalb der Beobachtungszeit, greift
 *       der bisherige Weg unveraendert,
 *     - sonst startet die Tour beim naechsten Besuch (kein done-Flag gesetzt).
 *   Analog zum Kurs-Player-Guard in member-welcome-popup.js v1.7.
 *
 * v2.0: V1.0 hat nicht gegriffen. Neu-Implementierung mit aktivem Warten
 *       statt fester Timeouts, plus eigenem Start-Pfad.
 *
 * BUGFIX: Ueber /ref/{code} geworbene Member sahen KEINE Willkommenstour.
 * Beim DS24-Kauf lief sie korrekt.
 *
 * Ursachen (verifiziert):
 *  1) Der Auto-Start in member-onboarding-tour.js v1.5 ist an die Route
 *     gebunden:  if(!isMember() || !onDash()) return;
 *     DS24-Kaeufer landen direkt auf /dashboard -> Loop greift.
 *     Ref-Member landen auf der Ziel-Route des Ref-Links -> der Loop
 *     laeuft leer und wird beim ersten Tick mit geladenem State.user
 *     abgeraeumt, ohne je gestartet zu haben.
 *  2) startTour() bricht sofort ab, wenn beim Aufruf !onDash() gilt oder
 *     das Welcome-Popup noch offen ist. Ein fixes setTimeout nach
 *     Router.navigate('/dashboard') ist daher unzuverlaessig — je nach
 *     Boot-/Render-Dauer ist die Route noch nicht umgeschaltet.
 *
 * Fix (additiv, Basisdatei bleibt unangetastet):
 *   - Backend entscheidet, ob die Tour noch offen ist (onboarding_tour).
 *   - Ist der Member nicht auf /dashboard, wird dorthin navigiert und
 *     danach AKTIV gepollt, bis (a) die Route wirklich /dashboard ist,
 *     (b) das Welcome-Popup zu ist und (c) ein Ziel-Element der Tour im
 *     DOM sichtbar ist. Erst dann wird gestartet.
 *   - Start erfolgt ueber das Event 'gl:start-onbtour' (Basisdatei) und
 *     ist gegen Doppelstart durch deren internes active-Flag geschuetzt.
 *
 * Respektiert: localStorage gl_obtour_done, Welcome-Popup, Kurs-Routen,
 * nur member/free. Laedt NACH member-onboarding-tour.js.
 */
(function () {
'use strict';

if (typeof API === 'undefined') return;

var LS_DONE = 'gl_obtour_done';
var SS_TRY  = 'gl_obtour_ref_try';   // 1x pro Session/Tab
var _ran    = false;

/* v2.1: Kurs-Seite UND Kurs-Player. Dort hat dieser Patch nichts verloren. */
var COURSE_RX = /^\/courses(\/|$)/;

function isMember() {
    try {
        return typeof State !== 'undefined' && State.user &&
            (State.user.role === 'member' || State.user.role === 'free');
    } catch (e) { return false; }
}
function onDash()      { return location.pathname === '/dashboard'; }
function onCourse()    { try { return COURSE_RX.test(location.pathname || ''); } catch (e) { return false; } }
function welcomeOpen() { return !!document.getElementById('member-welcome-modal'); }
function tourOpen()    { return !!document.getElementById('gl-onbtour-overlay'); }
function lsDone()      { try { return localStorage.getItem(LS_DONE) === '1'; } catch (e) { return false; } }
function setDone()     { try { localStorage.setItem(LS_DONE, '1'); } catch (e) {} }
function triedThisSession() { try { return sessionStorage.getItem(SS_TRY) === '1'; } catch (e) { return false; } }
function markTried()   { try { sessionStorage.setItem(SS_TRY, '1'); } catch (e) {} }

function visible(el) {
    if (!el) return false;
    var r = el.getBoundingClientRect();
    return r.width > 4 && r.height > 4 && r.bottom > 0 && r.top < window.innerHeight;
}

/**
 * Mindestens ein Ziel des ersten Tour-Schritts muss da sein, sonst
 * ueberspringt die Tour reihenweise Schritte und wirkt "kaputt".
 * Erster Step zeigt auf die Spaces-Leiste; als Fallback reicht der Feed.
 */
function targetReady() {
    var sel = ['#wa-spaces-strip', '#wa-spaces-strip-desk', '#wa-items', '#m-rew-chip'];
    for (var i = 0; i < sel.length; i++) {
        if (visible(document.querySelector(sel[i]))) return true;
    }
    return false;
}

function fire() {
    try { window.dispatchEvent(new CustomEvent('gl:start-onbtour')); } catch (e) {}
}

/**
 * Wartet aktiv auf startfaehige Bedingungen und feuert dann.
 * max ~60s, Intervall 500ms.
 */
function startWhenReady() {
    var n = 0;
    var iv = setInterval(function () {
        n++;
        if (n > 120) { clearInterval(iv); return; }
        if (lsDone() || tourOpen()) { clearInterval(iv); return; }
        if (onCourse()) return;         // v2.1: Kurs nie unterbrechen
        if (!onDash()) return;          // Router noch nicht umgeschaltet
        if (welcomeOpen()) return;      // Welcome-Video laeuft noch
        if (!targetReady()) return;     // Dashboard noch nicht gerendert
        clearInterval(iv);
        setTimeout(fire, 600);          // kurz setzen lassen
    }, 500);
}

async function run() {
    if (_ran || lsDone() || triedThisSession()) return;
    if (!isMember() || typeof API.get !== 'function') return;
    _ran = true;

    // Backend = Quelle der Wahrheit
    try {
        var r = await API.get('/gamification/onboarding-checklist');
        var tasks = (r && r.tasks) || [];
        var task = null;
        for (var i = 0; i < tasks.length; i++) {
            if (tasks[i].key === 'onboarding_tour') { task = tasks[i]; break; }
        }
        if (task && task.done) { setDone(); return; }
        // task fehlt -> trotzdem versuchen (Checkliste kann leer sein,
        // die Tour selbst ist davon unabhaengig sinnvoll)
    } catch (e) { return; }

    markTried();

    if (onDash()) { startWhenReady(); return; }

    // Ref-Einstieg auf anderer Route -> auf /dashboard wechseln.
    // Erst NACH dem Welcome-Popup navigieren, damit es nicht abgeschnitten wird.
    var n = 0;
    var wait = setInterval(function () {
        n++;
        if (n > 120) { clearInterval(wait); return; }
        if (lsDone() || tourOpen()) { clearInterval(wait); return; }
        // v2.1: Solange der Geworbene im Kurs ist, passiert NICHTS. Kein
        // Navigieren, kein Abbruch — verlaesst er den Kurs, greift der
        // bisherige Weg; bleibt er drin, startet die Tour spaeter.
        if (onCourse()) return;
        if (welcomeOpen()) return;
        clearInterval(wait);
        if (onDash()) { startWhenReady(); return; }
        if (typeof Router !== 'undefined' && Router.navigate) {
            try { Router.navigate('/dashboard'); } catch (e) {}
        }
        startWhenReady();
    }, 500);
}

// State.user kann beim Ref-Flow spaet kommen -> grosszuegig pollen (~60s)
var tries = 0;
var boot = setInterval(function () {
    tries++;
    if (tries > 120 || _ran || lsDone()) { clearInterval(boot); return; }
    if (typeof State === 'undefined' || !State.user) return;
    if (!isMember()) { clearInterval(boot); return; }   // Admins raus
    if (onCourse()) return;   // v2.1: im Kurs gar nicht erst anlaufen
    clearInterval(boot);
    run();
}, 500);

window.__glObtourRefPatch = '2.1';
})();
