/**
 * admin-lp-builder-funnel-ref.js v1.0
 * Patcht den Page Builder Zur\u00fcck-Button:
 * - Vom Funnel-Canvas: zur\u00fcck zum Funnel
 * - Von Landing Pages: zur\u00fcck zur LP-Liste
 */
(function(){
  // Page Builder Referrer setzen wenn man vom Canvas kommt
  const origNavigate = Router.navigate.bind(Router);
  
  // Beobachte ob der Page Builder ge\u00f6ffnet wird
  const mo = new MutationObserver(() => {
    const backBtn = document.querySelector('#lp-builder-back, [data-lp-back], .lp-back-btn');
    if (!backBtn || backBtn.dataset.funnelPatched) return;
    backBtn.dataset.funnelPatched = '1';
    
    const ref = getFunnelRef();
    if (ref) {
      backBtn.onclick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        clearFunnelRef();
        Router.navigate('/admin/funnels/' + ref);
      };
    }
  });
  mo.observe(document.body, { childList: true, subtree: true });

  // Helper
  function setFunnelRef(funnelId) {
    try { sessionStorage.setItem('gl_pb_funnel', funnelId); } catch(e) {}
  }
  function getFunnelRef() {
    try { return sessionStorage.getItem('gl_pb_funnel'); } catch(e) { return null; }
  }
  function clearFunnelRef() {
    try { sessionStorage.removeItem('gl_pb_funnel'); } catch(e) {}
  }

  // Expose globally for canvas to use
  window._funnelRef = { set: setFunnelRef, get: getFunnelRef, clear: clearFunnelRef };
})();
