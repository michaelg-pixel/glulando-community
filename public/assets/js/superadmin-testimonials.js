/**
 * glulando SuperAdmin — Testimonials v1.1
 *
 * v1.1 12.05.2026:
 *   - Defensive: `settings || {}` (kein Crash mehr wenn API null returned).
 *   - Liste zeigt explizit consent_at (Zeitpunkt der DSGVO-Einwilligung) statt
 *     created_at — Fallback auf created_at falls nicht gesetzt.
 *   - "Einwilligung erteilt am" Spalte zusaetzlich im Detail-Header (visuell hervorgehoben).
 *
 * Route: /superadmin/testimonials
 * API:   /api/v1/admin/testimonials
 */
(function () {
  const STATUS_LABEL = { new: '🆕 Neu', contacted: '📞 Kontaktiert', account_created: '✅ Account angelegt', declined: '❌ Abgelehnt' };
  const STATUS_COLORS = { new: '#3b82f6', contacted: '#f59e0b', account_created: '#10b981', declined: '#94a3b8' };

  async function PageSATestimonials(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Testimonials');
    el.innerHTML = '<h1 class="page-title">🎬 Testimonials</h1><div id="tm-wrap"><div class="skeleton" style="height:300px"></div></div>';

    const [dataRaw, settingsRaw] = await Promise.all([
      API.get('/admin/testimonials').catch(() => null),
      API.get('/admin/testimonials/settings/all').catch(() => null)
    ]);

    const data = dataRaw || {};
    const settings = settingsRaw || {};
    const items = data.items || [];
    const c = data.counts || { new: 0, contacted: 0, account_created: 0, declined: 0 };
    const wrap = document.getElementById('tm-wrap');
    if (!wrap) return;
    const filter = (window.tmFilter || 'all');

    wrap.innerHTML = `
      <style>
        .tm-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:16px}
        @media(max-width:600px){.tm-stats{grid-template-columns:repeat(2,1fr)}}
        .tm-stat{padding:12px 14px;border-radius:10px;background:#fff;border:1px solid var(--border,#e5e7eb);cursor:pointer;transition:all .15s}
        .tm-stat:hover{border-color:#cbd5e1}
        .tm-stat.active{border-color:#1e293b;background:#f8fafc}
        .tm-stat-n{font-size:22px;font-weight:700;color:#0f172a}
        .tm-stat-l{font-size:12px;color:#64748b;margin-top:2px}
        .tm-list{display:flex;flex-direction:column;gap:8px}
        .tm-item{display:flex;align-items:center;gap:12px;padding:14px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;cursor:pointer;transition:all .15s}
        .tm-item:hover{border-color:#cbd5e1;background:#fafbfc}
        .tm-item-info{flex:1;min-width:0}
        .tm-item-name{font-weight:600;color:#0f172a;font-size:14px}
        .tm-item-meta{font-size:12px;color:#64748b;margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .tm-item-consent{font-size:11px;color:#059669;margin-top:3px;font-weight:600}
        .tm-item-badge{padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;color:#fff;white-space:nowrap}
        .tm-empty{padding:40px 20px;text-align:center;color:#94a3b8;background:#fafbfc;border:1px dashed #e5e7eb;border-radius:12px}
        .tm-settings-card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:18px;margin-bottom:16px}
      </style>

      <div class="tm-settings-card">
        <div style="font-weight:600;margin-bottom:12px;display:flex;align-items:center;gap:8px">⚙️ Einstellungen</div>
        <div style="display:grid;grid-template-columns:1fr;gap:12px">
          <div>
            <label style="font-size:12px;color:#64748b;display:block;margin-bottom:4px">Erklär-Video URL (YouTube/Vimeo/Bunny/Wistia)</label>
            <input type="url" id="tm-video-url" class="form-input" value="${escapeAttr(settings.testimonials_explainer_video_url || '')}" placeholder="https://youtu.be/...">
          </div>
          <div>
            <label style="font-size:12px;color:#64748b;display:block;margin-bottom:4px">Benachrichtigung an E-Mail bei neuem Eingang</label>
            <input type="email" id="tm-notify" class="form-input" value="${escapeAttr(settings.testimonials_notify_email || 'info@glulando.de')}" placeholder="info@glulando.de">
          </div>
          <div>
            <label style="font-size:12px;color:#64748b;display:block;margin-bottom:4px">Erklär-Text oben auf der Seite</label>
            <textarea id="tm-text" class="form-input" rows="2" style="resize:vertical">${escapeHtml(settings.testimonials_explainer_text || '')}</textarea>
          </div>
          <div><button class="btn btn-primary" id="tm-save-settings">💾 Speichern</button></div>
        </div>
        <div style="margin-top:10px;font-size:12px;color:#64748b">
          📎 Public-URL: <a href="https://glulando.de/testimonials" target="_blank" style="color:#1e293b;font-weight:600">glulando.de/testimonials</a>
        </div>
      </div>

      <div class="tm-stats">
        ${['all','new','contacted','account_created','declined'].slice(1).map(s => `
          <div class="tm-stat ${filter===s?'active':''}" data-filter="${s}">
            <div class="tm-stat-n" style="color:${STATUS_COLORS[s]}">${c[s] || 0}</div>
            <div class="tm-stat-l">${STATUS_LABEL[s]}</div>
          </div>
        `).join('')}
      </div>
      <div style="text-align:right;margin-bottom:10px">
        <button class="btn btn-sm btn-secondary" data-filter="all">Alle zeigen</button>
      </div>

      <div class="tm-list" id="tm-list">
        ${(items.length === 0)
          ? '<div class="tm-empty">Noch keine Testimonials eingegangen.</div>'
          : items.filter(i => filter==='all' || i.status===filter).map(renderRow).join('')}
      </div>
    `;

    wrap.querySelectorAll('[data-filter]').forEach(b => b.addEventListener('click', () => {
      window.tmFilter = b.dataset.filter;
      PageSATestimonials(null, el);
    }));

    wrap.querySelectorAll('.tm-item').forEach(r => r.addEventListener('click', () => openDetail(r.dataset.id)));

    document.getElementById('tm-save-settings').addEventListener('click', async () => {
      const btn = document.getElementById('tm-save-settings');
      btn.disabled = true; btn.textContent = 'Speichert...';
      const res = await API.patch('/admin/testimonials/settings', {
        testimonials_explainer_video_url: document.getElementById('tm-video-url').value.trim(),
        testimonials_notify_email: document.getElementById('tm-notify').value.trim(),
        testimonials_explainer_text: document.getElementById('tm-text').value.trim(),
      });
      btn.disabled = false; btn.innerHTML = '💾 Speichern';
      if (res) Toast.success('Einstellungen gespeichert.');
    });
  }

  function renderRow(i) {
    const has = i.video_file_path ? '📹' : (i.video_url ? '🔗' : '⚠️');
    const consentDate = i.consent_at || i.created_at;
    return `<div class="tm-item" data-id="${i.id}">
      <div style="font-size:22px">${has}</div>
      <div class="tm-item-info">
        <div class="tm-item-name">${escapeHtml(i.name)}</div>
        <div class="tm-item-meta">${escapeHtml(i.email)}${i.city ? ' · '+escapeHtml(i.city) : ''}</div>
        <div class="tm-item-consent">✓ Einwilligung erteilt: ${formatDate(consentDate)}</div>
      </div>
      <span class="tm-item-badge" style="background:${STATUS_COLORS[i.status]}">${STATUS_LABEL[i.status]}</span>
    </div>`;
  }

  async function openDetail(id) {
    const res = await API.get(`/admin/testimonials/${id}`);
    const it = res?.item;
    if (!it) { Toast.error('Nicht gefunden.'); return; }

    const video = it.video_file_path
      ? `<video src="${it.video_file_path}" controls style="width:100%;max-height:480px;border-radius:10px;background:#000"></video>`
      : (it.video_url
        ? `<div style="padding:14px;background:#f8fafc;border-radius:10px;border:1px solid #e5e7eb"><strong>Video-Link:</strong><br><a href="${escapeAttr(it.video_url)}" target="_blank" style="color:#3b82f6;word-break:break-all">${escapeHtml(it.video_url)}</a></div>`
        : '<div class="tm-empty">Kein Video hinterlegt.</div>');

    const html = `
      <div style="display:flex;flex-direction:column;gap:14px">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
          <div>
            <div style="font-size:22px;font-weight:700">${escapeHtml(it.name)}</div>
            <div style="color:#64748b;font-size:13px">${escapeHtml(it.email)}${it.phone?' · '+escapeHtml(it.phone):''}${it.city?' · '+escapeHtml(it.city):''}</div>
          </div>
          <span class="tm-item-badge" style="background:${STATUS_COLORS[it.status]}">${STATUS_LABEL[it.status]}</span>
        </div>
        ${video}
        ${it.message ? `<div style="padding:12px;background:#fafbfc;border:1px solid #e5e7eb;border-radius:8px;font-size:14px;white-space:pre-wrap">${escapeHtml(it.message)}</div>` : ''}
        <div style="padding:12px;background:#fef3c7;border:1px solid #fcd34d;border-radius:8px;font-size:12.5px;line-height:1.6">
          <strong>✓ Einwilligung zur Werbenutzung</strong> erteilt am ${formatDate(it.consent_at || it.created_at)}<br>
          IP: <code>${escapeHtml(it.ip_address || '—')}</code><br>
          ${it.selected_script ? 'Vorlage Nr. ' + it.selected_script + '<br>' : ''}
          ${it.consent_text ? '<details style="margin-top:6px"><summary style="cursor:pointer">Einwilligungstext anzeigen</summary><div style="margin-top:6px;color:#475569;font-size:12px">'+escapeHtml(it.consent_text)+'</div></details>' : ''}
        </div>
        <div>
          <label style="font-size:12px;color:#64748b;display:block;margin-bottom:4px">Notizen</label>
          <textarea id="tm-notes" class="form-input" rows="3">${escapeHtml(it.admin_notes || '')}</textarea>
        </div>
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:8px">
          <button class="btn btn-primary" data-act="contacted">📞 Kontaktiert</button>
          <button class="btn btn-success" data-act="account_created">✅ Account angelegt</button>
          <button class="btn btn-secondary" data-act="declined">❌ Ablehnen</button>
          <button class="btn btn-danger" data-act="delete">🗑 Löschen</button>
        </div>
      </div>`;

    const m = Modal.open({ title: `Testimonial #${it.id}`, html, size: 'lg' });

    m.querySelectorAll('[data-act]').forEach(b => b.addEventListener('click', async () => {
      const act = b.dataset.act;
      const notes = document.getElementById('tm-notes').value;
      if (act === 'delete') {
        if (!confirm('Wirklich löschen? Video-Datei wird mitgelöscht.')) return;
        await (API.del || API.delete).call(API, `/admin/testimonials/${id}`);
        Toast.success('Gelöscht.'); Modal.close();
      } else {
        await API.patch(`/admin/testimonials/${id}`, { status: act, admin_notes: notes });
        Toast.success('Status: ' + STATUS_LABEL[act]); Modal.close();
      }
      PageSATestimonials(null, document.querySelector('.app-content') || document.querySelector('main') || document.body);
    }));
  }

  function escapeHtml(s) { return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
  function escapeAttr(s) { return escapeHtml(s); }
  function formatDate(s) { if (!s) return '—'; const d = new Date(String(s).replace(' ', 'T')); if (isNaN(d.getTime())) return '—'; return d.toLocaleString('de-DE', { day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit' }); }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/superadmin/testimonials', PageSATestimonials, { auth: true, superadmin: true });
    Router.add('/superadmin/testimonials/:id', PageSATestimonials, { auth: true, superadmin: true });
  }
})();
