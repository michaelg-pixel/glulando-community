/**
 * superadmin-sidebar-seo-rankings-patch.js — v1.0 (24.05.2026)
 *
 * Fuegt den "SEO-Rankings"-Link in die SuperAdmin-Sidebar ein, direkt nach
 * "SEO-Ratgeber". Kein Eingriff in app.js. Idempotent, MutationObserver.
 */
(function () {
  const HREF = '/superadmin/seo-rankings';
  const LABEL = 'SEO-Rankings';
  // Lucide "bar-chart-2"
  const ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>';

  function injectLink() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;
    const nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (nav.querySelector('a[href="' + HREF + '"]')) return;

    const anchor = nav.querySelector('a[href="/superadmin/seo"]') || nav.lastElementChild;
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
