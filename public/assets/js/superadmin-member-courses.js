/**
 * superadmin-member-courses.js v1.5
 *
 * SuperAdmin-Tab "Mitglieder-Kurse" — Videokurse fuer den tenant-losen
 * Mitgliederbereich glulando.de/mitglied. Arbeitet auf der gelebten
 * courses-Tabelle (webapp_id=1, audience='mitglied') mit Modul-/Lektions-
 * Verwaltung + Cover-Generierung (3D-Box + KI-Hintergrund).
 *
 * v1.5: + "Kostenlos anbieten"-Schalter. Aktiv -> Preis=0 + kein DS24-Produkt
 *       (Felder werden deaktiviert/geleert) -> Kurs erscheint im Mitglieder-
 *       Kursbereich als Gratis-Kurs und ist per "Kostenlos freischalten"
 *       sofort zugaenglich (ohne Kauf). Beim Bearbeiten wird der Schalter aus
 *       dem gespeicherten Zustand abgeleitet (Preis 0 & kein DS24).
 * v1.4: Danke-Seiten-Link zeigt die ECHTE DS24-Thank-You-URL
 *       https://glulando.de/kurs/danke/{slug}. Slug kommt aus courseDetail.
 * v1.3: + KI-Inhaltstext fuer Beschreibung + Sales-Headline (POST /ai-text).
 *       + Danke-Seiten-Link mit Copy-Button, sichtbar nur beim Bearbeiten.
 * v1.2: + Cover-Generierung (3D-Box sofort / KI ~30s) mit Live-Vorschau.
 * v1.1: Sidebar-Injektion auf echtes .sidebar-nav-Muster umgestellt.
 *
 * Route: /superadmin/member-courses
 * API:   /api/v1/superadmin/member-courses/*
 */

