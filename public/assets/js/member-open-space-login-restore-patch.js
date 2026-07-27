/**
 * member-open-space-login-restore-patch.js v1.1
 * Problem: Danke-Seiten (Tool-/Space-Kauf) und Pushes linken auf
 * /dashboard?openSpace=X. Ist der User NICHT eingeloggt, leitet der SPA-Guard
 * auf /login und der openSpace-Parameter geht verloren -> man landet nach dem
 * Login im Default statt im Space.
 *
 * v1.1 (27.07.2026): FIX — Deep-Link ging fuer ADMIN/SUPERADMIN verloren
 *   (gleiche Ursache wie community-wa-open-post-login-restore-patch v1.1).
 *   Die RESTORE-Schleife verlangte location.pathname === '/dashboard'.
 *   Nach dem Login landen Admins auf /admin/home, SuperAdmins auf
 *   /superadmin (Router.homeForRole) -> Bedingung nie wahr, Schleife lief
 *   2 Min leer, Pending wurde verworfen.
 *   Jetzt:
 *     - eingeloggt + noch im Auth-Flow  -> weiter warten
 *     - eingeloggt + auf /dashboard     -> Space direkt oeffnen (wie bisher)
 *     - eingeloggt + anderer Pfad       -> harte Navigation auf
 *       /dashboard?openSpace={sid}; dort uebernimmt
 *       community-wa-open-space-from-url.js unveraendert.
 *
 * Loesung:
 *  1) CAPTURE (beim Seiten-Parse, vor jedem Redirect): openSpace ohne Token
 *     -> localStorage gl_pending_open_space {sid, ts}, TTL 60 Min.
 *  2) RESTORE: Polling — sobald eingeloggt: Space oeffnen bzw. dorthin
 *     navigieren (Logik analog community-wa-open-space-from-url.js v2.0:
 *     warten auf WaDash + Initial-Open, switchSection('channels'),
 *     .wa-it[data-id="sp-X"] klicken), danach Pending loeschen.
 *
 * Ist der User bereits eingeloggt, greift weiterhin ausschliesslich
 * community-wa-open-space-from-url.js (dieser Patch capturet dann nichts).
 */
(function () {
'use strict';

var KEY = 'gl_pending_open_space';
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
    if (!d || !d.sid || !d.ts || (Date.now() - d.ts) > TTL) {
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
    var v = p.get('openSpace');
    if (v && /^\d+$/.test(v) && !getToken()) {
      localStorage.setItem(KEY, JSON.stringify({ sid: parseInt(v, 10), ts: Date.now() }));
    }
  } catch (e) {}
})();

// ── 2) RESTORE — nach Login den Space oeffnen ──
function openSpace(sid, done) {
  var tries = 0;
  var iv = setInterval(function () {
    if (typeof WaDash === 'undefined' || !WaDash.switchSection) {
      if (++tries > 75) { clearInterval(iv); done(false); } // ~15s
      return;
    }
    clearInterval(iv);
    // Warten bis autoOpenCommunity fertig (.wa-show-ct) oder 2s Timeout
    var t2 = 0;
    var iv2 = setInterval(function () {
      var shell = document.getElementById('wa-shell');
      if ((shell && shell.classList.contains('wa-show-ct')) || ++t2 > 10) {
        clearInterval(iv2);
        try { WaDash.switchSection('channels'); } catch (e) {}
        setTimeout(function () {
          var t3 = 0;
          var iv3 = setInterval(function () {
            var item = document.querySelector('.wa-it[data-id="sp-' + sid + '"]');
            if (item) { clearInterval(iv3); item.click(); done(true); return; }
            if (++t3 > 30) { clearInterval(iv3); done(false); } // ~6s
          }, 200);
        }, 250);
      }
    }, 200);
  }, 200);
}

(function restoreLoop() {
  if (!readPending()) return;
  var running = false;
  var ticks = 0;
  var iv = setInterval(function () {
    if (++ticks > 240) { clearInterval(iv); return; } // max ~2 Min beobachten
    if (running) return;
    var pending = readPending();
    if (!pending) { clearInterval(iv); return; }
    if (!getToken()) return;                             // noch nicht eingeloggt
    if (AUTH_PATH_RX.test(location.pathname || '')) return; // Login-Flow laeuft noch

    // Wenn openSpace bereits in der URL steht, uebernimmt das Original-Skript
    try {
      if (new URLSearchParams(location.search).get('openSpace')) {
        clearPending(); clearInterval(iv); return;
      }
    } catch (e) {}

    // v1.1: Nicht auf /dashboard (z.B. Admin auf /admin/home) -> hart dorthin
    // navigieren. Pending VORHER loeschen -> keine Schleife nach dem Reload.
    if (location.pathname !== '/dashboard') {
      var sid = pending.sid;
      clearPending();
      clearInterval(iv);
      try { location.replace('/dashboard?openSpace=' + sid); } catch (e) {}
      return;
    }

    running = true;
    openSpace(pending.sid, function () {
      clearPending();
      clearInterval(iv);
    });
  }, 500);
})();

})();
