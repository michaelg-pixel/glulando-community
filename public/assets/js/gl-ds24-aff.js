/**
 * gl-ds24-aff.js v1.0 (13.08.2026)
 *
 * Haelt die Digistore24-Affiliate-Zuordnung ueber den kompletten Funnel:
 *   Affiliate-Promolink -> /optinpilot/ (?aff=) -> Workshop -> Community -> Kauf
 *
 * Warum noetig: Der DS24-Cookie ueberlebt Geraetewechsel, Safari-ITP und lange
 * Wartezeiten zwischen Klick und Kauf oft nicht. Der Kauf-Link wird im Workshop-
 * Funnel aber erst Tage spaeter in der Community gezeigt. Dieses Script haengt
 * den Affiliate deshalb ZUSAETZLICH als Parameter an jeden DS24-Link.
 * Es ersetzt den DS24-Cookie nicht, es ergaenzt ihn.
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

  function clean(v) {
    return String(v == null ? '' : v).trim().slice(0, 64).replace(/[^A-Za-z0-9._@-]/g, '');
  }

  function setCookie(name, val) {
    var exp = new Date(Date.now() + DAYS * 86400000).toUTCString();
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

  function fromUrl(list) {
    var q;
    try { q = new URLSearchParams(location.search); } catch (e) { return ''; }
    for (var i = 0; i < list.length; i++) {
      var v = clean(q.get(list[i]));
      if (v) return v;
    }
    return '';
  }

  // Erster Kontakt: Affiliate aus der URL sichern (First-Touch bleibt bestehen,
  // ein spaeterer eigener Klick ueberschreibt aber bewusst -> Last-Touch wie DS24)
  function capture() {
    var aff = fromUrl(AFF_PARAMS);
    if (!aff) return;
    setCookie(AFF_KEY, aff);
    store(AFF_KEY, aff);
    var cam = fromUrl(CAM_PARAMS);
    if (cam) { setCookie(CAM_KEY, cam); store(CAM_KEY, cam); }
  }

  function getAff() { return clean(getCookie(AFF_KEY) || load(AFF_KEY)); }
  function getCam() { return clean(getCookie(CAM_KEY) || load(CAM_KEY)); }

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

  capture();
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { decorateAll(); });
  } else {
    decorateAll();
  }

  window.GlAff = { get: getAff, campaign: getCam, decorate: decorate, refresh: decorateAll };
})();
