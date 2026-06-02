/**
 * member-wa-plugins-link-patch.js v1.0 (02.06.2026)
 *
 * Mobil-Fix: "Meine Plugins" fehlte im WhatsApp-Mobil-Layout (#wa-shell).
 * Der Sidebar-Link aus member-wp-plugins.js wird nur in die Desktop-
 * .sidebar-nav injiziert — im Mobil-WA-Layout (Settings-Liste #wa-items)
 * tauchte er nicht auf. Dieser Patch fuegt einen .wa-settings-item
 * "Meine Plugins" ein (analog "Benachrichtigungen" aus member-wa-settings-lite.js),
 * der per Router zu /my-plugins navigiert.
 *
 * Nur fuer eingeloggte Member (nicht Admin/SuperAdmin). Idempotent.
 * Muss NACH member-wa-settings-lite.js laden.
 */
(function () {
  'use strict';

  function isMember() {
    var r = (typeof State !== 'undefined' && State.user && State.user.role) || '';
    return r && r !== 'admin' && r !== 'superadmin';
  }

  function buildItem() {
    var el = document.createElement('div');
    el.className = 'wa-settings-item';
    el.dataset.liteAdd = 'my-plugins';
    el.style.cursor = 'pointer';
    el.innerHTML =
      '<div style="font-size:22px;width:36px;text-align:center">\uD83D\uDD0C</div>' +
      '<div>' +
        '<div style="font-weight:600;font-size:15px">Meine Plugins</div>' +
        '<div class="wa-it-msg">WordPress-Plugin-Downloads</div>' +
      '</div>';
    el.addEventListener('click', function () {
      if (typeof Router !== 'undefined' && Router.navigate) Router.navigate('/my-plugins');
    });
    return el;
  }

  function patch() {
    if (!isMember()) return;
    var box = document.getElementById('wa-items');
    // Nur wenn die Settings-Liste gerendert ist
    if (!box || !box.querySelector('.wa-settings-item')) return;
    if (box.querySelector('[data-lite-add="my-plugins"]')) return;

    var item = buildItem();
    // Vor "Benachrichtigungen" einfuegen, sonst vor Logout, sonst ans Ende
    var notif = box.querySelector('[data-lite-add="notifications"]');
    var anchor = notif || box.querySelector('.wa-settings-item[data-act="logout"]');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(item, anchor);
    else box.appendChild(item);
  }

  var _obs = new MutationObserver(patch);
  _obs.observe(document.body, { childList: true, subtree: true });
  setInterval(patch, 600);
  patch();
})();
