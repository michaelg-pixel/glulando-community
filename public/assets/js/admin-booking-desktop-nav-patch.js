/**
 * admin-booking-desktop-nav-patch.js v1.0 (09.07.2026)
 * Sichert den Admin-Link "Termine" (/admin/booking) in der DESKTOP-Sidebar
 * (.sidebar-nav). sidebar-lite-patch.js baut die Nav per innerHTML komplett neu;
 * bei ungluecklichem Render-Timing fehlt der Termine-Link. Dieser Patch prueft
 * per Interval (analog admin-booking-mobile-nav-patch.js) und fuegt ihn additiv
 * ein, falls er fehlt. Einfuegepunkt: nach "KI-Wissensbasis" (/admin/knowledge),
 * Fallback: vor "Branding" (/admin/branding), sonst ans Ende.
 */
(function () {
'use strict';

var PATH = '/admin/booking';
var SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';

function isAdmin() {
  return typeof State !== 'undefined' && State.user &&
    (State.user.role === 'admin' || State.user.role === 'superadmin');
}

setInterval(function () {
  if (!isAdmin()) return;
  var nav = document.querySelector('.sidebar-nav');
  if (!nav) return;
  // Nur im Admin-Kontext (nicht in SuperAdmin-Plattform-Ansicht ohne Admin-Links)
  if (!nav.querySelector('a[href="/admin"]')) return;
  if (nav.querySelector('a[href="' + PATH + '"]')) return; // schon vorhanden

  var link = document.createElement('a');
  link.href = PATH;
  link.setAttribute('data-link', '');
  link.className = (location.pathname.indexOf(PATH) === 0) ? 'active' : '';
  link.innerHTML = '<span class="icon">' + SVG + '</span> Termine';

  var after = nav.querySelector('a[href="/admin/knowledge"]');
  var before = nav.querySelector('a[href="/admin/branding"]') ||
               nav.querySelector('a[href="/admin/gamification"]') ||
               nav.querySelector('a[href="/admin/push"]');
  if (after) {
    after.parentNode.insertBefore(link, after.nextSibling);
  } else if (before) {
    before.parentNode.insertBefore(link, before);
  } else {
    nav.appendChild(link);
  }
}, 600);
})();
