/**
 * gl-push-optin-persist.js v1.0 (21.08.2026)
 *
 * PROBLEM — Push-Banner kam nach jedem Aufruf zurueck, auch nach "Aktivieren":
 *   member-push-optin-guard-patch.js v2.0 fragt GET /push/optin-status
 *   (users.push_optin). Steht dort 0 und die Origin-Permission auf 'granted',
 *   loescht der Guard die Subscription (Schutz gegen Punkte ohne Zustimmung
 *   bei ueber Ref-Links geworbenen Membern) und zeigt den Banner
 *   "Verpasse nichts in der Community!".
 *   users.push_optin wurde aber von KEINEM Opt-in-Pfad je geschrieben —
 *   weder vom Banner, noch vom Notify-Sheet, der CTA-Leiste oder den
 *   Profil-Einstellungen. Ergebnis: Klick -> neue Subscription -> naechster
 *   Seitenaufruf -> Subscription geloescht -> Banner erneut. Endlos.
 *   Messbar am 21.08.2026: 3 Subscriptions in 6 Minuten bei einem Member,
 *   jedes Mal mit neuem Endpoint.
 *
 * LOESUNG (additiv, keine bestehende Datei geaendert):
 *   Diese Datei rendert nichts. Sie legt sich einmalig um window.fetch und
 *   ruft nach einem ERFOLGREICHEN POST /push/subscribe den neuen Endpunkt
 *   POST /push/optin-confirm, der users.push_optin setzt.
 *
 *   Damit der Ref-Link-Schutz erhalten bleibt, geschieht das NUR, wenn der
 *   Subscribe aus einer bewussten Nutzeraktion stammt: kurz zuvor muss auf
 *   einem der bekannten Opt-in-Bedienelemente geklickt worden sein
 *   (Allowlist unten, plus [data-push-optin] fuer kuenftige Buttons).
 *   Der Auto-Subscribe aus push-notifications.js init() laeuft ohne Klick
 *   und wird deshalb bewusst NICHT bestaetigt.
 *
 * Muss VOR den Push-Dateien geladen werden (scripts.json), damit der
 * fetch-Wrapper steht, bevor der erste Subscribe rausgeht.
 * Kein MutationObserver, kein Intervall, kein UI.
 */
(function () {
  'use strict';

  if (typeof window.fetch !== 'function') return;
  if (window.__glPushOptinPersist) return;
  window.__glPushOptinPersist = '1.0';

  // Bedienelemente, hinter denen eine bewusste Zustimmung steht.
  var SEL = [
    '#gl-optin-yes',      // member-push-optin-guard-patch.js
    '#gl-push-yes',       // push-notifications.js / gl-push-softask-timing.js
    '#gl-pushcta-yes',    // gl-push-cta-bar.js
    '#gl-nt-ok',          // member-newsletter-optin-patch.js (Sheet)
    '#push-resub-btn',    // member-push-settings.js (/profile)
    '[data-push-optin]'   // Reserve fuer kuenftige Buttons
  ].join(',');

  var INTENT_MS = 120000;   // Zeitfenster Klick -> erfolgreicher Subscribe
  var lastIntent = 0;
  var confirmed = false;
  var inflight = false;

  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || typeof t.closest !== 'function') return;
    try { if (t.closest(SEL)) lastIntent = Date.now(); } catch (err) {}
  }, true);

  function headers() {
    var h = { 'Content-Type': 'application/json' };
    var t = '';
    try {
      t = (typeof State !== 'undefined' && State.token)
        || localStorage.getItem('gl_token') || '';
    } catch (e) {}
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
  }

  function confirmOptin() {
    if (confirmed || inflight) return;
    inflight = true;
    origFetch('/api/v1/push/optin-confirm', {
      method: 'POST', headers: headers(), credentials: 'include', body: '{}'
    })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j && j.opted_in) confirmed = true; })
      .catch(function () { /* fail-silent */ })
      .then(function () { inflight = false; });
  }

  var origFetch = window.fetch.bind(window);

  window.fetch = function (input, init) {
    var url = '';
    try {
      url = (typeof input === 'string') ? input : ((input && input.url) || '');
    } catch (e) {}

    var p = origFetch(input, init);

    try {
      if (url.indexOf('/api/v1/push/subscribe') !== -1) {
        p.then(function (res) {
          if (!res || !res.ok) return;
          if (Date.now() - lastIntent > INTENT_MS) return;   // kein Klick -> Auto-Subscribe
          setTimeout(confirmOptin, 500);
        }).catch(function () { /* fail-silent */ });
      }
    } catch (e) { /* fail-silent */ }

    return p;
  };
})();
