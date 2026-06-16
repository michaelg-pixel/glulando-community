/**
 * superadmin-wp-plugins.js v1.8 — Plan-Builder Bugfixes
 * v1.8 (16.06.2026): - target_webapp_id direkt im save()-payload aus dem
 *                      Ziel-Community-Dropdown (#wpp-target-webapp) lesen.
 *                      Vorher kam der Wert nur ueber den fragilen API-Monkey-
 *                      patch des target-patch.js — bei dem das Feld manchmal
 *                      nicht mitgesendet wurde (Hook-Timing). Jetzt robust.
 * v1.7 (20.05.2026): - Komma als Dezimaltrenner akzeptieren (47,50 -> 47.5)
 *                    - Doppelte Plan-Namen erzeugen eindeutige Keys (pro, pro-2)
 *                    - Umlaute im Key korrekt mappen (ae/oe/ue/ss)
 *                    - NaN-Schutz beim Preis
 *                    - input type=text + inputmode=decimal (mobile Keyboard ok)
 * v1.6: JSON-Textfeld -> User-Friendly Plan-Builder
 * v1.5: heller Cover-Style + Checkerboard-Preview
 * v1.4: 401 fix — State.token + API.base + credentials:include
 * v1.3: direkter fetch ohne Retry (150s Timeout) + Hochformat 3:4 + DS24-Download
 * v1.2: KI-Cover-Generator + Thank-You-Text + Danke-URL-Copy
 * v1.1: Router-Conditional fix + Sidebar-Inject
 */

