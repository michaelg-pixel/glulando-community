/**
 * superadmin-sidebar-webinars-patch.js — v1.0
 * Fügt den "Webinare"-Link in die SuperAdmin-Sidebar ein (ohne app.js zu
 * ändern). MutationObserver, idempotent. Position: nach "SEO-Ratgeber".
 */
(function () {
  const HREF = '/superadmin/webinars';
  const LABEL = 'Webinare';
  // Lucide "video"
  const ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>';

  function injectLink() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;
    const nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (nav.querySelector('a[href="' + HREF + '"]')) return;

    const anchor = nav.querySelector('a[href="/superadmin/seo"]')
                || nav.querySelector('a[href="/superadmin/testimonials"]')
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
