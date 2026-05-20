/**
 * superadmin-wp-plugins.js v1.1 — Phase 1
 * v1.1: Router-Conditional fix (window.Router → typeof Router) + Sidebar-Inject
 *       passt sich an echte nav.sidebar Struktur an.
 *
 * SuperAdmin: WP-Plugin-Katalog (CRUD)
 * Route:   /superadmin/wp-plugins
 * API:     /api/v1/superadmin/wp-plugins/*
 * Doku:    docs/WP_PLUGIN_MANAGER.md
 */

async function PageSuperAdminWpPlugins(_, el) {
  if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('WP-Plugins');

  el.innerHTML = `
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;gap:8px;flex-wrap:wrap">
      <div>
        <h1 class="page-title" style="margin:0">🔌 WP-Plugins</h1>
        <p class="text-sm text-muted" style="margin-top:4px">Verwalte deine WordPress-Plugins, die du via DS24 verkaufst.</p>
      </div>
      <button class="btn btn-primary" id="wpp-add">+ Plugin anlegen</button>
    </div>
    <div id="wpp-list"><div class="skeleton" style="height:240px;border-radius:12px"></div></div>

    <div id="wpp-modal" class="modal-backdrop hidden">
      <div class="modal-content" style="max-width:580px">
        <div class="modal-header">
          <h3 id="wpp-modal-title">Plugin anlegen</h3>
          <button class="btn btn-ghost btn-sm" id="wpp-modal-close">×</button>
        </div>
        <div class="modal-body" style="display:flex;flex-direction:column;gap:12px">
          <div class="form-group">
            <label class="form-label">Name *</label>
            <input class="form-input" id="wpp-name" type="text" placeholder="z.B. DigitalVault AI">
          </div>
          <div class="form-group">
            <label class="form-label">Slug * <span class="text-sm text-muted">(a-z, 0-9, "-")</span></label>
            <input class="form-input" id="wpp-slug" type="text" placeholder="digitalvault-ai">
          </div>
          <div class="form-group">
            <label class="form-label">Beschreibung</label>
            <textarea class="form-input" id="wpp-description" rows="2"></textarea>
          </div>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
            <div class="form-group">
              <label class="form-label">Aktuelle Version</label>
              <input class="form-input" id="wpp-version" type="text" placeholder="1.0.0">
            </div>
            <div class="form-group">
              <label class="form-label">Status</label>
              <select class="form-input" id="wpp-status">
                <option value="beta">Beta</option>
                <option value="active">Aktiv</option>
                <option value="disabled">Deaktiviert</option>
              </select>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">DS24 Produkt-ID</label>
            <input class="form-input" id="wpp-ds24" type="text" placeholder="z.B. 567890">
          </div>
          <div class="form-group">
            <label class="form-label">Verknüpfter Kurs (Schulungs-/Bonus-Kurs)</label>
            <select class="form-input" id="wpp-course">
              <option value="">— Kein Kurs verknüpfen —</option>
            </select>
            <div class="text-sm text-muted mt-1">Kurs aus deiner Community auswählen. Käufer bekommt automatisch Zugang.</div>
          </div>
          <div class="form-group">
            <label class="form-label">Pläne (JSON, optional)</label>
            <textarea class="form-input" id="wpp-plans" rows="3" placeholder='{"starter":{"price":47},"pro":{"price":97,"billing":"yearly"}}'></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" id="wpp-modal-cancel">Abbrechen</button>
          <button class="btn btn-primary" id="wpp-modal-save">Speichern</button>
        </div>
      </div>
    </div>
  `;

  let editingId = null;
  let coursesCache = [];

  async function loadCourses() {
    const r = await API.get('/superadmin/wp-plugins/courses-available');
    coursesCache = (r && r.courses) ? r.courses : [];
    const sel = document.getElementById('wpp-course');
    if (!sel) return;
    sel.innerHTML = '<option value="">— Kein Kurs verknüpfen —</option>' +
      coursesCache.map(c => {
        const badge = c.status === 'published' ? '' : ' (Entwurf)';
        return `<option value="${c.id}">${H.esc(c.title)}${H.esc(badge)} — #${c.id}</option>`;
      }).join('');
  }

  async function load() {
    const r = await API.get('/superadmin/wp-plugins');
    const list = document.getElementById('wpp-list');
    if (!r || !r.plugins) {
      list.innerHTML = '<div class="text-sm text-muted">Konnte Plugins nicht laden.</div>';
      return;
    }
    if (r.plugins.length === 0) {
      list.innerHTML = `
        <div class="card" style="padding:32px;text-align:center;color:var(--muted,#888)">
          Noch keine Plugins angelegt.<br><br>
          <button class="btn btn-primary" onclick="document.getElementById('wpp-add').click()">+ Erstes Plugin anlegen</button>
        </div>`;
      return;
    }
    list.innerHTML = `<div style="display:flex;flex-direction:column;gap:10px">
      ${r.plugins.map(p => renderCard(p)).join('')}
    </div>`;
    list.querySelectorAll('.wpp-edit').forEach(b => b.onclick = () => openEdit(parseInt(b.dataset.id)));
    list.querySelectorAll('.wpp-del').forEach(b => b.onclick = () => doDelete(parseInt(b.dataset.id), b.dataset.name));
  }

  function renderCard(p) {
    const statusBadge = {
      active:   '<span class="badge badge-success">✓ Aktiv</span>',
      beta:     '<span class="badge" style="background:#f59e0b;color:#fff">Beta</span>',
      disabled: '<span class="badge badge-neutral">Deaktiviert</span>',
    }[p.status] || '';

    const ds24 = p.ds24_product_id
      ? `<span class="badge" style="background:#0ea5e9;color:#fff">DS24: ${H.esc(p.ds24_product_id)}</span>`
      : '<span class="badge badge-danger">DS24 fehlt</span>';

    const course = p.linked_course_id
      ? `<span class="badge" style="background:#8b5cf6;color:#fff">📚 ${H.esc(p.linked_course_title || ('Kurs #' + p.linked_course_id))}</span>`
      : '<span class="badge badge-neutral">Kein Kurs</span>';

    const version = p.current_version
      ? `<span class="badge">v${H.esc(p.current_version)}</span>`
      : '';

    const licenses = `<span class="text-sm" style="color:var(--muted,#666)">
      ${p.active_license_count}/${p.license_count} Lizenzen aktiv
    </span>`;

    return `
      <div class="card" style="padding:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
        <div style="width:54px;height:54px;background:linear-gradient(135deg,#1E3A8A,#1E40AF);border-radius:10px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:22px">🔌</div>
        <div style="flex:1;min-width:200px">
          <div style="font-weight:600;margin-bottom:4px">${H.esc(p.name)}
            <span style="font-weight:400;color:var(--muted,#666);font-size:13px;">/${H.esc(p.slug)}</span>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;font-size:12px;align-items:center">
            ${statusBadge} ${version} ${ds24} ${course} ${licenses}
          </div>
        </div>
        <div style="display:flex;gap:6px;flex-shrink:0">
          <button class="btn btn-secondary btn-sm wpp-edit" data-id="${p.id}">Bearbeiten</button>
          <button class="btn btn-danger btn-sm wpp-del" data-id="${p.id}" data-name="${H.esc(p.name)}">Löschen</button>
        </div>
      </div>`;
  }

  function resetModal() {
    ['name','slug','description','version','ds24','plans'].forEach(k =>
      document.getElementById('wpp-' + k).value = ''
    );
    document.getElementById('wpp-status').value = 'beta';
    document.getElementById('wpp-course').value = '';
  }

  function openAdd() {
    editingId = null;
    document.getElementById('wpp-modal-title').textContent = 'Plugin anlegen';
    resetModal();
    document.getElementById('wpp-modal').classList.remove('hidden');
  }

  async function openEdit(id) {
    const r = await API.get('/superadmin/wp-plugins/' + id);
    if (!r || !r.plugin) { Toast.error('Plugin nicht ladbar'); return; }
    const p = r.plugin;
    editingId = id;
    document.getElementById('wpp-modal-title').textContent = 'Plugin bearbeiten';
    document.getElementById('wpp-name').value        = p.name || '';
    document.getElementById('wpp-slug').value        = p.slug || '';
    document.getElementById('wpp-description').value = p.description || '';
    document.getElementById('wpp-version').value     = p.current_version || '';
    document.getElementById('wpp-status').value      = p.status || 'beta';
    document.getElementById('wpp-ds24').value        = p.ds24_product_id || '';
    document.getElementById('wpp-course').value      = p.linked_course_id || '';
    document.getElementById('wpp-plans').value       = p.plans ? JSON.stringify(p.plans, null, 2) : '';
    document.getElementById('wpp-modal').classList.remove('hidden');
  }

  async function save() {
    const plansRaw = document.getElementById('wpp-plans').value.trim();
    let plansParsed = null;
    if (plansRaw) {
      try { plansParsed = JSON.parse(plansRaw); }
      catch (e) { Toast.error('Pl\u00e4ne: JSON ung\u00fcltig'); return; }
    }
    const courseVal = document.getElementById('wpp-course').value;

    const payload = {
      name:             document.getElementById('wpp-name').value.trim(),
      slug:             document.getElementById('wpp-slug').value.trim().toLowerCase(),
      description:      document.getElementById('wpp-description').value.trim(),
      current_version:  document.getElementById('wpp-version').value.trim(),
      status:           document.getElementById('wpp-status').value,
      ds24_product_id:  document.getElementById('wpp-ds24').value.trim(),
      linked_course_id: courseVal ? parseInt(courseVal) : null,
      plans:            plansParsed,
    };
    if (!payload.name) { Toast.error('Name erforderlich'); return; }
    if (!payload.slug) { Toast.error('Slug erforderlich'); return; }

    const btn = document.getElementById('wpp-modal-save');
    btn.disabled = true; btn.textContent = 'Speichert...';
    const r = editingId
      ? await API.patch('/superadmin/wp-plugins/' + editingId, payload)
      : await API.post('/superadmin/wp-plugins', payload);
    btn.disabled = false; btn.textContent = 'Speichern';
    if (r) {
      Toast.success(editingId ? 'Aktualisiert' : 'Angelegt');
      document.getElementById('wpp-modal').classList.add('hidden');
      load();
    }
  }

  async function doDelete(id, name) {
    if (!confirm(`Plugin "${name}" wirklich l\u00f6schen?`)) return;
    const r = await API.del('/superadmin/wp-plugins/' + id);
    if (r) { Toast.success('Gel\u00f6scht'); load(); }
  }

  document.getElementById('wpp-add').onclick          = openAdd;
  document.getElementById('wpp-modal-close').onclick  = () => document.getElementById('wpp-modal').classList.add('hidden');
  document.getElementById('wpp-modal-cancel').onclick = () => document.getElementById('wpp-modal').classList.add('hidden');
  document.getElementById('wpp-modal-save').onclick   = save;
  document.getElementById('wpp-modal').onclick = (e) => {
    if (e.target.id === 'wpp-modal') document.getElementById('wpp-modal').classList.add('hidden');
  };

  document.getElementById('wpp-name').addEventListener('blur', () => {
    const slugEl = document.getElementById('wpp-slug');
    if (slugEl.value.trim()) return;
    const v = document.getElementById('wpp-name').value
      .toLowerCase()
      .replace(/\u00e4/g, 'ae').replace(/\u00f6/g, 'oe').replace(/\u00fc/g, 'ue').replace(/\u00df/g, 'ss')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-|-$/g, '');
    slugEl.value = v;
  });

  loadCourses();
  load();
}

