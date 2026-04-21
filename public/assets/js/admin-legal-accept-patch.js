/**
 * glulando — Admin Legal Accept + Login-Gate Patch v1.2
 *
 * v1.2: ROBUSTNESS — direkter fetch() statt API.get (API-Wrapper kann format aendern)
 *       + console.info Debug-Logs (ohne DevTools-Panik fuer User)
 *       + sessionStorage-Flag nur wenn erfolgreich gecheckt (nicht bei Timing-Fail)
 *       + State.user Fallback auf mehrere Quellen
 * v1.1: Retry bis State.user da + role superadmin zugelassen
 * v1.0: Initial
 *
 * Backend: POST /api/v1/admin/legal/accept, GET /api/v1/admin/legal/status
 */
(function () {
  'use strict';

  var SESSION_KEY = 'gl_avv_gate_shown_v1';
  var LOG = function () {
    try { console.info.apply(console, ['[AVV-Gate]'].concat([].slice.call(arguments))); } catch (e) {}
  };

  LOG('patch loaded v1.2');

  // ============================================================
  // PART A: Accept-Button auf /admin/legal
  // ============================================================

  function findAvvCard() {
    var btn = document.getElementById('avv-open');
    if (!btn) return null;
    var card = btn.closest('.card');
    if (!card || card.dataset.glAvvInjected === '1') return null;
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
    var actions = openBtn && openBtn.parentElement;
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
    hint.style.cssText = 'margin-top:10px;padding:8px 10px;background:#fef3c7;border-radius:6px;font-size:12px;line-height:1.5;color:#92400e;';
    hint.innerHTML = '\u26A0\uFE0F Bitte AVV pr\u00fcfen (\u201eAVV \u00f6ffnen\u201c) und anschlie\u00dfend verbindlich akzeptieren \u2014 DSGVO-Pflicht nach Art. 28.';
    card.querySelector('.card-body').appendChild(hint);
    LOG('accept button injected');
  }

  function apiCall(method, url, body) {
    var token = (window.State && window.State.token) || localStorage.getItem('gl_token') || localStorage.getItem('access_token') || '';
    var opts = {
      method: method,
      credentials: 'include',
      headers: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + token }
    };
    if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
    return fetch('/api/v1' + url, opts).then(function (r) {
      return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, status: r.status, body: j }; });
    });
  }

  function onAcceptClick(ev) {
    var btn = ev.currentTarget;
    if (btn.disabled) return;
    if (typeof confirm === 'function') {
      if (!confirm('Mit Klick auf OK akzeptierst du verbindlich den Auftragsverarbeitungsvertrag (AVV) nach Art. 28 DSGVO mit Glulando.\n\nDeine Zustimmung wird mit Zeitstempel, IP-Adresse und Version dokumentiert.')) return;
    }
    btn.disabled = true;
    var orig = btn.innerHTML;
    btn.innerHTML = '\u23f3 Speichere\u2026';

    apiCall('POST', '/admin/legal/accept', { version: '1.0' }).then(function (res) {
      btn.disabled = false;
      btn.innerHTML = orig;
      var ok = res.ok && res.body && res.body.success !== false;
      if (ok) {
        var bar = document.getElementById('avv-gate-banner'); if (bar) bar.remove();
        var sp = document.getElementById('avv-gate-spacer'); if (sp) sp.remove();
        if (window.Toast && window.Toast.success) window.Toast.success('AVV akzeptiert \u2014 danke!');
        else alert('AVV akzeptiert \u2014 danke!');
        setTimeout(function () {
          if (window.Router && window.Router.navigate) window.Router.navigate('/admin/legal');
          else location.reload();
        }, 400);
      } else {
        var msg = (res.body && (res.body.message || res.body.error)) || ('Fehler (HTTP ' + res.status + ')');
        if (window.Toast && window.Toast.error) window.Toast.error(msg); else alert(msg);
      }
    }).catch(function () {
      btn.disabled = false;
      btn.innerHTML = orig;
      alert('Netzwerkfehler beim Speichern');
    });
  }

  // ============================================================
  // PART B: Login-Gate
  // ============================================================

  function isOnAdminRoute() {
    var p = location.pathname || '';
    if (p.indexOf('/admin') !== 0) return false;
    if (p.indexOf('/admin/legal') === 0) return false;
    if (p.indexOf('/admin/signup') === 0) return false;
    return true;
  }

  function getRole() {
    var u = (window.State && window.State.user) || window.currentUser || null;
    if (!u) return null;
    return u.role || '';
  }

  function isEligible() {
    var role = getRole();
    if (role === null) return null; // unknown
    return role === 'admin' || role === 'superadmin';
  }

  var gateChecked = false;
  var gateInFlight = false;

  function checkAvvGate() {
    if (gateChecked) return;
    if (!isOnAdminRoute()) { LOG('skip: not admin route', location.pathname); return; }
    if (document.getElementById('avv-gate-banner')) return;
    if (gateInFlight) return;

    var eligible = isEligible();
    if (eligible === null) { LOG('waiting for State.user\u2026'); return; }
    if (!eligible) { LOG('skip: role=', getRole()); gateChecked = true; return; }

    gateInFlight = true;
    LOG('fetching /admin/legal/status\u2026');
    apiCall('GET', '/admin/legal/status').then(function (res) {
      gateInFlight = false;
      gateChecked = true;
      LOG('status response:', res.status, res.body);

      // Response-Format: { success, data: { contracts: [...], ... } } ODER direkt { contracts: [...] }
      var payload = null;
      if (res.body) payload = res.body.data || res.body;
      var contracts = (payload && payload.contracts) || [];
      LOG('contracts found:', contracts.length, contracts);

      var hasAvv = false;
      for (var i = 0; i < contracts.length; i++) {
        if (contracts[i].type === 'data_processing') { hasAvv = true; break; }
      }
      if (hasAvv) { LOG('AVV signed \u2014 no banner'); return; }
      LOG('NO AVV \u2014 showing banner');
      showGateBanner();
    }).catch(function (e) {
      gateInFlight = false;
      LOG('status fetch failed', e);
    });
  }

  function showGateBanner() {
    if (document.getElementById('avv-gate-banner')) return;
    var bar = document.createElement('div');
    bar.id = 'avv-gate-banner';
    bar.style.cssText = 'position:fixed;top:0;left:0;right:0;z-index:99998;background:linear-gradient(90deg,#f59e0b,#d97706);color:#fff;padding:12px 16px;box-shadow:0 2px 12px rgba(0,0,0,.15);font-size:14px;line-height:1.45;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;';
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
      var s = document.getElementById('avv-gate-spacer'); if (s) s.remove();
    });

    try {
      var sp = document.createElement('div');
      sp.id = 'avv-gate-spacer';
      sp.style.height = '56px';
      document.body.insertBefore(sp, document.body.firstChild);
    } catch (e) {}
  }

  // ============================================================
  // INIT \u2014 Polling bis State.user da ist ODER 20s vorbei
  // ============================================================

  function tick() {
    if (location.pathname === '/admin/legal') injectAcceptButton();
    checkAvvGate();
  }

  function init() {
    LOG('init, pathname=', location.pathname);
    tick();
    var n = 0;
    var poll = setInterval(function () {
      n++;
      tick();
      if (gateChecked || n > 25) clearInterval(poll);
    }, 800);

    window.addEventListener('popstate', function () { setTimeout(tick, 150); });

    var lastPath = location.pathname;
    setInterval(function () {
      if (location.pathname !== lastPath) {
        lastPath = location.pathname;
        setTimeout(tick, 200);
      }
    }, 400);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();

  // Debug: in Console `_avvGateDebug()` aufrufen
  window._avvGateDebug = function () {
    var u = (window.State && window.State.user) || null;
    console.log('[AVV-Gate DEBUG]', {
      'State.user': u, 'role': getRole(), 'pathname': location.pathname,
      'isOnAdminRoute': isOnAdminRoute(), 'isEligible': isEligible(),
      'gateChecked': gateChecked, 'banner': !!document.getElementById('avv-gate-banner')
    });
    gateChecked = false;
    try { sessionStorage.removeItem(SESSION_KEY); } catch (e) {}
    checkAvvGate();
  };
})();
