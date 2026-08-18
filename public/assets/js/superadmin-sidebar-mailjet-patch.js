/**
 * superadmin-sidebar-mailjet-patch.js — v1.0 (18.08.2026)
 *
 * Fuegt "Mail-Kontingent" (/superadmin/mailjet) in die SuperAdmin-Sidebar ein.
 * Dort liegen Mailjet-Keys UND die neue Verbrauchsanzeige des Monats.
 *
 * Additiv, app.js bleibt unberuehrt. Kein MutationObserver (CPU-Schutz) —
 * setInterval mit Idempotenz-Pruefung, wie bei den Kontingent-Karten-Patches.
 *
 * Position: nach "Mailjet-Kampagnen", ersatzweise SEO / Audit-Log / Ende.
 */
(function () {
  var HREF  = '/superadmin/mailjet';
  var LABEL = 'Mail-Kontingent';
  // Lucide "gauge"
  var ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/></svg>';

  function injectLink() {
    if (typeof State === 'undefined' || !State.user || State.user.role !== 'superadmin') return;
    var nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (nav.querySelector('a[href="' + HREF + '"]')) return;

    var anchor = nav.querySelector('a[href="/superadmin/mail-campaigns"]')
              || nav.querySelector('a[href="/superadmin/seo"]')
              || nav.querySelector('a[href="/superadmin/audit"]')
              || nav.lastElementChild;
    if (!anchor) return;

    var cur = (typeof Router !== 'undefined' && Router.current) || location.pathname;
    var isActive = cur === HREF;

    var a = document.createElement('a');
    a.href = HREF;
    a.setAttribute('data-link', '');
    if (isActive) a.classList.add('active');
    a.innerHTML = '<span class="icon">' + ICON + '</span> ' + LABEL;
    anchor.insertAdjacentElement('afterend', a);
  }

  function start() { setInterval(injectLink, 800); injectLink(); }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
