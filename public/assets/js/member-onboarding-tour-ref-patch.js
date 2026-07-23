/**
 * member-onboarding-tour-ref-patch.js v1.0 (23.07.2026)
 *
 * BUGFIX: Ueber einen Empfehlungslink (/ref/{code}) geworbene Member sahen
 * KEINE Willkommenstour. Beim DS24-Kauf lief sie korrekt.
 *
 * Ursache:
 *   Der Auto-Start-Loop in member-onboarding-tour.js v1.5 ist an die Route
 *   gebunden:
 *       if(!isMember() || !onDash()) return;   // onDash: pathname==='/dashboard'
 *   DS24-Kaeufer werden nach dem Kauf direkt auf /dashboard geleitet -> Loop
 *   greift. Ref-Member landen dagegen auf der Ziel-Route des Ref-Links
 *   (Feed / Space / Startseite). Dort ist onDash() false, der Loop laeuft
 *   ins Leere und beendet sich, ohne dass autoChecked je gesetzt wird.
 *   Navigiert der Member spaeter per SPA-Router auf /dashboard, ist der
 *   Intervall bereits abgeraeumt -> Tour startet nie.
 *
 * Fix (additiv, Basisdatei bleibt unangetastet):
 *   Eigener Watcher, der unabhaengig von der Einstiegsroute prueft, ob der
 *   onboarding_tour-Task noch offen ist. Ist er offen und der Member ist
 *   NICHT auf /dashboard, wird einmalig dorthin navigiert (die Tour zeigt
 *   auf Dashboard-Elemente: Spaces-Strip, Feed, Punkte-Chip, Widgets).
 *   Ist er schon auf /dashboard, wird der vorhandene manuelle Start-Event
 *   'gl:start-onbtour' gefeuert.
 *
 * Respektiert:
 *   - localStorage gl_obtour_done (kein Neustart nach Abschluss/Skip)
 *   - offenes Welcome-Video-Popup (#member-welcome-modal)
 *   - Admins/SuperAdmins (nur member/free)
 *
 * Laedt NACH member-onboarding-tour.js.
 */
(function () {
'use strict';

if (typeof API === 'undefined') return;

var LS_KEY   = 'gl_obtour_done';
var LS_NAV   = 'gl_obtour_ref_nav';   // verhindert Navigations-Schleife
var _checked = false;

function isMember() {
    try {
        return typeof State !== 'undefined' && State.user &&
            (State.user.role === 'member' || State.user.role === 'free');
    } catch (e) { return false; }
}
function onDash()      { return location.pathname === '/dashboard'; }
function welcomeOpen() { return !!document.getElementById('member-welcome-modal'); }
function lsDone()      { try { return localStorage.getItem(LS_KEY) === '1'; } catch (e) { return false; } }
function navDone()     { try { return sessionStorage.getItem(LS_NAV) === '1'; } catch (e) { return false; } }
function markNav()     { try { sessionStorage.setItem(LS_NAV, '1'); } catch (e) {} }

/** Wartet bis das Welcome-Popup zu ist, dann Callback. */
function whenWelcomeClosed(cb) {
    var tries = 0;
    var t = setInterval(function () {
        tries++;
        if (tries > 600) { clearInterval(t); return; }
        if (welcomeOpen()) return;
        clearInterval(t);
        setTimeout(cb, 800);
    }, 1000);
}

function fireTour() {
    try { window.dispatchEvent(new CustomEvent('gl:start-onbtour')); } catch (e) {}
}

async function check() {
    if (_checked || lsDone()) return;
    if (!isMember()) return;
    if (typeof API.get !== 'function') return;

    _checked = true;

    // Offen? -> Backend ist die Quelle der Wahrheit
    try {
        var r = await API.get('/gamification/onboarding-checklist');
        var tasks = (r && r.tasks) || [];
        var task = null;
        for (var i = 0; i < tasks.length; i++) {
            if (tasks[i].key === 'onboarding_tour') { task = tasks[i]; break; }
        }
        if (!task) return;                 // Task existiert nicht -> nichts tun
        if (task.done) {                   // schon erledigt -> lokal markieren
            try { localStorage.setItem(LS_KEY, '1'); } catch (e) {}
            return;
        }
    } catch (e) { return; }                // Fehler -> kein Auto-Start

    // Task ist offen.
    if (onDash()) {
        // Basisdatei startet hier normalerweise selbst. Falls ihr Loop
        // bereits abgeraeumt war (Ref-Einstieg auf anderer Route), stossen
        // wir den manuellen Start an — startTour() ist gegen Doppelstart
        // durch das interne active-Flag geschuetzt.
        whenWelcomeClosed(fireTour);
        return;
    }

    // Nicht auf /dashboard (typischer Ref-Einstieg) -> einmalig dorthin.
    if (navDone()) return;
    markNav();
    whenWelcomeClosed(function () {
        if (onDash()) { fireTour(); return; }
        if (typeof Router !== 'undefined' && Router.navigate) {
            Router.navigate('/dashboard');
            setTimeout(fireTour, 1200);
        }
    });
}

// State.user ist beim Boot evtl. noch nicht geladen -> pollen.
var tries = 0;
var boot = setInterval(function () {
    tries++;
    if (tries > 60 || _checked || lsDone()) { clearInterval(boot); return; }
    if (typeof State === 'undefined' || !State.user) return;
    if (!isMember()) { clearInterval(boot); return; }   // Admins raus
    clearInterval(boot);
    check();
}, 500);

window.__glObtourRefPatch = '1.0';
})();