async function PageSuperAdminWpPlugins(_, el) {
  if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('WP-Plugins');

  const CHECKER_BG = "background-image:linear-gradient(45deg,#e2e8f0 25%,transparent 25%),linear-gradient(-45deg,#e2e8f0 25%,transparent 25%),linear-gradient(45deg,transparent 75%,#e2e8f0 75%),linear-gradient(-45deg,transparent 75%,#e2e8f0 75%);background-size:14px 14px;background-position:0 0,0 7px,7px -7px,-7px 0px;background-color:#fff;";

  el.innerHTML = `
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;gap:8px;flex-wrap:wrap">
      <div>
        <h1 class="page-title" style="margin:0">\u{1F50C} WP-Plugins</h1>
        <p class="text-sm text-muted" style="margin-top:4px">Verwalte deine WordPress-Plugins, die du via DS24 verkaufst.</p>
      </div>
      <button class="btn btn-primary" id="wpp-add">+ Plugin anlegen</button>
    </div>
    <div id="wpp-list"><div class="skeleton" style="height:240px;border-radius:12px"></div></div>

    <div id="wpp-modal" class="modal-backdrop hidden">
      <div class="modal-content" style="max-width:660px">
        <div class="modal-header">
          <h3 id="wpp-modal-title">Plugin anlegen</h3>
          <button class="btn btn-ghost btn-sm" id="wpp-modal-close">\u00d7</button>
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
            <label class="form-label">Verkn\u00fcpfter Kurs (Schulungs-/Bonus-Kurs)</label>
            <select class="form-input" id="wpp-course">
              <option value="">\u2014 Kein Kurs verkn\u00fcpfen \u2014</option>
            </select>
            <div class="text-sm text-muted mt-1">Kurs aus deiner Community ausw\u00e4hlen. K\u00e4ufer bekommt automatisch Zugang.</div>
          </div>

          <div style="margin-top:8px;padding:14px;background:#fafaf7;border:1px solid #ececea;border-radius:10px">
            <div style="font-weight:600;font-size:14px;margin-bottom:10px;display:flex;align-items:center;gap:6px">
              \u{1F381} DS24-Danke-Seite
            </div>

            <div class="form-group" style="margin-bottom:10px">
              <label class="form-label">3D-Produktcover (Hochformat, transparent)</label>
              <div id="wpp-cover-wrap" style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap">
                <div id="wpp-cover-preview" data-empty="1" style="width:135px;height:180px;background:#f1f5f9;border:1px dashed #cbd5e1;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:11px;text-align:center;padding:8px;flex-shrink:0">Kein Cover</div>
                <div style="flex:1;min-width:200px;display:flex;flex-direction:column;gap:8px">
                  <button type="button" class="btn btn-secondary btn-sm" id="wpp-cover-gen">\u{1F3A8} KI-Cover generieren</button>
                  <a id="wpp-cover-dl-ds24" class="btn btn-primary btn-sm" download style="display:none;text-align:center;font-size:12px">\u2B07 Download f\u00fcr DS24 (500\u00d7667 PNG)</a>
                  <a id="wpp-cover-dl-full" class="btn btn-ghost btn-sm" download style="display:none;text-align:center;font-size:12px">\u2B07 Original (768\u00d71024 PNG)</a>
                  <div class="text-sm text-muted" style="font-size:11.5px;line-height:1.4">
                    Hochformat 3:4, hell &amp; freundlich, <strong>transparenter Hintergrund</strong>. KI-Generierung ~30-60 Sek \u00fcber deine API-Keys.
                  </div>
                </div>
              </div>
              <input type="hidden" id="wpp-cover-url">
              <input type="hidden" id="wpp-cover-url-ds24">
            </div>

            <div class="form-group" style="margin-bottom:0">
              <label class="form-label">Optionaler Text auf Danke-Seite</label>
              <textarea class="form-input" id="wpp-thank-you-text" rows="3" placeholder="z.B. Zus\u00e4tzlicher Hinweis f\u00fcr den K\u00e4ufer, Setup-Anleitung in Stichpunkten\u2026"></textarea>
              <div class="text-sm text-muted mt-1">Optional. Erscheint zus\u00e4tzlich zum Standard-Lizenz-Hinweis. Max. 5000 Zeichen.</div>
            </div>

            <div id="wpp-danke-link-wrap" style="margin-top:12px;display:none">
              <label class="form-label" style="font-size:12px">\u00d6ffentliche Danke-URL f\u00fcr DS24:</label>
              <div style="display:flex;gap:6px;align-items:center">
                <input type="text" id="wpp-danke-url" class="form-input" readonly style="font-size:12px;flex:1">
                <button type="button" class="btn btn-secondary btn-sm" id="wpp-danke-copy">\u{1F4CB} Kopieren</button>
              </div>
            </div>
          </div>

          <!-- Plan-Builder -->
          <div class="form-group">
            <label class="form-label">Pl\u00e4ne</label>
            <div id="wpp-plans-list" style="display:flex;flex-direction:column;gap:8px"></div>
            <button type="button" class="btn btn-secondary btn-sm" id="wpp-plans-add" style="margin-top:8px">+ Plan hinzuf\u00fcgen</button>
            <div class="text-sm text-muted mt-1" style="font-size:11.5px">Optional. Lass leer wenn nur ein einziger Preis via DS24-Produkt-ID l\u00e4uft.</div>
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

  // ── Plan-Builder ────────────────────────────────────────────────
  function makePlanKey(name) {
    return name.toLowerCase()
      .replace(/\u00e4/g, 'ae').replace(/\u00f6/g, 'oe')
      .replace(/\u00fc/g, 'ue').replace(/\u00df/g, 'ss')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-|-$/g, '');
  }

  function addPlanRow(data) {
    data = data || {};
    const row = document.createElement('div');
    row.className = 'wpp-plan-row';
    row.style.cssText = 'display:flex;gap:6px;align-items:center;flex-wrap:wrap;padding:8px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px';
    const priceParsed = parseFloat(data.price);
    const priceVal = !isNaN(priceParsed) ? priceParsed : '';
    row.innerHTML = `
      <input type="text" class="form-input wpp-plan-name" placeholder="Name (z.B. Starter)" value="${H.esc(data.name || '')}" style="flex:1;min-width:120px;font-size:13px">
      <input type="text" inputmode="decimal" class="form-input wpp-plan-price" placeholder="Preis" value="${priceVal}" style="width:100px;font-size:13px">
      <select class="form-input wpp-plan-billing" style="width:130px;font-size:13px">
        <option value="once">einmalig</option>
        <option value="monthly">monatlich</option>
        <option value="yearly">j\u00e4hrlich</option>
      </select>
      <button type="button" class="btn btn-ghost btn-sm wpp-plan-del" title="Plan entfernen" style="color:#dc2626;padding:4px 10px">\u2715</button>
    `;
    row.querySelector('.wpp-plan-billing').value = data.billing || 'once';
    row.querySelector('.wpp-plan-del').onclick = () => row.remove();
    document.getElementById('wpp-plans-list').appendChild(row);
  }

  function plansToObject() {
    const out = {};
    document.querySelectorAll('#wpp-plans-list .wpp-plan-row').forEach(r => {
      const name = r.querySelector('.wpp-plan-name').value.trim();
      // Komma -> Punkt fuer deutsche Eingaben
      const priceRaw = r.querySelector('.wpp-plan-price').value.trim().replace(',', '.');
      const billing = r.querySelector('.wpp-plan-billing').value;
      if (!name) return;

      // Eindeutigen Key generieren (verhindert dass doppelte Namen sich ueberschreiben)
      const baseKey = makePlanKey(name) || 'plan';
      let key = baseKey;
      let i = 2;
      while (out[key]) { key = baseKey + '-' + i; i++; }

      const plan = { label: name };
      if (priceRaw !== '') {
        const price = parseFloat(priceRaw);
        if (!isNaN(price) && price >= 0) plan.price = price;
      }
      if (billing && billing !== 'once') plan.billing = billing;

      out[key] = plan;
    });
    return Object.keys(out).length ? out : null;
  }

  function objectToPlans(obj) {
    document.getElementById('wpp-plans-list').innerHTML = '';
    if (!obj || typeof obj !== 'object') return;
    Object.keys(obj).forEach(key => {
      const v = obj[key] || {};
      addPlanRow({
        name: v.label || key,
        price: v.price,
        billing: v.billing || 'once',
      });
    });
  }

  // ── Restliche Logik (Courses, Liste, Cover, Save) ───────────────
  async function loadCourses() {
    const r = await API.get('/superadmin/wp-plugins/courses-available');
    coursesCache = (r && r.courses) ? r.courses : [];
    const sel = document.getElementById('wpp-course');
    if (!sel) return;
    sel.innerHTML = '<option value="">\u2014 Kein Kurs verkn\u00fcpfen \u2014</option>' +
      coursesCache.map(c => {
        const badge = c.status === 'published' ? '' : ' (Entwurf)';
        return `<option value="${c.id}">${H.esc(c.title)}${H.esc(badge)} \u2014 #${c.id}</option>`;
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
      active:   '<span class="badge badge-success">\u2713 Aktiv</span>',
      beta:     '<span class="badge" style="background:#f59e0b;color:#fff">Beta</span>',
      disabled: '<span class="badge badge-neutral">Deaktiviert</span>',
    }[p.status] || '';

    const ds24 = p.ds24_product_id
      ? `<span class="badge" style="background:#0ea5e9;color:#fff">DS24: ${H.esc(p.ds24_product_id)}</span>`
      : '<span class="badge badge-danger">DS24 fehlt</span>';

    const course = p.linked_course_id
      ? `<span class="badge" style="background:#8b5cf6;color:#fff">\u{1F4DA} ${H.esc(p.linked_course_title || ('Kurs #' + p.linked_course_id))}</span>`
      : '<span class="badge badge-neutral">Kein Kurs</span>';

    const version = p.current_version ? `<span class="badge">v${H.esc(p.current_version)}</span>` : '';
    const coverBadge = p.cover_url ? '<span class="badge" style="background:#10b981;color:#fff">\u{1F3A8} Cover</span>' : '';
    const licenses = `<span class="text-sm" style="color:var(--muted,#666)">${p.active_license_count}/${p.license_count} Lizenzen aktiv</span>`;

    const thumb = p.cover_url
      ? `<img src="${H.esc(p.cover_url)}" alt="" style="width:48px;height:64px;object-fit:contain;border-radius:8px;flex-shrink:0;background:#f8fafc;padding:2px">`
      : '<div style="width:48px;height:64px;background:linear-gradient(135deg,#dbeafe,#e0e7ff);border-radius:8px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:22px">\u{1F50C}</div>';

    return `
      <div class="card" style="padding:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
        ${thumb}
        <div style="flex:1;min-width:200px">
          <div style="font-weight:600;margin-bottom:4px">${H.esc(p.name)}
            <span style="font-weight:400;color:var(--muted,#666);font-size:13px;">/${H.esc(p.slug)}</span>
          </div>
          <div style="display:flex;gap:6px;flex-wrap:wrap;font-size:12px;align-items:center">
            ${statusBadge} ${version} ${ds24} ${course} ${coverBadge} ${licenses}
          </div>
        </div>
        <div style="display:flex;gap:6px;flex-shrink:0">
          <button class="btn btn-secondary btn-sm wpp-edit" data-id="${p.id}">Bearbeiten</button>
          <button class="btn btn-danger btn-sm wpp-del" data-id="${p.id}" data-name="${H.esc(p.name)}">L\u00f6schen</button>
        </div>
      </div>`;
  }

  function resetModal() {
    ['name','slug','description','version','ds24','thank-you-text'].forEach(k =>
      document.getElementById('wpp-' + k).value = ''
    );
    document.getElementById('wpp-status').value = 'beta';
    document.getElementById('wpp-course').value = '';
    document.getElementById('wpp-cover-url').value = '';
    document.getElementById('wpp-cover-url-ds24').value = '';
    document.getElementById('wpp-plans-list').innerHTML = '';
    renderCoverPreview('', '');
    document.getElementById('wpp-danke-link-wrap').style.display = 'none';
  }

  function renderCoverPreview(url, urlDs24) {
    const wrap = document.getElementById('wpp-cover-preview');
    const dlDs24 = document.getElementById('wpp-cover-dl-ds24');
    const dlFull = document.getElementById('wpp-cover-dl-full');
    if (url) {
      wrap.innerHTML = `<img src="${H.esc(url)}" alt="Cover" style="width:100%;height:100%;object-fit:contain;border-radius:10px">`;
      wrap.style.cssText = `width:135px;height:180px;border-radius:10px;flex-shrink:0;padding:4px;border:1px solid #e2e8f0;${CHECKER_BG}`;
      dlDs24.href = urlDs24 || url;
      dlDs24.style.display = 'inline-flex';
      dlFull.href = url;
      dlFull.style.display = 'inline-flex';
    } else {
      wrap.innerHTML = 'Kein Cover';
      wrap.style.cssText = 'width:135px;height:180px;background:#f1f5f9;border:1px dashed #cbd5e1;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:11px;text-align:center;padding:8px;flex-shrink:0';
      dlDs24.style.display = 'none';
      dlDs24.href = '#';
      dlFull.style.display = 'none';
      dlFull.href = '#';
    }
  }

  function updateDankeLink(slug) {
    const wrap = document.getElementById('wpp-danke-link-wrap');
    const input = document.getElementById('wpp-danke-url');
    if (slug) {
      input.value = `https://glulando.de/plugin/danke/${slug}`;
      wrap.style.display = 'block';
    } else {
      wrap.style.display = 'none';
    }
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
    document.getElementById('wpp-name').value           = p.name || '';
    document.getElementById('wpp-slug').value           = p.slug || '';
    document.getElementById('wpp-description').value    = p.description || '';
    document.getElementById('wpp-version').value        = p.current_version || '';
    document.getElementById('wpp-status').value         = p.status || 'beta';
    document.getElementById('wpp-ds24').value           = p.ds24_product_id || '';
    document.getElementById('wpp-course').value         = p.linked_course_id || '';
    document.getElementById('wpp-cover-url').value      = p.cover_url || '';
    document.getElementById('wpp-cover-url-ds24').value = '';
    document.getElementById('wpp-thank-you-text').value = p.thank_you_text || '';
    objectToPlans(p.plans || null);
    renderCoverPreview(p.cover_url || '', '');
    updateDankeLink(p.slug || '');
    document.getElementById('wpp-modal').classList.remove('hidden');
  }

  async function save() {
    const plansParsed = plansToObject();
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
      cover_url:        document.getElementById('wpp-cover-url').value.trim() || null,
      thank_you_text:   document.getElementById('wpp-thank-you-text').value.trim() || null,
    };
    // v1.8: Ziel-Community direkt aus dem Patch-Dropdown lesen (robuster als
    // der API-Monkeypatch). Nur senden, wenn das Dropdown vorhanden ist.
    const tgtSel = document.getElementById('wpp-target-webapp');
    if (tgtSel) {
      const tgt = parseInt(tgtSel.value, 10);
      payload.target_webapp_id = (tgt > 0) ? tgt : null;
    }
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

  async function generateCover() {
    if (!editingId) {
      Toast.error('Bitte zuerst Plugin speichern, dann Cover generieren');
      return;
    }
    const btn = document.getElementById('wpp-cover-gen');
    btn.disabled = true;
    btn.textContent = '\u{1F3A8} Generiert... (~30s, bitte warten)';

    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 150000);

    try {
      const token = (typeof State !== 'undefined' && State.token) ? State.token : '';
      const base  = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
      const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
      if (token) headers['Authorization'] = 'Bearer ' + token;

      const r = await fetch(base + `/superadmin/wp-plugins/${editingId}/generate-cover`, {
        method: 'POST', headers, credentials: 'include',
        body: JSON.stringify({}), signal: controller.signal,
      });

      clearTimeout(timeoutId);

      if (!r.ok) {
        let msg = 'Cover-Generierung fehlgeschlagen (HTTP ' + r.status + ')';
        try { const err = await r.json(); msg = err.message || err.error || msg; } catch (e) {}
        Toast.error(msg);
        return;
      }

      const data = await r.json();
      const payload = data?.data || data;
      const url = payload?.cover_url;
      const urlDs24 = payload?.cover_url_ds24;

      if (url) {
        document.getElementById('wpp-cover-url').value = url;
        document.getElementById('wpp-cover-url-ds24').value = urlDs24 || '';
        renderCoverPreview(url, urlDs24);
        Toast.success('Cover generiert \u2713');
      } else {
        Toast.error('Cover wurde generiert aber keine URL erhalten');
      }
    } catch (e) {
      clearTimeout(timeoutId);
      if (e.name === 'AbortError') {
        Toast.error('Cover-Generierung Timeout (>150s). Bitte erneut versuchen.');
      } else {
        console.error('[wpp-cover-gen]', e);
        Toast.error('Cover-Generierung fehlgeschlagen: ' + e.message);
      }
    } finally {
      btn.disabled = false;
      btn.textContent = '\u{1F3A8} KI-Cover generieren';
    }
  }

  function copyDankeLink() {
    const inp = document.getElementById('wpp-danke-url');
    if (!inp.value) return;
    navigator.clipboard.writeText(inp.value).then(() => {
      Toast.success('Link kopiert');
    }).catch(() => {
      inp.select(); document.execCommand('copy');
      Toast.success('Link kopiert');
    });
  }

  // ── Event-Bindings ──────────────────────────────────────────────
  document.getElementById('wpp-add').onclick          = openAdd;
  document.getElementById('wpp-modal-close').onclick  = () => document.getElementById('wpp-modal').classList.add('hidden');
  document.getElementById('wpp-modal-cancel').onclick = () => document.getElementById('wpp-modal').classList.add('hidden');
  document.getElementById('wpp-modal-save').onclick   = save;
  document.getElementById('wpp-cover-gen').onclick    = generateCover;
  document.getElementById('wpp-danke-copy').onclick   = copyDankeLink;
  document.getElementById('wpp-plans-add').onclick    = () => addPlanRow();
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
    updateDankeLink(v);
  });

  document.getElementById('wpp-slug').addEventListener('input', (e) => {
    updateDankeLink(e.target.value.trim().toLowerCase());
  });

  loadCourses();
  load();
}

