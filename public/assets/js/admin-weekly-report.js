/**
 * glulando.de — Admin Weekly Report v1.0
 * Route: /admin/reports — Zeigt automatische Wochen-Reports.
 * KPI-Cards, Trend-Vergleich, KI-Zusammenfassung.
 */
(function() {
  'use strict';

  if (typeof Router === 'undefined') return;

  Router.add('/admin/reports', async function() {
    const container = document.getElementById('app') || document.querySelector('.gl-content');
    if (!container) return;

    container.innerHTML = '<div style="text-align:center;padding:60px;color:var(--text-muted)">Lade Reports...</div>';

    try {
      const resp = await API.get('/api/v1/admin/reports/weekly');
      const reports = resp?.data?.reports || [];
      container.innerHTML = renderReportsPage(reports);
      bindReportEvents(container);
    } catch (e) {
      container.innerHTML = '<div class="gl-empty">Reports konnten nicht geladen werden.</div>';
    }
  });

  function renderReportsPage(reports) {
    const header = `
      <div class="gl-page-header" style="padding:20px">
        <h2 style="margin:0;font-size:20px">Wochen-Reports</h2>
        <p style="margin:4px 0 0;color:var(--text-muted);font-size:13px">Automatisch jeden Montag generiert.</p>
      </div>`;

    if (!reports.length) {
      return header + `
        <div style="text-align:center;padding:60px 20px">
          <div style="font-size:48px;margin-bottom:16px">📊</div>
          <p style="color:var(--text-muted);font-size:14px">Noch keine Reports. Der erste wird naechsten Montag generiert.</p>
        </div>`;
    }

    // Neuester Report als Detail, Rest als Liste
    const latest = reports[0];
    const data = typeof latest.report_data === 'string' ? JSON.parse(latest.report_data) : latest.report_data;
    const older = reports.slice(1);

    return header + renderDetailReport(latest, data) + renderOlderList(older);
  }

  function renderDetailReport(report, d) {
    const m = d.members || {};
    const e = d.engagement || {};
    const c = d.community || {};
    const cr = d.credits || {};

    const changeColor = (e.vs_last_week || '').startsWith('+') ? 'var(--success, #22c55e)' : 'var(--error, #ef4444)';

    return `
      <div style="padding:0 20px 20px">
        <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:20px">
          <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:8px">
            <h3 style="margin:0;font-size:16px">KW ${getWeekNumber(report.report_week)} — ${d.period || report.report_week}</h3>
            ${!report.is_read ? '<span style="background:var(--accent);color:white;padding:2px 8px;border-radius:8px;font-size:11px;font-weight:600">NEU</span>' : ''}
          </div>

          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:16px">
            ${kpiCard('Neue Members', m.new || 0, '👥')}
            ${kpiCard('Aktive', m.active || 0, '🟢')}
            ${kpiCard('Inaktiv (7d)', m.inactive_7d || 0, '⚠️', m.inactive_7d > 0 ? 'var(--warning)' : null)}
            ${kpiCard('Sessions', e.total_sessions || 0, '📈')}
            ${kpiCard('vs. Vorwoche', e.vs_last_week || '0%', '📊', changeColor)}
            ${kpiCard('Posts', c.new_posts || 0, '💬')}
            ${kpiCard('Credits verbraucht', cr.credits_used || 0, '💎')}
            ${kpiCard('Credits uebrig', cr.credits_remaining || 0, '💰')}
          </div>

          <div style="background:var(--bg, #0d0d1a);border-radius:12px;padding:14px;margin-top:12px">
            <div style="font-size:12px;font-weight:600;color:var(--text-muted);margin-bottom:6px">ZUSAMMENFASSUNG</div>
            <div style="font-size:14px;line-height:1.6;white-space:pre-line">${report.summary_text || 'Keine Zusammenfassung verfuegbar.'}</div>
          </div>
        </div>
      </div>`;
  }

  function kpiCard(label, value, emoji, color) {
    return `
      <div style="background:var(--bg, #0d0d1a);border-radius:12px;padding:12px;text-align:center">
        <div style="font-size:18px;margin-bottom:4px">${emoji}</div>
        <div style="font-size:22px;font-weight:700;${color ? 'color:' + color : ''}">${value}</div>
        <div style="font-size:11px;color:var(--text-muted)">${label}</div>
      </div>`;
  }

  function renderOlderList(reports) {
    if (!reports.length) return '';

    const rows = reports.map(r => {
      const d = typeof r.report_data === 'string' ? JSON.parse(r.report_data) : r.report_data;
      const m = d.members || {};
      return `
        <div class="gl-report-row" data-week="${r.report_week}" style="
          display:flex;justify-content:space-between;align-items:center;padding:12px 16px;
          border-bottom:1px solid var(--border);cursor:pointer;transition:background 0.15s
        ">
          <div>
            <span style="font-weight:600;font-size:14px">KW ${getWeekNumber(r.report_week)}</span>
            <span style="color:var(--text-muted);font-size:13px;margin-left:8px">${r.report_week}</span>
          </div>
          <div style="font-size:13px;color:var(--text-muted)">
            ${m.new || 0} neu · ${m.active || 0} aktiv
          </div>
        </div>`;
    }).join('');

    return `
      <div style="padding:0 20px 20px">
        <h3 style="font-size:15px;margin:16px 0 8px">Aeltere Reports</h3>
        <div style="background:var(--surface);border:1px solid var(--border);border-radius:12px;overflow:hidden">
          ${rows}
        </div>
      </div>`;
  }

  function getWeekNumber(dateStr) {
    const d = new Date(dateStr);
    d.setHours(0, 0, 0, 0);
    d.setDate(d.getDate() + 3 - (d.getDay() + 6) % 7);
    const week1 = new Date(d.getFullYear(), 0, 4);
    return 1 + Math.round(((d - week1) / 86400000 - 3 + (week1.getDay() + 6) % 7) / 7);
  }

  function bindReportEvents(container) {
    // Mark als gelesen (neuester)
    const resp = container.querySelector('[data-week]');
    // Klick auf ältere Reports — TODO: Detail-Modal
  }

  console.log('[Reports] Admin Weekly Report geladen');
})();
