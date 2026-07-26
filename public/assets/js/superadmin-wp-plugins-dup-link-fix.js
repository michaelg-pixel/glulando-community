/**
 * superadmin-wp-plugins-dup-link-fix.js v1.0 (26.07.2026)
 *
 * Problem: "WP-Plugins" stand doppelt in der SuperAdmin-Sidebar.
 *  1) sidebar-lite-patch.js v2.22 verdrahtet den Link fest (Emoji 1F50C)
 *     -> single source of truth.
 *  2) superadmin-wp-plugins.js (ensureSidebarLink, Alt-Code v1.1) injiziert
 *     denselben Link nochmal per MutationObserver. Dessen Guard prueft nur
 *     die eigene ID #sa-link-wp-plugins, nicht den href -> Doppel-Eintrag.
 *
 * Loesung (additiv, kein Rewrite der grossen Datei):
 *  - Unsichtbarer Platzhalter mit genau dieser ID wird ausserhalb der Sidebar
 *    angelegt -> der Alt-Injector findet ihn und steigt sofort aus
 *    (kein Re-Add, kein Flackern, weniger MutationObserver-Arbeit).
 *  - Ein bereits injizierter Doppel-Link in der .sidebar-nav wird entfernt.
 *
 * Muss NACH superadmin-wp-plugins.js geladen werden (scripts.json).
 */
(function () {
  'use strict';

  var GUARD_ID = 'sa-link-wp-plugins';
  var HREF = '/superadmin/wp-plugins';

  function placeGuard() {
    var existing = document.getElementById(GUARD_ID);
    // Alt-Injector hat schon in die Sidebar geschrieben -> Duplikat entfernen
    if (existing && existing.closest && existing.closest('.sidebar-nav')) {
      existing.parentNode && existing.parentNode.removeChild(existing);
      existing = null;
    }
    if (existing) return;
    var g = document.createElement('span');
    g.id = GUARD_ID;
    g.hidden = true;
    g.style.display = 'none';
    (document.body || document.documentElement).appendChild(g);
  }

  function dedupe() {
    var nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    var links = nav.querySelectorAll('a[href="' + HREF + '"]');
    for (var i = 1; i < links.length; i++) {
      links[i].parentNode && links[i].parentNode.removeChild(links[i]);
    }
  }

  function run() { placeGuard(); dedupe(); }

  run();
  [100, 400, 1000, 2500].forEach(function (ms) { setTimeout(run, ms); });
  window.addEventListener('popstate', function () { setTimeout(run, 120); });

  console.log('[SA-WpPluginsDupFix] v1.0 aktiv');
})();
