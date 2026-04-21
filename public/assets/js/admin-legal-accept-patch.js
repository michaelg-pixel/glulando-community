/**
 * glulando — Admin Legal Accept + Login-Gate Patch v1.0
 *
 * 2 Funktionen in einem Patch:
 *  1) Accept-Button in der AVV-Karte auf /admin/legal (wenn noch nicht signiert)
 *  2) Login-Gate: Alt-Admin ohne AVV wird auf /admin/legal umgeleitet (1x pro Session)
 *
 * Schreibt NICHT in den bestehenden admin-legal-wizard.js — injiziert via MutationObserver.
 *
 * Backend: POST /api/v1/admin/legal/accept
 * Load-Order: NACH admin-legal-wizard.js (siehe scripts.json)
 */
(function () {
  'use strict';

  var SESSION_KEY = 'gl_avv_gate_shown_v1';
  var ACCEPTED_KEY = 'gl_avv_accepted_v1';

  // ============================================================
  // PART A: Accept-Button auf /admin/legal
  // ============================================================

  function findAvvCard() {
    // AVV-Karte erkennen: hat Button mit id="avv-open"
    var btn = document.getElementById('avv-open');
    if (!btn) return null;
    var card = btn.closest('.card');
    if (!card) return null;
    if (card.dataset.glAvvInjected === '1') return null;
    return card;
  }

  function isAvvSigned(card) {
    // Badge "Signiert" vorhanden?
    var badges = card.querySelectorAll('.badge-success');
    for (var i = 0; i < badges.length; i++) {
      if ((badges[i].textContent || '').indexOf('Signiert') >= 0) return true;
    }
    return false;
  }

  function injectAcceptButton() {
    var card = findAvvCard();
    if (!card) return;
    card.dataset.glAvvInjected = '1';

    if (isAvvSigned(card)) return; // schon signiert — nichts tun

    var openBtn = card.querySelector('#avv-open');
    if (!openBtn) return;
    var actions = openBtn.parentElement;
    if (!actions) return;

    // "AVV öffnen" Button schmaler machen
    openBtn.classList.remove('flex-1');
    openBtn.style.flex = '0 0 auto';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'avv-accept-btn';
    btn.className = 'btn btn-success btn-sm';
    btn.style.flex = '1 1 auto';
    btn.innerHTML = '\u2705 Jetzt akzeptieren';
    btn.addEventListener('click', onAcceptClick);
    actions.appendChild(btn);

    // Kleinen Hinweistext unter die Buttons
    var hint = document.createElement('div');
    hint.className = 'text-sm text-muted';
    hint.style.cssText = 'margin-top:10px;padding:8px 10px;background:#fef3c7;border-radius:6px;font-size:12px;line-height:1.5;color:#92400e;';
    hint.innerHTML = '\u26A0\uFE0F Bitte AVV pr\u00fcfen (\u201eAVV \u00f6ffnen\u201c) und anschlie\u00dfend verbindlich akzeptieren \u2014 DSGVO-Pflicht nach Art. 28.';
    card.querySelector('.card-body').appendChild(hint);
  }

  function onAcceptClick(ev) {
    var btn = ev.currentTarget;
    if (btn.disabled) return;

    if (typeof confirm === 'function') {
      var ok = confirm(
        'Mit Klick auf OK akzeptierst du verbindlich den Auftragsverarbeitungsvertrag (AVV) nach Art. 28 DSGVO mit Glulando.\n\n' +
        'Deine Zustimmung wird mit Zeitstempel, IP-Adresse und Version dokumentiert.'
      );
      if (!ok) return;
    }

    btn.disabled = true;
    var origText = btn.innerHTML;
    btn.innerHTML = '\u23f3 Speichere\u2026';

    var API = window.API;
    var Toast = window.Toast;
    var Router = window.Router;

    var done = function (ok, msg) {
      btn.disabled = false;
      btn.innerHTML = origText;
      if (ok) {
        try { sessionStorage.setItem(ACCEPTED_KEY, '1'); } catch (e) {}
        if (Toast && Toast.success) Toast.success(msg || 'AVV akzeptiert \u2014 danke!');
        else alert(msg || 'AVV akzeptiert \u2014 danke!');
        setTimeout(function () {
          if (Router && Router.navigate) Router.navigate('/admin/legal');
          else location.reload();
        }, 400);
      } else {
        if (Toast && Toast.error) Toast.error(msg || 'Fehler beim Speichern');
        else alert(msg || 'Fehler beim Speichern');
      }
    };

    if (API && API.post) {
      API.post('/admin/legal/accept', { version: '1.0' })
        .then(function (res) { done(true); })
        .catch(function (err) { done(false, (err && err.message) || 'Fehler beim Speichern'); });
    } else {
      // Fallback ohne globales API-Objekt
      var token = (window.State && window.State.token) || localStorage.getItem('gl_token') || '';
      fetch('/api/v1/admin/legal/accept', {
        method: 'POST',
        credentials: 'include',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'Authorization': 'Bearer ' + token
        },
        body: JSON.stringify({ version: '1.0' })
      })
        .then(function (r) { return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, body: j }; }); })
        .then(function (res) { done(res.ok && res.body && res.body.success !== false); })
        .catch(function () { done(false, 'Netzwerkfehler'); });
    }
  }

  // DOM-Observer: reagiert auf SPA-Navigation zu /admin/legal
  function watchForAvvCard() {
    if (location.pathname !== '/admin/legal') return;
    injectAcceptButton();
  }

  // ============================================================
  // PART B: Login-Gate fuer Alt-Admins ohne AVV
  // ============================================================

  function checkAvvGate() {
    // Nur auf Admin-Routen aktiv (NICHT auf /admin/legal selbst \u2014 sonst Loop)
    var p = location.pathname || '';
    if (p.indexOf('/admin') !== 0) return;
    if (p.indexOf('/admin/legal') === 0) return;
    if (p.indexOf('/admin/signup') === 0) return;

    // 1x pro Browser-Session
    try { if (sessionStorage.getItem(SESSION_KEY) === '1') return; } catch (e) {}

    // User muss Admin (kein Member/SuperAdmin) sein
    var user = (window.State && window.State.user) || null;
    if (!user) return;
    var role = user.role || '';
    if (role !== 'admin') return;

    var API = window.API;
    if (!API || !API.get) return;

    API.get('/admin/legal/status').then(function (res) {
      try { sessionStorage.setItem(SESSION_KEY, '1'); } catch (e) {}
      var contracts = (res && res.contracts) || [];
      var hasAvv = false;
      for (var i = 0; i < contracts.length; i++) {
        if (contracts[i].type === 'data_processing') { hasAvv = true; break; }
      }
      if (hasAvv) return;

      // Sanfter Banner statt hartes Redirect \u2014 UX besser
      showGateBanner();
    }).catch(function () { /* silent */ });
  }

  function showGateBanner() {
    if (document.getElementById('avv-gate-banner')) return;
    var bar = document.createElement('div');
    bar.id = 'avv-gate-banner';
    bar.style.cssText = [
      'position:fixed', 'top:0', 'left:0', 'right:0', 'z-index:99998',
      'background:linear-gradient(90deg,#f59e0b,#d97706)', 'color:#fff',
      'padding:12px 16px', 'box-shadow:0 2px 12px rgba(0,0,0,.15)',
      'font-size:14px', 'line-height:1.45', 'display:flex',
      'align-items:center', 'justify-content:center', 'gap:12px', 'flex-wrap:wrap'
    ].join(';');
    bar.innerHTML =
      '<span style="font-size:18px;">\u26A0\uFE0F</span>' +
      '<span><strong>AVV-Vertrag noch offen</strong> \u2014 aus DSGVO-Gr\u00fcnden musst du den Auftragsverarbeitungsvertrag akzeptieren.</span>' +
      '<button id="avv-gate-go" style="background:#fff;color:#92400e;border:none;padding:7px 14px;border-radius:8px;font-weight:600;font-size:13px;cursor:pointer;">Jetzt erledigen \u2192</button>' +
      '<button id="avv-gate-close" aria-label="Schlie\u00dfen" style="background:transparent;color:#fff;border:none;font-size:20px;cursor:pointer;padding:0 4px;line-height:1;">\u00d7</button>';
    document.body.appendChild(bar);

    document.getElementById('avv-gate-go').addEventListener('click', function () {
      if (window.Router && window.Router.navigate) window.Router.navigate('/admin/legal');
      else location.href = '/admin/legal';
    });
    document.getElementById('avv-gate-close').addEventListener('click', function () {
      bar.remove();
    });

    // Layout-Schub vermeiden: Spacer einziehen (nur solange Banner sichtbar)
    try {
      var spacer = document.createElement('div');
      spacer.id = 'avv-gate-spacer';
      spacer.style.height = '56px';
      document.body.insertBefore(spacer, document.body.firstChild);
      var mo = new MutationObserver(function () {
        if (!document.getElementById('avv-gate-banner')) {
          var s = document.getElementById('avv-gate-spacer');
          if (s) s.remove();
          mo.disconnect();
        }
      });
      mo.observe(document.body, { childList: true, subtree: false });
    } catch (e) {}
  }

  // ============================================================
  // INIT
  // ============================================================

  function init() {
    // Initial check + bei SPA-Navigation
    watchForAvvCard();
    checkAvvGate();

    // SPA-Route-Wechsel abfangen (via popstate + hashchange + pushState-Hook)
    window.addEventListener('popstate', function () {
      setTimeout(function () { watchForAvvCard(); checkAvvGate(); }, 150);
    });

    // Nach jedem API-Call auf die Seite reagieren (ein leichter DOM-Poll auf der richtigen Route)
    var pollCount = 0;
    var poll = setInterval(function () {
      pollCount++;
      if (pollCount > 20) { clearInterval(poll); return; }
      if (location.pathname === '/admin/legal') injectAcceptButton();
    }, 500);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  // Auch auf Hash-/Path-Wechsel innerhalb der SPA reagieren
  var lastPath = location.pathname;
  setInterval(function () {
    if (location.pathname !== lastPath) {
      lastPath = location.pathname;
      setTimeout(function () { watchForAvvCard(); checkAvvGate(); }, 200);
    }
  }, 400);

})();
