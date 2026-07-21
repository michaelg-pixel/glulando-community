/**
 * community-wa-open-post-login-restore-patch.js v1.0
 * Problem: Push-Notifications linken auf /dashboard?openPost=X. Ist die
 * Session beim Klick abgelaufen (typisch bei PWA nach Stunden), leitet der
 * SPA-Guard auf /login und der openPost-Parameter geht verloren -> Post
 * oeffnet nie ("Link funktioniert nicht").
 *
 * Loesung (analog member-open-space-login-restore-patch.js):
 *  1) CAPTURE (synchron beim Parse, vor jedem Redirect): openPost ohne Token
 *     -> localStorage gl_pending_open_post {pid, ts}, TTL 60 Min.
 *  2) RESTORE: Polling — sobald eingeloggt UND auf /dashboard OHNE
 *     openPost-Param: harte Navigation auf /dashboard?openPost={pid}.
 *     Danach uebernimmt das bestehende community-wa-open-post-from-url.js
 *     (Feed-Scroll + Highlight) unveraendert.
 *
 * Ist der User bereits eingeloggt, capturet dieser Patch nichts und das
 * Original-Skript greift wie bisher.
 */
(function () {
'use strict';

var KEY = 'gl_pending_open_post';
var TTL = 60 * 60 * 1000; // 60 Min

function getToken() {
  try {
    if (typeof State !== 'undefined' && State.token) return State.token;
    return localStorage.getItem('gl_token') || '';
  } catch (e) { return ''; }
}

function readPending() {
  try {
    var raw = localStorage.getItem(KEY);
    if (!raw) return null;
    var d = JSON.parse(raw);
    if (!d || !d.pid || !d.ts || (Date.now() - d.ts) > TTL) {
      localStorage.removeItem(KEY);
      return null;
    }
    return d;
  } catch (e) { return null; }
}

function clearPending() { try { localStorage.removeItem(KEY); } catch (e) {} }

// ── 1) CAPTURE — synchron beim Parse, bevor ein Guard redirecten kann ──
(function capture() {
  try {
    var p = new URLSearchParams(location.search);
    var v = p.get('openPost');
    if (v && /^\d+$/.test(v) && !getToken()) {
      localStorage.setItem(KEY, JSON.stringify({ pid: parseInt(v, 10), ts: Date.now() }));
    }
  } catch (e) {}
})();

// ── 2) RESTORE — nach Login den Deep-Link erneut ansteuern ──
(function restoreLoop() {
  if (!readPending()) return;
  var ticks = 0;
  var iv = setInterval(function () {
    if (++ticks > 240) { clearInterval(iv); return; } // max ~2 Min beobachten
    var pending = readPending();
    if (!pending) { clearInterval(iv); return; }
    if (!getToken()) return;                      // noch nicht eingeloggt
    if (location.pathname !== '/dashboard') return; // Login-Flow laeuft noch

    // Steht openPost bereits in der URL, uebernimmt das Original-Skript.
    try {
      if (new URLSearchParams(location.search).get('openPost')) {
        clearPending(); clearInterval(iv); return;
      }
    } catch (e) {}

    // Pending VOR der Navigation loeschen -> keine Schleife nach Reload.
    var pid = pending.pid;
    clearPending();
    clearInterval(iv);
    try { location.replace('/dashboard?openPost=' + pid); } catch (e) {}
  }, 500);
})();

})();
