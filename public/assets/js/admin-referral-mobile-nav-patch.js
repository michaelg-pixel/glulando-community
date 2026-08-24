/**
 * admin-referral-mobile-nav-patch.js v1.0 (24.08.2026)
 *
 * Stellt sicher, dass "Empfehlungen" (/admin/referral) im mobilen Admin-Menue
 * (#ams-nav) steht. admin-mobile-sidebar-sync.js v3.8 hat den Eintrag zwar im
 * hartcodierten NAV-Array, baut #ams-nav aber nur neu, wenn data-v abweicht —
 * eine im Browser gecachte aeltere Version bzw. ein nicht durchgelaufener Deploy
 * liefert das Menue ohne den Eintrag aus. Ergebnis: Der Bereich war auf dem Handy
 * nur per direkter URL erreichbar.
 *
 * Gleiches Muster wie admin-booking-mobile-nav-patch.js: rein additiv, kein
 * MutationObserver (projektweit verboten), Interval mit Existenz-Check, damit
 * der Eintrag auch nach jedem #ams-nav-Rebuild wieder da ist. Doppelte Eintraege
 * sind durch den data-path-Check ausgeschlossen.
 *
 * Einfuegepunkt: nach "Punkte & Rewards", Fallback vor "Branding", sonst ans Ende.
 */
(function () {
'use strict';

var PATH = '/admin/referral';
var LABEL = 'Empfehlungen';
var SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/></svg>';

setInterval(function () {
  var nav = document.getElementById('ams-nav');
  if (!nav) return;
  if (nav.querySelector('.ams-i[data-path="' + PATH + '"]')) return;

  var item = document.createElement('div');
  item.className = 'ams-i' + (location.pathname.indexOf(PATH) === 0 ? ' on' : '');
  item.dataset.path = PATH;
  item.innerHTML = '<span class="icon">' + SVG + '</span>' + LABEL;
  item.addEventListener('click', function () {
    if (typeof Layout !== 'undefined' && Layout.closeSidebar) Layout.closeSidebar();
    setTimeout(function () {
      if (typeof Router !== 'undefined') Router.navigate(PATH);
    }, 120);
  });

  var after = nav.querySelector('.ams-i[data-path="/admin/gamification"]');
  var before = nav.querySelector('.ams-i[data-path="/admin/branding"]');
  if (after) after.after(item);
  else if (before) before.before(item);
  else nav.appendChild(item);
}, 600);
})();
