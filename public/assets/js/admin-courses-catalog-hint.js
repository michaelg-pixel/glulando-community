/**
 * admin-courses-catalog-hint.js v1.1
 * v1.1: Selector robuster — findet #admin-courses (Kurs-Liste) statt h1
 *        Banner wird DAVOR eingefuegt, also unter Headline + KI-Buttons
 * v1.0: Initial — dezenter Hinweis-Banner statt Sidebar-Link
 */
(function(){
'use strict';

if (!document.getElementById('gl-catalog-hint-css')) {
  var s = document.createElement('style');
  s.id = 'gl-catalog-hint-css';
  s.textContent = [
    '.gl-cat-hint{display:flex;align-items:center;gap:12px;padding:10px 14px;margin:0 0 16px;background:var(--bg-secondary,#f8fafc);border:1px solid var(--border,#e5e7eb);border-radius:10px;font-size:13px;color:var(--text-muted,#64748b)}',
    '.gl-cat-hint__icon{font-size:18px;flex-shrink:0}',
    '.gl-cat-hint__text{flex:1;line-height:1.4}',
    '.gl-cat-hint__text strong{color:var(--text,#1e293b);font-weight:600}',
    '.gl-cat-hint__link{flex-shrink:0;padding:6px 12px;background:transparent;border:1px solid var(--border,#e5e7eb);border-radius:6px;font-size:12px;color:var(--text,#1e293b);cursor:pointer;text-decoration:none;transition:all .15s;white-space:nowrap}',
    '.gl-cat-hint__link:hover{background:var(--bg-card,#fff);border-color:var(--primary,#6366f1);color:var(--primary,#6366f1)}',
    '@media(max-width:640px){.gl-cat-hint{flex-wrap:wrap;padding:10px 12px;gap:8px}.gl-cat-hint__text{flex-basis:calc(100% - 30px);font-size:12px}.gl-cat-hint__link{flex-basis:100%;text-align:center;padding:8px}}'
  ].join('\n');
  document.head.appendChild(s);
}

function inject(){
  if (!location.pathname.startsWith('/admin/courses')) return;
  if (location.pathname.includes('/courses/')) return; /* Edit-Pages ueberspringen */
  if (document.getElementById('gl-cat-hint-banner')) return;

  /* Bevorzugt: vor der Kurs-Liste (#admin-courses) einsetzen */
  var list = document.getElementById('admin-courses');
  /* Fallback: nach Headline */
  var anchor = list || document.querySelector('#app-content .page-title, #app-content h1, #app-content h2');
  if (!anchor) return;

  var banner = document.createElement('div');
  banner.id = 'gl-cat-hint-banner';
  banner.className = 'gl-cat-hint';
  banner.innerHTML =
    '<span class="gl-cat-hint__icon">\u{1F916}</span>' +
    '<span class="gl-cat-hint__text">' +
      '<strong>KI-Verkaufsagent l\u00e4uft automatisch.</strong> ' +
      'Empfehlt deine Kurse in Coaching-Sessions, Community &amp; Bubble-Chat.' +
    '</span>' +
    '<a href="/admin/product-catalog" data-link class="gl-cat-hint__link">Erweiterte Einstellungen</a>';

  if (list) {
    /* DAVOR einfuegen */
    list.parentNode.insertBefore(banner, list);
  } else if (anchor.nextSibling) {
    anchor.parentNode.insertBefore(banner, anchor.nextSibling);
  } else {
    anchor.parentNode.appendChild(banner);
  }
}

setTimeout(inject, 400);
setTimeout(inject, 1500);

if (typeof Router !== 'undefined' && Router.afterEach) {
  Router.afterEach(function(){ setTimeout(inject, 300); });
}

var obs = new MutationObserver(function(){
  if (location.pathname === '/admin/courses') inject();
});
obs.observe(document.body, { childList: true, subtree: true });

})();
