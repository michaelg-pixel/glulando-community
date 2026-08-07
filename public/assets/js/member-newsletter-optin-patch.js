/**
 * glulando — Newsletter-Optin Karte v1.0
 * 07.08.2026
 *
 * Ersetzt die weggefallene Newsletter-Checkbox aus dem alten Registrierungs-
 * formular. Statt beim Eintritt zu fragen (wo jedes Haekchen die Conversion
 * kostet), fragt die Karte NACHDEM der Member drin ist und den Feed sieht.
 *
 * - Erscheint einmalig im Dashboard/Feed, wegklickbar.
 * - Antwort wird serverseitig gemerkt (users.newsletter_prompt_seen), die
 *   Karte kommt also auch auf anderen Geraeten nicht wieder.
 * - "Ja" schreibt consent_log (marketing_email, accepted) mit IP + UA und
 *   pusht in den Autoresponder.
 * - Widerruf laeuft ueber den 1-Klick-Abmeldelink in jeder Mail.
 *
 * Additiv: keine bestehende Datei geaendert. Rueckbau = Zeile aus
 * scripts.json entfernen.
 */
(function () {
  'use strict';

  var CARD_ID = 'gl-nl-card';
  var checked = false;

  function onFeed() {
    var p = (location.pathname || '').replace(/\/+$/, '') || '/';
    return p === '/dashboard' || p === '/feed' || p === '/';
  }

  function token() {
    try {
      if (typeof State !== 'undefined' && State.token) return State.token;
      return localStorage.getItem('gl_token') || '';
    } catch (e) { return ''; }
  }

  function api(method, body) {
    var t = token();
    if (!t) return Promise.reject(new Error('no token'));
    return fetch('/api/v1/consent/marketing', {
      method: method,
      headers: {
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ' + t
      },
      credentials: 'include',
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) { return r.json(); });
  }

  function mountPoint() {
    // Anker in der Reihenfolge, in der die verschiedenen Feed-Layouts
    // gerendert werden. Erster Treffer gewinnt.
    return document.getElementById('page-content')
        || document.querySelector('.feed-list')
        || document.querySelector('.main-content');
  }

  function build() {
    var wrap = document.createElement('div');
    wrap.id = CARD_ID;
    wrap.style.cssText = [
      'background:linear-gradient(135deg,#f5f3ff,#eef2ff)',
      'border:1.5px solid #ddd6fe', 'border-radius:14px',
      'padding:16px 18px', 'margin:0 0 16px', 'font-family:inherit'
    ].join(';');

    wrap.innerHTML =
      '<div style="font-size:15px;font-weight:700;color:#4c1d95;margin-bottom:6px;">' +
        '&#128231; Tipps per E-Mail?' +
      '</div>' +
      '<div style="font-size:13px;line-height:1.55;color:#5b21b6;margin-bottom:14px;">' +
        'Wir schicken dir gelegentlich Impulse und Neuigkeiten aus der Community. ' +
        'Abmelden geht jederzeit mit einem Klick.' +
      '</div>' +
      '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
        '<button type="button" id="gl-nl-yes" style="flex:1;min-width:130px;background:#6d28d9;color:#fff;' +
          'border:none;border-radius:10px;padding:12px 16px;font-size:14px;font-weight:600;' +
          'cursor:pointer;font-family:inherit;">Ja, gerne</button>' +
        '<button type="button" id="gl-nl-no" style="flex:1;min-width:130px;background:transparent;' +
          'color:#6b7280;border:1.5px solid #d1d5db;border-radius:10px;padding:12px 16px;' +
          'font-size:14px;cursor:pointer;font-family:inherit;">Nein, danke</button>' +
      '</div>';

    return wrap;
  }

  function done(card, text) {
    card.innerHTML = '<div style="font-size:14px;color:#4c1d95;padding:4px 0;">' + text + '</div>';
    setTimeout(function () {
      card.style.transition = 'opacity .4s';
      card.style.opacity = '0';
      setTimeout(function () { try { card.remove(); } catch (e) {} }, 450);
    }, 2200);
  }

  function answer(card, accepted) {
    var yes = document.getElementById('gl-nl-yes');
    var no  = document.getElementById('gl-nl-no');
    if (yes) yes.disabled = true;
    if (no) no.disabled = true;

    api('POST', { accepted: accepted })
      .then(function () {
        done(card, accepted
          ? '&#10003; Danke! Du bekommst ab jetzt unsere Tipps.'
          : 'Alles klar &mdash; wir melden uns nicht per E-Mail.');
      })
      .catch(function () {
        // Fail-silent: Karte einfach schliessen, kein Fehler-Popup fuer ein
        // rein optionales Opt-in.
        try { card.remove(); } catch (e) {}
      });
  }

  function show() {
    if (document.getElementById(CARD_ID)) return;
    var host = mountPoint();
    if (!host) return;

    var card = build();
    host.insertBefore(card, host.firstChild);

    document.getElementById('gl-nl-yes').addEventListener('click', function () { answer(card, true); });
    document.getElementById('gl-nl-no').addEventListener('click', function () { answer(card, false); });
  }

  function check() {
    if (checked || !onFeed() || !token()) return;
    checked = true;
    api('GET')
      .then(function (res) {
        var d = (res && res.data) || {};
        if (d.show) {
          // Kurz warten, bis der Feed gerendert ist — sonst haengt die Karte
          // im Skeleton und verschwindet beim naechsten Rerender.
          setTimeout(show, 900);
        }
      })
      .catch(function () { /* still */ });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { setTimeout(check, 1500); });
  } else {
    setTimeout(check, 1500);
  }

  // SPA-Navigation: beim Wechsel in den Feed erneut pruefen.
  window.addEventListener('popstate', function () {
    checked = false;
    setTimeout(check, 800);
  });
})();
