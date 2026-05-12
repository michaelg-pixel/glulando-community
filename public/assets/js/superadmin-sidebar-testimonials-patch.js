/**
 * superadmin-sidebar-testimonials-patch.js — v1.0
 *
 * Fügt den "Testimonials"-Link in die SuperAdmin-Sidebar ein, ohne app.js
 * zu modifizieren. Wird bei jedem Sidebar-Render neu angewendet (MutationObserver).
 *
 * Position: Direkt unter "Audit-Log" am Ende der SYSTEM-Sektion.
 */
(function () {
  const LINK_HREF = '/superadmin/testimonials';
  const LINK_LABEL = 'Testimonials';
  // Lucide "film" Icon (passt zum Video-Thema)
  const LINK_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"/><line x1="7" y1="2" x2="7" y2="22"/><line x1="17" y1="2" x2="17" y2="22"/><line x1="2" y1="12" x2="22" y2="12"/><line x1="2" y1="7" x2="7" y2="7"/><line x1="2" y1="17" x2="7" y2="17"/><line x1="17" y1="17" x2="22" y2="17"/><line x1="17" y1="7" x2="22" y2="7"/></svg>';

  function injectLink() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;
    const sidebarNav = document.querySelector('.sidebar-nav');
    if (!sidebarNav) return;
    if (sidebarNav.querySelector('a[href="' + LINK_HREF + '"]')) return; // schon drin

    // Existing Link "Audit-Log" als Anker (letzter SYSTEM-Eintrag)
    const auditLink = sidebarNav.querySelector('a[href="/superadmin/audit"]');
    const anchor = auditLink || sidebarNav.lastElementChild;
    if (!anchor) return;

    const cur = (typeof Router !== 'undefined' && Router.current) || location.pathname;
    const isActive = cur === LINK_HREF || cur.startsWith(LINK_HREF + '/');

    const a = document.createElement('a');
    a.href = LINK_HREF;
    a.setAttribute('data-link', '');
    if (isActive) a.classList.add('active');
    a.innerHTML = '<span class="icon">' + LINK_ICON + '</span> ' + LINK_LABEL;

    anchor.insertAdjacentElement('afterend', a);
  }

  // Bei DOM-Mutations am #app erneut versuchen (Sidebar wird bei Route-Wechsel
  // neu gerendert via Layout.shell()).
  const observer = new MutationObserver(() => injectLink());
  function start() {
    const app = document.getElementById('app');
    if (!app) return;
    observer.observe(app, { childList: true, subtree: true });
    injectLink();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
