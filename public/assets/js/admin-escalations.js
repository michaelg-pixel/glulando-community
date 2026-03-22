/**
 * glulando.de — Admin Escalations v1.0
 * Route: /admin/escalations — KI-zu-Mensch Eskalationen verwalten.
 * Offene Faelle, Chat-Verlauf, direkt antworten.
 */
(function() {
  'use strict';

  if (typeof Router === 'undefined') return;

  Router.add('/admin/escalations', async function() {
    const container = document.getElementById('app') || document.querySelector('.gl-content');
    if (!container) return;

    container.innerHTML = '<div style="text-align:center;padding:60px;color:var(--text-muted)">Lade Eskalationen...</div>';

    try {
      const [escResp, statsResp] = await Promise.all([
        API.get('/api/v1/admin/escalations'),
        API.get('/api/v1/admin/escalations/stats')
      ]);
      const escalations = escResp?.data?.escalations || [];
      const stats = statsResp?.data || {};
      container.innerHTML = renderPage(escalations, stats);
      bindEvents(container);
    } catch (e) {
      container.innerHTML = '<div class="gl-empty">Fehler beim Laden.</div>';
    }
  });

  function renderPage(escalations, stats) {
    const header = `
      <div class="gl-page-header" style="padding:20px">
        <h2 style="margin:0;font-size:20px">Eskalationen</h2>
        <p style="margin:4px 0 0;color:var(--text-muted);font-size:13px">Members die persoenliche Unterstuetzung brauchen.</p>
      </div>`;

    const kpis = `
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;padding:0 20px 16px">
        ${statCard('Offen', stats.open || 0, stats.open > 0 ? 'var(--error, #ef4444)' : 'var(--success)')}
        ${statCard('In Bearbeitung', stats.in_progress || 0, 'var(--warning, #f59e0b)')}
        ${statCard('Geloest (30d)', stats.resolved_30d || 0, 'var(--success, #22c55e)')}
        ${statCard('Antwortzeit', (stats.avg_response_min || 0) + ' Min', 'var(--accent)')}
      </div>`;

    if (!escalations.length) {
      return header + kpis + `
        <div style="text-align:center;padding:40px 20px">
          <div style="font-size:48px;margin-bottom:12px">✅</div>
          <p style="color:var(--text-muted)">Keine offenen Eskalationen. Alles im Griff!</p>
        </div>`;
    }

    const cards = escalations.map(renderEscalationCard).join('');
    return header + kpis + `<div style="display:flex;flex-direction:column;gap:12px;padding:0 20px 20px">${cards}</div>`;
  }

  function statCard(label, value, color) {
    return `
      <div style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:14px;text-align:center">
        <div style="font-size:24px;font-weight:700;color:${color}">${value}</div>
        <div style="font-size:11px;color:var(--text-muted);margin-top:2px">${label}</div>
      </div>`;
  }

  function renderEscalationCard(esc) {
    const reasonIcons = {
      user_requested: '🙋', sentiment_critical: '😟',
      low_confidence: '❓', repeated_failure: '🔁'
    };
    const reasonLabels = {
      user_requested: 'Will echten Coach', sentiment_critical: 'Ueberfordert',
      low_confidence: 'KI unsicher', repeated_failure: 'Unzufrieden'
    };
    const statusColors = {
      pending: '#ef4444', notified: '#f59e0b', in_progress: '#3b82f6', resolved: '#22c55e'
    };

    return `
      <div class="gl-esc-card" data-id="${esc.id}" data-session="${esc.session_id}" style="
        background:var(--surface);border:1px solid var(--border);border-radius:16px;
        padding:16px;cursor:pointer;transition:border-color 0.2s
      ">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
          <div style="display:flex;align-items:center;gap:10px">
            <span style="font-size:22px">${reasonIcons[esc.reason] || '❗'}</span>
            <div>
              <div style="font-weight:600;font-size:15px">${esc.member_name || 'Member'}</div>
              <div style="font-size:12px;color:var(--text-muted)">${esc.member_email || ''}</div>
            </div>
          </div>
          <div style="display:flex;align-items:center;gap:8px">
            <span style="width:8px;height:8px;border-radius:50%;background:${statusColors[esc.status] || '#888'}"></span>
            <span style="font-size:12px;color:var(--text-muted)">${esc.time_ago || ''}</span>
          </div>
        </div>

        <div style="font-size:13px;color:var(--text-muted);margin-bottom:10px">
          <span style="background:rgba(239,68,68,0.1);color:#ef4444;padding:2px 8px;border-radius:6px;font-size:11px;font-weight:600">
            ${reasonLabels[esc.reason] || esc.reason}
          </span>
        </div>

        <div style="font-size:13px;line-height:1.5;color:var(--text);background:var(--bg);padding:10px;border-radius:10px">
          ${esc.context_summary || 'Kein Kontext verfuegbar.'}
        </div>

        <div style="display:flex;gap:8px;margin-top:12px">
          <button class="gl-esc-respond" data-id="${esc.id}" data-session="${esc.session_id}" style="
            flex:1;padding:8px;border-radius:10px;border:none;background:var(--accent, #6366f1);
            color:white;font-size:13px;font-weight:600;cursor:pointer
          ">Antworten</button>
          <button class="gl-esc-dismiss" data-id="${esc.id}" style="
            padding:8px 14px;border-radius:10px;border:1px solid var(--border);
            background:none;color:var(--text-muted);font-size:13px;cursor:pointer
          ">Abweisen</button>
        </div>
      </div>`;
  }

  function bindEvents(container) {
    // Antworten
    container.querySelectorAll('.gl-esc-respond').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        showRespondModal(btn.dataset.id, btn.dataset.session);
      });
    });

    // Abweisen
    container.querySelectorAll('.gl-esc-dismiss').forEach(btn => {
      btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        if (!confirm('Eskalation abweisen?')) return;
        try {
          await API.patch(`/api/v1/admin/escalations/${btn.dataset.id}/status`, { status: 'dismissed' });
          btn.closest('.gl-esc-card')?.remove();
          if (typeof Toast !== 'undefined') Toast.info('Eskalation abgewiesen.');
        } catch (e) {
          if (typeof Toast !== 'undefined') Toast.error('Fehler.');
        }
      });
    });
  }

  function showRespondModal(escId, sessionId) {
    const html = `
      <div class="gl-modal-overlay" style="position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:9998;display:flex;align-items:flex-end;justify-content:center;padding:0">
        <div style="background:var(--surface);border-radius:20px 20px 0 0;padding:24px;width:100%;max-width:500px;max-height:70vh;overflow-y:auto;border:1px solid var(--border)">
          <h3 style="margin:0 0 12px;font-size:18px">Direkt antworten</h3>
          <p style="font-size:13px;color:var(--text-muted);margin:0 0 16px">Deine Nachricht wird dem Member im Bubble-Chat angezeigt.</p>
          <textarea class="gl-esc-message" rows="4" placeholder="Deine Antwort..." style="
            width:100%;padding:12px;border-radius:12px;border:1px solid var(--border);
            background:var(--bg);color:var(--text);font-size:14px;resize:vertical;box-sizing:border-box
          "></textarea>
          <div style="display:flex;gap:10px;margin-top:12px;justify-content:flex-end">
            <button class="gl-modal-cancel" style="padding:8px 18px;border-radius:10px;border:1px solid var(--border);background:none;color:var(--text);cursor:pointer">Abbrechen</button>
            <button class="gl-modal-send" style="padding:8px 24px;border-radius:10px;border:none;background:var(--accent);color:white;cursor:pointer;font-weight:600">Senden</button>
          </div>
        </div>
      </div>`;

    document.body.insertAdjacentHTML('beforeend', html);
    const overlay = document.querySelector('.gl-modal-overlay');
    const textarea = overlay.querySelector('.gl-esc-message');
    textarea.focus();

    overlay.querySelector('.gl-modal-cancel').addEventListener('click', () => overlay.remove());

    overlay.querySelector('.gl-modal-send').addEventListener('click', async () => {
      const msg = textarea.value.trim();
      if (!msg) { textarea.style.borderColor = 'red'; return; }

      try {
        await API.post(`/api/v1/admin/escalations/${escId}/respond`, { message: msg });
        overlay.remove();
        if (typeof Toast !== 'undefined') Toast.success('Antwort gesendet!');
        // Karte als "in_progress" markieren
        const card = document.querySelector(`.gl-esc-card[data-id="${escId}"]`);
        if (card) card.style.opacity = '0.5';
      } catch (e) {
        if (typeof Toast !== 'undefined') Toast.error('Senden fehlgeschlagen.');
      }
    });
  }

  console.log('[Escalations] Admin Escalations UI geladen');
})();
