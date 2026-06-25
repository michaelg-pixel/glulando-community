/**
 * superadmin-webinars.js — v1.0
 * SuperAdmin-Tab "Webinare": Liste, Anlegen/Bearbeiten (Video, Slots, Moderator-
 * Bild, Warteraum-Slideshow, Wartemusik, WhatsApp-Optin, CTA), Splittest-Stats.
 * Uploads via /api/v1/upload/image (Bilder) + /api/v1/upload/media (Musik).
 * Registriert Route /superadmin/webinars.
 */
async function PageSuperAdminWebinars(_, el) {
  Layout.setTitle('Webinare');
  el.innerHTML = `
  <h1 class="page-title" style="margin:0 0 4px">Webinare</h1>
  <p class="text-sm text-muted mb-6">Evergreen-Webinare verwalten: Video, Termine, Warteraum (Moderator-Bild, Slideshow, Musik), Anmelde-Embed & Splittest.</p>

  <div class="flex gap-2 mb-4 flex-wrap">
    <button class="btn btn-primary" id="wb-new">${icon('plus')} Neues Webinar</button>
  </div>

  <div id="wb-list"><div class="skeleton" style="height:160px;border-radius:12px"></div></div>

  <div id="wb-editor"></div>
  `;

  const val = id => (document.getElementById(id)?.value || '').trim();
  const checked = id => !!document.getElementById(id)?.checked;

  // ── Liste ──────────────────────────────────────────────────────
  async function loadList() {
    const d = await API.get('/superadmin/webinars');
    const list = document.getElementById('wb-list');
    const items = d?.webinars || [];
    if (!items.length) {
      list.innerHTML = '<div class="card"><div class="card-body text-sm text-muted">Noch keine Webinare. Lege oben dein erstes an.</div></div>';
      return;
    }
    list.innerHTML = items.map(w => `
      <div class="card" style="margin-bottom:8px"><div class="card-body" style="display:flex;align-items:center;gap:12px;padding:14px 16px">
        <div style="flex:1;min-width:0">
          <div class="font-semibold truncate">${H.esc(w.title)}</div>
          <div class="text-sm text-muted truncate">
            /${H.esc(w.slug)} · ${w.duration_minutes || 60} Min ·
            📧 ${w.reg_email || 0} Anm. · 📱 ${w.reg_wa || 0} WA-Klicks
          </div>
        </div>
        <button class="btn btn-secondary btn-sm wb-stats" data-id="${w.id}" title="Splittest">📊</button>
        <a class="btn btn-secondary btn-sm" href="https://community.glulando.de/webinarraum/${H.esc(w.slug)}/live" target="_blank" rel="noopener" title="Raum öffnen">↗</a>
        <button class="btn btn-secondary btn-sm wb-edit" data-id="${w.id}">Bearbeiten</button>
        <button class="btn btn-danger btn-sm wb-del" data-id="${w.id}">${icon('close')}</button>
      </div></div>`).join('');
    list.querySelectorAll('.wb-edit').forEach(b => b.onclick = () => openEditor(b.dataset.id));
    list.querySelectorAll('.wb-stats').forEach(b => b.onclick = () => openStats(b.dataset.id));
    list.querySelectorAll('.wb-del').forEach(b => b.onclick = async () => {
      if (confirm('Webinar wirklich entfernen?')) { await API.del('/superadmin/webinars/' + b.dataset.id); loadList(); document.getElementById('wb-editor').innerHTML = ''; }
    });
  }

  // ── Editor (Anlegen/Bearbeiten) ────────────────────────────────
  async function openEditor(id) {
    let w = {};
    if (id) {
      const d = await API.get('/superadmin/webinars/' + id);
      w = d?.webinar || {};
    }
    let sched = {};
    try { sched = w.evergreen_schedule ? JSON.parse(w.evergreen_schedule) : {}; } catch (e) { sched = {}; }
    let slides = [];
    try { slides = w.waiting_slides ? JSON.parse(w.waiting_slides) : []; } catch (e) { slides = []; }
    const days = sched.days || [];
    const times = (sched.times || []).join(', ');
    const jitOn = !!(sched.jit && sched.jit.enabled);
    const jitInt = (sched.jit && sched.jit.interval) || 15;

    const dayChk = (key, lbl) => `<label style="display:inline-flex;align-items:center;gap:4px;margin-right:10px;cursor:pointer"><input type="checkbox" class="wb-day" value="${key}" ${days.indexOf(key) > -1 ? 'checked' : ''}> ${lbl}</label>`;

    const ed = document.getElementById('wb-editor');
    ed.innerHTML = `
    <div class="card mt-4" id="wb-form-card"><div class="card-body">
      <h3 class="font-semibold mb-3">${id ? '✏️ Webinar bearbeiten' : '➕ Neues Webinar'}</h3>

      <div class="form-group"><label class="form-label">Titel *</label>
        <input class="form-input" id="wb-title" value="${H.esc(w.title || '')}" placeholder="z.B. KI-Community in 60 Minuten"></div>

      <div class="form-group"><label class="form-label">Beschreibung</label>
        <textarea class="form-input" id="wb-desc" rows="2" placeholder="Kurzer Untertitel fürs Anmeldeformular">${H.esc(w.description || '')}</textarea></div>

      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:2;min-width:240px"><label class="form-label">Video-URL (YouTube / Bunny / Vimeo / MP4)</label>
          <input class="form-input" id="wb-video" value="${H.esc(w.video_url || '')}" placeholder="https://youtu.be/…"></div>
        <div class="form-group" style="max-width:140px"><label class="form-label">Dauer (Min)</label>
          <input class="form-input" id="wb-dur" type="number" min="1" value="${w.duration_minutes || 60}"></div>
      </div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">📅 Termine (Evergreen-Schedule)</h4>
      <div class="form-group"><label class="form-label">Wochentage</label><div>
        ${dayChk('mon','Mo')}${dayChk('tue','Di')}${dayChk('wed','Mi')}${dayChk('thu','Do')}${dayChk('fri','Fr')}${dayChk('sat','Sa')}${dayChk('sun','So')}
      </div></div>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Uhrzeiten (kommagetrennt, HH:MM)</label>
          <input class="form-input" id="wb-times" value="${H.esc(times)}" placeholder="18:00, 21:00"></div>
        <div class="form-group" style="max-width:140px"><label class="form-label">JIT-Intervall (Min)</label>
          <input class="form-input" id="wb-jitint" type="number" min="5" value="${jitInt}"></div>
      </div>
      <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;margin-bottom:8px">
        <input type="checkbox" id="wb-jit" ${jitOn ? 'checked' : ''}> <span class="text-sm">„Jetzt gleich"-Termin anbieten (JIT)</span></label>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">🎬 Warteraum</h4>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Moderator-Name</label>
          <input class="form-input" id="wb-modname" value="${H.esc(w.moderator_name || '')}" placeholder="z.B. Michael"></div>
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Moderator-Bild</label>
          <input type="file" accept="image/*" id="wb-modimg-file" class="form-input">
          <input type="hidden" id="wb-modimg" value="${H.esc(w.moderator_image_url || '')}">
          <div id="wb-modimg-prev" class="text-sm mt-1">${w.moderator_image_url ? '<img src="' + H.esc(w.moderator_image_url) + '" style="height:40px;border-radius:50%;border:2px solid #10b981">' : ''}</div>
        </div>
      </div>
      <div class="form-group"><label class="form-label">Warteraum-Slideshow (Bilder)</label>
        <input type="file" accept="image/*" id="wb-slide-file" class="form-input" multiple>
        <div id="wb-slides" class="flex gap-2 flex-wrap mt-2"></div>
      </div>
      <div class="form-group"><label class="form-label">Wartemusik (MP3) <span class="text-muted">— lizenzfrei/GEMA-frei verwenden</span></label>
        <input type="file" accept="audio/*" id="wb-music-file" class="form-input">
        <input type="hidden" id="wb-music" value="${H.esc(w.waiting_music_url || '')}">
        <div id="wb-music-prev" class="text-sm mt-1 text-muted">${w.waiting_music_url ? '🎵 ' + H.esc(w.waiting_music_url) : ''}</div>
      </div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">💬 Chat & Teilnehmer</h4>
      <div class="flex gap-3 flex-wrap">
        <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;padding-top:24px">
          <input type="checkbox" id="wb-chat" ${(w.chat_enabled == 1 || w.chat_enabled === undefined) ? 'checked' : ''}> <span class="text-sm">Chat aktiviert</span></label>
        <div class="form-group" style="max-width:160px"><label class="form-label">Fake-Zuschauer (Start)</label>
          <input class="form-input" id="wb-viewers" type="number" min="0" value="${w.fake_viewer_count || 0}"></div>
      </div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">📱 WhatsApp-Anmeldung (DMChamp)</h4>
      <div class="form-group"><label class="form-label">WhatsApp-Optin-Link <span class="text-muted">— leer = Button versteckt</span></label>
        <input class="form-input" id="wb-wa" value="${H.esc(w.whatsapp_optin_url || '')}" placeholder="https://wa.me/49…"></div>

      <hr style="border:0;border-top:1px solid var(--border,#e5e7eb);margin:18px 0">
      <h4 class="font-semibold mb-2 text-sm">🎯 CTA (Angebot im Webinar)</h4>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:2;min-width:220px"><label class="form-label">CTA-Text</label>
          <input class="form-input" id="wb-cta-text" value="${H.esc(w.cta_text || '')}" placeholder="Sichere dir jetzt …"></div>
        <div class="form-group" style="max-width:160px"><label class="form-label">Einblenden nach (Sek)</label>
          <input class="form-input" id="wb-cta-sec" type="number" min="0" value="${w.cta_timestamp || 0}"></div>
      </div>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Button-Text</label>
          <input class="form-input" id="wb-cta-btn" value="${H.esc(w.cta_button_text || 'Jetzt sichern')}"></div>
        <div class="form-group" style="flex:2;min-width:220px"><label class="form-label">Button-URL</label>
          <input class="form-input" id="wb-cta-url" value="${H.esc(w.cta_url || '')}" placeholder="https://www.digistore24.com/product/…"></div>
      </div>
      <div class="flex gap-3 flex-wrap">
        <div class="form-group" style="flex:1;min-width:200px"><label class="form-label">Dringlichkeits-Text</label>
          <input class="form-input" id="wb-cta-urg" value="${H.esc(w.cta_urgency_text || '')}" placeholder="Nur für Teilnehmer"></div>
        <div class="form-group" style="max-width:180px"><label class="form-label">Angebot endet nach (Sek)</label>
          <input class="form-input" id="wb-cta-exp" type="number" min="0" value="${w.cta_expires_after || 0}"></div>
      </div>

      <div class="flex gap-2 mt-4">
        <button class="btn btn-primary" id="wb-save">${id ? 'Speichern' : 'Anlegen'}</button>
        <button class="btn btn-secondary" id="wb-cancel">Abbrechen</button>
      </div>
    </div></div>
    `;

    // Slides-State
    let slideUrls = Array.isArray(slides) ? slides.slice() : [];
    function renderSlides() {
      const box = document.getElementById('wb-slides');
      box.innerHTML = slideUrls.map((u, i) =>
        `<div style="position:relative"><img src="${H.esc(u)}" style="height:54px;width:96px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb">
         <button class="wb-slide-del" data-i="${i}" style="position:absolute;top:-6px;right:-6px;background:#dc2626;color:#fff;border:0;border-radius:50%;width:20px;height:20px;cursor:pointer;font-size:12px;line-height:1">×</button></div>`
      ).join('');
      box.querySelectorAll('.wb-slide-del').forEach(b => b.onclick = () => { slideUrls.splice(+b.dataset.i, 1); renderSlides(); });
    }
    renderSlides();

    // Uploads
    document.getElementById('wb-modimg-file').onchange = async (e) => {
      const url = await uploadImage(e.target.files[0]); if (!url) return;
      document.getElementById('wb-modimg').value = url;
      document.getElementById('wb-modimg-prev').innerHTML = '<img src="' + H.esc(url) + '" style="height:40px;border-radius:50%;border:2px solid #10b981">';
    };
    document.getElementById('wb-slide-file').onchange = async (e) => {
      for (const f of Array.from(e.target.files)) { const url = await uploadImage(f); if (url) slideUrls.push(url); }
      renderSlides();
    };
    document.getElementById('wb-music-file').onchange = async (e) => {
      const url = await uploadMedia(e.target.files[0]); if (!url) return;
      document.getElementById('wb-music').value = url;
      document.getElementById('wb-music-prev').innerHTML = '🎵 ' + H.esc(url);
    };

    document.getElementById('wb-cancel').onclick = () => { ed.innerHTML = ''; };
    document.getElementById('wb-save').onclick = async (e) => {
      const title = val('wb-title');
      if (!title) { Toast.error('Titel fehlt'); return; }
      const dayVals = Array.from(document.querySelectorAll('.wb-day')).filter(c => c.checked).map(c => c.value);
      const timeVals = val('wb-times').split(',').map(s => s.trim()).filter(Boolean);
      const body = {
        title, description: val('wb-desc'), video_url: val('wb-video'),
        duration_minutes: parseInt(val('wb-dur')) || 60,
        schedule_days: dayVals, schedule_times: timeVals,
        jit_enabled: checked('wb-jit'), jit_interval: parseInt(val('wb-jitint')) || 15,
        moderator_name: val('wb-modname'), moderator_image_url: val('wb-modimg'),
        slides: slideUrls, waiting_music_url: val('wb-music'),
        chat_enabled: checked('wb-chat'), fake_viewer_count: parseInt(val('wb-viewers')) || 0,
        whatsapp_optin_url: val('wb-wa'),
        cta_text: val('wb-cta-text'), cta_timestamp: parseInt(val('wb-cta-sec')) || 0,
        cta_button_text: val('wb-cta-btn'), cta_url: val('wb-cta-url'),
        cta_urgency_text: val('wb-cta-urg'), cta_expires_after: parseInt(val('wb-cta-exp')) || 0,
        replay_available: 1, registration_required: 0,
      };
      e.target.disabled = true;
      const r = id ? await API.patch('/superadmin/webinars/' + id, body) : await API.post('/superadmin/webinars', body);
      e.target.disabled = false;
      if (r) {
        Toast.success(id ? 'Gespeichert' : 'Webinar angelegt');
        const slug = (r && r.slug) || w.slug;
        ed.innerHTML = '';
        loadList();
        if (!id && slug) showEmbed(slug);
      }
    };

    document.getElementById('wb-form-card').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ── Embed-Code anzeigen ────────────────────────────────────────
  function showEmbed(slug) {
    const code = `<div id="gl-webinar" data-webinar="${slug}" data-variant="A"></div>\n<script src="https://community.glulando.de/assets/js/webinar-embed.js" defer><\/script>`;
    const ed = document.getElementById('wb-editor');
    ed.innerHTML = `<div class="card mt-4"><div class="card-body">
      <h3 class="font-semibold mb-2">✅ Embed-Code für deine Anmeldeseite</h3>
      <p class="text-sm text-muted mb-2">Füge diesen Code auf deiner Landeseite ein. Ändere <code>data-variant</code> (A/B) für Splittests.</p>
      <textarea class="form-input" rows="3" readonly style="font-family:monospace;font-size:12px">${H.esc(code)}</textarea>
      <button class="btn btn-secondary btn-sm mt-2" id="wb-copy">Code kopieren</button>
    </div></div>`;
    document.getElementById('wb-copy').onclick = () => {
      navigator.clipboard.writeText(code).then(() => Toast.success('Kopiert'));
    };
  }

  // ── Splittest-Stats ────────────────────────────────────────────
  async function openStats(id) {
    const d = await API.get('/superadmin/webinars/' + id + '/stats');
    if (!d) return;
    const ed = document.getElementById('wb-editor');
    const t = d.totals || {};
    const rows = (d.variants || []).map(v => `
      <tr>
        <td style="padding:8px 10px;font-weight:600">${H.esc(v.variant)}</td>
        <td style="padding:8px 10px;text-align:center">${v.registrations}</td>
        <td style="padding:8px 10px;text-align:center">${v.attended}</td>
        <td style="padding:8px 10px;text-align:center">${v.show_up_rate}%</td>
        <td style="padding:8px 10px;text-align:center">${v.wa_clicks}</td>
      </tr>`).join('');
    ed.innerHTML = `<div class="card mt-4"><div class="card-body">
      <h3 class="font-semibold mb-1">📊 Splittest — ${H.esc(d.title)}</h3>
      <div class="flex gap-4 flex-wrap mb-3 text-sm">
        <span>📧 <strong>${t.registrations || 0}</strong> Anmeldungen</span>
        <span>✅ <strong>${t.attended || 0}</strong> Teilnahmen</span>
        <span>📱 <strong>${t.wa_clicks || 0}</strong> WA-Klicks</span>
        <span>📬 <strong>${t.newsletter || 0}</strong> Newsletter-Optins</span>
      </div>
      <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">
        <thead><tr style="background:var(--surface,#f9fafb);text-align:left">
          <th style="padding:8px 10px">Variante</th>
          <th style="padding:8px 10px;text-align:center">Anmeld.</th>
          <th style="padding:8px 10px;text-align:center">Teilnahm.</th>
          <th style="padding:8px 10px;text-align:center">Show-up</th>
          <th style="padding:8px 10px;text-align:center">WA-Klicks</th>
        </tr></thead>
        <tbody>${rows || '<tr><td colspan="5" style="padding:12px;text-align:center;color:#888">Noch keine Daten</td></tr>'}</tbody>
      </table></div>
      <button class="btn btn-secondary btn-sm mt-3" id="wb-stats-close">Schließen</button>
    </div></div>`;
    document.getElementById('wb-stats-close').onclick = () => { ed.innerHTML = ''; };
    document.querySelector('#wb-editor .card').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  // ── Upload-Helfer (XHR an bestehende Endpoints, Auth-Header) ───
  function uploadFile(endpoint, file) {
    return new Promise((resolve) => {
      if (!file) { resolve(''); return; }
      const fd = new FormData(); fd.append('file', file);
      const xhr = new XMLHttpRequest();
      xhr.open('POST', API.base + endpoint);
      const tok = (typeof State !== 'undefined' && State.token) ? State.token : null;
      if (tok) xhr.setRequestHeader('Authorization', 'Bearer ' + tok);
      xhr.withCredentials = true;
      xhr.addEventListener('load', () => {
        try {
          const d = JSON.parse(xhr.responseText || '{}');
          const data = d.data || d;
          resolve((data && data.url) || '');
        } catch (e) { resolve(''); }
      });
      xhr.addEventListener('error', () => { Toast.error('Upload fehlgeschlagen'); resolve(''); });
      xhr.send(fd);
    });
  }
  async function uploadImage(file) {
    if (!file) return '';
    const url = await uploadFile('/upload/image', file);
    if (!url) Toast.error('Bild-Upload fehlgeschlagen');
    return url;
  }
  async function uploadMedia(file) {
    if (!file) return '';
    const url = await uploadFile('/upload/media', file);
    if (!url) Toast.error('Musik-Upload fehlgeschlagen');
    return url;
  }

  document.getElementById('wb-new').onclick = () => openEditor(null);
  loadList();
}

Router.add('/superadmin/webinars', PageSuperAdminWebinars, { auth: true, superadmin: true });
