/**
 * admin-booking-mobile-nav-patch.js v1.0
 * Fügt "Termine" (/admin/booking) ins mobile Admin-Menü (#ams-nav) ein,
 * das von admin-mobile-sidebar-sync.js gebaut wird (hartcodiertes NAV-Array).
 * Einfügepunkt: nach "Auto-Post-Kalender", Fallback: vor "Branding", sonst ans Ende.
 * Re-Insert-sicher: Interval prüft dauerhaft, da #ams-nav bei Rebuild neu erstellt wird.
 */
(function () {
'use strict';

var PATH = '/admin/booking';
var SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><circle cx="12" cy="15" r="2"/></svg>';

setInterval(function () {
  var nav = document.getElementById('ams-nav');
  if (!nav || nav.querySelector('.ams-i[data-path="' + PATH + '"]')) return;

  var item = document.createElement('div');
  item.className = 'ams-i' + (location.pathname.indexOf(PATH) === 0 ? ' on' : '');
  item.dataset.path = PATH;
  item.innerHTML = '<span class="icon">' + SVG + '</span>Termine';
  item.addEventListener('click', function () {
    if (typeof Layout !== 'undefined') Layout.closeSidebar();
    setTimeout(function () {
      if (typeof Router !== 'undefined') Router.navigate(PATH);
    }, 120);
  });

  var anchor = nav.querySelector('.ams-i[data-path="/admin/community-calendar"]') ||
               nav.querySelector('.ams-i[data-path="/admin/branding"]');
  if (anchor && anchor.dataset.path === '/admin/community-calendar') {
    anchor.after(item);
  } else if (anchor) {
    anchor.before(item);
  } else {
    nav.appendChild(item);
  }
}, 600);
})();
