/**
 * gl-partner-footer-link.js v1.0 (13.08.2026)
 *
 * Haengt "Partnerprogramm" in den Footer der oeffentlichen Seiten.
 * Additiv: kein bestehender Footer-Code wird angefasst. Der Link wird aus
 * einem vorhandenen Rechtslink geklont, damit er das Styling des jeweiligen
 * Footers uebernimmt (hell wie dunkel).
 *
 * Nur auf den eigenen Hosts – Tenant-Subdomains (z.B. lars-fitness.glulando.de)
 * duerfen das Partnerprogramm des Betreibers nicht bewerben.
 */
(function () {
  'use strict';

  var URL_PATH = '/partnerprogramm/';
  var LABEL = 'Partnerprogramm';
  var HOSTS = ['glulando.de', 'www.glulando.de', 'community.glulando.de'];

  function allowedHost() {
    return HOSTS.indexOf(location.hostname) > -1;
  }

  function after(node, ref) {
    ref.parentNode.insertBefore(node, ref.nextSibling);
  }

  function addLink() {
    if (!allowedHost()) return;
    if (location.pathname.indexOf('/partnerprogramm') === 0) return;

    var box = document.getElementById('gl-legal-footer') || document.querySelector('footer');
    if (!box) return;
    if (box.querySelector('[data-gl-partner]')) return;

    var links = box.querySelectorAll('a[href*="/legal/"]');
    if (!links.length) return;
    var last = links[links.length - 1];

    var a = last.cloneNode(true);
    a.textContent = LABEL;
    a.setAttribute('href', URL_PATH);
    a.setAttribute('data-gl-partner', '1');
    a.removeAttribute('data-link'); // echter Seitenaufruf, keine SPA-Route

    var sep = last.previousElementSibling;
    if (sep && sep.tagName === 'SPAN') {
      var s = sep.cloneNode(true);
      after(s, last);
      after(a, s);
    } else {
      after(a, last);
    }
  }

  function schedule() { setTimeout(addLink, 450); }

  if (window.Router && Router.afterEach) Router.afterEach(schedule);
  window.addEventListener('popstate', schedule);

  // Footer wird bei Routenwechseln neu aufgebaut -> nur bei Pfadwechsel nachziehen
  var lastPath = location.pathname;
  try {
    new MutationObserver(function () {
      if (location.pathname !== lastPath) { lastPath = location.pathname; schedule(); }
    }).observe(document.body, { childList: true, subtree: true });
  } catch (e) {}

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', schedule);
  } else {
    schedule();
  }
})();
