/**
 * member-wa-settings-legal-patch.js v1.0 (08.06.2026)
 *
 * Haengt im WA-Dashboard "Mehr/Einstellungen"-Tab unten einen dezenten
 * RECHTLICHES-Block an (Impressum / Datenschutz / AGB). Damit sind die
 * Pflicht-Links (DDG/DSGVO) auch im eingeloggten Bereich auf Mobil
 * erreichbar, ohne den fixierten .wa-mob-tabs-Footer zu ueberlappen.
 *
 * Ansatz analog member-wa-settings-lite.js:
 *   - erkennt die Liste ueber .wa-settings-item
 *   - haengt Items mit data-lite-add Markern an (idempotent)
 *   - nutzt vorhandenes .wa-settings-item Styling
 *
 * Kein Eingriff in member-dashboard-wa.js. Kollidiert NICHT mit dem
 * Footer-Killer (legal-footer-fix-patch.js), da eigene IDs/Klassen und
 * kein gl-community-footer / gl-auth-footer.
 */
(function () {
'use strict';

var LEGAL_LINKS = [
 { nav: '/legal/impressum',   ico: '\uD83D\uDCDC', label: 'Impressum',    sub: 'Anbieterkennzeichnung' },
 { nav: '/legal/datenschutz', ico: '\uD83D\uDD12', label: 'Datenschutz',  sub: 'Datenschutzerkl\u00e4rung' },
 { nav: '/legal/agb',         ico: '\uD83D\uDCC4', label: 'AGB',          sub: 'Nutzungsbedingungen' }
];

function buildItem(link) {
 var el = document.createElement('div');
 el.className = 'wa-settings-item';
 el.dataset.liteAdd = 'legal-' + link.nav.split('/').pop();
 el.style.cursor = 'pointer';
 el.innerHTML =
  '<div style="font-size:22px;width:36px;text-align:center">' + link.ico + '</div>' +
  '<div>' +
   '<div style="font-weight:600;font-size:15px">' + link.label + '</div>' +
   '<div class="wa-it-msg">' + link.sub + '</div>' +
  '</div>';
 el.addEventListener('click', function () {
  if (typeof Router !== 'undefined') Router.navigate(link.nav);
 });
 return el;
}

function buildHeader() {
 var el = document.createElement('div');
 el.dataset.liteAdd = 'legal-header';
 el.style.cssText = 'padding:14px 16px 4px;font-size:12px;font-weight:600;' +
  'letter-spacing:.04em;color:#94a3b8;text-transform:uppercase';
 el.textContent = 'Rechtliches';
 return el;
}

function patchLegal() {
 if (location.pathname !== '/dashboard') return;
 var box = document.getElementById('wa-items');
 if (!box || !box.querySelector('.wa-settings-item')) return;

 // Anker: Logout-Item soll immer letztes Element bleiben.
 var logoutItem = box.querySelector('.wa-settings-item[data-act="logout"]');

 // Header
 if (!box.querySelector('[data-lite-add="legal-header"]')) {
  var header = buildHeader();
  if (logoutItem) logoutItem.parentNode.insertBefore(header, logoutItem);
  else box.appendChild(header);
 }

 // Links (vor dem Logout-Item, nach dem Header)
 LEGAL_LINKS.forEach(function (link) {
  var key = 'legal-' + link.nav.split('/').pop();
  if (box.querySelector('[data-lite-add="' + key + '"]')) return;
  var item = buildItem(link);
  if (logoutItem) logoutItem.parentNode.insertBefore(item, logoutItem);
  else box.appendChild(item);
 });
}

var _obs = new MutationObserver(patchLegal);
_obs.observe(document.body, { childList: true, subtree: true });
setInterval(patchLegal, 600);
patchLegal();

console.log('[WA-Settings-Legal] v1.0 \u2014 Rechtliches-Block im Mehr-Tab');
})();
