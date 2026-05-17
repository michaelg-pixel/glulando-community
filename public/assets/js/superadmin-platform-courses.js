/**
 * superadmin-platform-courses.js v1.0
 *
 * SuperAdmin-Tab "Globale Kurse" - Plattform-eigene Videokurse,
 * die ueber Digistore24 an alle (oder ausgewaehlte) Tenants verkauft werden.
 *
 * Route: /superadmin/platform-courses
 * API:   /api/v1/superadmin/platform-courses/*
 */

async function PageSuperAdminPlatformCourses(_, el) {
  if (window.Layout && Layout.setTitle) Layout.setTitle('Globale Kurse');

  el.innerHTML = `
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;gap:8px;flex-wrap:wrap">
      <div>
        <h1 class="page-title" style="margin:0">🌍 Globale Kurse</h1>
        <p class="text-sm text-muted" style="margin-top:4px">Plattform-Kurse die du via Digistore24 an alle Tenants verkaufst.</p>
      </div>
      <button class="btn btn-primary" id="pc-add">+ Kurs anlegen</button>
    </div>
    <div id="pc-list"><div class="skeleton" style="height:240px;border-radius:12px"></div></div>

    <!-- Edit Modal -->
    <div id="pc-modal" class="modal-backdrop hidden">
      <div class="modal-content" style="max-width:560px">
        <div class="modal-header">
          <h3 id="pc-modal-title">Globalen Kurs anlegen</h3>
          <button class="btn btn-ghost btn-sm" id="pc-modal-close">×</button>
        </div>
        <div class="modal-body" style="display:flex;flex-direction:column;gap:12px">
          <div class="form-group">
            <label class="form-label">Titel *</label>
            <input class="form-input" id="pc-title" type="text" placeholder="z.B. Instagram Reels Masterclass">
          </div>
          <div class="form-group">
            <label class="form-label">Kategorie / Nische</label>
            <input class="form-input" id="pc-category" type="text" placeholder="z.B. Social Media, Finanzen, Fitness">
          </div>
          <div class="form-group">
            <label class="form-label">Beschreibung</label>
            <textarea class="form-input" id="pc-description" rows="2"></textarea>
          </div>
          <div class="form-group">
            <label class="form-label">Sales-Headline</label>
            <input class="form-input" id="pc-headline" type="text" placeholder="z.B. In 30 Tagen zur ersten viralen Reel">
          </div>
          <div class="form-group">
            <label class="form-label">Thumbnail-URL</label>
            <input class="form-input" id="pc-thumb" type="url" placeholder="https://...">
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div class="form-group">
              <label class="form-label">Preis (€)</label>
              <input class="form-input" id="pc-price" type="number" step="0.01" min="0" placeholder="197.00">
            </div>
            <div class="form-group">
              <label class="form-label">Abrechnung</label>
              <select class="form-input" id="pc-billing">
                <option value="one_time">Einmalig</option>
                <option value="monthly">Monatlich</option>
                <option value="yearly">Jährlich</option>
                <option value="lifetime">Lifetime</option>
              </select>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">DS24 Produkt-ID *</label>
            <input class="form-input" id="pc-ds24" type="text" placeholder="z.B. 564670">
          </div>
          <div class="form-group">
            <label class="form-label">DS24 Thank-You-URL</label>
            <input class="form-input" id="pc-thanks" type="url" placeholder="https://glulando.de/danke/...">
          </div>
          <div class="form-group">
            <label class="form-label">Externer Player-URL (optional)</label>
            <input class="form-input" id="pc-player" type="url" placeholder="z.B. Vimeo Showcase, externe Plattform">
          </div>
          <div class="form-group">
            <label class="form-label">Status</label>
            <select class="form-input" id="pc-status">
              <option value="draft">Entwurf</option>
              <option value="published">Veröffentlicht</option>
            </select>
          </div>
          <label style="display:flex;align-items:center;gap:8px;font-size:14px;cursor:pointer">
            <input type="checkbox" id="pc-visible-all" checked>
            <span>Für alle Tenants sichtbar</span>
          </label>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" id="pc-modal-cancel">Abbrechen</button>
          <button class="btn btn-primary" id="pc-modal-save">Speichern</button>
        </div>
      </div>
    </div>
  `;

  let editingId = null;

  async function load() {
    const r = await API.get('/superadmin/platform-courses');
    const list = document.getElementById('pc-list');
    if (!r || !r.courses) { list.innerHTML = '<div class="text-sm text-muted">Konnte Liste nicht laden.</div>'; return; }
    if (r.courses.length === 0) {
      list.innerHTML = `
        <div class="card" style="padding:32px;text-align:center;color:var(--muted,#888)">
          Noch keine globalen Kurse angelegt.<br><br>
          <button class="btn btn-primary" onclick="document.getElementById('pc-add').click()">+ Ersten Kurs anlegen</button>
        </div>`;
      return;
    }
    list.innerHTML = `
      <div style="display:flex;flex-direction:column;gap:10px">
        ${r.courses.map(c => renderCard(c)).join('')}
      </div>`;
    list.querySelectorAll('.pc-edit').forEach(b => b.onclick = () => openEdit(parseInt(b.dataset.id)));
    list.querySelectorAll('.pc-del').forEach(b => b.onclick = () => doDelete(parseInt(b.dataset.id), b.dataset.title));
  }

  function renderCard(c) {
    const billing = { one_time:'Einmalig', monthly:'Monatlich', yearly:'Jährlich', lifetime:'Lifetime' }[c.billing_type] || 'Einmalig';
    const status = c.status === 'published'
      ? '<span class="badge badge-success">✓ Live</span>'
      : '<span class="badge badge-neutral">Entwurf</span>';
    const ds24 = c.digistore_product_id
      ? `<span class="badge" style="background:#f59e0b;color:#fff">DS24: ${H.esc(c.digistore_product_id)}</span>`
      : '<span class="badge badge-danger">DS24 fehlt</span>';
    const price = c.price ? parseFloat(c.price).toFixed(2) + ' €' : '—';
    const cat = c.category ? `<span class="badge">${H.esc(c.category)}</span>` : '';
    const thumb = c.thumbnail_url
      ? `<img src="${H.esc(c.thumbnail_url)}" style="width:80px;height:50px;object-fit:cover;border-radius:6px;flex-shrink:0" onerror="this.style.display='none'">`
      : `<div style="width:80px;height:50px;background:#eef;border-radius:6px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:24px">📚</div>`;

    return `
      <div class="card" style="padding:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
        ${thumb}
        <div style="flex:1;min-width:200px">
          <div style="font-weight:600;margin-bottom:4px">${H.esc(c.title)}</div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;font-size:12px;align-items:center">
            ${status} ${cat} <span class="badge">${billing}</span> ${ds24}
            <span style="color:var(--muted,#666)">${price}</span>
            ${c.tenant_count > 0 ? `<span class="badge">${c.tenant_count} Tenants</span>` : ''}
          </div>
        </div>
        <div style="display:flex;gap:6px;flex-shrink:0">
          <button class="btn btn-secondary btn-sm pc-edit" data-id="${c.id}">Bearbeiten</button>
          <button class="btn btn-danger btn-sm pc-del" data-id="${c.id}" data-title="${H.esc(c.title)}">Löschen</button>
        </div>
      </div>`;
  }

  function openAdd() {
    editingId = null;
    document.getElementById('pc-modal-title').textContent = 'Globalen Kurs anlegen';
    ['title','category','description','headline','thumb','price','ds24','thanks','player'].forEach(k => {
      document.getElementById('pc-' + k).value = '';
    });
    document.getElementById('pc-billing').value = 'one_time';
    document.getElementById('pc-status').value = 'draft';
    document.getElementById('pc-visible-all').checked = true;
    document.getElementById('pc-modal').classList.remove('hidden');
  }

  async function openEdit(id) {
    const r = await API.get(`/superadmin/platform-courses/${id}`);
    if (!r || !r.course) { Toast.error('Konnte Kurs nicht laden'); return; }
    const c = r.course;
    editingId = id;
    document.getElementById('pc-modal-title').textContent = 'Kurs bearbeiten';
    document.getElementById('pc-title').value = c.title || '';
    document.getElementById('pc-category').value = c.category || '';
    document.getElementById('pc-description').value = c.description || '';
    document.getElementById('pc-headline').value = c.sales_headline || '';
    document.getElementById('pc-thumb').value = c.thumbnail_url || '';
    document.getElementById('pc-price').value = c.price || '';
    document.getElementById('pc-billing').value = c.billing_type || 'one_time';
    document.getElementById('pc-ds24').value = c.digistore_product_id || '';
    document.getElementById('pc-thanks').value = c.ds24_thankyou_url || '';
    document.getElementById('pc-player').value = c.external_player_url || '';
    document.getElementById('pc-status').value = c.status || 'draft';
    document.getElementById('pc-visible-all').checked = !!c.visible_to_all_tenants;
    document.getElementById('pc-modal').classList.remove('hidden');
  }

  async function save() {
    const payload = {
      title: document.getElementById('pc-title').value.trim(),
      category: document.getElementById('pc-category').value.trim(),
      description: document.getElementById('pc-description').value.trim(),
      sales_headline: document.getElementById('pc-headline').value.trim(),
      thumbnail_url: document.getElementById('pc-thumb').value.trim(),
      price: parseFloat(document.getElementById('pc-price').value) || null,
      billing_type: document.getElementById('pc-billing').value,
      digistore_product_id: document.getElementById('pc-ds24').value.trim(),
      ds24_thankyou_url: document.getElementById('pc-thanks').value.trim(),
      external_player_url: document.getElementById('pc-player').value.trim(),
      status: document.getElementById('pc-status').value,
      visible_to_all_tenants: document.getElementById('pc-visible-all').checked ? 1 : 0,
    };
    if (!payload.title) { Toast.error('Titel erforderlich'); return; }

    const btn = document.getElementById('pc-modal-save');
    btn.disabled = true; btn.textContent = 'Speichert...';
    const r = editingId
      ? await API.patch(`/superadmin/platform-courses/${editingId}`, payload)
      : await API.post('/superadmin/platform-courses', payload);
    btn.disabled = false; btn.textContent = 'Speichern';
    if (r) {
      Toast.success(editingId ? 'Aktualisiert' : 'Angelegt');
      document.getElementById('pc-modal').classList.add('hidden');
      load();
    }
  }

  async function doDelete(id, title) {
    if (!confirm(`Globalen Kurs "${title}" wirklich löschen?`)) return;
    const r = await API.del(`/superadmin/platform-courses/${id}`);
    if (r) { Toast.success('Gelöscht'); load(); }
  }

  document.getElementById('pc-add').onclick = openAdd;
  document.getElementById('pc-modal-close').onclick = () => document.getElementById('pc-modal').classList.add('hidden');
  document.getElementById('pc-modal-cancel').onclick = () => document.getElementById('pc-modal').classList.add('hidden');
  document.getElementById('pc-modal-save').onclick = save;
  document.getElementById('pc-modal').onclick = (e) => {
    if (e.target.id === 'pc-modal') document.getElementById('pc-modal').classList.add('hidden');
  };

  load();
}

