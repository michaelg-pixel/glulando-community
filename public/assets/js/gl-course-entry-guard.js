/**
 * gl-course-entry-guard.js v1.0 (21.08.2026)
 *
 * Problem: Ruft ein Member /courses/{slug} beim ERSTEN Mal auf (typisch nach
 * Registrierung ueber einen Empfehlungslink, wenn die Community-Seite direkt
 * auf den Kurs weiterleitet), rendert gelegentlich noch die alte Basis-
 * Kursansicht — dunkle Player-Shell mit "LEKTIONEN / Keine Videos" und leerem
 * Video-Bereich. Erst ein Refresh zeigt die richtige Seite.
 *
 * Ursache: /courses/:id wird von mehreren Dateien registriert; gewinnen soll
 * immer der zuletzt registrierte Handler (member-course-detail-redirect-to-
 * learn-patch.js). Wird die Route aufgeloest, BEVOR dieser Patch seine
 * Registrierung nachgeholt hat (er wartet in einer Retry-Schleife auf den
 * Router), rendert die Basisversion.
 *
 * Fix: Nach dem Rendern pruefen, ob die korrekte Ansicht steht. Kennzeichen
 * der korrekten Ansicht sind die body-Klasse 'gl-course-sales' (Sales-View)
 * oder ein Wechsel nach /courses/{slug}/learn (Zugang vorhanden). Fehlt
 * beides, wird die Route EINMAL pro Pfad neu aufgeloest — dann greift der
 * richtige Handler, ohne dass der Member selbst neu laden muss.
 *
 * Kein Dauer-Polling, kein MutationObserver. Additiv.
 */
(function () {
  'use strict';

  var DETAIL_RE = /^\/courses\/[^\/]+$/;
  var handled = {};

  function isDetailPath() {
    return DETAIL_RE.test(location.pathname || '');
  }

  function looksCorrect() {
    // Sales-View (beide Renderer setzen diese Klasse)
    if (document.body.classList.contains('gl-course-sales')) return true;
    // Sales-Overlay des aktiven Renderers
    if (document.getElementById('cr-sales-overlay')) return true;
    // Zugang -> Router ist bereits in den Player gewechselt
    if (/\/learn$/.test(location.pathname || '')) return true;
    return false;
  }

  function check() {
    if (!isDetailPath()) return;
    if (looksCorrect()) return;

    var path = location.pathname;
    if (handled[path]) return;

    // Ohne Token laeuft der Auth-Guard ohnehin noch — nicht dazwischenfunken.
    if (typeof State !== 'undefined' && !State.token) return;
    if (typeof Router === 'undefined' || typeof Router.resolve !== 'function') return;

    handled[path] = 1;
    try { Router.resolve(); } catch (e) {}
  }

  function schedule() {
    setTimeout(check, 1200);
    setTimeout(check, 2600);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', schedule);
  } else {
    schedule();
  }

  window.addEventListener('popstate', function () {
    setTimeout(check, 1200);
  });
})();
