/**
 * admin-content-insights.js v1.0
 * Der Pr\u00fcfer: Video-Qualit\u00e4tsreport Dashboard
 * Zeigt Frage-Cluster, Feedback-Stats, Hot Videos
 */
(function () {
  'use strict';

  if (!location.pathname.startsWith('/admin/content-insights')) return;

  const main = document.querySelector('.admin-main-content') || document.querySelector('main');
  if (!main) return;

  main.innerHTML = '<div id="ciDash" class="ci-dashboard"><div class="ci-loading">Lade Content Insights...</div></div>';
  const dash = document.getElementById('ciDash');

  loadDashboard();

  async function loadDashboard() {
    try {
      const res = await gf('/api/v1/admin/content-insights');
      const d = res?.data;
      if (!d) { dash.innerHTML = '<p>Keine Daten verf\u00fcgbar.</p>'; return; }
      render(d);
    } catch (e) { dash.innerHTML = '<p>Fehler beim Laden.</p>'; }
  }

  function render(d) {
    let html = `
      <div class="ci-header">
        <h2>\u{1f50d} Content Insights</h2>
        <p>Wiederkehrende Fragen, Feedback & Optimierungsvorschl\u00e4ge</p>
        <button class="ci-analyze-btn" id="ciAnalyzeBtn">\u{1f9e0} Jetzt analysieren</button>
      </div>`;

    // Cluster (Pr\u00fcfer)
    if (d.clusters?.length) {
      html += '<div class="ci-section"><h3>\u26a0\ufe0f Wiederkehrende Fragen</h3><div class="ci-clusters">';
      d.clusters.forEach(c => {
        const sevColor = { high: '#e74c3c', medium: '#f39c12', low: '#27ae60' }[c.severity] || '#999';
        const samples = (c.samples || []).slice(0, 3).map(s => '<li>' + esc(s) + '</li>').join('');
        html += `
          <div class="ci-cluster-card" data-id="${c.id}">
            <div class="ci-cluster-head">
              <span class="ci-sev" style="background:${sevColor}">${c.severity}</span>
              <strong>${esc(c.topic)}</strong>
              <span class="ci-count">${c.count}x gefragt</span>
            </div>
            <div class="ci-cluster-meta">${esc(c.video_title)} \u2014 ${esc(c.course_title)}</div>
            ${samples ? '<ul class="ci-samples">' + samples + '</ul>' : ''}
            ${c.suggestion ? '<div class="ci-suggestion">\u{1f4a1} ' + esc(c.suggestion) + '</div>' : ''}
            <div class="ci-cluster-actions">
              <button class="ci-resolve-btn" data-id="${c.id}">\u2705 Erledigt</button>
              <button class="ci-detail-btn" data-vid="${c.video_id}">\u{1f4ca} Video-Details</button>
            </div>
          </div>`;
      });
      html += '</div></div>';
    } else {
      html += '<div class="ci-section ci-empty"><h3>\u2705 Keine auff\u00e4lligen Frage-Muster</h3>'
            + '<p>Super! Deine Videos scheinen klar und verst\u00e4ndlich zu sein.</p></div>';
    }

    // Hot Videos
    if (d.hot_videos?.length) {
      html += '<div class="ci-section"><h3>\u{1f525} Meistdiskutierte Videos (30 Tage)</h3><div class="ci-hot-list">';
      d.hot_videos.forEach(v => {
        html += `<div class="ci-hot-item">
          <strong>${esc(v.video_title)}</strong>
          <span class="ci-hot-meta">${esc(v.course_title)}</span>
          <span class="ci-hot-stats">${v.total_questions} Fragen \u00b7 ${v.unique_askers} User</span>
          <button class="ci-detail-btn" data-vid="${v.id}">\u{1f50e}</button>
        </div>`;
      });
      html += '</div></div>';
    }

    // Feedback Stats
    if (d.feedback_stats?.length) {
      html += '<div class="ci-section"><h3>\u{1f4ac} Feedback-Stimmung</h3><div class="ci-feedback-grid">';
      const grouped = {};
      d.feedback_stats.forEach(f => {
        if (!grouped[f.video_id]) grouped[f.video_id] = { title: f.video_title, sentiments: {} };
        grouped[f.video_id].sentiments[f.sentiment] = (int)(f.cnt);
      });
      Object.entries(grouped).forEach(([vid, data]) => {
        const s = data.sentiments;
        const total = (s.positive||0) + (s.neutral||0) + (s.confused||0) + (s.negative||0);
        if (!total) return;
        const pct = Math.round(((s.positive||0) / total) * 100);
        html += `<div class="ci-feedback-card">
          <strong>${esc(data.title)}</strong>
          <div class="ci-sentiment-bar">
            <div class="ci-sb-pos" style="width:${pct}%"></div>
          </div>
          <span class="ci-fb-nums">\u{1f44d}${s.positive||0} \u{1f610}${s.neutral||0} \u{1f914}${s.confused||0} \u{1f44e}${s.negative||0}</span>
        </div>`;
      });
      html += '</div></div>';
    }

    dash.innerHTML = html;

    // Events
    document.getElementById('ciAnalyzeBtn')?.addEventListener('click', async () => {
      const btn = document.getElementById('ciAnalyzeBtn');
      btn.textContent = '\u23f3 Analyse l\u00e4uft...'; btn.disabled = true;
      await gf('/api/v1/admin/content-insights/analyze', 'POST');
      btn.textContent = '\u2705 Fertig!';
      setTimeout(loadDashboard, 1000);
    });

    dash.querySelectorAll('.ci-resolve-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        await gf('/api/v1/admin/content-insights/clusters/' + btn.dataset.id + '/resolve', 'PATCH');
        btn.closest('.ci-cluster-card')?.remove();
      });
    });

    dash.querySelectorAll('.ci-detail-btn').forEach(btn => {
      btn.addEventListener('click', () => loadVideoDetail(btn.dataset.vid));
    });
  }

  async function loadVideoDetail(videoId) {
    dash.innerHTML = '<div class="ci-loading">Lade Video-Details...</div>';
    try {
      const res = await gf('/api/v1/admin/content-insights/video/' + videoId);
      renderDetail(videoId, res?.data);
    } catch (_) { dash.innerHTML = '<p>Fehler.</p>'; }
  }

  function renderDetail(videoId, d) {
    if (!d) { dash.innerHTML = '<p>Keine Daten.</p>'; return; }

    let html = `<button class="ci-back-btn" id="ciBack">\u2190 Zur\u00fcck</button>
      <h3>\u{1f4ca} Video #${videoId} \u2014 ${d.total_questions} Fragen von ${d.unique_askers} Usern</h3>`;

    if (d.clusters?.length) {
      html += '<h4>Frage-Cluster:</h4>';
      d.clusters.forEach(c => {
        if (c.resolved) return;
        html += `<div class="ci-cluster-card ci-compact">
          <strong>${esc(c.topic)}</strong> (${c.count}x)
          ${c.suggestion ? '<div class="ci-suggestion">\u{1f4a1} ' + esc(c.suggestion) + '</div>' : ''}
        </div>`;
      });
    }

    if (d.recent_feedback?.length) {
      html += '<h4>Letztes Feedback:</h4><div class="ci-recent-fb">';
      d.recent_feedback.forEach(fb => {
        const icon = { positive: '\u{1f44d}', negative: '\u{1f44e}', confused: '\u{1f914}', neutral: '\u{1f610}' }[fb.sentiment] || '\u{1f610}';
        html += `<div class="ci-fb-item">${icon} <b>${esc(fb.display_name || 'Anonym')}</b>: ${esc(fb.feedback_text)}</div>`;
      });
      html += '</div>';
    }

    dash.innerHTML = html;
    document.getElementById('ciBack')?.addEventListener('click', loadDashboard);
  }

  function esc(s) { return (s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  async function gf(url, method = 'GET', body = null) {
    const o = { method, headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + localStorage.getItem('gl_token') } };
    if (body) o.body = JSON.stringify(body);
    return (await fetch(url, o)).json();
  }
})();
