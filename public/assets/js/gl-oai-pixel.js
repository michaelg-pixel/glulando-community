/**
 * glulando.de — OpenAI Ads Pixel (oaiq) v1.0
 *
 * Wird ausschliesslich vom Webinarraum geladen
 * (public/views/webinarraum.php, nur Slug "optin-pilot" bzw. webinar_id 8)
 * und nur dann, wenn eine Anmeldung ($reg) vorliegt.
 *
 * Aufgaben:
 *  1. oaiq-SDK nachladen + init (Original-Loader von OpenAI, unveraendert).
 *  2. Event "registration_completed" GENAU EINMAL pro Anmeldung feuern.
 *
 * Warum der Guard noetig ist: Der Raum wird pro Teilnehmer mehrfach
 * geoeffnet — Warteraum vor dem Termin, Rueckweg aus der Community
 * (wsf-room-resume.js), Reload, Replay. Ohne Guard zaehlte jede Ansicht
 * als neue Anmeldung und die Kampagnen-Zahlen waeren wertlos.
 *
 * Guard-Key kommt vom Script-Tag (data-oai-key), Format "<webinarId>:<regId>".
 * Bewusst localStorage statt sessionStorage: der Guard muss auch nach
 * Browser-Neustart halten (Termin liegt oft Stunden nach der Anmeldung).
 *
 * debug ist standardmaessig aus; zum Pruefen ?oaidebug=1 an die Raum-URL.
 * Komplett fail-silent — der Raum darf am Tracking nicht scheitern.
 */
(function () {
  'use strict';

  var PIXEL_ID = 'XWwKupDrJwQEoYN1jgJinq';

  var tag = document.currentScript || document.querySelector('script[data-oai-key]');
  var key = (tag && tag.getAttribute('data-oai-key')) || '';
  var debug = /[?&]oaidebug=1/.test(window.location.search);

  /* 1) SDK-Loader (Snippet von OpenAI) */
  (function (w, d, s, u) {
    if (w.oaiq) return;
    var q = function () { q.q.push(arguments); };
    q.q = [];
    w.oaiq = q;
    var j = d.createElement(s);
    j.async = 1;
    j.src = u;
    var f = d.getElementsByTagName(s)[0];
    if (f && f.parentNode) f.parentNode.insertBefore(j, f);
    else (d.head || d.documentElement).appendChild(j);
  })(window, document, 'script', 'https://bzrcdn.openai.com/sdk/oaiq.min.js');

  try {
    window.oaiq('init', { pixelId: PIXEL_ID, debug: debug });
  } catch (e) {
    return;
  }

  /* 2) registration_completed — nur einmal pro Anmeldung */
  if (!key) return;
  var store = 'gl_oaiq_reg_' + key;

  try {
    if (window.localStorage && window.localStorage.getItem(store)) return;
  } catch (e) {
    /* Storage gesperrt (Private Mode) -> lieber einmal zu viel als gar nicht */
  }

  try {
    window.oaiq('measure', 'registration_completed', {
      type: 'webinar_anmeldung',
      amount: 0,
      currency: 'USD'
    });
    if (window.localStorage) window.localStorage.setItem(store, '1');
  } catch (e) {
    /* fail-silent */
  }
})();