// ── Route registrieren ─────────────────────────────────────────────
if (typeof Router !== 'undefined' && Router.add) {
  Router.add('/superadmin/wp-plugins', PageSuperAdminWpPlugins, { auth: true, superadmin: true });
  console.log('[sa-wp-plugins v1.8] Route registered');
} else {
  console.error('[sa-wp-plugins v1.8] Router not available!');
}

// ── Sidebar-Link injizieren ────────────────────────────────────────
(function ensureSidebarLink() {
  const PLUG_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px;"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/><path d="M8 12h8M12 8v8"/></svg>';

  function inject() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return;
    if (document.getElementById('sa-link-wp-plugins')) return;

    const refLink = document.querySelector('nav.sidebar a[href="/superadmin/tutorial-videos"][data-link]');
    if (!refLink) return;

    const link = document.createElement('a');
    link.id = 'sa-link-wp-plugins';
    link.href = '/superadmin/wp-plugins';
    link.setAttribute('data-link', '');
    link.innerHTML = '<span class="icon">' + PLUG_SVG + '</span> WP-Plugins';

    refLink.parentNode.insertBefore(link, refLink.nextSibling);
  }

  const mo = new MutationObserver(inject);
  mo.observe(document.body, { childList: true, subtree: true });
  inject();
})();
