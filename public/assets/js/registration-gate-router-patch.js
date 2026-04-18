/**
 * glulando — Registration Gate Router Patch v1.2
 * v1.2: KRITISCHER FIX - Patch wird NUR noch auf Registrierungs-Pfaden aktiv.
 *       Vorher: Blockte /login IMMER wenn kein Token da war → Rödeln auf jeder
 *       Seite, auf der der User nicht eingeloggt war (z.B. Cross-Subdomain,
 *       Inkognito, abgelaufene Session).
 *       Jetzt: greift nur wenn der User auf /register*, /signup*, /welcome*,
 *       /guest*, /onboarding* oder /verify* startet - also tatsaechlich im
 *       Registrations-Flow. Auf /admin/*, /superadmin/*, /dashboard* etc.
 *       wird Navigation zu /login normal durchgelassen.
 *
 * Faengt history.pushState/replaceState ab und blockiert den
 * Redirect zu /login wenn der Registration-Gate aktiv sein soll.
 * Muss VOR app.js laden (frueh in scripts.json).
 *
 * 20260418-v003
 */
(function() {
'use strict';

// Gate schon abgeschlossen oder User eingeloggt? → nichts tun
if (localStorage.getItem('gl_reg_gate_done')) return;
if (localStorage.getItem('gl_token')) return;

// v1.2: Nur auf tatsaechlichen Registrierungs-Pfaden aktiv werden.
// Sonst blockiert der Patch den Login-Redirect auf ALLEN Seiten ohne Token.
var _initialPath = location.pathname;
function _isRegFlowPath(path) {
    if (!path) return false;
    return path.startsWith('/register')
        || path.startsWith('/signup')
        || path.startsWith('/welcome')
        || path.startsWith('/guest')
        || path.startsWith('/onboarding')
        || path.startsWith('/verify');
}
if (!_isRegFlowPath(_initialPath)) {
    // Nicht im Reg-Flow - Patch bleibt inaktiv
    return;
}

var blocked = false;

function isLoginPath(url) {
    if (!url) return false;
    var s = String(url);
    return s === '/login' || s.startsWith('/login?') || s.includes('#/login') ||
           s.includes('#login');
}

// v1.2: Zusaetzlicher Runtime-Check - wenn der User im Laufe der Session
// den Reg-Flow verlaesst (z.B. durch manuelle URL-Eingabe), Patch beenden
function _stillInRegFlow() {
    return _isRegFlowPath(location.pathname);
}

// history.pushState patchen
var origPush = history.pushState;
history.pushState = function(state, title, url) {
    if (!_stillInRegFlow()) return origPush.apply(this, arguments);
    if (isLoginPath(url) && !localStorage.getItem('gl_reg_gate_done') && !localStorage.getItem('gl_token')) {
        if (!blocked) {
            blocked = true;
            console.log('[RegGatePatch] pushState /login blockiert');
        }
        return;
    }
    return origPush.apply(this, arguments);
};

// history.replaceState patchen
var origReplace = history.replaceState;
history.replaceState = function(state, title, url) {
    if (!_stillInRegFlow()) return origReplace.apply(this, arguments);
    if (isLoginPath(url) && !localStorage.getItem('gl_reg_gate_done') && !localStorage.getItem('gl_token')) {
        if (!blocked) {
            blocked = true;
            console.log('[RegGatePatch] replaceState /login blockiert');
        }
        return;
    }
    return origReplace.apply(this, arguments);
};

// Fallback: auch Router.navigate abfangen sobald verfuegbar
var patchDone = false;
var obs = new MutationObserver(function() {
    if (patchDone) return;
    if (typeof Router !== 'undefined' && Router.navigate) {
        patchDone = true;
        obs.disconnect();
        var origNav = Router.navigate.bind(Router);
        Router.navigate = function(path, opts) {
            if (!_stillInRegFlow()) return origNav(path, opts);
            if (isLoginPath(path) && !localStorage.getItem('gl_reg_gate_done') && !localStorage.getItem('gl_token')) {
                console.log('[RegGatePatch] Router.navigate /login blockiert');
                return;
            }
            return origNav(path, opts);
        };
    }
});
obs.observe(document.documentElement, { childList: true, subtree: true });
setTimeout(function() { obs.disconnect(); }, 10000);

// Selbstzerstoerung: Wenn Gate abgeschlossen, Patches entfernen
window.addEventListener('storage', function(e) {
    if (e.key === 'gl_reg_gate_done' || e.key === 'gl_token') {
        history.pushState = origPush;
        history.replaceState = origReplace;
        patchDone = true;
        obs.disconnect();
    }
});
})();
