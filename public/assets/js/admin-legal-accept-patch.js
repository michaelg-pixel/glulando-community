/**
 * glulando — Admin Legal Accept + Login-Gate Patch v1.1
 *
 * v1.1: FIX Timing (Retry bis State.user geladen) + FIX role-Check
 *       (auch superadmin sieht den Banner auf /admin/* Routen — DSGVO fuer eigenen Tenant)
 *
 * 2 Funktionen in einem Patch:
 *  1) Accept-Button in der AVV-Karte auf /admin/legal (wenn noch nicht signiert)
 *  2) Login-Gate: Admin/Superadmin ohne AVV sieht Banner auf /admin/* (1x pro Session)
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
    var btn = document.getElementById('avv-open');
    if (!btn) return null;
    var card = btn.closest('.card');
    if (!card) return null;
    if (card.dataset.glAvvInjected === '1') return null;
    return card;
  }

  function isAvvSigned(card) {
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
    if (isAvvSigned(card)) return;

    var openBtn = card.querySelector('#avv-open');
    if (!openBtn) return;
    var actions = openBtn.parentElement;
    if (!actions) return;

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
        var bar = document.getElementById('avv-gate-banner');
        if (bar) bar.remove();
        var sp = document.getElementById('avv-gate-spacer');
        if (sp) sp.remove();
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
        .then(function () { done(true); })
        .catch(function (err) { done(false, (err && err.message) || 'Fehler beim Speichern'); });
    } else {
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

  function watchForAvvCard() {
    if (location.pathname !== '/admin/legal') return;
    injectAcceptButton();
  }

  // ============================================================
  // PART B: Login-Gate fuer Admins/Superadmins ohne AVV
  // ============================================================

  function isOnAdminRoute() {
    var p = location.pathname || '';
    if (p.indexOf('/admin') !== 0) return false;
    if (p.indexOf('/admin/legal') === 0) return false;
    if (p.indexOf('/admin/signup') === 0) return false;
    return true;
  }

  function hasEligibleRole() {
    var user = (window.State && window.State.user) || null;
    if (!user) return null; // "unknown yet" \u2014 retry later
    var role = user.role || '';
    // v1.1: Auch superadmin sieht den Banner \u2014 er hat einen eigenen Tenant ohne AVV
    return role === 'admin' || role === 'superadmin';
  }

  var gateCheckInFlight = false;

  function checkAvvGate() {
    if (!isOnAdminRoute()) return;
    try { if (sessionStorage.getItem(SESSION_KEY) === '1') return; } catch (e) {}
    if (document.getElementById('avv-gate-banner')) return;
    if (gateCheckInFlight) return;

    var eligible = hasEligibleRole();
    if (eligible === null) return; // State noch nicht geladen \u2014 Retry-Loop kuemmert sich
    if (!eligible) {
      try { sessionStorage.setItem(SESSION_KEY, '1'); } catch (e) {}
      return;
    }

    var API = window.API;
    if (!API || !API.get) return;

    gateCheckInFlight = true;
    API.get('/admin/legal/status').then(function (res) {
      gateCheckInFlight = false;
      try { sessionStorage.setItem(SESSION_KEY, '1'); } catch (e) {}
      // Response kann entweder direkt das data-objekt sein oder {data: {...}}
      var data = (res && res.data) ? res.data : res;
      var contracts = (data && data.contracts) || [];
      var hasAvv = false;
      for (var i = 0; i < contracts.length; i++) {
        if (contracts[i].type === 'data_processing') { hasAvv = true; break; }
      }
      if (hasAvv) return;
      showGateBanner();
    }).catch(function () {
      gateCheckInFlight = false;
    });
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
      var s = document.getElementById('avv-gate-spacer');
      if (s) s.remove();
    });

    try {
      var spacer = document.createElement('div');
      spacer.id = 'avv-gate-spacer';
      spacer.style.height = '56px';
      document.body.insertBefore(spacer, document.body.firstChild);
    } catch (e) {}
  }

  // ============================================================
  // INIT \u2014 mit Retry bis State.user verfuegbar
  // ============================================================

  function init() {
    watchForAvvCard();
    checkAvvGate();

    // Retry alle 800ms bis State.user da ist ODER 15s vorbei sind
    var retries = 0;
    var readyPoll = setInterval(function () {
      retries++;
      watchForAvvCard();
      var eligible = hasEligibleRole();
      if (eligible !== null) {
        checkAvvGate();
        // Wenn schon gecheckt ODER Banner schon da ODER nicht eligible \u2192 stop
        var done = false;
        try { done = sessionStorage.getItem(SESSION_KEY) === '1'; } catch (e) {}
        if (done || document.getElementById('avv-gate-banner') || !eligible) {
          clearInterval(readyPoll);
        }
      }
      if (retries > 20) clearInterval(readyPoll); // ~16s Abbruch
    }, 800);

    window.addEventListener('popstate', function () {
      setTimeout(function () { watchForAvvCard(); checkAvvGate(); }, 150);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  // Path-Wechsel innerhalb SPA
  var lastPath = location.pathname;
  setInterval(function () {
    if (location.pathname !== lastPath) {
      lastPath = location.pathname;
      setTimeout(function () { watchForAvvCard(); checkAvvGate(); }, 200);
    }
  }, 400);

  // Debug-Hook \u2014 im Browser-Console: window._avvGateDebug()
  window._avvGateDebug = function () {
    var u = (window.State && window.State.user) || null;
    console.log('[AVV-Gate] State.user:', u);
    console.log('[AVV-Gate] pathname:', location.pathname);
    console.log('[AVV-Gate] isOnAdminRoute:', isOnAdminRoute());
    console.log('[AVV-Gate] hasEligibleRole:', hasEligibleRole());
    try { console.log('[AVV-Gate] sessionStorage flag:', sessionStorage.getItem(SESSION_KEY)); } catch (e) {}
    try { sessionStorage.removeItem(SESSION_KEY); console.log('[AVV-Gate] flag cleared \u2014 running checkAvvGate()...'); } catch (e) {}
    checkAvvGate();
  };

})();
