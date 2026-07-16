/**
 * admin-lead-sync-nav-patch.js v1.0 (16.07.2026)
 * Fuegt den Admin-Link "Lead-Sync" (/admin/lead-sync) additiv in die
 * Sidebar ein (.sidebar-nav). Analog zu admin-booking-desktop-nav-patch.js:
 * sidebar-lite-patch.js baut die Nav per innerHTML neu, daher per Interval
 * pruefen und additiv einsetzen. Einfuegepunkt: nach "Mitglieder"
 * (/admin/members), Fallback: nach "KI-Wissensbasis" (/admin/knowledge),
 * sonst ans Ende.
 */
(function () {
'use strict';

var PATH = '/admin/lead-sync';
// Icon: verkettete Glieder (Link/Sync)
var SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>';

function isAdmin() {
  return typeof State !== 'undefined' && State.user &&
    (State.user.role === 'admin' || State.user.role === 'superadmin');
}

setInterval(function () {
  if (!isAdmin()) return;
  var nav = document.querySelector('.sidebar-nav');
  if (!nav) return;
  if (!nav.querySelector('a[href="/admin"]')) return;       // nur im Admin-Kontext
  if (nav.querySelector('a[href="' + PATH + '"]')) return;  // schon vorhanden

  var link = document.createElement('a');
  link.href = PATH;
  link.setAttribute('data-link', '');
  link.className = (location.pathname.indexOf(PATH) === 0) ? 'active' : '';
  link.innerHTML = '<span class="icon">' + SVG + '</span> Lead-Sync';

  var after = nav.querySelector('a[href="/admin/members"]') ||
              nav.querySelector('a[href="/admin/knowledge"]');
  var before = nav.querySelector('a[href="/admin/branding"]') ||
               nav.querySelector('a[href="/admin/gamification"]');
  if (after) {
    after.parentNode.insertBefore(link, after.nextSibling);
  } else if (before) {
    before.parentNode.insertBefore(link, before);
  } else {
    nav.appendChild(link);
  }
}, 600);
})();