// Route registrieren
if (window.Router && Router.add) {
  Router.add('/superadmin/platform-courses', PageSuperAdminPlatformCourses, { auth: true, superadmin: true });
}

// Sidebar-Link injizieren (nach Tenants oder Features)
(function ensureSidebarLink() {
  function tryInject() {
    if (document.getElementById('sa-link-platform-courses')) return true;
    // Suche nach existierendem Sidebar-Item (z.B. Tutorial-Videos)
    const sidebar = document.querySelector('#superadmin-sidebar, [data-superadmin-sidebar], aside.superadmin-nav');
    if (!sidebar) return false;
    // Finde ein bestehendes <a> als Template
    const refLink = sidebar.querySelector('a[href*="/superadmin/tutorial-videos"], a[href*="/superadmin/features"]');
    if (!refLink) return false;
    const link = refLink.cloneNode(true);
    link.id = 'sa-link-platform-courses';
    link.setAttribute('href', '#/superadmin/platform-courses');
    // Text und Icon ersetzen
    const textNode = Array.from(link.childNodes).find(n => n.nodeType === 3 && n.textContent.trim());
    if (textNode) textNode.textContent = ' Globale Kurse ';
    const span = link.querySelector('span');
    if (span) span.textContent = '🌍 Globale Kurse';
    refLink.parentNode.insertBefore(link, refLink.nextSibling);
    return true;
  }
  if (tryInject()) return;
  const mo = new MutationObserver(() => { if (tryInject()) mo.disconnect(); });
  mo.observe(document.body, { childList: true, subtree: true });
})();
