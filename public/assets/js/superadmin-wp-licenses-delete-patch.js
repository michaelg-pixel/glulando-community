/**
 * superadmin-wp-licenses-delete-patch.js v1.0 (12.06.2026)
 *
 * Ergaenzt im Lizenz-Detail-Modal (/superadmin/wp-plugin-licenses) einen
 * "Lizenz löschen"-Button. Beim Loeschen wird die Lizenz komplett aus der
 * DB entfernt -> das WP-Plugin verliert beim naechsten Verify-Call seine
 * Lizenz (verify => invalid, Key unbekannt) und ist nicht mehr funktionsfaehig.
 *
 * Additives Patch (kein Eingriff in die grosse Basis-Datei). Haengt den Button
 * per MutationObserver an den Modal-Footer, sobald das Modal gerendert wird.
 *
 * DELETE /superadmin/wp-plugins/licenses/{id}  (Controller v1.2 / Routes v18.9)
 */
(function () {
  'use strict';

  var BTN_ID = 'wppl-delete-license';

  function getLicenseIdFromSaveBtn() {
    // Der Save-Button ist nur im Detail-Modal vorhanden. Wir lesen die ID
    // aus dem Detail-Endpoint nicht mehr; stattdessen markieren wir sie am
    // Save-Button-onclick. Einfacher: aktuelle ID am Modal-Body als dataset.
    var body = document.getElementById('wppl-modal-body');
    return body && body.dataset ? body.dataset.licenseId : null;
  }

  function injectDeleteButton() {
    var save = document.getElementById('wppl-modal-save');
    if (!save) return;
    var footer = save.parentNode;
    if (!footer || document.getElementById(BTN_ID)) return;

    // Lizenz-ID aus dem Save-Button-Kontext ableiten: Basis-Datei ruft
    // API.patch('/superadmin/wp-plugins/licenses/' + id, ...). Wir holen die
    // ID stabiler aus dem zuletzt geoeffneten Detail-Link. Fallback: dataset.
    var id = footer.dataset.licenseId || getLicenseIdFromSaveBtn();
    if (!id) {
      // ID aus dem aktiven Detail-Button im Hintergrund-Table lesen ist
      // unzuverlaessig -> wir hooken stattdessen die Modal-Oeffnung (s.u.).
      return;
    }

    var btn = document.createElement('button');
    btn.id = BTN_ID;
    btn.className = 'btn btn-danger btn-sm';
    btn.style.marginRight = 'auto'; // links im Footer, weg von Speichern
    btn.textContent = '🗑 Lizenz löschen';
    btn.onclick = function () {
      if (!confirm('Lizenz wirklich UNWIDERRUFLICH löschen?\n\nDas zugehörige Plugin verliert seine Lizenz und ist nicht mehr funktionsfähig.')) return;
      btn.disabled = true;
      API.del('/superadmin/wp-plugins/licenses/' + id).then(function (res) {
        if (res) {
          if (typeof Toast !== 'undefined') Toast.success('Lizenz gelöscht');
          var modal = document.getElementById('wppl-modal');
          if (modal) modal.classList.add('hidden');
          // Tabelle neu laden: Suchfeld-Event triggern faellt aus -> Route neu rendern.
          if (typeof Router !== 'undefined' && Router.reload) {
            Router.reload();
          } else {
            location.reload();
          }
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

  // Lizenz-ID zuverlaessig ermitteln: API.get patchen, um die zuletzt
  // geoeffnete Detail-ID am Modal-Body zu hinterlegen.
  function hookDetailLoad() {
    if (typeof API === 'undefined' || !API.get || API.__wpplDeletePatched) return;
    API.__wpplDeletePatched = true;
    var origGet = API.get.bind(API);
    API.get = function (url) {
      var m = typeof url === 'string'
        ? url.match(/\/superadmin\/wp-plugins\/licenses\/(\d+)(?:[?#].*)?$/)
        : null;
      if (m) {
        var body = document.getElementById('wppl-modal-body');
        if (body) body.dataset.licenseId = m[1];
        var footer = document.querySelector('#wppl-modal-body ~ * #wppl-modal-save')
          ? null : null;
      }
      return origGet(url);
    };
  }

  // Observer: sobald der Save-Button im Modal erscheint, Button anhaengen.
  function watch() {
    var modal = document.getElementById('wppl-modal');
    if (!modal) return false;
    var obs = new MutationObserver(function () {
      var save = document.getElementById('wppl-modal-save');
      if (save) {
        var footer = save.parentNode;
        var body = document.getElementById('wppl-modal-body');
        if (footer && body && body.dataset.licenseId) {
          footer.dataset.licenseId = body.dataset.licenseId;
        }
        injectDeleteButton();
      }
    });
    obs.observe(modal, { childList: true, subtree: true });
    return true;
  }

  function init() {
    hookDetailLoad();
    if (!watch()) {
      // Modal noch nicht im DOM (Route noch nicht gerendert) -> retry.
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
  console.log('[sa-wp-licenses-delete-patch v1.0] loaded');
})();
