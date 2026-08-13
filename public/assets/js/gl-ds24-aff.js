/**
 * gl-ds24-aff.js v1.3 (13.08.2026)
 *
 * Haelt die Digistore24-Affiliate-Zuordnung ueber den kompletten Funnel:
 *   Affiliate-Promolink -> /optinpilot/ (?aff=) -> Workshop -> Community -> Kauf
 *
 * Warum noetig: Der DS24-Cookie ueberlebt Geraetewechsel, Safari-ITP und lange
 * Wartezeiten zwischen Klick und Kauf oft nicht. Der Kauf-Link wird im Workshop-
 * Funnel aber erst Tage spaeter in der Community gezeigt.
 *
 * Drei Quellen, in dieser Reihenfolge:
 *   1. ?aff= in der URL          (Erstkontakt ueber den Promolink)
 *   2. Cookie / localStorage     (gleicher Browser, 180 Tage)
 *   3. Server                    (GET /api/v1/me/ds24-referral, eingeloggt)
 *
 * v1.3 – SERVER ALS RUECKFALLEBENE:
 *   In der Community wird die am User gespeicherte Kennung nachgeladen, wenn
 *   lokal nichts mehr da ist. Damit ueberlebt die Zuordnung geloeschte Cookies
 *   und Geraetewechsel — Voraussetzung ist nur, dass das Mitglied eingeloggt
 *   ist, und genau das ist es beim Kauf-CTA immer.
 *
 * v1.2 – SERVERSEITIGE SPEICHERUNG:
 *   Bei der Workshop-Anmeldung wird die Affiliate-ID an die API mitgeschickt
 *   und dort abgelegt (webinar_registrations.ds24_aff +
 *   users.referral_digistore_id, WebinarEmbedController v1.7). Umgesetzt als
 *   Wrapper um window.fetch, damit webinar-embed.js unangetastet bleibt — das
 *   Formular ist der kritischste Pfad im Funnel.
 *
 * v1.1 – Einwilligung (TDDDG §25):
 *   Im Endgeraet gespeichert (Cookie + localStorage) wird NUR bei Einwilligung
 *   in die Kategorie "partner" (cookie-consent.js). Ohne Einwilligung bleibt
 *   der Affiliate im Arbeitsspeicher und gilt nur fuer diesen Seitenaufruf.
 *   Widerruf loescht die Speicherung sofort.
 *
 * Cookie-Domain: .glulando.de -> gilt auch auf community.glulando.de
 * Laufzeit: 180 Tage
 *
 * API: window.GlAff.get() / .campaign() / .decorate(url) / .refresh()
 */
