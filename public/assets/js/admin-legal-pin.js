/**
 * glulando — Admin-Legal Sidebar Auto-Pin v1.1
 * v1.1: FORCE-PIN — pinnt /admin/legal IMMER wenn nicht gepinned (kein localStorage-Flag).
 *       AVV ist rechtlich Pflicht-Feature, User soll es nicht "verlieren" können.
 * v1.0: Einmalig mit localStorage-Flag
 */
(function () {
  function tryPin() {
    if (typeof SidebarAutoPin === 'undefined') return false;
    if (typeof State === 'undefined' || !State.user) return false;
    if (State.user.role !== 'admin') return true;
    if (SidebarAutoPin.isPinned('/admin/legal')) return true;
    SidebarAutoPin.addPin('/admin/legal', false);
    if (typeof SidebarAutoPin.renderNav === 'function') SidebarAutoPin.renderNav();
    console.log('[AdminLegal-Pin v1.1] /admin/legal zur Sidebar hinzugefügt');
    return true;
  }

  // Init-Loop — max 60s, dann aufgeben
  var tries = 0;
  var iv = setInterval(function () {
    tries++;
    if (tryPin() || tries > 120) clearInterval(iv);
  }, 500);

  // Nach Login (State ändert sich) nochmal versuchen
  setTimeout(function () {
    tryPin();
  }, 3000);
})();
