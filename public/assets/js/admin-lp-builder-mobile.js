/**
 * admin-lp-builder-mobile.js — Mobile UX Patch for Page Builder Start
 * Optimiert Touch-Targets, Grid-Layouts, Scrolling & iOS Safe Area
 */
(function() {
if (document.getElementById('pbr-mobile-css')) return;
var s = document.createElement('style');
s.id = 'pbr-mobile-css';
s.textContent = `
/* ── Mobile: 768px ── */
@media (max-width: 768px) {
  .pbr { padding: 16px 12px 140px !important; }
  .pbr-title { font-size: 20px !important; }
  .pbr-subtitle { font-size: 12px !important; }

  /* Mode cards: horizontal scroll strip */
  .pbr-modes {
    display: flex !important;
    overflow-x: auto !important;
    scroll-snap-type: x mandatory;
    gap: 10px !important;
    padding-bottom: 6px;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
  }
  .pbr-modes::-webkit-scrollbar { display: none; }
  .pbr-mode-card {
    min-width: 150px !important;
    flex-shrink: 0 !important;
    scroll-snap-align: start;
    padding: 16px 12px !important;
  }
  .pbr-mode-ico { width: 40px !important; height: 40px !important; font-size: 18px !important; }
  .pbr-mode-title { font-size: 13px !important; }
  .pbr-mode-desc { font-size: 11px !important; }

  /* Blueprint grid: 1 column on small */
  .pbr-bp-grid {
    grid-template-columns: 1fr !important;
    gap: 8px !important;
  }
  .pbr-bp-card {
    padding: 12px !important;
    border-radius: 12px !important;
  }
  .pbr-bp-hl, .pbr-bp-sub {
    white-space: normal !important;
    -webkit-line-clamp: 2;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .pbr-sec-label { font-size: 12px !important; margin: 16px 0 8px !important; }

  /* Styles: horizontal scroll */
  .pbr-styles {
    flex-wrap: nowrap !important;
    overflow-x: auto !important;
    padding-bottom: 4px;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
  }
  .pbr-styles::-webkit-scrollbar { display: none; }
  .pbr-sty {
    flex-shrink: 0 !important;
    padding: 6px 14px !important;
    font-size: 11px !important;
  }

  /* Bottom bar: iOS safe area + better layout */
  .pbr-bar {
    padding: 10px 12px calc(10px + env(safe-area-inset-bottom, 0px)) !important;
    display: flex !important;
    flex-direction: column !important;
    gap: 8px !important;
  }
  #pb-style-row { margin-bottom: 0 !important; }
  .pbr-style-label { font-size: 10px !important; margin-bottom: 4px !important; }
  .pbr-bar-btns { width: 100% !important; }
  .pbr-btn-pri {
    width: 100% !important;
    justify-content: center !important;
    padding: 14px 20px !important;
    font-size: 15px !important;
    border-radius: 14px !important;
  }
}

/* ── Extra small: 400px ── */
@media (max-width: 400px) {
  .pbr { padding: 12px 8px 150px !important; }
  .pbr-title { font-size: 18px !important; }
  .pbr-mode-card { min-width: 130px !important; padding: 14px 10px !important; }
  .pbr-mode-ico { width: 36px !important; height: 36px !important; font-size: 16px !important; margin-bottom: 8px !important; }
  .pbr-mode-title { font-size: 12px !important; }
  .pbr-mode-desc { font-size: 10px !important; }
  .pbr-bp-card { padding: 10px !important; }
  .pbr-bp-name { font-size: 12px !important; }
  .pbr-bp-ico { width: 30px !important; height: 30px !important; font-size: 14px !important; }
  .pbr-sec-badge { font-size: 8px !important; }
}

/* ── Medium tablets: 2-col blueprints ── */
@media (min-width: 481px) and (max-width: 768px) {
  .pbr-bp-grid { grid-template-columns: repeat(2, 1fr) !important; }
}
`;
document.head.appendChild(s);
})();
