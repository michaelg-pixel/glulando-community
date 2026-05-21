/**
 * superadmin-sidebar-wp-licenses-patch.js — v1.0 (21.05.2026)
 *
 * Problem: Der "WP-Lizenzen"-Sidebar-Link aus superadmin-wp-plugin-licenses.js
 * verschwand nach Navigation, weil dessen MutationObserver nach Erfolg/10s
 * disconnected wurde und so das Re-Render-Race bei Route-Wechsel verlor.
 *
 * Loesung: Robuste, bewaehrte Technik analog superadmin-sidebar-testimonials-patch.js
 *  - PERMANENTER Observer auf #app (nie disconnected) -> re-injiziert bei jedem
 *    Sidebar-Re-Render via Layout.shell().
 *  - Selector ".sidebar-nav", Anker = WP-Plugins-Link.
 *
 * Koexistenz: Gleicher href + gleiche ID wie der Alt-Code. Wer zuerst injiziert,
 * gewinnt; der jeweils andere ueberspringt per Existenz-Check -> kein Doppel-Link.
 *
 * Position: Direkt unter "WP-Plugins".
 */
(function () {
  'use strict';

  const HREF  = '/superadmin/wp-plugin-licenses';
  const LABEL = 'WP-Lizenzen';
  const LINK_ID = 'sa-link-wp-plugin-licenses';
  // Lucide "key-round" Icon (passt zum Lizenz-Thema)
  const ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><circle cx="8" cy="14" r="4"/><path d="M11 14h11M18 14v4M22 14v3"/></svg>';

  function injectLink() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;

    const sidebarNav = document.querySelector('.sidebar-nav');
    if (!sidebarNav) return;
    // schon vorhanden (egal ob von diesem Patch oder vom Alt-Code) -> nur Active-State
    let existing = sidebarNav.querySelector('a[href="' + HREF + '"]');
    if (existing) { updateActive(existing); return; }

    // Anker: WP-Plugins-Link (wird von superadmin-wp-plugins.js injiziert)
    const anchor = sidebarNav.querySelector('a[href="/superadmin/wp-plugins"][data-link]');
    if (!anchor) return; // WP-Plugins noch nicht da -> beim naechsten Mutation erneut

    const a = document.createElement('a');
    a.id = LINK_ID;
    a.href = HREF;
    a.setAttribute('data-link', '');
    a.innerHTML = '<span class="icon">' + ICON + '</span> ' + LABEL;
    updateActive(a);

    anchor.insertAdjacentElement('afterend', a);
  }

  function updateActive(link) {
    const cur = (typeof Router !== 'undefined' && Router.current) || location.pathname;
    const isActive = cur === HREF || cur.startsWith(HREF + '/');
    link.classList.toggle('active', isActive);
  }

  const observer = new MutationObserver(() => injectLink());

  function start() {
    const app = document.getElementById('app');
    if (!app) { setTimeout(start, 200); return; }
    observer.observe(app, { childList: true, subtree: true });
    injectLink();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
