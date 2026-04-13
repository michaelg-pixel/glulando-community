/**
 * admin-deep-dives.js v1.0
 * Admin: Deep Dive Vertiefungen pro Video verwalten
 * Eingebettet im Kurs-Editor bei Video-Bearbeitung
 */
(function () {
  'use strict';

  // Hook: Wenn Kurs-Editor ein Video bearbeitet
  document.addEventListener('gl:video-edit-open', initDeepDives);

  // Alternativ: Panel im Kurs-Editor
  const obs = new MutationObserver(() => {
    const panel = document.querySelector('[data-section="video-settings"]');
    if (panel && !panel.querySelector('.dd-section')) injectPanel(panel);
  });
  obs.observe(document.body, { childList: true, subtree: true });

  function injectPanel(panel) {
    const videoId = panel.dataset?.videoId || document.querySelector('[data-video-id]')?.dataset?.videoId;
    if (!videoId) return;

    const section = document.createElement('div');
    section.className = 'dd-section';
    section.innerHTML = `
      <h4 style="margin:16px 0 8px;font-size:14px">\u{1f4da} Deep Dives (Vertiefungen)</h4>
      <div id="ddList" class="dd-list"></div>
      <button class="dd-add-btn" id="ddAddBtn">+ Vertiefung hinzuf\u00fcgen</button>
    `;
    panel.appendChild(section);

    loadList(videoId);

    document.getElementById('ddAddBtn')?.addEventListener('click', () => showForm(videoId));
  }

  function initDeepDives(e) {
    const videoId = e.detail?.videoId;
    if (videoId) loadList(videoId);
  }

  async function loadList(videoId) {
    const list = document.getElementById('ddList');
    if (!list) return;

    try {
      const res = await gf('/api/v1/admin/deep-dives/' + videoId);
      const items = res?.data?.deep_dives || [];

      if (!items.length) {
        list.innerHTML = '<p class="dd-empty">Keine Vertiefungen. F\u00fcge Bonus-Inhalte f\u00fcr bestimmte Stellen im Video hinzu.</p>';
        return;
      }

      list.innerHTML = items.map(dd => `
        <div class="dd-item" data-id="${dd.id}">
          <div class="dd-item-head">
            <span class="dd-time">${fmtT(dd.timestamp_seconds)}</span>
            <strong>${esc(dd.title)}</strong>
            <span class="dd-type">${dd.content_type}</span>
          </div>
          <div class="dd-item-preview">${esc(dd.content?.substring(0, 100))}...</div>
          <div class="dd-item-actions">
            <button class="dd-toggle-btn" data-id="${dd.id}" data-active="${dd.active ? 1 : 0}">
              ${dd.active ? '\u{1f7e2} Aktiv' : '\u{1f534} Inaktiv'}
            </button>
            <button class="dd-del-btn" data-id="${dd.id}">\u{1f5d1}\ufe0f</button>
          </div>
        </div>
      `).join('');

      list.querySelectorAll('.dd-toggle-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const newState = btn.dataset.active === '1' ? 0 : 1;
          await gf('/api/v1/admin/deep-dives/' + btn.dataset.id, 'PUT', { active: newState });
          loadList(videoId);
        });
      });

      list.querySelectorAll('.dd-del-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          if (!confirm('Deep Dive l\u00f6schen?')) return;
          await gf('/api/v1/admin/deep-dives/' + btn.dataset.id, 'DELETE');
          loadList(videoId);
        });
      });
    } catch (_) { list.innerHTML = '<p>Fehler beim Laden.</p>'; }
  }

  function showForm(videoId, existing = null) {
    const overlay = document.createElement('div');
    overlay.className = 'dd-overlay';
    overlay.innerHTML = `
      <div class="dd-modal">
        <h3>${existing ? 'Deep Dive bearbeiten' : 'Neue Vertiefung'}</h3>
        <label>Titel *</label>
        <input type="text" id="ddTitle" value="${esc(existing?.title || '')}" placeholder="z.B. Steuerberechnung im Detail">
        <label>Zeitstempel (Sekunden)</label>
        <input type="number" id="ddTs" value="${existing?.timestamp_seconds || 0}" min="0" placeholder="z.B. 300 f\u00fcr 5:00">
        <label>Typ</label>
        <select id="ddType">
          <option value="text" ${(!existing || existing.content_type === 'text') ? 'selected' : ''}>Text</option>
          <option value="video_url" ${existing?.content_type === 'video_url' ? 'selected' : ''}>Video-URL</option>
          <option value="audio_url" ${existing?.content_type === 'audio_url' ? 'selected' : ''}>Audio-URL</option>
        </select>
        <label>Inhalt *</label>
        <textarea id="ddContent" rows="5" placeholder="Erkl\u00e4rung, Details, Beispiele...">${esc(existing?.content || '')}</textarea>
        <label>Media-URL (optional)</label>
        <input type="url" id="ddMedia" value="${esc(existing?.media_url || '')}" placeholder="https://...">
        <div class="dd-modal-actions">
          <button class="dd-save-btn" id="ddSave">\u{1f4be} Speichern</button>
          <button class="dd-cancel-btn" id="ddCancel">Abbrechen</button>
        </div>
      </div>
    `;
    document.body.appendChild(overlay);

    document.getElementById('ddCancel')?.addEventListener('click', () => overlay.remove());
    overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });

    document.getElementById('ddSave')?.addEventListener('click', async () => {
      const data = {
        video_id: parseInt(videoId),
        title: document.getElementById('ddTitle')?.value?.trim(),
        content: document.getElementById('ddContent')?.value?.trim(),
        content_type: document.getElementById('ddType')?.value,
        timestamp_seconds: parseInt(document.getElementById('ddTs')?.value || 0),
        media_url: document.getElementById('ddMedia')?.value?.trim() || null,
      };

      if (!data.title || !data.content) { alert('Titel und Inhalt erforderlich.'); return; }

      if (existing?.id) {
        await gf('/api/v1/admin/deep-dives/' + existing.id, 'PUT', data);
      } else {
        await gf('/api/v1/admin/deep-dives', 'POST', data);
      }
      overlay.remove();
      loadList(videoId);
    });
  }

  function fmtT(s) { return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); }
  function esc(s) { return (s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  async function gf(url, method = 'GET', body = null) {
    const o = { method, headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + localStorage.getItem('gl_token') } };
    if (body) o.body = JSON.stringify(body);
    return (await fetch(url, o)).json();
  }
})();