(function () {
  'use strict';

  var AFF_KEY = 'gl_ds24_aff';
  var CAM_KEY = 'gl_ds24_cam';
  var DAYS = 180;

  // Moegliche Parameternamen an der Ziel-URL (DS24 + gaengige Varianten)
  var AFF_PARAMS = ['aff', 'affiliate', 'ds24aff', 'a_aid', 'partner'];
  var CAM_PARAMS = ['campaignkey', 'cam', 'ds24cam', 'a_bid'];

  // Nur fuer diesen Seitenaufruf, unabhaengig von jeder Speicherung
  var memAff = '';
  var memCam = '';

  function clean(v) {
    return String(v == null ? '' : v).trim().slice(0, 64).replace(/[^A-Za-z0-9._@-]/g, '');
  }

  function setCookie(name, val, days) {
    var exp = new Date(Date.now() + days * 86400000).toUTCString();
    var base = name + '=' + encodeURIComponent(val) + ';expires=' + exp + ';path=/;SameSite=Lax';
    try {
      if (location.hostname.indexOf('glulando.de') > -1) {
        document.cookie = base + ';domain=.glulando.de' + (location.protocol === 'https:' ? ';Secure' : '');
      }
      document.cookie = base;
    } catch (e) {}
  }

  function getCookie(name) {
    try {
      var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
      return m ? decodeURIComponent(m[1]) : '';
    } catch (e) { return ''; }
  }

  function store(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  function load(k) { try { return localStorage.getItem(k) || ''; } catch (e) { return ''; } }

  /**
   * true  = Einwilligung erteilt
   * false = ausdruecklich abgelehnt
   * null  = keine Consent-Loesung auf dieser Seite (dann nur lesen)
   */
  function consentState() {
    var c = window.glConsent;
    if (!c) return null;
    if (typeof c.partner === 'boolean') return c.partner;
    if (typeof c.marketing === 'boolean') return c.marketing;
    return null;
  }

  function persist() {
    if (consentState() !== true || !memAff) return;
    setCookie(AFF_KEY, memAff, DAYS);
    store(AFF_KEY, memAff);
    if (memCam) { setCookie(CAM_KEY, memCam, DAYS); store(CAM_KEY, memCam); }
  }

  function clearStored() {
    setCookie(AFF_KEY, '', -1);
    setCookie(CAM_KEY, '', -1);
    try { localStorage.removeItem(AFF_KEY); localStorage.removeItem(CAM_KEY); } catch (e) {}
  }

  function fromUrl(list) {
    var q;
    try { q = new URLSearchParams(location.search); } catch (e) { return ''; }
    for (var i = 0; i < list.length; i++) {
      var v = clean(q.get(list[i]));
      if (v) return v;
    }
    return '';
  }

  // Affiliate aus der URL uebernehmen. Ein spaeterer Klick ueberschreibt
  // bewusst den frueheren -> gleiche Logik wie DS24 (Last Touch).
  function capture() {
    var aff = fromUrl(AFF_PARAMS);
    if (!aff) return;
    memAff = aff;
    memCam = fromUrl(CAM_PARAMS);
    persist();
  }

  function getAff() { return clean(memAff || getCookie(AFF_KEY) || load(AFF_KEY)); }
  function getCam() { return clean(memCam || getCookie(CAM_KEY) || load(CAM_KEY)); }

  function decorate(href) {
    var aff = getAff();
    if (!aff || !href) return href;
    if (String(href).indexOf('digistore24.com') === -1) return href;
    var u;
    try { u = new URL(href, location.href); } catch (e) { return href; }
    if (!u.searchParams.get('aff')) u.searchParams.set('aff', aff);
    var cam = getCam();
    if (cam && !u.searchParams.get('campaignkey')) u.searchParams.set('campaignkey', cam);
    return u.toString();
  }

  function decorateAll(root) {
    var scope = root || document;
    var links = scope.querySelectorAll('a[href*="digistore24.com"]');
    for (var i = 0; i < links.length; i++) {
      var cur = links[i].getAttribute('href');
      var next = decorate(cur);
      if (next && next !== cur) links[i].setAttribute('href', next);
    }
  }

  // Deckt auch SPA-Links ab, die erst nach dem Rendern entstehen.
  // Capture-Phase, damit der href vor der Navigation steht.
  document.addEventListener('click', function (e) {
    var t = e.target;
    var a = (t && t.closest) ? t.closest('a[href*="digistore24.com"]') : null;
    if (!a) return;
    var next = decorate(a.getAttribute('href'));
    if (next) a.setAttribute('href', next);
  }, true);

  // Entscheidung faellt erst nach dem Laden (Banner) -> nachziehen bzw. loeschen
  window.addEventListener('gl:consent', function () {
    var s = consentState();
    if (s === true) persist();
    else if (s === false) clearStored();
  });

  /**
   * v1.2: Affiliate an die Workshop-Anmeldung anhaengen.
   * Greift nur bei POSTs auf /webinar-embed/…/register bzw. /wa-click und
   * nur, wenn der Body JSON ist und noch kein aff enthaelt. Jeder Fehler
   * faellt auf den Originalaufruf zurueck — die Anmeldung darf hieran unter
   * keinen Umstaenden scheitern.
   * Hinweis: Das ist bewusst KEIN Consent-Fall. Die Zuordnung wird hier nicht
   * im Endgeraet gespeichert, sondern zur Abrechnung der Partnerprovision
   * uebermittelt — Teil des Anmeldevorgangs, den der Nutzer ausloest.
   */
  (function wrapFetch() {
    if (typeof window.fetch !== 'function' || window.__glAffFetch) return;
    window.__glAffFetch = true;
    var orig = window.fetch.bind(window);

    window.fetch = function (input, init) {
      try {
        var url = (typeof input === 'string') ? input : (input && input.url) || '';
        var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
        var isTarget = method === 'POST' &&
          url.indexOf('/webinar-embed/') > -1 &&
          (url.indexOf('/register') > -1 || url.indexOf('/wa-click') > -1);

        if (isTarget && init && typeof init.body === 'string') {
          var aff = getAff();
          if (aff) {
            var data = JSON.parse(init.body);
            if (data && typeof data === 'object' && !data.aff) {
              data.aff = aff;
              var cam = getCam();
              if (cam && !data.campaignkey) data.campaignkey = cam;
              init = Object.assign({}, init, { body: JSON.stringify(data) });
            }
          }
        }
      } catch (e) { /* Originalaufruf bleibt unveraendert */ }
      return orig(input, init);
    };
  })();

  /**
   * v1.3: Rueckfallebene Server.
   * Nur in der eingeloggten Community und nur, wenn lokal nichts mehr da ist.
   * Der Wert kommt aus users.referral_digistore_id — dort steht er seit der
   * Workshop-Anmeldung. Fehler werden geschluckt: ohne Antwort bleibt es beim
   * bisherigen Verhalten (DS24-eigener Cookie).
   */
  function loadServerAff() {
    if (location.hostname.indexOf('glulando.de') === -1) return;
    if (getAff()) return;

    var token = '';
    try { token = localStorage.getItem('token') || ''; } catch (e) {}
    if (!token) return;

    fetch('/api/v1/me/ds24-referral', {
      headers: { 'Authorization': 'Bearer ' + token }
    })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        var aff = j && ((j.data && j.data.aff) || j.aff);
        aff = clean(aff);
        if (!aff) return;
        memAff = aff;
        persist();      // nur mit Einwilligung, sonst bleibt es im Speicher
        decorateAll();  // bereits gerenderte Kauf-Links nachziehen
      })
      .catch(function () {});
  }

  capture();
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { decorateAll(); loadServerAff(); });
  } else {
    decorateAll();
    loadServerAff();
  }

  window.GlAff = { get: getAff, campaign: getCam, decorate: decorate, refresh: decorateAll };
})();
