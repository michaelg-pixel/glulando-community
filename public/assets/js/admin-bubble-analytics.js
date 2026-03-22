/**
 * glulando.de — Admin Bubble Analytics v1.0
 * Route: /admin/bubble/analytics — KI-Bubble Performance Dashboard.
 * Topics, Kosten, Qualitaet, Cache-Savings, Knowledge Gaps.
 */
(function() {
  'use strict';

  if (typeof Router === 'undefined') return;

  Router.add('/admin/bubble/analytics', async function() {
    const c = document.getElementById('app') || document.querySelector('.gl-content');
    if (!c) return;

    c.innerHTML = '<div style="text-align:center;padding:60px;color:var(--text-muted)">Lade Analytics...</div>';

    try {
      const [analyticsR, feedbackR, gapsR, cacheR, guardR] = await Promise.all([
        API.get('/api/v1/admin/bubble/analytics'),
        API.get('/api/v1/admin/bubble/feedback-stats'),
        API.get('/api/v1/admin/bubble/knowledge-gaps'),
        API.get('/api/v1/admin/bubble/cache-stats'),
        API.get('/api/v1/admin/bubble/guard-stats'),
      ]);

      const a = analyticsR?.data || {};
      const fb = feedbackR?.data || {};
      const gaps = gapsR?.data?.gaps || [];
      const cache = cacheR?.data || {};
      const guard = guardR?.data || {};

      c.innerHTML = renderPage(a, fb, gaps, cache, guard);
    } catch (e) {
      c.innerHTML = '<div class="gl-empty">Analytics konnten nicht geladen werden.</div>';
    }
  });

  function renderPage(a, fb, gaps, cache, guard) {
    const ov = a.overview || {};
    const savings = a.cost_savings || {};

    return `
      <div style="padding:20px">
        <h2 style="margin:0 0 4px;font-size:20px">Bubble Analytics</h2>
        <p style="margin:0 0 20px;color:var(--text-muted);font-size:13px">Letzte 30 Tage — Wie performt deine KI-Bubble?</p>

        ${renderKPIs(ov, fb, savings)}
        ${renderSavings(savings, cache)}
        ${renderTopics(a.topic_heatmap || [])}
        ${renderHourlyChart(a.hourly_peaks || [])}
        ${renderKnowledgeGaps(gaps)}
        ${renderGuardStats(guard)}
      </div>`;
  }

  function renderKPIs(ov, fb, savings) {
    return `
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:20px">
        ${kpi('Nachrichten', ov.total_messages || 0, '💬')}
        ${kpi('Aktive User', ov.unique_users || 0, '👥')}
        ${kpi('Zufriedenheit', (fb.satisfaction_pct || 0) + '%', '😊', fb.satisfaction_pct >= 80 ? 'var(--success)' : 'var(--warning)')}
        ${kpi('Quality Score', (ov.avg_quality || 0) + '/5', '⭐')}
        ${kpi('Antwortzeit', (ov.avg_response_ms || 0) + 'ms', '⚡')}
        ${kpi('Cache-Rate', (ov.cache_hit_rate || 0) + '%', '💾', 'var(--accent)')}
        ${kpi('Gespart', (savings.total_saved_eur || 0) + '€', '💰', 'var(--success)')}
        ${kpi('Credits', ov.total_credits || 0, '💎')}
      </div>`;
  }

  function renderSavings(s, cache) {
    return `
      <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:16px;margin-bottom:20px">
        <h3 style="margin:0 0 12px;font-size:15px">Kosten-Optimierung</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;font-size:13px">
          <div><span style="color:var(--text-muted)">Ohne Router</span><br><b>${s.without_router_eur || 0}€</b></div>
          <div><span style="color:var(--text-muted)">Tatsaechlich</span><br><b>${s.actual_cost_eur || 0}€</b></div>
          <div><span style="color:var(--success, #22c55e)">Gespart</span><br><b style="color:var(--success)">${s.total_saved_eur || 0}€ (${s.saving_pct || 0}%)</b></div>
        </div>
        <div style="font-size:12px;color:var(--text-muted);margin-top:10px">
          Cache: ${cache.cached_entries || 0} Eintraege, ${cache.total_hits || 0} Hits, ${cache.estimated_savings || 0}€ gespart
        </div>
      </div>`;
  }

  function renderTopics(topics) {
    if (!topics.length) return '';
    const rows = topics.map(t => `
      <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border)">
        <span style="font-weight:500">${t.topic || 'Unbekannt'}</span>
        <div style="display:flex;gap:12px;font-size:12px;color:var(--text-muted)">
          <span>${t.count}x</span>
          <span>⭐ ${t.avg_quality || '-'}</span>
          <span>💾 ${t.cached || 0}</span>
        </div>
      </div>`).join('');

    return `
      <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:16px;margin-bottom:20px">
        <h3 style="margin:0 0 12px;font-size:15px">Top-Themen</h3>
        ${rows}
      </div>`;
  }

  function renderHourlyChart(peaks) {
    if (!peaks.length) return '';
    const max = Math.max(...peaks, 1);
    const bars = peaks.map((v, h) => {
      const pct = Math.round(v / max * 100);
      return `<div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:2px">
        <div style="width:100%;max-width:16px;height:${pct}px;min-height:2px;background:var(--accent, #6366f1);border-radius:3px 3px 0 0"></div>
        <span style="font-size:9px;color:var(--text-muted)">${h}</span>
      </div>`;
    }).join('');

    return `
      <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:16px;margin-bottom:20px">
        <h3 style="margin:0 0 12px;font-size:15px">Aktivitaet nach Uhrzeit</h3>
        <div style="display:flex;align-items:flex-end;height:80px;gap:2px">${bars}</div>
      </div>`;
  }

  function renderKnowledgeGaps(gaps) {
    if (!gaps.length) return '';
    const items = gaps.slice(0, 5).map(g => `
      <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border)">
        <div style="flex:1;min-width:0">
          <div style="font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${g.question}</div>
          <div style="font-size:11px;color:var(--text-muted)">${g.topic || '-'} · ${g.occurrence_count}x gefragt</div>
        </div>
        <span style="font-size:11px;background:rgba(239,68,68,0.1);color:#ef4444;padding:2px 6px;border-radius:6px;white-space:nowrap">Score: ${g.rag_max_score}</span>
      </div>`).join('');

    return `
      <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:16px;margin-bottom:20px">
        <h3 style="margin:0 0 4px;font-size:15px">Knowledge Gaps</h3>
        <p style="margin:0 0 12px;font-size:12px;color:var(--text-muted)">Fragen die deine Bubble nicht gut beantworten kann.</p>
        ${items}
      </div>`;
  }

  function renderGuardStats(guard) {
    const types = Object.keys(guard);
    if (!types.length) return '';
    const items = types.map(t => {
      const actions = guard[t];
      const total = Object.values(actions).reduce((a, b) => a + b, 0);
      return `<span style="font-size:12px">${t}: ${total}</span>`;
    }).join(' · ');

    return `<div style="font-size:12px;color:var(--text-muted);padding:8px 0">Guard Rails (30d): ${items}</div>`;
  }

  function kpi(label, value, emoji, color) {
    return `<div style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:14px;text-align:center">
      <div style="font-size:18px;margin-bottom:4px">${emoji}</div>
      <div style="font-size:22px;font-weight:700;${color ? 'color:' + color : ''}">${value}</div>
      <div style="font-size:11px;color:var(--text-muted)">${label}</div>
    </div>`;
  }

  console.log('[Analytics] Admin Bubble Analytics geladen');
})();
