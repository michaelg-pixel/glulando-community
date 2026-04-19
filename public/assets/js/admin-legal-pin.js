/**
 * glulando — Admin-Legal Sidebar Auto-Pin v1.0
 * Pinnt /admin/legal einmalig automatisch in die Admin-Sidebar,
 * damit der AVV-Bereich auffindbar ist ohne dass der User ihn erst "entdecken" muss.
 * User kann den Pin jederzeit über das ×-Icon entfernen.
 * Abhaengig von: sidebar-autopin.js (liefert SidebarAutoPin-Objekt)
 */
(function () {
  var FLAG = 'gl_legal_pin_v1';

  function tryPin() {
    if (typeof SidebarAutoPin === 'undefined') return false;
    if (typeof State === 'undefined' || !State.user) return false;
    if (State.user.role !== 'admin') return true; // nicht nötig, aber "erledigt"
    if (localStorage.getItem(FLAG)) return true;  // schon gemacht

    // Nur einmalig hinzufügen, nicht wenn User ihn bewusst entfernt hat
    if (!SidebarAutoPin.isPinned('/admin/legal')) {
      SidebarAutoPin.addPin('/admin/legal', false);
      SidebarAutoPin.renderNav();
      console.log('[AdminLegal-Pin] /admin/legal zur Sidebar hinzugefügt');
    }
    localStorage.setItem(FLAG, '1');
    return true;
  }

  // Warten bis SidebarAutoPin + State geladen sind
  var tries = 0;
  var iv = setInterval(function () {
    tries++;
    if (tryPin() || tries > 40) clearInterval(iv);
  }, 200);
})();
