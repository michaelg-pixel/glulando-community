/**
 * admin-lp-builder-funnel-ref.js v1.1
 * Auto-detect: Wenn vom Funnel-Canvas zum Page Builder navigiert wird,
 * speichert es den Funnel-Kontext. Zur\u00fcck-Button navigiert zum Funnel.
 */
(function(){
  // Intercept Router.navigate um Funnel-Referrer zu setzen
  const origNav = Router.navigate;
  Router.navigate = function(path, replace) {
    // Erkennung: von /admin/funnels/:id kommend, zu /admin/page-builder/:pageId
    const fromFunnel = location.pathname.match(/\/admin\/funnels\/(\d+)/);
    const toBuilder = typeof path === 'string' && path.match(/\/admin\/page-builder\/(\d+)/);
    if (fromFunnel && toBuilder) {
      try { sessionStorage.setItem('gl_pb_funnel', fromFunnel[1]); } catch(e) {}
    }
    // Wenn Funnel-Overlay existiert, auch dessen ID speichern
    if (document.getElementById('fc2') && toBuilder) {
      const fid = document.getElementById('fc2-title')?.textContent?.match(/(\d+)/) || null;
      // Besser: aus URL
      const urlMatch = location.pathname.match(/\/admin\/funnels\/(\d+)/);
      if (urlMatch) {
        try { sessionStorage.setItem('gl_pb_funnel', urlMatch[1]); } catch(e) {}
      }
    }
    return origNav.call(this, path, replace);
  };

  // Beobachte Page Builder Zur\u00fcck-Buttons
  const mo = new MutationObserver(() => {
    // Verschiedene Back-Button Selektoren die im Page Builder vorkommen
    const btns = document.querySelectorAll('.lp-back-btn, [data-lp-back], #lp-builder-back, #btn-builder-back');
    btns.forEach(btn => {
      if (btn.dataset.funnelPatched) return;
      btn.dataset.funnelPatched = '1';
      
      const funnelId = getFunnelRef();
      if (!funnelId) return;
      
      const origClick = btn.onclick;
      btn.onclick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        clearFunnelRef();
        Router.navigate('/admin/funnels/' + funnelId);
        return false;
      };
    });
  });
  mo.observe(document.body, { childList: true, subtree: true });

  function getFunnelRef() {
    try { return sessionStorage.getItem('gl_pb_funnel'); } catch(e) { return null; }
  }
  function clearFunnelRef() {
    try { sessionStorage.removeItem('gl_pb_funnel'); } catch(e) {}
  }

  // Expose
  window._funnelRef = {
    set(id) { try { sessionStorage.setItem('gl_pb_funnel', id); } catch(e) {} },
    get: getFunnelRef,
    clear: clearFunnelRef,
  };
})();