// ── Route registrieren (Pattern wie superadmin-tenants.js) ─────────────
if (typeof Router !== 'undefined' && Router.add) {
  Router.add('/superadmin/wp-plugins', PageSuperAdminWpPlugins, { auth: true, superadmin: true });
  console.log('[sa-wp-plugins v1.1] Route registered');
} else {
  console.error('[sa-wp-plugins v1.1] Router not available!');
}

// ── Sidebar-Link injizieren (persistent via MutationObserver, da
//    Layout.shell bei jedem Page-Switch die Sidebar neu rendert) ────────
(function ensureSidebarLink() {
  const PLUG_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/><path d="M8 12h8M12 8v8"/></svg>';

  function inject() {
    // Nur fuer SuperAdmin, und nur wenn Sidebar gerendert ist
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;
    if (document.getElementById('sa-link-wp-plugins')) return;

    // Referenz-Link: Tutorial-Videos (gleicher Bereich)
    const refLink = document.querySelector('nav.sidebar a[href="/superadmin/tutorial-videos"][data-link]');
    if (!refLink) return;

    const link = document.createElement('a');
    link.id = 'sa-link-wp-plugins';
    link.href = '/superadmin/wp-plugins';
    link.setAttribute('data-link', '');
    link.innerHTML = '<span class="icon">' + PLUG_SVG + '</span> WP-Plugins';

    refLink.parentNode.insertBefore(link, refLink.nextSibling);
  }

  // Persistenter Observer: feuert bei jedem Layout-Rebuild neu
  const mo = new MutationObserver(inject);
  mo.observe(document.body, { childList: true, subtree: true });
  // Initial-Versuch falls Sidebar schon da
  inject();
})();
