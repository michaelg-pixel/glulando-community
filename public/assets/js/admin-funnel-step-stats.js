/**
 * admin-funnel-step-stats.js v1.0
 * Live User-Tracking auf Canvas-Nodes.
 * Polling alle 30s — zeigt Badges mit aktiven Usern pro Step.
 * KI-Drop-off-Insight wird als Alert-Banner angezeigt.
 */
(function () {
  let _funnelId = null;
  let _pollTimer = null;
  let _insightShown = false;

  // ─── Patch: nach Canvas-Render stats laden ────────────────────────────────
  // Wir hooken uns in renderNodes() ein via MutationObserver auf #fc2-inner

  function startTracking(funnelId) {
    _funnelId = funnelId;
    _insightShown = false;
    stopTracking();
    fetchStats();
    _pollTimer = setInterval(fetchStats, 30000);
  }

  function stopTracking() {
    if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; }
  }

  async function fetchStats() {
    if (!_funnelId || !document.getElementById('fc2-inner')) {
      stopTracking(); return;
    }
    try {
      const res = await API.get('/admin/funnels/' + _funnelId + '/steps/live');
      const data = res?.data || res || {};
      applyBadges(data.steps || []);
      if (!_insightShown && data.insight) showInsight(data.insight);
    } catch (e) { /* silent */ }
  }

  function applyBadges(steps) {
    const inner = document.getElementById('fc2-inner');
    if (!inner) return;

    // Alte Badges entfernen
    inner.querySelectorAll('.fc2-stat-badge').forEach(b => b.remove());
    inner.querySelectorAll('.fc2-stat-bar').forEach(b => b.remove());

    steps.forEach(step => {
      const node = inner.querySelector(`[data-sid="${step.step_id}"]`);
      if (!node) return;

      const total = step.active_24h || 0;
      const live  = step.active_1h  || 0;

      // Badge oben rechts am Node
      const badge = document.createElement('div');
      badge.className = 'fc2-stat-badge';
      badge.title = `${live} aktiv (1h) / ${total} heute (24h) / ${step.total} gesamt`;

      if (live > 0) {
        badge.innerHTML = `<span class="fc2-stat-dot"></span>${live}`;
        badge.style.background = 'rgba(67,229,160,.18)';
        badge.style.color = '#43e5a0';
        badge.style.borderColor = '#43e5a080';
      } else if (total > 0) {
        badge.innerHTML = total + '';
        badge.style.background = 'rgba(108,99,255,.15)';
        badge.style.color = '#a09cf7';
        badge.style.borderColor = '#6c63ff50';
      } else {
        badge.innerHTML = '–';
        badge.style.opacity = '0.4';
      }

      node.appendChild(badge);

      // Mini-Fortschrittsbar unten am Node (24h-Anteil relativ zum max step)
      const maxViews = Math.max(...steps.map(s => s.active_24h || 0), 1);
      const pct = Math.round((total / maxViews) * 100);
      if (total > 0) {
        const bar = document.createElement('div');
        bar.className = 'fc2-stat-bar';
        bar.innerHTML = `<div style="width:${pct}%;height:100%;background:${live>0?'#43e5a0':'#6c63ff'};border-radius:2px;transition:width .5s;opacity:.7"></div>`;
        node.appendChild(bar);
      }
    });
  }

  function showInsight(insight) {
    const cv = document.getElementById('fc2-cv');
    if (!cv) return;
    document.querySelector('.fc2-ki-insight')?.remove();

    const colors = {
      success: { bg: 'rgba(16,185,129,.12)', bd: '#10b981', tx: '#34d399' },
      warning: { bg: 'rgba(239,68,68,.12)',  bd: '#ef4444', tx: '#fca5a5' },
      info:    { bg: 'rgba(108,99,255,.12)', bd: '#6c63ff', tx: '#a09cf7' },
    };
    const col = colors[insight.type] || colors.info;
    const icon = insight.type === 'warning' ? '&#9888;' : insight.type === 'success' ? '&#10003;' : '&#8505;';

    const el = document.createElement('div');
    el.className = 'fc2-ki-insight';
    el.style.cssText = `position:absolute;top:10px;left:50%;transform:translateX(-50%);background:${col.bg};border:1px solid ${col.bd};border-radius:10px;padding:8px 16px 8px 12px;font-size:11px;color:${col.tx};z-index:22;display:flex;align-items:center;gap:8px;max-width:480px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;box-shadow:0 2px 12px rgba(0,0,0,.3);pointer-events:auto`;
    el.innerHTML = `<span style="font-size:14px">${icon}</span><span style="flex:1;overflow:hidden;text-overflow:ellipsis">${insight.message}</span><button style="background:none;border:none;color:${col.tx};cursor:pointer;font-size:14px;padding:0 0 0 6px;opacity:.7" onclick="this.closest('.fc2-ki-insight').remove()">&times;</button>`;
    cv.appendChild(el);

    if (insight.type !== 'warning') {
      setTimeout(() => el.remove(), 8000);
    }
    _insightShown = true;
  }

  // ─── CSS injizieren ───────────────────────────────────────────────────────
  function injectBadgeCSS() {
    if (document.getElementById('fc2-stat-css')) return;
    const s = document.createElement('style');
    s.id = 'fc2-stat-css';
    s.textContent = `
.fc2-stat-badge{position:absolute;top:-8px;right:-8px;min-width:20px;height:20px;border-radius:10px;border:1px solid transparent;font-size:9px;font-weight:700;display:flex;align-items:center;justify-content:center;gap:3px;padding:0 5px;z-index:8;pointer-events:none;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;letter-spacing:0}
.fc2-stat-dot{width:5px;height:5px;border-radius:50%;background:#43e5a0;animation:fc2-pulse 1.8s ease-in-out infinite;flex-shrink:0}
.fc2-stat-bar{position:absolute;bottom:0;left:0;right:0;height:3px;background:rgba(255,255,255,.08);border-radius:0 0 10px 10px;overflow:hidden;pointer-events:none}
@keyframes fc2-pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.5;transform:scale(1.4)}}
`;
    document.head.appendChild(s);
  }

  // ─── MutationObserver: Canvas-Render abfangen ─────────────────────────────
  function watchCanvas() {
    injectBadgeCSS();
    const observer = new MutationObserver(() => {
      const inner = document.getElementById('fc2-inner');
      if (!inner) return;
      // Funnel-ID aus URL
      const m = location.hash?.match(/\/admin\/funnels\/(\d+)/) ||
                window.location.pathname?.match(/\/admin\/funnels\/(\d+)/);
      const id = m ? parseInt(m[1]) : null;
      if (id && id !== _funnelId) startTracking(id);
    });

    observer.observe(document.body, { childList: true, subtree: true });

    // Cleanup wenn Canvas geschlossen
    const bodyObs = new MutationObserver(() => {
      if (!document.getElementById('fc2')) stopTracking();
    });
    bodyObs.observe(document.body, { childList: true });
  }

  watchCanvas();
})();
