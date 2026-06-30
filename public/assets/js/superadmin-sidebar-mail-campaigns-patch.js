/**
 * superadmin-sidebar-mail-campaigns-patch.js — v1.0
 *
 * Fügt den "Mailjet-Kampagnen"-Link in die SuperAdmin-Sidebar ein, ohne app.js
 * zu modifizieren. MutationObserver, idempotent. Muster: sidebar-seo-patch.
 *
 * Position: nach "SEO-Ratgeber" bzw. ersatzweise "Audit-Log".
 */
(function () {
  const HREF = '/superadmin/mail-campaigns';
  const LABEL = 'Mailjet-Kampagnen';
  // Lucide "mail"
  const ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>';

  function injectLink() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;
    const nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (nav.querySelector('a[href="' + HREF + '"]')) return;

    const anchor = nav.querySelector('a[href="/superadmin/seo"]')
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
