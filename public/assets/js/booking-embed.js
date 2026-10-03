/**
 * booking-embed.js v1.0 — Terminbuchung auf fremden Webseiten einbetten.
 *
 *   <div data-gl-booking="SLUG"></div>
 *   <script src="https://community.glulando.de/assets/js/booking-embed.js" async></script>
 *
 * Optionale Attribute am div:
 *   data-thanks="https://…"   Weiterleitung auf eigene Danke-Seite nach der Buchung
 *   data-event="Schedule"     Meta-Event (Standard: Einstellung im Admin)
 *   data-value / data-currency  Conversion-Wert
 *   data-pixel="off"          kein fbq-Aufruf auf dieser Seite
 *
 * Die Buchung laeuft im iframe (?embed=1). Nach der Buchung meldet das iframe
 * per postMessage; das Conversion-Event feuert HIER mit dem Pixel der Webseite
 * (First-Party, eigener Consent). Ohne geladenen fbq wird nichts gesendet.
 * Zusaetzlich: dataLayer-Event "gl_booking" + DOM-Event "gl-booking-done".
 */
(function () {
  'use strict';

  var me = document.currentScript;
  if (!me || !me.src) {
    var all = document.querySelectorAll('script[src*="booking-embed.js"]');
    me = all.length ? all[all.length - 1] : null;
  }
  if (!me || !me.src) return;
  var base = me.src.replace(/\/assets\/js\/booking-embed\.js.*$/, '');
  var origin;
  try { origin = new URL(base).origin; } catch (e) { return; }

  var STD = ['Schedule', 'Lead', 'Contact', 'CompleteRegistration', 'SubmitApplication'];
  var PASS = ['fbclid', 'gclid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

  function query() {
    var q = 'embed=1', sp = null;
    try { sp = new URLSearchParams(location.search); } catch (e) { sp = null; }
    if (sp) PASS.forEach(function (k) {
      var v = sp.get(k);
      if (v) q += '&' + k + '=' + encodeURIComponent(v);
    });
    return q;
  }

  function done(el, f, d) {
    if (el.__glBkOk) return;
    el.__glBkOk = true;
    var ev = el.getAttribute('data-event') || d.event || 'Schedule';
    var val = parseFloat(el.getAttribute('data-value'));
    if (isNaN(val)) val = Number(d.value) || 0;
    var cur = el.getAttribute('data-currency') || d.currency || 'EUR';
    var data = {};
    if (val > 0) { data.value = val; data.currency = cur; }

    if (el.getAttribute('data-pixel') !== 'off' && typeof window.fbq === 'function') {
      try {
        if (STD.indexOf(ev) > -1) window.fbq('track', ev, data);
        else window.fbq('trackCustom', ev, data);
      } catch (x) { /* fail-silent */ }
    }
    try {
      (window.dataLayer = window.dataLayer || []).push({ event: 'gl_booking', gl_event: ev, value: val, currency: cur });
    } catch (x) { /* fail-silent */ }
    try {
      el.dispatchEvent(new CustomEvent('gl-booking-done', { bubbles: true, detail: { event: ev, value: val, currency: cur } }));
    } catch (x) { /* fail-silent */ }

    var t = el.getAttribute('data-thanks') || '';
    if (/^https?:\/\//i.test(t)) {
      // kurze Pause, damit der Pixel-Request rausgeht
      setTimeout(function () { window.location.href = t; }, 700);
    } else {
      try { f.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (x) { /* ignore */ }
    }
  }

  function mount(el) {
    if (el.getAttribute('data-gl-done')) return;
    var slug = String(el.getAttribute('data-gl-booking') || '').toLowerCase().replace(/[^a-z0-9-]/g, '');
    if (!slug) return;
    el.setAttribute('data-gl-done', '1');

    var f = document.createElement('iframe');
    f.src = base + '/termin/' + slug + '?' + query();
    f.title = 'Termin buchen';
    f.setAttribute('scrolling', 'no');
    f.style.cssText = 'display:block;width:100%;min-width:280px;height:640px;border:0;overflow:hidden;background:transparent;color-scheme:normal';
    el.appendChild(f);

    window.addEventListener('message', function (e) {
      if (e.origin !== origin || e.source !== f.contentWindow) return;
      var d = e.data;
      if (!d || d.gl !== 'bk') return;
      if (d.t === 'h' && d.h > 100) f.style.height = Math.min(Math.ceil(d.h), 5000) + 'px';
      if (d.t === 'ok') done(el, f, d);
    });
  }

  function scan() {
    var els = document.querySelectorAll('[data-gl-booking]');
    for (var i = 0; i < els.length; i++) mount(els[i]);
  }

  scan();
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan);
  // Page-Builder setzen Elemente teils spaeter ein: 20 s nachpruefen
  var n = 0, iv = setInterval(function () { scan(); if (++n >= 20) clearInterval(iv); }, 1000);
})();