async function PageSuperAdminMemberCourses(_, el) {
  if (window.Layout && Layout.setTitle) Layout.setTitle('Mitglieder-Kurse');
  const esc = (window.H && H.esc) ? H.esc : (s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])));

  el.innerHTML = `
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;gap:8px;flex-wrap:wrap">
      <div>
        <h1 class="page-title" style="margin:0">🎓 Mitglieder-Kurse</h1>
        <p class="text-sm text-muted" style="margin-top:4px">Kurse für deinen Mitgliederbereich <strong>glulando.de/mitglied</strong> — via Digistore24 verkaufbar oder kostenlos.</p>
      </div>
      <button class="btn btn-primary" id="mc-add">+ Kurs anlegen</button>
    </div>
    <div id="mc-list"><div class="skeleton" style="height:240px;border-radius:12px"></div></div>

    <!-- Kurs Modal -->
    <div id="mc-modal" class="modal-backdrop hidden">
      <div class="modal-content" style="max-width:560px">
        <div class="modal-header">
          <h3 id="mc-modal-title">Kurs anlegen</h3>
          <button class="btn btn-ghost btn-sm" id="mc-modal-close">×</button>
        </div>
        <div class="modal-body" style="display:flex;flex-direction:column;gap:12px">
          <div class="form-group">
            <label class="form-label">Titel *</label>
            <input class="form-input" id="mc-title" type="text" placeholder="z.B. Online Geld verdienen mit Communitys">
          </div>
          <div class="form-group">
            <label class="form-label">Kategorie</label>
            <input class="form-input" id="mc-category" type="text" placeholder="z.B. Online-Business">
          </div>
          <div class="form-group">
            <label class="form-label" style="display:flex;justify-content:space-between;align-items:center">
              <span>Beschreibung</span>
              <button type="button" class="btn btn-ghost btn-sm" id="mc-ai-desc" style="font-size:12px">✨ KI-Text</button>
            </label>
            <textarea class="form-input" id="mc-description" rows="2"></textarea>
          </div>
          <div class="form-group">
            <label class="form-label" style="display:flex;justify-content:space-between;align-items:center">
              <span>Sales-Headline</span>
              <button type="button" class="btn btn-ghost btn-sm" id="mc-ai-headline" style="font-size:12px">✨ KI-Text</button>
            </label>
            <input class="form-input" id="mc-headline" type="text" placeholder="Kurz & knackig">
          </div>
          <div class="form-group">
            <label class="form-label">Cover / Thumbnail</label>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px">
              <button type="button" class="btn btn-secondary btn-sm" id="mc-cover-box">🎁 3D-Box generieren</button>
              <button type="button" class="btn btn-secondary btn-sm" id="mc-cover-ai">✨ KI-Cover (Hintergrund)</button>
            </div>
            <div id="mc-cover-prev" style="margin-bottom:8px"></div>
            <input class="form-input" id="mc-thumb" type="url" placeholder="https://... (oder oben generieren)">
          </div>
          <div class="form-group" style="background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:10px 12px">
            <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;margin:0">
              <input type="checkbox" id="mc-free" style="width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:#16a34a">
              <span>
                <strong style="font-size:13.5px">🎁 Kostenlos anbieten</strong>
                <span style="display:block;font-size:11px;color:#15803d;margin-top:2px">Der Kurs erscheint im Mitglieder-Kursbereich und kann ohne Kauf per Klick freigeschaltet werden. Preis &amp; DS24 entfallen.</span>
              </span>
            </label>
          </div>
          <div class="form-group" id="mc-price-wrap">
            <label class="form-label">Preis (€)</label>
            <input class="form-input" id="mc-price" type="number" step="0.01" min="0" placeholder="0.00">
            <small class="text-muted" style="font-size:11px">Netto-Preis. Auf der Verkaufsseite wird "zzgl. MwSt." angezeigt.</small>
          </div>
          <div class="form-group" id="mc-ds24-wrap">
            <label class="form-label">DS24 Produkt-ID</label>
            <input class="form-input" id="mc-ds24" type="text" placeholder="z.B. 702312">
          </div>
          <div class="form-group" id="mc-danke-wrap" style="display:none">
            <label class="form-label">🔗 DS24 Danke-Seiten-URL</label>
            <div style="display:flex;gap:6px;align-items:center">
              <input class="form-input" id="mc-danke-link" type="text" readonly value="" style="background:var(--bg-soft,#f8fafc);cursor:text">
              <button type="button" class="btn btn-secondary btn-sm" id="mc-danke-copy" style="flex-shrink:0">📋 Kopieren</button>
            </div>
            <small class="text-muted" style="font-size:11px">Diese URL bei Digistore24 unter "Danke-Seite / Weiterleitung" eintragen. Der Käufer wird automatisch eingeloggt, bestätigt AGB/Datenschutz/KI-Hinweis und landet direkt im gekauften Kurs.</small>
          </div>
          <div class="form-group">
            <label class="form-label">Status</label>
            <select class="form-input" id="mc-status">
              <option value="draft">Entwurf</option>
              <option value="published">Veröffentlicht</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" id="mc-modal-cancel">Abbrechen</button>
          <button class="btn btn-primary" id="mc-modal-save">Speichern</button>
        </div>
      </div>
    </div>

    <!-- Inhalt (Module/Lektionen) Modal -->
    <div id="mc-content" class="modal-backdrop hidden">
      <div class="modal-content" style="max-width:640px">
        <div class="modal-header">
          <h3 id="mc-content-title">Kursinhalt</h3>
          <button class="btn btn-ghost btn-sm" id="mc-content-close">×</button>
        </div>
        <div class="modal-body" id="mc-content-body" style="max-height:70vh;overflow-y:auto"></div>
        <div class="modal-footer">
          <button class="btn btn-secondary" id="mc-content-done">Fertig</button>
        </div>
      </div>
    </div>
  `;

  let editingId = null;
  let contentCourseId = null;

  // ── Kurs-Liste ─────────────────────────────────────────────
  async function load() {
    const r = await API.get('/superadmin/member-courses');
    const list = document.getElementById('mc-list');
    if (!r || !r.courses) { list.innerHTML = '<div class="text-sm text-muted">Konnte Liste nicht laden.</div>'; return; }
    if (r.courses.length === 0) {
      list.innerHTML = `
        <div class="card" style="padding:32px;text-align:center;color:var(--muted,#888)">
          Noch keine Mitglieder-Kurse angelegt.<br><br>
          <button class="btn btn-primary" onclick="document.getElementById('mc-add').click()">+ Ersten Kurs anlegen</button>
        </div>`;
      return;
    }
    list.innerHTML = `<div style="display:flex;flex-direction:column;gap:10px">${r.courses.map(renderCard).join('')}</div>`;
    list.querySelectorAll('.mc-edit').forEach(b => b.onclick = () => openEdit(parseInt(b.dataset.id)));
    list.querySelectorAll('.mc-content-btn').forEach(b => b.onclick = () => openContent(parseInt(b.dataset.id), b.dataset.title));
    list.querySelectorAll('.mc-del').forEach(b => b.onclick = () => doDelete(parseInt(b.dataset.id), b.dataset.title));
  }

  function renderCard(c) {
    const status = c.status === 'published'
      ? '<span class="badge badge-success">✓ Live</span>'
      : '<span class="badge badge-neutral">Entwurf</span>';
    const isFree = (!c.digistore_product_id || String(c.digistore_product_id).trim() === '')
      && (!c.price || parseFloat(c.price) <= 0);
    const ds24 = isFree
      ? '<span class="badge" style="background:#16a34a;color:#fff">🎁 Kostenlos</span>'
      : (c.digistore_product_id
        ? `<span class="badge" style="background:#f59e0b;color:#fff">DS24: ${esc(c.digistore_product_id)}</span>`
        : '<span class="badge badge-danger">DS24 fehlt</span>');
    const price = isFree ? 'Gratis' : (c.price && parseFloat(c.price) > 0 ? parseFloat(c.price).toFixed(2) + ' €' : '—');
    const cat = c.category ? `<span class="badge">${esc(c.category)}</span>` : '';
    const thumb = c.thumbnail_url
      ? `<img src="${esc(c.thumbnail_url)}" style="width:80px;height:50px;object-fit:cover;border-radius:6px;flex-shrink:0" onerror="this.style.display='none'">`
      : `<div style="width:80px;height:50px;background:#eef;border-radius:6px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:24px">🎓</div>`;
    return `
      <div class="card" style="padding:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
        ${thumb}
        <div style="flex:1;min-width:200px">
          <div style="font-weight:600;margin-bottom:4px">${esc(c.title)}</div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;font-size:12px;align-items:center">
            ${status} ${cat} ${ds24}
            <span style="color:var(--muted,#666)">${price}</span>
            <span class="badge">${parseInt(c.module_count || 0)} Module · ${parseInt(c.lesson_count || 0)} Lektionen</span>
            ${parseInt(c.enrollment_count || 0) > 0 ? `<span class="badge">${parseInt(c.enrollment_count)} Käufer</span>` : ''}
          </div>
        </div>
        <div style="display:flex;gap:6px;flex-shrink:0;flex-wrap:wrap">
          <button class="btn btn-secondary btn-sm mc-content-btn" data-id="${c.id}" data-title="${esc(c.title)}">Inhalt</button>
          <button class="btn btn-secondary btn-sm mc-edit" data-id="${c.id}">Bearbeiten</button>
          <button class="btn btn-danger btn-sm mc-del" data-id="${c.id}" data-title="${esc(c.title)}">Löschen</button>
        </div>
      </div>`;
  }

  // ── Kurs anlegen/bearbeiten ────────────────────────────────
  function clearForm() {
    ['title','category','description','headline','thumb','price','ds24'].forEach(k => {
      const f = document.getElementById('mc-' + k); if (f) f.value = '';
    });
    document.getElementById('mc-status').value = 'draft';
    const dl = document.getElementById('mc-danke-link'); if (dl) dl.value = '';
    const fc = document.getElementById('mc-free'); if (fc) fc.checked = false;
    applyFreeState();
    renderCoverPrev('');
  }

  // v1.5: Schaltet Preis-/DS24-Felder je nach "Kostenlos"-Status.
  function applyFreeState() {
    const free = document.getElementById('mc-free').checked;
    const priceWrap = document.getElementById('mc-price-wrap');
    const ds24Wrap = document.getElementById('mc-ds24-wrap');
    const priceInp = document.getElementById('mc-price');
    const ds24Inp = document.getElementById('mc-ds24');
    if (free) {
      priceInp.value = ''; ds24Inp.value = '';
      priceInp.disabled = true; ds24Inp.disabled = true;
      priceWrap.style.opacity = '.5'; ds24Wrap.style.opacity = '.5';
      // Danke-Link bei Gratis-Kurs ausblenden (kein DS24-Kauf -> keine Danke-Seite noetig)
      const dw = document.getElementById('mc-danke-wrap');
      if (dw) dw.style.display = 'none';
    } else {
      priceInp.disabled = false; ds24Inp.disabled = false;
      priceWrap.style.opacity = '1'; ds24Wrap.style.opacity = '1';
      // Danke-Link wieder zeigen, falls ein gespeicherter Kurs bearbeitet wird
      const dl = document.getElementById('mc-danke-link');
      const dw = document.getElementById('mc-danke-wrap');
      if (dw && dl && dl.value) dw.style.display = 'block';
    }
  }

  function renderCoverPrev(url) {
    const box = document.getElementById('mc-cover-prev');
    if (!box) return;
    box.innerHTML = url
      ? `<img src="${esc(url)}" style="max-height:120px;border-radius:8px;border:1px solid #e2e8f0" onerror="this.style.display='none'">`
      : '';
  }

  function openAdd() {
    editingId = null;
    document.getElementById('mc-modal-title').textContent = 'Kurs anlegen';
    clearForm();
    const dw = document.getElementById('mc-danke-wrap');
    if (dw) dw.style.display = 'none';
    document.getElementById('mc-modal').classList.remove('hidden');
  }

  async function openEdit(id) {
    const r = await API.get(`/superadmin/member-courses/${id}/detail`);
    if (!r || !r.course) { Toast.error('Konnte Kurs nicht laden'); return; }
    const c = r.course;
    editingId = id;
    document.getElementById('mc-modal-title').textContent = 'Kurs bearbeiten';
    document.getElementById('mc-title').value = c.title || '';
    document.getElementById('mc-category').value = c.category || '';
    document.getElementById('mc-description').value = c.description || '';
    document.getElementById('mc-headline').value = c.sales_headline || '';
    document.getElementById('mc-thumb').value = c.thumbnail_url || '';
    renderCoverPrev(c.thumbnail_url || '');
    document.getElementById('mc-price').value = c.price || '';
    document.getElementById('mc-ds24').value = c.digistore_product_id || '';
    document.getElementById('mc-status').value = c.status || 'draft';
    // v1.5: "Kostenlos" ableiten — kein DS24 & Preis 0/leer.
    const hasDs24 = c.digistore_product_id && String(c.digistore_product_id).trim() !== '';
    const isFree = !hasDs24 && (!c.price || parseFloat(c.price) <= 0);
    document.getElementById('mc-free').checked = isFree;
    // v1.4: Echte DS24-Danke-Seiten-URL aus dem Kurs-Slug bauen.
    const dl = document.getElementById('mc-danke-link');
    if (dl) dl.value = c.slug ? `https://glulando.de/kurs/danke/${c.slug}` : '';
    const dw = document.getElementById('mc-danke-wrap');
    if (dw) dw.style.display = (c.slug && !isFree) ? 'block' : 'none';
    applyFreeState();
    document.getElementById('mc-modal').classList.remove('hidden');
  }

  async function save() {
    const free = document.getElementById('mc-free').checked;
    const payload = {
      title: document.getElementById('mc-title').value.trim(),
      category: document.getElementById('mc-category').value.trim(),
      description: document.getElementById('mc-description').value.trim(),
      sales_headline: document.getElementById('mc-headline').value.trim(),
      thumbnail_url: document.getElementById('mc-thumb').value.trim(),
      // v1.5: Gratis -> Preis 0 + kein DS24-Produkt erzwingen.
      price: free ? 0 : (parseFloat(document.getElementById('mc-price').value) || 0),
      digistore_product_id: free ? '' : document.getElementById('mc-ds24').value.trim(),
      status: document.getElementById('mc-status').value,
    };
    if (!payload.title) { Toast.error('Titel erforderlich'); return; }
    const btn = document.getElementById('mc-modal-save');
    btn.disabled = true; btn.textContent = 'Speichert...';
    const r = editingId
      ? await API.patch(`/superadmin/member-courses/${editingId}`, payload)
      : await API.post('/superadmin/member-courses', payload);
    btn.disabled = false; btn.textContent = 'Speichern';
    if (r) {
      Toast.success(editingId ? 'Aktualisiert' : 'Angelegt');
      document.getElementById('mc-modal').classList.add('hidden');
      load();
    }
  }

  async function doDelete(id, title) {
    if (!confirm(`Kurs "${title}" wirklich löschen? Alle Module & Lektionen gehen verloren.`)) return;
    const r = await API.del(`/superadmin/member-courses/${id}`);
    if (r) { Toast.success('Gelöscht'); load(); }
  }

  // ── Inhalt: Module + Lektionen ─────────────────────────────
  async function openContent(id, title) {
    contentCourseId = id;
    document.getElementById('mc-content-title').textContent = 'Inhalt: ' + title;
    document.getElementById('mc-content').classList.remove('hidden');
    await renderContent();
  }

  async function renderContent() {
    const body = document.getElementById('mc-content-body');
    body.innerHTML = '<div class="skeleton" style="height:120px;border-radius:8px"></div>';
    const r = await API.get(`/superadmin/member-courses/${contentCourseId}/detail`);
    if (!r) { body.innerHTML = '<div class="text-sm text-muted">Fehler beim Laden.</div>'; return; }
    const modules = r.modules || [];
    let html = '';
    modules.forEach(m => {
      const lessons = m.lessons || [];
      html += `
        <div class="card" style="padding:12px;margin-bottom:10px">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
            <strong>📦 ${esc(m.title)}</strong>
            <div style="display:flex;gap:6px">
              <button class="btn btn-ghost btn-sm mc-mod-edit" data-id="${m.id}" data-title="${esc(m.title)}">✎</button>
              <button class="btn btn-ghost btn-sm mc-mod-del" data-id="${m.id}" data-title="${esc(m.title)}">🗑</button>
            </div>
          </div>
          <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px">
            ${lessons.map(l => `
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px 8px;background:var(--bg-soft,#f8fafc);border-radius:6px;font-size:13px">
                <span>${l.is_free_preview ? '🔓 ' : '▶️ '}${esc(l.title)}</span>
                <div style="display:flex;gap:4px">
                  <button class="btn btn-ghost btn-sm mc-les-edit" data-id="${l.id}" data-mod="${m.id}">✎</button>
                  <button class="btn btn-ghost btn-sm mc-les-del" data-id="${l.id}">🗑</button>
                </div>
              </div>`).join('') || '<div class="text-sm text-muted" style="padding:4px 8px">Noch keine Lektionen.</div>'}
          </div>
          <button class="btn btn-secondary btn-sm mc-les-add" data-mod="${m.id}" style="margin-top:8px">+ Lektion</button>
        </div>`;
    });
    html += `<button class="btn btn-primary btn-sm" id="mc-mod-add" style="margin-top:6px">+ Modul</button>`;
    body.innerHTML = html;

    body.querySelector('#mc-mod-add').onclick = addModule;
    body.querySelectorAll('.mc-mod-edit').forEach(b => b.onclick = () => editModule(parseInt(b.dataset.id), b.dataset.title));
    body.querySelectorAll('.mc-mod-del').forEach(b => b.onclick = () => delModule(parseInt(b.dataset.id), b.dataset.title));
    body.querySelectorAll('.mc-les-add').forEach(b => b.onclick = () => addLesson(parseInt(b.dataset.mod)));
    body.querySelectorAll('.mc-les-edit').forEach(b => b.onclick = () => editLesson(parseInt(b.dataset.id), parseInt(b.dataset.mod)));
    body.querySelectorAll('.mc-les-del').forEach(b => b.onclick = () => delLesson(parseInt(b.dataset.id)));
  }

  async function addModule() {
    const title = prompt('Modul-Titel:');
    if (!title || !title.trim()) return;
    const r = await API.post(`/superadmin/member-courses/${contentCourseId}/modules`, { title: title.trim() });
    if (r) { Toast.success('Modul angelegt'); renderContent(); }
  }
  async function editModule(id, oldTitle) {
    const title = prompt('Modul-Titel:', oldTitle);
    if (!title || !title.trim()) return;
    const r = await API.patch(`/superadmin/member-courses/modules/${id}`, { title: title.trim() });
    if (r) { Toast.success('Aktualisiert'); renderContent(); }
  }
  async function delModule(id, title) {
    if (!confirm(`Modul "${title}" löschen?`)) return;
    const r = await API.del(`/superadmin/member-courses/modules/${id}`);
    if (r) { Toast.success('Gelöscht'); renderContent(); }
  }

  async function addLesson(moduleId) {
    const title = prompt('Lektions-Titel:');
    if (!title || !title.trim()) return;
    const video = prompt('Video-URL (Bunny/YouTube/Vimeo, optional):') || '';
    const r = await API.post(`/superadmin/member-courses/modules/${moduleId}/lessons`, { title: title.trim(), video_url: video.trim() });
    if (r) { Toast.success('Lektion angelegt'); renderContent(); }
  }
  async function editLesson(id, moduleId) {
    const title = prompt('Lektions-Titel:');
    if (title === null) return;
    const video = prompt('Video-URL:');
    if (video === null) return;
    const payload = {};
    if (title.trim()) payload.title = title.trim();
    payload.video_url = video.trim();
    const r = await API.patch(`/superadmin/member-courses/lessons/${id}`, payload);
    if (r) { Toast.success('Aktualisiert'); renderContent(); }
  }
  async function delLesson(id) {
    if (!confirm('Lektion löschen?')) return;
    const r = await API.del(`/superadmin/member-courses/lessons/${id}`);
    if (r) { Toast.success('Gelöscht'); renderContent(); }
  }

  // ── Cover-Generierung (3D-Box sofort / KI ~30s) ────────────
  async function genCover(mode) {
    const title = document.getElementById('mc-title').value.trim();
    if (!title) { Toast.error('Bitte zuerst einen Titel eingeben'); return; }
    const desc = document.getElementById('mc-description').value.trim();
    const boxBtn = document.getElementById('mc-cover-box');
    const aiBtn = document.getElementById('mc-cover-ai');
    const btn = mode === 'ai' ? aiBtn : boxBtn;
    const orig = btn.textContent;
    boxBtn.disabled = true; aiBtn.disabled = true;
    btn.textContent = mode === 'ai' ? 'KI generiert… (~30s)' : 'Erstelle…';
    try {
      const r = await API.post('/superadmin/member-courses/cover-generate', { mode, title, description: desc });
      if (r && r.url) {
        document.getElementById('mc-thumb').value = r.url;
        renderCoverPrev(r.url);
        Toast.success(mode === 'ai' ? 'KI-Cover erstellt' : '3D-Box erstellt');
      }
    } catch (e) {
      Toast.error('Cover-Generierung fehlgeschlagen');
    }
    boxBtn.disabled = false; aiBtn.disabled = false; btn.textContent = orig;
  }

  // ── KI-Inhaltstext (Beschreibung / Sales-Headline) ─────────
  async function genAiText(field, targetId, btn) {
    const title = document.getElementById('mc-title').value.trim();
    if (!title) { Toast.error('Bitte zuerst einen Titel eingeben'); return; }
    const orig = btn.textContent;
    btn.disabled = true; btn.textContent = '⏳ KI schreibt...';
    try {
      const r = await API.post('/superadmin/member-courses/ai-text', { field, title });
      if (r && r.text) {
        document.getElementById(targetId).value = r.text;
        Toast.success('KI-Text eingefügt');
      }
    } catch (e) {
      Toast.error('KI-Text fehlgeschlagen');
    }
    btn.disabled = false; btn.textContent = orig;
  }

  // ── Modal-Wiring ───────────────────────────────────────────
  document.getElementById('mc-cover-box').onclick = () => genCover('box');
  document.getElementById('mc-cover-ai').onclick = () => genCover('ai');
  document.getElementById('mc-ai-desc').onclick = (e) => genAiText('description', 'mc-description', e.currentTarget);
  document.getElementById('mc-ai-headline').onclick = (e) => genAiText('sales_headline', 'mc-headline', e.currentTarget);
  document.getElementById('mc-free').onchange = applyFreeState;
  document.getElementById('mc-danke-copy').onclick = async () => {
    const link = document.getElementById('mc-danke-link').value;
    if (!link) { Toast.error('Bitte zuerst den Kurs speichern'); return; }
    try {
      await navigator.clipboard.writeText(link);
      Toast.success('Link kopiert');
    } catch (e) {
      const inp = document.getElementById('mc-danke-link');
      inp.select(); document.execCommand('copy');
      Toast.success('Link kopiert');
    }
  };
  document.getElementById('mc-add').onclick = openAdd;
  document.getElementById('mc-modal-close').onclick = () => document.getElementById('mc-modal').classList.add('hidden');
  document.getElementById('mc-modal-cancel').onclick = () => document.getElementById('mc-modal').classList.add('hidden');
  document.getElementById('mc-modal-save').onclick = save;
  document.getElementById('mc-modal').onclick = (e) => { if (e.target.id === 'mc-modal') document.getElementById('mc-modal').classList.add('hidden'); };
  document.getElementById('mc-content-close').onclick = () => { document.getElementById('mc-content').classList.add('hidden'); load(); };
  document.getElementById('mc-content-done').onclick = () => { document.getElementById('mc-content').classList.add('hidden'); load(); };
  document.getElementById('mc-content').onclick = (e) => { if (e.target.id === 'mc-content') { document.getElementById('mc-content').classList.add('hidden'); load(); } };

  load();
}

