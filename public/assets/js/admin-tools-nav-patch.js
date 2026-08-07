/**
 * admin-tools-nav-patch.js v1.0 (07.08.2026)
 * Macht die Tool-Erstellung (/admin/tools) fuer JEDEN Admin ueber das Menue
 * erreichbar — bisher war die Route nur direkt aufrufbar.
 *
 * Deckt alle drei Nav-Container additiv ab (analog admin-lead-sync-nav-patch.js):
 *   1. .sidebar-nav          — Desktop-Sidebar (sidebar-lite-patch.js, innerHTML-Rebuild)
 *   2. #ams-nav              — Mobile-Drawer (admin-mobile-sidebar-sync.js)
 *   3. #admin-rail .ar-top   — Desktop-Icon-Rail (admin-layout-rail.js)
 * Einfuegepunkt jeweils nach "Videokurse", Fallback "KI-Wissensbasis", sonst Ende.
 * Idempotent per Existenz-Check, Reinjektion per Interval (gewinnt gegen Rebuilds).
 */
(function () {
'use strict';

var PATH  = '/admin/tools';
var LABEL = 'Software-Tools';
// Icon: Schraubenschluessel
var SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a4 4 0 0 0 5 5l-9.4 9.4a2.1 2.1 0 0 1-3-3l9.4-9.4z"/><path d="M14.7 6.3 17.8 3.2a4 4 0 0 1 3 6.9"/></svg>';

function isAdmin() {
  return typeof State !== 'undefined' && State.user &&
    (State.user.role === 'admin' || State.user.role === 'superadmin');
}

function isActive() {
  return location.pathname.indexOf(PATH) === 0;
}

function go() {
  if (typeof Router !== 'undefined') Router.navigate(PATH);
}

/* ---------- 1) Desktop-Sidebar (.sidebar-nav) ---------- */
function injectSidebar() {
  var nav = document.querySelector('.sidebar-nav');
  if (!nav) return;
  if (!nav.querySelector('a[href="/admin"]')) return;      // nur Admin-Kontext
  if (nav.querySelector('a[href="' + PATH + '"]')) return; // schon da

  var link = document.createElement('a');
  link.href = PATH;
  link.setAttribute('data-link', '');
  link.className = isActive() ? 'active' : '';
  link.style.display = 'flex';
  link.style.alignItems = 'center';
  link.style.gap = '10px';
  link.innerHTML = '<span class="icon" style="width:18px;height:18px;display:inline-flex">' + SVG + '</span><span>' + LABEL + '</span>';

  var after  = nav.querySelector('a[href="/admin/courses"]') ||
               nav.querySelector('a[href="/admin/knowledge"]');
  var before = nav.querySelector('a[href="/admin/gamification"]') ||
               nav.querySelector('a[href="/admin/branding"]');
  if (after) after.parentNode.insertBefore(link, after.nextSibling);
  else if (before) before.parentNode.insertBefore(link, before);
  else nav.appendChild(link);
}

/* ---------- 2) Mobile-Drawer (#ams-nav) ---------- */
function injectMobile() {
  var nav = document.getElementById('ams-nav');
  if (!nav) return;
  if (nav.querySelector('[data-path="' + PATH + '"]')) return;

  var item = document.createElement('div');
  item.className = 'ams-i' + (isActive() ? ' on' : '');
  item.dataset.path = PATH;
  item.innerHTML = '<span class="icon">' + SVG + '</span>' + LABEL;
  item.addEventListener('click', function () {
    if (typeof Layout !== 'undefined' && Layout.closeSidebar) Layout.closeSidebar();
    setTimeout(go, 120);
  });

  var after = nav.querySelector('[data-path="/admin/courses"]') ||
              nav.querySelector('[data-path="/admin/knowledge"]');
  if (after) after.parentNode.insertBefore(item, after.nextSibling);
  else nav.appendChild(item);
}

/* ---------- 3) Desktop-Rail (#admin-rail .ar-top) ---------- */
function injectRail() {
  var top = document.querySelector('#admin-rail .ar-top');
  if (!top) return;
  if (top.querySelector('[data-path="' + PATH + '"]')) return;

  var btn = document.createElement('button');
  btn.className = 'ar-btn' + (isActive() ? ' on' : '');
  btn.setAttribute('data-path', PATH);
  btn.title = LABEL;
  btn.innerHTML = '<span class="icon">' + SVG + '</span>';
  btn.addEventListener('click', go);

  var after = top.querySelector('[data-path="/admin/courses"]') ||
              top.querySelector('[data-path="/admin/knowledge"]');
  if (after) after.parentNode.insertBefore(btn, after.nextSibling);
  else top.appendChild(btn);
}

function tick() {
  if (!isAdmin()) return;
  try { injectSidebar(); } catch (e) {}
  try { injectMobile(); } catch (e) {}
  try { injectRail(); } catch (e) {}
}

setInterval(tick, 600);
setTimeout(tick, 300);
})();
