/**
 * glulando — Magic-Link Auth Patch v1.1
 * 07.08.2026
 *
 * v1.1: /login leitet jetzt ebenfalls auf /verify-email. Grund: der
 *   Abmelden-Button in der Community schickt den Member auf /login — also
 *   zurueck ins Passwort-Formular, obwohl er nie ein Passwort gesetzt hat.
 *   Statt jedem einzelnen Logout-Redirect nachzugehen (die stecken verteilt
 *   in mehreren Dateien), wird die Route selbst umgelenkt.
 *
 *   Der Passwort-Login bleibt vollstaendig erreichbar ueber /login?pw=1 —
 *   dieser Link steht auf der Zugangsseite. Nur so kommen Admins und alle,
 *   die ein Passwort gesetzt haben, weiterhin an das klassische Formular.
 *
 * Additiv, kein Umbau bestehender Dateien:
 *
 *  1. /register  -> Weiterleitung auf /verify-email (Ein-Feld-Zugang,
 *     keine Checkboxen). Query-Parameter (ref, utm_*) werden mitgenommen,
 *     damit Affiliate- und Kampagnen-Tracking nicht abreisst.
 *
 *  2. /login     -> Weiterleitung auf /verify-email, ausser bei ?pw=1.
 *     Auf /login?pw=1 zusaetzlich der Button "Ohne Passwort einloggen".
 *
 * Rueckbau: Zeile aus scripts.json entfernen. Keine Seiteneffekte.
 */
(function () {
  'use strict';

  var TARGET = '/verify-email';
  var KEEP = ['ref', 'ref_code', 'utm_source', 'utm_medium', 'utm_campaign', 'email'];

  function carryParams() {
    var src = new URLSearchParams(location.search);
    var out = new URLSearchParams();
    KEEP.forEach(function (k) {
      var v = src.get(k);
      if (v) out.set(k === 'ref' ? 'ref_code' : k, v);
    });
    var q = out.toString();
    return TARGET + (q ? '?' + q : '');
  }

  function path() {
    return (location.pathname || '').replace(/\/+$/, '') || '/';
  }

  // ─── 1. /register und /login umleiten ───
  function wantsPassword() {
    var q = new URLSearchParams(location.search);
    return q.get('pw') === '1';
  }

  function maybeRedirect() {
    var p = path();

    // app.glulando.de ist die Admin-Oberflaeche (Signup + Login fuer
    // Community-Kaeufer) — dort bleibt alles unveraendert.
    if (location.hostname === 'app.glulando.de') return false;

    if (p === '/register' || p === '/signup') {
      location.replace(carryParams());
      return true;
    }

    // v1.1: /login -> Zugangsseite, ausser der Passwort-Weg ist explizit
    // angefragt (?pw=1). Ohne das landet jeder Abmelde-Vorgang wieder im
    // Passwort-Formular.
    if (p === '/login' && !wantsPassword()) {
      location.replace(carryParams());
      return true;
    }

    return false;
  }

  if (maybeRedirect()) return;

  // ─── 2. /login um passwortlose Option ergaenzen ───
  var injected = false;

  function injectLoginOption() {
    if (injected) return;
    // Nur auf dem bewusst angesteuerten Passwort-Login (/login?pw=1) —
    // ohne ?pw=1 wurde oben bereits umgeleitet.
    if (path() !== '/login') return;

    // Anker: das Passwort-Feld. Ohne Formular kein Sinn.
    var pw = document.querySelector('input[type="password"]');
    if (!pw) return;

    var form = pw.closest('form') || pw.parentElement;
    if (!form || document.getElementById('gl-magic-cta')) return;

    var wrap = document.createElement('div');
    wrap.id = 'gl-magic-cta';
    wrap.style.cssText = 'margin-top:18px;text-align:center;';

    var sep = document.createElement('div');
    sep.textContent = 'oder';
    sep.style.cssText = 'font-size:12px;color:#94a3b8;margin-bottom:12px;';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = 'Ohne Passwort einloggen';
    btn.style.cssText = [
      'display:block', 'width:100%', 'padding:14px 20px', 'font-size:15px',
      'font-weight:600', 'cursor:pointer', 'border-radius:12px',
      'border:1.5px solid #cbd5e1', 'background:#fff', 'color:#334155',
      'font-family:inherit', '-webkit-appearance:none'
    ].join(';');

    btn.addEventListener('click', function () {
      var mail = '';
      var em = document.querySelector('input[type="email"]')
            || document.querySelector('input[name="email"]');
      if (em && em.value && em.value.indexOf('@') > 0) mail = em.value.trim();
      var url = TARGET + (mail ? '?email=' + encodeURIComponent(mail) : '');
      location.href = url;
    });

    wrap.appendChild(sep);
    wrap.appendChild(btn);
    form.appendChild(wrap);
    injected = true;
  }

  // SPA: Seite wird nachtraeglich gerendert -> beobachten statt einmal pruefen.
  function boot() {
    injectLoginOption();
    try {
      var mo = new MutationObserver(function () {
        if (maybeRedirect()) { mo.disconnect(); return; }
        injectLoginOption();
      });
      mo.observe(document.body, { childList: true, subtree: true });
      // Nach 20s aufhoeren — die Auth-Seite ist dann laengst gerendert.
      setTimeout(function () { try { mo.disconnect(); } catch (e) {} }, 20000);
    } catch (e) {}
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  // SPA-Navigation (History-API) abfangen
  ['pushState', 'replaceState'].forEach(function (m) {
    var orig = history[m];
    if (typeof orig !== 'function') return;
    history[m] = function () {
      var r = orig.apply(this, arguments);
      setTimeout(function () { injected = false; maybeRedirect() || injectLoginOption(); }, 60);
      return r;
    };
  });
  window.addEventListener('popstate', function () {
    setTimeout(function () { injected = false; maybeRedirect() || injectLoginOption(); }, 60);
  });
})();
