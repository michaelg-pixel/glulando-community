/**
 * glulando — Registration Gate Router Patch v1.1
 * Faengt history.pushState/replaceState ab und blockiert den
 * Redirect zu /login wenn der Registration-Gate aktiv sein soll.
 * Muss VOR app.js laden (frueh in scripts.json).
 *
 * 20260414-v002
 */
(function() {
'use strict';

// Gate schon abgeschlossen oder User eingeloggt? → nichts tun
if (localStorage.getItem('gl_reg_gate_done')) return;
if (localStorage.getItem('gl_token')) return;

var blocked = false;

function isLoginPath(url) {
    if (!url) return false;
    var s = String(url);
    return s === '/login' || s.startsWith('/login?') || s.includes('#/login') ||
           s.includes('#login');
}

// history.pushState patchen
var origPush = history.pushState;
history.pushState = function(state, title, url) {
    if (isLoginPath(url) && !localStorage.getItem('gl_reg_gate_done') && !localStorage.getItem('gl_token')) {
        if (!blocked) {
            blocked = true;
            console.log('[RegGatePatch] pushState /login blockiert');
        }
        return; // Nicht navigieren
    }
    return origPush.apply(this, arguments);
};

// history.replaceState patchen
var origReplace = history.replaceState;
history.replaceState = function(state, title, url) {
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
            if (isLoginPath(path) && !localStorage.getItem('gl_reg_gate_done') && !localStorage.getItem('gl_token')) {
                console.log('[RegGatePatch] Router.navigate /login blockiert');
                return;
            }
            return origNav(path, opts);
        };
    }
});
obs.observe(document.documentElement, { childList: true, subtree: true });
// Timeout: Observer nach 10s aufgeben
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
