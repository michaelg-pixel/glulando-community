/**
 * glulando.de — superadmin-webinars-stats-patch.js v1.0 (12.08.2026)
 *
 * Zwei Korrekturen an der Webinar-Seite im SuperAdmin. Additiver Patch,
 * superadmin-webinars.js bleibt unangetastet (die Datei ist gross und
 * enthaelt den kompletten Editor — ein Eingriff dort ist unnoetig riskant).
 *
 * 1) FABs verdecken die Splittest-Tabelle.
 *    "Lead-Mails" und "Funnel" sind fix positionierte Buttons unten rechts
 *    mit hohem z-index. Auf dem Handy liegen sie genau ueber der Spalte
 *    "Show-up" und ueber dem Schliessen-Button — also ueber genau den
 *    Werten, wegen derer man die Auswertung geoeffnet hat. Solange das
 *    Splittest-Panel offen ist, werden sie ausgeblendet und danach exakt
 *    wiederhergestellt. Bewusst ueber die berechnete Position gesucht statt
 *    ueber IDs: die Buttons kommen aus zwei verschiedenen Patch-Dateien und
 *    koennen dort umbenannt werden.
 *
 * 2) Embed-Code enthielt data-variant="A".
 *    Seit webinar-embed.js v1.4/v1.5 steuert ?v= in der URL den Splittest
 *    und der Kanal wird sonst automatisch erkannt. Ein fest eingetragenes
 *    data-variant zwingt jede Anmeldung auf Variante A und macht beides
 *    unbrauchbar — genau der Fehler, der auf /optinpilot/ stand.
 *
 * Kein DOM-Neubau, nur Sichtbarkeit und ein Textfeld-Wert. Reagiert per
 * MutationObserver, weil die Seite eine SPA ist und das Panel jederzeit
 * auf- und zugeht.
 */
(function () {
  'use strict';

  var HIDDEN = [];          // gemerkte FABs samt Original-display
  var lastEmbed = '';       // verhindert Endlosschleife im Observer

  function onPage() {
    return location.pathname.indexOf('/superadmin/webinars') === 0;
  }

  /** Fixe Aktionsbuttons am unteren Rand (FABs) einsammeln. */
  function fabs() {
    var out = [];
    var kids = document.body ? document.body.children : [];
    for (var i = 0; i < kids.length; i++) {
      var el = kids[i];
      var tag = el.tagName;
      if (tag !== 'BUTTON' && tag !== 'A' && tag !== 'DIV') continue;
      if (el.id === 'wlcSheet') continue;              // Vollbild-Sheet nie anfassen
      var cs;
      try { cs = window.getComputedStyle(el); } catch (e) { continue; }
      if (cs.position !== 'fixed') continue;
      if ((parseInt(cs.zIndex, 10) || 0) < 8000) continue;
      // Nur untere Bildschirmhaelfte — Kopfzeilen/Overlays bleiben sichtbar.
      var r = el.getBoundingClientRect();
      if (r.top < window.innerHeight * 0.5) continue;
      out.push(el);
    }
    return out;
  }

  function hideFabs() {
    if (HIDDEN.length) return;
    fabs().forEach(function (el) {
      HIDDEN.push([el, el.style.display]);
      el.style.display = 'none';
    });
  }

  function showFabs() {
    HIDDEN.forEach(function (p) { p[0].style.display = p[1]; });
    HIDDEN = [];
  }

  /** data-variant aus dem Embed-Schnipsel entfernen + Hinweis anpassen. */
  function fixEmbed() {
    var ta = document.getElementById('wb-embed');
    if (!ta) { lastEmbed = ''; return; }
    var v = ta.value;
    if (v === lastEmbed) return;
    if (v.indexOf('data-variant') !== -1) {
      v = v.replace(/\s*data-variant="[^"]*"/g, '');
      ta.value = v;
    }
    lastEmbed = v;

    var hint = ta.previousElementSibling;
    if (hint && hint.tagName === 'P' && hint.getAttribute('data-gl-vhint') !== '1') {
      hint.setAttribute('data-gl-vhint', '1');
      hint.innerHTML = 'Auf der Landeseite einbauen. F\u00fcr einen Splittest ' +
        '<code>?v=A</code> bzw. <code>?v=B</code> an die Seiten-URL h\u00e4ngen \u2014 ' +
        'eine zweite Seite ist nicht n\u00f6tig. Ohne <code>?v=</code> wird die ' +
        'Quelle (Meta, Newsletter, organisch \u2026) automatisch erfasst.';
    }
  }

  function tick() {
    if (!onPage()) { showFabs(); lastEmbed = ''; return; }
    if (document.getElementById('wb-stats-close')) hideFabs();
    else showFabs();
    fixEmbed();
  }

  function boot() {
    if (!document.body) { setTimeout(boot, 300); return; }
    tick();
    try {
      new MutationObserver(tick).observe(document.body, { childList: true, subtree: true });
    } catch (e) {}
    window.addEventListener('popstate', tick);
    // Netz gegen verpasste Wechsel (SPA-Router feuert kein popstate bei push).
    setInterval(tick, 1500);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
