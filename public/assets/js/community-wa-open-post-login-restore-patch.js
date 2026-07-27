/**
 * community-wa-open-post-login-restore-patch.js v1.1
 * Problem: Push-Notifications linken auf /dashboard?openPost=X. Ist die
 * Session beim Klick abgelaufen (typisch bei PWA nach Stunden), leitet der
 * SPA-Guard auf /login und der openPost-Parameter geht verloren -> Post
 * oeffnet nie ("Link funktioniert nicht").
 *
 * v1.1 (27.07.2026): FIX — Deep-Link ging fuer ADMIN/SUPERADMIN verloren.
 *   Die RESTORE-Schleife wartete auf location.pathname === '/dashboard'.
 *   Nach dem Login landen Admins aber auf /admin/home und SuperAdmins auf
 *   /superadmin (Router.homeForRole). Die Bedingung wurde nie wahr, die
 *   Schleife lief 2 Min leer und der gemerkte Post wurde verworfen — der
 *   Push-Klick "leitete nicht weiter". Jetzt: es wird nur noch geprueft,
 *   dass der Login-Flow abgeschlossen ist (Token vorhanden UND kein
 *   Auth-Pfad mehr). Von dort aus wird hart auf /dashboard?openPost={pid}
 *   navigiert — unabhaengig von der Rolle.
 *
 * Loesung (analog member-open-space-login-restore-patch.js):
 *  1) CAPTURE (synchron beim Parse, vor jedem Redirect): openPost ohne Token
 *     -> localStorage gl_pending_open_post {pid, ts}, TTL 60 Min.
 *  2) RESTORE: Polling — sobald eingeloggt UND Auth-Flow verlassen:
 *     harte Navigation auf /dashboard?openPost={pid}.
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

/* v1.1: Pfade, auf denen der Login-/Registrierungs-Flow noch laeuft.
   Solange wir hier stehen, wird NICHT navigiert. */
var AUTH_PATH_RX = /^\/(login|register|signup|verify-email|verify|reset-password|forgot-password|onboarding)(\/|$)/;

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
    if (!getToken()) return;                             // noch nicht eingeloggt
    if (AUTH_PATH_RX.test(location.pathname || '')) return; // Login-Flow laeuft noch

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
