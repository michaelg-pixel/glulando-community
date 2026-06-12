/**
 * superadmin-wp-licenses-delete-patch.js v1.2 (12.06.2026)
 *
 * Ergaenzt im Lizenz-Detail-Modal (/superadmin/wp-plugin-licenses) einen
 * "Lizenz löschen"-Button. Beim Loeschen wird die Lizenz komplett aus der
 * DB entfernt -> das WP-Plugin verliert beim naechsten Verify-Call seine
 * Lizenz (verify => invalid, Key unbekannt) und ist nicht mehr funktionsfaehig.
 *
 * Additives Patch (kein Eingriff in die grosse Basis-Datei).
 *
 * v1.2 Bugfix: Button verschwand beim erneuten Oeffnen der Details.
 *   Ursache: openLicenseDetail() ueberschreibt body.innerHTML NACH dem
 *   API.get -> dataset.licenseId am Body wurde wieder geloescht. Fix: ID in
 *   Modul-Variable statt am DOM speichern; Observer liest sie nach jedem
 *   Re-Render. Button-Inject ist idempotent (existiert -> skip).
 * v1.1: Router.resolve statt nicht-existentem Router.reload.
 *
 * DELETE /superadmin/wp-plugins/licenses/{id}  (Controller v1.2 / Routes v18.9)
 */
(function () {
  'use strict';

  var BTN_ID = 'wppl-delete-license';
  var currentLicenseId = null; // ueberlebt body.innerHTML-Rewrites

  // API.get einmalig wrappen, um die zuletzt geoeffnete Detail-ID
  // in einer Modul-Variable festzuhalten (NICHT am DOM).
  function hookDetailLoad() {
    if (typeof API === 'undefined' || !API.get || API.__wpplDeletePatched) return;
    API.__wpplDeletePatched = true;
    var origGet = API.get.bind(API);
    API.get = function (url) {
      if (typeof url === 'string') {
        var m = url.match(/\/superadmin\/wp-plugins\/licenses\/(\d+)(?:[?#].*)?$/);
        if (m) currentLicenseId = m[1];
      }
      return origGet(url);
    };
  }

  function injectDeleteButton() {
    var save = document.getElementById('wppl-modal-save');
    if (!save) return;
    var footer = save.parentNode;
    if (!footer || document.getElementById(BTN_ID)) return;
    if (!currentLicenseId) return;

    var id = currentLicenseId;

    var btn = document.createElement('button');
    btn.id = BTN_ID;
    btn.className = 'btn btn-danger btn-sm';
    btn.style.marginRight = 'auto'; // ganz links im Footer, weg von Speichern
    btn.textContent = '🗑 Lizenz löschen';
    btn.onclick = function () {
      if (!confirm('Lizenz wirklich UNWIDERRUFLICH löschen?\n\nDas zugehörige Plugin verliert seine Lizenz und ist nicht mehr funktionsfähig.')) return;
      btn.disabled = true;
      API.del('/superadmin/wp-plugins/licenses/' + id).then(function (res) {
        if (res) {
          if (typeof Toast !== 'undefined') Toast.success('Lizenz gelöscht');
          var modal = document.getElementById('wppl-modal');
          if (modal) modal.classList.add('hidden');
          if (typeof Router !== 'undefined' && Router.resolve) Router.resolve();
        } else {
          btn.disabled = false;
          if (typeof Toast !== 'undefined') Toast.error('Löschen fehlgeschlagen');
        }
      }).catch(function () {
        btn.disabled = false;
        if (typeof Toast !== 'undefined') Toast.error('Löschen fehlgeschlagen');
      });
    };
    footer.insertBefore(btn, footer.firstChild);
  }

  // Observer: bei jedem Re-Render des Modal-Inhalts (Save-Button vorhanden)
  // Button erneut anhaengen. Idempotent dank existierendem-Check.
  function watch() {
    var modal = document.getElementById('wppl-modal');
    if (!modal) return false;
    var obs = new MutationObserver(function () {
      if (document.getElementById('wppl-modal-save')) injectDeleteButton();
    });
    obs.observe(modal, { childList: true, subtree: true });
    return true;
  }

  function init() {
    hookDetailLoad();
    if (!watch()) {
      var tries = 0;
      var iv = setInterval(function () {
        tries++;
        hookDetailLoad();
        if (watch() || tries > 40) clearInterval(iv);
      }, 250);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
  window.addEventListener('popstate', function () { setTimeout(init, 100); });
  console.log('[sa-wp-licenses-delete-patch v1.2] loaded');
})();