// Route registrieren
Router.add('/superadmin/member-courses', PageSuperAdminMemberCourses, { auth: true, superadmin: true });

// ── Sidebar-Link einfuegen (exakt nach Muster der Webinar-Patch) ──
(function () {
  const HREF = '/superadmin/member-courses';
  const LABEL = 'Mitglieder-Kurse';
  // Lucide "graduation-cap"
  const ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>';

  function injectLink() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;
    const nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (nav.querySelector('a[href="' + HREF + '"]')) return;

    const anchor = nav.querySelector('a[href="/superadmin/platform-courses"]')
                || nav.querySelector('a[href="/superadmin/tutorial-videos"]')
                || nav.querySelector('a[href="/superadmin/webinars"]')
                || nav.querySelector('a[href="/superadmin/seo"]')
                || nav.lastElementChild;
    if (!anchor) return;

    const cur = (typeof Router !== 'undefined' && Router.current) || location.pathname;
    const isActive = cur === HREF || cur.startsWith(HREF + '/');

    const a = document.createElement('a');
    a.href = HREF;
    a.setAttribute('data-link', '');
    if (isActive) a.classList.add('active');
    a.innerHTML = '<span class="icon">' + ICON + '</span> ' + LABEL;
    anchor.insertAdjacentElement('afterend', a);
  }

  const observer = new MutationObserver(() => injectLink());
  function start() {
    const app = document.getElementById('app');
    if (!app) return;
    observer.observe(app, { childList: true, subtree: true });
    injectLink();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
