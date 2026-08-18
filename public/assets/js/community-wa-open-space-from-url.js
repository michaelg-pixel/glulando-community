/**
 * community-wa-open-space-from-url.js v3.0
 *
 * A) URL-Handler: liest ?openSpace=NN und oeffnet den Space in der WA-Shell.
 * B) NEU v3.0: Klick-Interceptor fuer Space-Links im Feed/Kommentar.
 *
 * Problem v2.0: renderContent() linkified KI-Links als
 *   <a href="https://community.glulando.de/dashboard?openSpace=59" target="_blank">
 * Sitzt der User auf einem ANDEREN Host (z.B. glulando.de/dashboard oder einer
 * anderen Tenant-Subdomain), ist der neue Tab eine fremde Origin -> localStorage
 * (gl_token) ist dort leer -> SPA-Guard schickt auf die Login-/Magic-Link-Seite.
 * Ergebnis: "Link fuehrt nicht in den Space, sondern auf die Anmeldeseite."
 *
 * Fix v3.0: Klicks auf *.glulando.de-Links mit ?openSpace=NN werden abgefangen.
 *   1) Bereits auf /dashboard + WaDash da  -> Space direkt in-app oeffnen (kein Reload)
 *   2) sonst / Space nicht gefunden        -> SAME-ORIGIN-Navigation auf
 *                                             /dashboard?openSpace=NN
 * Damit bleibt die Session immer erhalten. Ctrl/Cmd/Middle-Click bleiben nativ.
 *
 * v2.0: Race-Condition gefixt (autoOpenCommunity vs. switchSection).
 */
(function(){
'use strict';

/* ---------- Helpers ---------- */

function getParam(){
    try{
        var p = new URLSearchParams(location.search);
        var v = p.get('openSpace');
        return v && /^\d+$/.test(v) ? parseInt(v, 10) : null;
    } catch(e){ return null; }
}

function clearParam(){
    try{
        var u = new URL(location.href);
        u.searchParams.delete('openSpace');
        history.replaceState({}, '', u.pathname + (u.search || '') + (u.hash || ''));
    } catch(e){}
}

function waitForWaDash(cb){
    var tries = 0;
    var iv = setInterval(function(){
        if (typeof WaDash !== 'undefined' && WaDash.switchSection) {
            clearInterval(iv);
            cb();
            return;
        }
        if (++tries > 50) { clearInterval(iv); clearParam(); } // ~10s
    }, 200);
}

function waitForInitialOpen(cb){
    // autoOpenCommunity setzt .wa-show-ct auf #wa-shell.
    var tries = 0;
    var iv = setInterval(function(){
        var shell = document.getElementById('wa-shell');
        if (shell && shell.classList.contains('wa-show-ct')) {
            clearInterval(iv);
            cb();
            return;
        }
        if (++tries > 10) { clearInterval(iv); cb(); } // ~2s Timeout
    }, 200);
}

function pollAndClickItem(sid){
    var tries = 0;
    var iv = setInterval(function(){
        var item = document.querySelector('.wa-it[data-id="sp-' + sid + '"]');
        if (item) {
            clearInterval(iv);
            item.click();
            clearParam();
            return;
        }
        if (++tries > 30) { clearInterval(iv); clearParam(); } // ~6s
    }, 200);
}

function run(sid){
    waitForWaDash(function(){
        waitForInitialOpen(function(){
            try { WaDash.switchSection('channels'); } catch(e){}
            setTimeout(function(){ pollAndClickItem(sid); }, 250);
        });
    });
}

/* ---------- A) URL-Handler ---------- */

function init(){
    if (location.pathname !== '/dashboard') return;
    var sid = getParam();
    if (!sid) return;

    if (document.readyState === 'complete') {
        run(sid);
    } else {
        window.addEventListener('load', function(){ run(sid); });
    }
}

init();

/* ---------- B) Klick-Interceptor (v3.0) ---------- */

function gotoSameOrigin(sid){
    try { location.href = '/dashboard?openSpace=' + sid; }
    catch(e){ location.assign('/dashboard?openSpace=' + sid); }
}

/** Versucht den Space ohne Reload zu oeffnen; Fallback = Navigation. */
function openInApp(sid){
    if (location.pathname !== '/dashboard' ||
        typeof WaDash === 'undefined' || !WaDash.switchSection) {
        gotoSameOrigin(sid);
        return;
    }
    try { WaDash.switchSection('channels'); } catch(e){ gotoSameOrigin(sid); return; }

    var tries = 0;
    var iv = setInterval(function(){
        var item = document.querySelector('.wa-it[data-id="sp-' + sid + '"]');
        if (item) {
            clearInterval(iv);
            item.click();
            try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch(e){}
            return;
        }
        // ~3s: Space gehoert evtl. zu einer anderen Community -> harter Weg
        if (++tries > 15) { clearInterval(iv); gotoSameOrigin(sid); }
    }, 200);
}

/** Liest openSpace-ID aus einem Anchor — nur fuer glulando.de-Hosts. */
function sidFromAnchor(a){
    var href = a.getAttribute('href') || '';
    if (href.indexOf('openSpace') === -1) return null;
    try {
        var u = new URL(href, location.origin);
        if (!/(^|\.)glulando\.de$/i.test(u.hostname)) return null;
        if (u.pathname !== '/dashboard') return null;
        var v = u.searchParams.get('openSpace');
        return (v && /^\d+$/.test(v)) ? parseInt(v, 10) : null;
    } catch(e){ return null; }
}

document.addEventListener('click', function(e){
    // Modifier-/Mittelklick: natives Verhalten (neuer Tab) nicht kapern
    if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    var t = e.target;
    if (!t || !t.closest) return;
    var a = t.closest('a[href*="openSpace"]');
    if (!a) return;
    var sid = sidFromAnchor(a);
    if (!sid) return;
    e.preventDefault();
    openInApp(sid);
}, true);

})();
