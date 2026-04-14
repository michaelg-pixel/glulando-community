/**
 * glulando — Registration Gate Boot Patch v1.0
 * MUSS direkt nach app.js laden (vor Auth.init() await resolved).
 * Verhindert /login-Redirect wenn Registration Gate noch nicht abgeschlossen.
 * 20260414-v001
 */
(function() {
'use strict';

if (localStorage.getItem('gl_reg_gate_done')) return;
if (localStorage.getItem('gl_token')) return;

var host = location.hostname;
var isGateable = host === 'glulando.de' ||
    (host.includes('.glulando.de') && !['www','app','bridge'].includes(host.split('.')[0]));
if (!isGateable) return;

if (typeof Router === 'undefined') return;

function isLoginPath(p) {
    return p === '/login' || p === '/login/' || (p && p.startsWith('/login?'));
}

// 1) Router.navigate — blockiere /login komplett
var origNav = Router.navigate.bind(Router);
Router.navigate = function(path, replace) {
    if (isLoginPath(path) && !localStorage.getItem('gl_reg_gate_done') && !localStorage.getItem('gl_token')) {
        console.log('[RegGateBootPatch] navigate /login blocked');
        return Promise.resolve();
    }
    return origNav(path, replace);
};

// 2) Router.resolve — auth-Routes nicht zu /login redirecten
var origResolve = Router.resolve.bind(Router);
Router.resolve = async function() {
    if (localStorage.getItem('gl_reg_gate_done') || localStorage.getItem('gl_token')) {
        return origResolve();
    }
    var path = location.pathname;
    var matched = null;
    for (var pattern in Router.routes) {
        var regex = new RegExp('^' + pattern.replace(/:(\w+)/g, '(?<$1>[^/]+)') + '$');
        var m = path.match(regex);
        if (m) { matched = Router.routes[pattern]; break; }
    }
    if (!matched) return;
    if (matched.auth && !State.token) {
        // Auth required but no token — don't redirect, show empty page for gate
        var app = document.getElementById('app');
        if (app) app.innerHTML = '<div style="min-height:100vh;"></div>';
        console.log('[RegGateBootPatch] auth route without token, waiting for gate');
        return;
    }
    return origResolve();
};

// Selbstzerstoerung bei Login/Gate-Abschluss
window.addEventListener('storage', function(e) {
    if (e.key === 'gl_reg_gate_done' || e.key === 'gl_token') {
        Router.navigate = origNav;
        Router.resolve = origResolve;
    }
});
})();
