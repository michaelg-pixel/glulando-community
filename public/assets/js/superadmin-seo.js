/**
 * superadmin-seo.js — v1.0
 * SuperAdmin SEO-Ratgeber: Keywords/YouTube anlegen → KI generiert Seiten,
 * DataForSEO-Volumen ziehen, Freebie-Kurs-Bibliothek (CRUD). Die KI ordnet
 * jeder Seite automatisch den passenden Freebie-Kurs zu (zusätzlich zum PDF).
 */
async function PageSuperAdminSeo(_, el) {
  Layout.setTitle('SEO-Ratgeber');
  el.innerHTML = `
  <h1 class="page-title" style="margin:0 0 4px">SEO-Ratgeber</h1>
  <p class="text-sm text-muted mb-6">Keywords einwerfen → KI generiert Ratgeber-Seiten. Freebie-Kurse pflegen — die KI wählt je Seite automatisch den passenden Kurs (zusätzlich zum generierten PDF).</p>

  <div class="card mb-6"><div class="card-body">
    <h3 class="font-semibold mb-3">${icon('plus')} Seiten anlegen & generieren</h3>
    <div class="form-group">
      <label class="form-label">Silo</label>
      <input class="form-input" id="seo-silo" placeholder="z.B. online-geld-verdienen">
    </div>
    <div class="form-group">
      <label class="form-label">Keywords — eins pro Zeile, optional <code>keyword | youtube-url</code></label>
      <textarea class="form-input" id="seo-kw" rows="5" placeholder="online geld verdienen ohne startkapital&#10;nebenbei geld verdienen | https://youtu.be/xyz"></textarea>
    </div>
    <div class="flex gap-2 flex-wrap">
      <button class="btn btn-primary" id="seo-add">${icon('plus')} Keywords anlegen</button>
      <button class="btn btn-secondary" id="seo-enrich">📊 DataForSEO-Volumen ziehen</button>
    </div>
    <p class="text-sm text-muted mt-2">Generieren dauert pro Seite ~1 Min (Gemini + Bild). Geht über den Button in der Seitenliste.</p>
  </div></div>

  <div class="card mb-6"><div class="card-body">
    <div class="flex justify-between items-center mb-3">
      <h3 class="font-semibold" style="margin:0">🎁 Freebie-Kurse</h3>
      <button class="btn btn-secondary btn-sm" id="fc-toggle">${icon('plus')} Kurs</button>
    </div>
    <div id="fc-form" class="hidden" style="background:var(--surface,#f8fafc);border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:14px;margin-bottom:14px;display:flex;flex-direction:column;gap:10px;">
      <input class="form-input" id="fc-title" placeholder="Titel *">
      <input class="form-input" id="fc-url" placeholder="Zugangs-Link * (https://...)">
      <input class="form-input" id="fc-silo" placeholder="Silo (optional) — z.B. passives-einkommen">
      <input class="form-input" id="fc-keywords" placeholder="Keywords fürs Matching (z.B. etf, dividenden, sparplan)">
      <input class="form-input" id="fc-desc" placeholder="Kurzbeschreibung (optional)">
      <div class="flex gap-2"><button class="btn btn-primary btn-sm" id="fc-save">Speichern</button><button class="btn btn-ghost btn-sm" id="fc-cancel">Abbrechen</button></div>
    </div>
    <div id="fc-list"><div class="skeleton" style="height:80px;border-radius:12px"></div></div>
  </div></div>

  <div class="card"><div class="card-body">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
      <h3 class="font-semibold" style="margin:0">📄 Seiten <span id="seo-counts" class="text-sm text-muted"></span></h3>
      <select class="form-input" id="seo-filter" style="max-width:240px"><option value="">Alle Silos</option></select>
    </div>
    <div id="seo-list"><div class="skeleton" style="height:200px;border-radius:12px"></div></div>
  </div></div>
  `;

  let courses = [], editCourseId = null;
  const val = id => document.getElementById(id).value.trim();

  // ── Freebie-Kurse ──
  async function loadCourses() {
    const d = await API.get('/superadmin/seo/courses');
    courses = d?.courses || [];
    const box = document.getElementById('fc-list');
    if (!courses.length) { box.innerHTML = '<p class="text-sm text-muted">Noch keine Freebie-Kurse. Leg welche an — die KI ordnet sie passenden Seiten zu.</p>'; return; }
    box.innerHTML = courses.map(c => `
      <div class="card" style="margin-bottom:8px;border-left:4px solid ${c.active == 1 ? '#10B981' : '#D1D5DB'}">
        <div class="card-body" style="display:flex;align-items:center;gap:10px;padding:12px 14px">
          <div style="flex:1;min-width:0">
            <div class="font-semibold text-sm">${H.esc(c.title)}</div>
            <div class="text-sm text-muted truncate">${c.silo ? '[' + H.esc(c.silo) + '] ' : ''}${H.esc(c.keywords || '')}</div>
          </div>
          <button class="btn btn-secondary btn-sm fc-tg" data-id="${c.id}" title="${c.active == 1 ? 'Deaktivieren' : 'Aktivieren'}">${c.active == 1 ? icon('eyeOff') : icon('eye')}</button>
          <button class="btn btn-secondary btn-sm fc-ed" data-id="${c.id}">${icon('settings')}</button>
          <button class="btn btn-danger btn-sm fc-del" data-id="${c.id}">${icon('close')}</button>
        </div></div>`).join('');
    box.querySelectorAll('.fc-tg').forEach(b => b.onclick = async () => { await API.patch(`/superadmin/seo/courses/${b.dataset.id}/toggle`); loadCourses(); });
    box.querySelectorAll('.fc-del').forEach(b => b.onclick = async () => { if (confirm('Kurs löschen? Verknüpfung an Seiten wird gelöst.')) { await API.del(`/superadmin/seo/courses/${b.dataset.id}`); loadCourses(); } });
    box.querySelectorAll('.fc-ed').forEach(b => b.onclick = () => editCourse(b.dataset.id));
  }

  function editCourse(id) {
    const c = courses.find(x => x.id == id); if (!c) return;
    editCourseId = c.id;
    document.getElementById('fc-title').value = c.title || '';
    document.getElementById('fc-url').value = c.access_url || '';
    document.getElementById('fc-silo').value = c.silo || '';
    document.getElementById('fc-keywords').value = c.keywords || '';
    document.getElementById('fc-desc').value = c.description || '';
    document.getElementById('fc-form').classList.remove('hidden');
  }
  function resetCourseForm() { editCourseId = null; ['fc-title', 'fc-url', 'fc-silo', 'fc-keywords', 'fc-desc'].forEach(i => document.getElementById(i).value = ''); }

  async function saveCourse() {
    const body = { title: val('fc-title'), access_url: val('fc-url'), silo: val('fc-silo'), keywords: val('fc-keywords'), description: val('fc-desc') };
    if (!body.title || !body.access_url) { Toast.error('Titel und Link sind Pflicht'); return; }
    const res = editCourseId ? await API.patch(`/superadmin/seo/courses/${editCourseId}`, body) : await API.post('/superadmin/seo/courses', body);
    if (res) { Toast.success('Gespeichert'); document.getElementById('fc-form').classList.add('hidden'); resetCourseForm(); loadCourses(); }
  }

  // ── Seiten ──
  function statusBadge(s) {
    const m = { live: ['Live', 'badge-success'], draft: ['Entwurf', 'badge-warning'], keyword_ready: ['bereit', 'badge-neutral'] };
    const x = m[s] || [s, 'badge-neutral'];
    return `<span class="badge ${x[1]}" style="font-size:11px">${x[0]}</span>`;
  }
  function renderPage(p) {
    const vol = p.search_volume != null ? `· ${p.search_volume} Vol` : '';
    const course = p.course_title ? `<span class="text-sm" style="color:#a48530">🎁 ${H.esc(p.course_title)}</span>` : '';
    const link = p.status === 'live' ? `<a href="https://glulando.de/ratgeber/${H.esc(p.silo)}/${H.esc(p.slug)}" target="_blank" rel="noopener" class="text-sm">↗</a>` : '';
    return `<div class="card" style="margin-bottom:8px"><div class="card-body" style="display:flex;align-items:center;gap:10px;padding:12px 14px">
      <div style="flex:1;min-width:0">
        <div class="flex items-center gap-2 flex-wrap"><span class="font-semibold text-sm truncate">${H.esc(p.keyword)}</span>${statusBadge(p.status)} ${link}</div>
        <div class="text-sm text-muted truncate">[${H.esc(p.silo)}] ${p.quality_score ? ('Score ' + p.quality_score + ' ') : ''}${vol} ${course}</div>
      </div>
      <button class="btn btn-secondary btn-sm sp-gen" data-id="${p.id}">${p.status === 'keyword_ready' ? 'Generieren' : 'Neu'}</button>
      ${p.status === 'draft' ? `<button class="btn btn-primary btn-sm sp-pub" data-id="${p.id}">Live</button>` : ''}
      <button class="btn btn-danger btn-sm sp-del" data-id="${p.id}">${icon('close')}</button>
    </div></div>`;
  }
  async function loadPages() {
    const silo = document.getElementById('seo-filter').value;
    const d = await API.get('/superadmin/seo/pages' + (silo ? ('?silo=' + encodeURIComponent(silo)) : ''));
    const list = document.getElementById('seo-list');
    const counts = d?.counts || {};
    document.getElementById('seo-counts').textContent = `· live ${counts.live || 0} · Entwurf ${counts.draft || 0} · bereit ${counts.keyword_ready || 0}`;
    const filter = document.getElementById('seo-filter');
    if (filter.options.length <= 1 && d?.silos?.length) {
      filter.innerHTML = '<option value="">Alle Silos</option>' + d.silos.map(s => `<option value="${H.esc(s)}">${H.esc(s)}</option>`).join('');
      filter.value = silo;
    }
    const pages = d?.pages || [];
    if (!pages.length) { list.innerHTML = '<p class="text-sm text-muted">Keine Seiten. Oben Keywords anlegen → dann generieren.</p>'; return; }
    list.innerHTML = pages.map(renderPage).join('');
    list.querySelectorAll('.sp-gen').forEach(b => b.onclick = () => genPage(b));
    list.querySelectorAll('.sp-pub').forEach(b => b.onclick = async () => { const r = await API.patch(`/superadmin/seo/pages/${b.dataset.id}/publish`); if (r) { Toast.success('Veröffentlicht'); loadPages(); } });
    list.querySelectorAll('.sp-del').forEach(b => b.onclick = async () => { if (confirm('Seite löschen?')) { await API.del(`/superadmin/seo/pages/${b.dataset.id}`); loadPages(); } });
  }
  async function genPage(b) {
    b.disabled = true; const old = b.textContent; b.innerHTML = '<span class="spinner-sm"></span>';
    const r = await API.post(`/superadmin/seo/pages/${b.dataset.id}/generate`, {});
    b.disabled = false; b.textContent = old;
    if (r) { Toast.success('Generiert: ' + (r.status || 'ok')); }
    loadPages();
  }

  // ── Handlers ──
  document.getElementById('seo-add').onclick = async () => {
    const silo = val('seo-silo'); const raw = document.getElementById('seo-kw').value;
    if (!silo) { Toast.error('Silo angeben'); return; }
    const items = raw.split('\n').map(l => l.trim()).filter(Boolean).map(l => { const [k, y] = l.split('|').map(s => s.trim()); return { keyword: k, youtube_url: y || '' }; });
    if (!items.length) { Toast.error('Mindestens ein Keyword'); return; }
    const res = await API.post('/superadmin/seo/pages', { silo, items });
    if (res) { Toast.success(`${res.created} angelegt, ${res.skipped} übersprungen`); document.getElementById('seo-kw').value = ''; loadPages(); }
  };
  document.getElementById('seo-enrich').onclick = async (e) => {
    const silo = val('seo-silo'); if (!silo) { Toast.error('Silo angeben'); return; }
    e.target.disabled = true; const r = await API.post('/superadmin/seo/enrich', { silo }); e.target.disabled = false;
    if (r) { Toast.success(`${r.updated} Keywords mit Volumen`); loadPages(); }
  };
  document.getElementById('fc-toggle').onclick = () => { resetCourseForm(); document.getElementById('fc-form').classList.toggle('hidden'); };
  document.getElementById('fc-cancel').onclick = () => { resetCourseForm(); document.getElementById('fc-form').classList.add('hidden'); };
  document.getElementById('fc-save').onclick = saveCourse;
  document.getElementById('seo-filter').onchange = loadPages;

  loadCourses();
  loadPages();
}

Router.add('/superadmin/seo', PageSuperAdminSeo, { auth: true, superadmin: true });
