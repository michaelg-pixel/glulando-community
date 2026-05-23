/**
 * superadmin-sidebar-seo-patch.js — v1.0
 *
 * Fügt den "SEO-Ratgeber"-Link in die SuperAdmin-Sidebar ein, ohne app.js zu
 * modifizieren. Wird bei jedem Sidebar-Render neu angewendet (MutationObserver),
 * idempotent (prüft, ob Link schon existiert).
 *
 * Position: nach "Testimonials" bzw. ersatzweise "Audit-Log".
 */
(function () {
  const HREF = '/superadmin/seo';
  const LABEL = 'SEO-Ratgeber';
  // Lucide "trending-up"
  const ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>';

  function injectLink() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;
    const nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (nav.querySelector('a[href="' + HREF + '"]')) return;

    const anchor = nav.querySelector('a[href="/superadmin/testimonials"]')
                || nav.querySelector('a[href="/superadmin/audit"]')
                || nav.lastElementChild;
    if (!anchor) return;

    const cur = (typeof Router !== 'undefined' && Router.current) || location.pathname;
    const isActive = cur === HREF || cur.startsWith(HREF + '/');

    const a = document.createElement('a');
    a.href = HREF;
    a.setAttribute('data-link', '');
    if (isActive) a.classList.add('active');
    a.innerHTML = '<span class="icon">' + ICON + '</span> ' + LABEL;
    anchor.insertAdjacentElement('afterend', a);
  }

  const observer = new MutationObserver(() => injectLink());
  function start() {
    const app = document.getElementById('app');
    if (!app) return;
    observer.observe(app, { childList: true, subtree: true });
    injectLink();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
