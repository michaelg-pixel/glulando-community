/**
 * admin-lp-builder-funnel-ref.js v1.2
 * Patcht LPBuilder._exit() — navigiert zum Funnel wenn von dort gekommen.
 * Setzt Referrer wenn Canvas den Page Builder öffnet.
 */
(function(){
  // ── Referrer Storage ───────────────────
  const REF_KEY = 'gl_pb_funnel';
  
  window._funnelRef = {
    set(id) { try { sessionStorage.setItem(REF_KEY, String(id)); } catch(e) {} },
    get() { try { return sessionStorage.getItem(REF_KEY); } catch(e) { return null; } },
    clear() { try { sessionStorage.removeItem(REF_KEY); } catch(e) {} },
  };

  // ── Patch LPBuilder._exit ──────────────
  function patchExit() {
    if (typeof LPBuilder === 'undefined' || !LPBuilder._exit) return false;
    if (LPBuilder._exitPatched) return true;
    
    const origExit = LPBuilder._exit;
    LPBuilder._exit = function() {
      const fid = _funnelRef.get();
      if (fid) {
        _funnelRef.clear();
        // Dirty check
        if (LPBuilder.getData && LPBuilder.getData().sections?.length) {
          // Auto-save before leaving if dirty
          if (typeof LPBuilder.save === 'function') {
            LPBuilder.save(true); // silent save
          }
        }
        // Cleanup builder fullscreen
        if (Router._builderCleanup) { Router._builderCleanup(); Router._builderCleanup = null; }
        Router.navigate('/admin/funnels/' + fid);
        return;
      }
      origExit.call(LPBuilder);
    };
    LPBuilder._exitPatched = true;
    return true;
  }

  // Versuche sofort zu patchen, oder warte
  if (!patchExit()) {
    const iv = setInterval(() => {
      if (patchExit()) clearInterval(iv);
    }, 500);
    setTimeout(() => clearInterval(iv), 15000);
  }

  // ── Auch HTML Back-Buttons patchen ─────
  const mo = new MutationObserver(() => {
    // Back buttons im Builder
    document.querySelectorAll('#btn-builder-back, .lp-back-btn, [data-lp-back]').forEach(btn => {
      if (btn.dataset.funnelRefPatched) return;
      btn.dataset.funnelRefPatched = '1';
      btn.addEventListener('click', (e) => {
        const fid = _funnelRef.get();
        if (fid) {
          e.preventDefault();
          e.stopPropagation();
          e.stopImmediatePropagation();
          _funnelRef.clear();
          if (Router._builderCleanup) { Router._builderCleanup(); Router._builderCleanup = null; }
          Router.navigate('/admin/funnels/' + fid);
        }
      }, true); // capture phase — runs first
    });
  });
  mo.observe(document.body, { childList: true, subtree: true });
})();
