/**
 * glulando.de — Member Resources List v1.0
 *
 * Rendert die Liste public Resources (PDFs / Checklisten) im Resources-Space.
 * Nutzt GET /api/v1/resources. Klick auf eine Resource oeffnet /resources/{id}
 * in neuem Tab (HTML mit Print-Button ODER direkter PDF-Download).
 *
 * Hook: wird vom Space-Renderer aufgerufen wenn space_type === 'resources'.
 */
(function () {
  'use strict';

  const API = '/api/v1/resources';
  const seen = new WeakSet();

  async function loadResources() {
    try {
      const r = await fetch(API, { credentials: 'include' });
      if (!r.ok) return [];
      const j = await r.json();
      return (j && j.data && j.data.resources) || (j.resources) || [];
    } catch (e) {
      console.warn('[resources] load err', e);
      return [];
    }
  }

  function fmtSize(b) {
    if (!b) return '';
    if (b > 1024 * 1024) return (b / 1024 / 1024).toFixed(1) + ' MB';
    if (b > 1024) return Math.round(b / 1024) + ' KB';
    return b + ' B';
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, c =>
      ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]
    );
  }

  function buildCard(r) {
    const icon = r.icon || '📋';
    const aiBadge = r.ai_generated
      ? '<span class="res-ai">🤖 KI-erstellt</span>'
      : '';
    const size = fmtSize(r.file_size);
    return `
      <a class="res-card" href="/resources/${r.id}" target="_blank" rel="noopener">
        <div class="res-icon">${escapeHtml(icon)}</div>
        <div class="res-body">
          <div class="res-title">${escapeHtml(r.title)}${aiBadge}</div>
          ${r.description ? `<div class="res-desc">${escapeHtml(r.description)}</div>` : ''}
          ${size ? `<div class="res-meta">${size} · PDF</div>` : ''}
        </div>
        <div class="res-cta">↓</div>
      </a>`;
  }

  function injectStyles() {
    if (document.getElementById('res-list-styles')) return;
    const css = `
      .res-list{display:grid;gap:10px;padding:12px}
      .res-card{display:flex;align-items:center;gap:14px;padding:14px;background:var(--card-bg,#fff);
        border:1px solid var(--border,#e5e7eb);border-radius:12px;text-decoration:none;color:inherit;
        transition:transform .15s,box-shadow .15s,border-color .15s}
      .res-card:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(0,0,0,.08);border-color:var(--primary,#6366f1)}
      .res-icon{font-size:28px;flex-shrink:0;width:44px;height:44px;display:flex;align-items:center;
        justify-content:center;background:var(--primary-soft,#eef2ff);border-radius:10px}
      .res-body{flex:1;min-width:0}
      .res-title{font-size:14px;font-weight:600;color:var(--text,#1e293b);margin-bottom:3px;
        display:flex;align-items:center;gap:8px;flex-wrap:wrap}
      .res-ai{font-size:9px;padding:2px 6px;background:#dbeafe;color:#1e40af;border-radius:4px;font-weight:600}
      .res-desc{font-size:12.5px;color:var(--text-muted,#64748b);line-height:1.4;
        overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
      .res-meta{font-size:10.5px;color:var(--text-muted,#94a3b8);margin-top:4px}
      .res-cta{font-size:20px;color:var(--primary,#6366f1);flex-shrink:0}
      .res-empty{padding:32px 16px;text-align:center;color:var(--text-muted,#94a3b8);font-size:13px}
      @media (max-width:480px){.res-card{padding:12px;gap:10px}.res-icon{width:38px;height:38px;font-size:22px}}
    `;
    const s = document.createElement('style');
    s.id = 'res-list-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  async function render(target) {
    if (!target || seen.has(target)) return;
    seen.add(target);
    injectStyles();
    target.innerHTML = '<div class="res-empty">Lade Ressourcen…</div>';
    const list = await loadResources();
    if (!list.length) {
      target.innerHTML = '<div class="res-empty">Noch keine Ressourcen verfügbar.<br><small>Dein Coach erstellt sie bald.</small></div>';
      return;
    }
    target.innerHTML = '<div class="res-list">' + list.map(buildCard).join('') + '</div>';
  }

  // Public API für Space-Renderer
  window.GLResourceList = { render, reload: (t) => { seen.delete(t); render(t); } };

  // Auto-Detect: wenn ein Space mit data-space-type="resources" gerendert wird
  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-space-type="resources"]').forEach(render);
  });

  // Beobachte DOM-Mutations fuer SPA-Navigation
  const obs = new MutationObserver((muts) => {
    for (const m of muts) {
      m.addedNodes && m.addedNodes.forEach(n => {
        if (n.nodeType !== 1) return;
        if (n.matches && n.matches('[data-space-type="resources"]')) render(n);
        if (n.querySelectorAll) n.querySelectorAll('[data-space-type="resources"]').forEach(render);
      });
    }
  });
  if (document.body) obs.observe(document.body, { childList: true, subtree: true });
  else document.addEventListener('DOMContentLoaded', () => obs.observe(document.body, { childList: true, subtree: true }));
})();
