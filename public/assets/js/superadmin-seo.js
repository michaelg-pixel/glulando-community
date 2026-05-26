/**
 * superadmin-seo.js — v3.2
 * v3.2 26.05.2026: + Button „Longtails finden" im Manuell-Block. Ruft die
 *   DataForSEO-Discovery (POST /seo/discover) mit EINEM Seed auf → legt bis zu
 *   30 verwandte Longtails automatisch als „bereit" an. Seed = erste Zeile der
 *   Keyword-Box, sonst aus Silo abgeleitet. Spart manuelles Eintippen.
 * v3.1 23.05.2026: + YouTube-Video-Pool-Karte. Michael wirft eigene Video-Links
 *   rein; der Generator matcht je Seite automatisch (SeoYoutubeMatchService).
 *   Titel werden serverseitig via oEmbed geladen.
 * v3.0: Voll-Auto AutoPilot-Karte (Not-Aus, Fokus-Silos, Seiten/Tag, Publish).
 *
 * Freebie-Kurse = echte Community-Kurse (read-only); KI matcht je Seite.
 */
async function PageSuperAdminSeo(_, el) {
  Layout.setTitle('SEO-Ratgeber');
  el.innerHTML = `
  <h1 class="page-title" style="margin:0 0 4px">SEO-Ratgeber</h1>
  <p class="text-sm text-muted mb-6">Voll-Auto: Der AutoPilot findet nachts selbst Keywords (DataForSEO), generiert Seiten und veröffentlicht sie. Als Freebie bietet jede Seite das passende PDF <strong>plus</strong> den passenden Kurs aus deiner Community.</p>

  <div class="card mb-6" id="ap-card"><div class="card-body">
    <div class="flex justify-between items-center mb-1 flex-wrap gap-2">
      <h3 class="font-semibold" style="margin:0">🤖 AutoPilot (Voll-Auto)</h3>
      <label class="switch" style="display:flex;align-items:center;gap:8px;cursor:pointer">
        <input type="checkbox" id="ap-enabled"> <span id="ap-state" class="text-sm font-semibold">aus</span>
      </label>
    </div>
    <p class="text-sm text-muted mb-3">Läuft täglich. Beginnt konservativ mit wenigen Seiten — erst ranken lassen, dann hochdrehen (Penalty-Schutz).</p>
    <div id="ap-dfs-warn"></div>
    <div class="form-group">
      <label class="form-label">Fokus-Silos (kommagetrennt) — <span class="text-muted">erst 1-2 dominieren</span></label>
      <input class="form-input" id="ap-silos" placeholder="online-geld-verdienen,geld-verdienen-mit-ki">
    </div>
    <div class="flex gap-3 flex-wrap" style="align-items:flex-end">
      <div class="form-group" style="margin:0;max-width:160px">
        <label class="form-label">Seiten / Tag</label>
        <input class="form-input" id="ap-perday" type="number" min="1" max="100" value="8">
      </div>
      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding-bottom:10px">
        <input type="checkbox" id="ap-publish" checked> <span class="text-sm">Automatisch veröffentlichen</span>
      </label>
      <button class="btn btn-primary" id="ap-save" style="margin-bottom:2px">Speichern</button>
    </div>
    <p class="text-sm text-muted mt-1">Ohne „Automatisch veröffentlichen" landen generierte Seiten als Entwurf — du gibst manuell frei.</p>
  </div></div>

  <div class="card mb-6"><div class="card-body">
    <h3 class="font-semibold mb-3">${icon('plus')} Manuell anlegen & generieren</h3>
    <div class="form-group">
      <label class="form-label">Silo</label>
      <input class="form-input" id="seo-silo" placeholder="z.B. online-geld-verdienen">
    </div>
    <div class="form-group">
      <label class="form-label">Keywords — eins pro Zeile, optional <code>keyword | youtube-url</code></label>
      <textarea class="form-input" id="seo-kw" rows="4" placeholder="online geld verdienen ohne startkapital&#10;nebenbei geld verdienen | https://youtu.be/xyz"></textarea>
    </div>
    <div class="flex gap-2 flex-wrap">
      <button class="btn btn-primary" id="seo-add">${icon('plus')} Keywords anlegen</button>
      <button class="btn btn-secondary" id="seo-discover">🔎 Longtails finden</button>
      <button class="btn btn-secondary" id="seo-enrich">📊 DataForSEO-Volumen ziehen</button>
    </div>
    <p class="text-sm text-muted mt-2">🔎 <strong>Longtails finden:</strong> DataForSEO sucht aus einem Seed automatisch verwandte Longtails und legt sie als „bereit" an. Seed = erste Keyword-Zeile, sonst aus dem Silo abgeleitet. So musst du nicht jedes Keyword selbst eintippen.</p>
  </div></div>

  <div class="card mb-6"><div class="card-body">
    <h3 class="font-semibold mb-1">📺 YouTube-Video-Pool <span class="text-sm text-muted" id="yt-count"></span></h3>
    <p class="text-sm text-muted mb-3">Wirf hier deine <strong>eigenen</strong> Video-Links rein (einer pro Zeile). Die KI wählt je Ratgeber-Seite automatisch das passendste Video — als Transkript-Quelle <strong>und</strong> Embed. Titel werden automatisch geladen.</p>
    <div class="flex gap-3 flex-wrap" style="align-items:flex-end">
      <div class="form-group" style="margin:0;max-width:220px">
        <label class="form-label">Silo (optional)</label>
        <input class="form-input" id="yt-silo" placeholder="leer = für alle Silos">
      </div>
      <div class="form-group" style="margin:0;flex:1;min-width:160px">
        <label class="form-label">Stichwörter (optional, fürs Matching)</label>
        <input class="form-input" id="yt-tags" placeholder="z.B. etf sparplan dividenden">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">YouTube-Links — einer pro Zeile</label>
      <textarea class="form-input" id="yt-links" rows="4" placeholder="https://youtu.be/abc123&#10;https://www.youtube.com/watch?v=xyz789"></textarea>
    </div>
    <button class="btn btn-primary" id="yt-add">${icon('plus')} In Pool aufnehmen</button>
    <div id="yt-list" class="mt-3"><div class="skeleton" style="height:60px;border-radius:12px"></div></div>
  </div></div>

  <div class="card mb-6"><div class="card-body">
    <div class="flex justify-between items-center mb-3 flex-wrap gap-2">
      <h3 class="font-semibold" style="margin:0">🎁 Freebie-Kurse aus deiner Community</h3>
      <a class="btn btn-secondary btn-sm" href="https://community.glulando.de/admin/courses" target="_blank" rel="noopener">${icon('settings')} Kurse verwalten</a>
    </div>
    <p class="text-sm text-muted mb-3">Die KI wählt je Ratgeber-Seite den passendsten Kurs. Neue Kurse legst du im Kurse-Bereich an.</p>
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

  const val = id => document.getElementById(id).value.trim();

  // ── AutoPilot ──
  async function loadAutopilot() {
    const d = await API.get('/superadmin/seo/autopilot');
    const c = d?.config || {};
    const on = c.seo_autopilot_enabled === 'true';
    document.getElementById('ap-enabled').checked = on;
    document.getElementById('ap-state').textContent = on ? 'AN' : 'aus';
    document.getElementById('ap-state').style.color = on ? '#10B981' : 'var(--mute,#888)';
    document.getElementById('ap-silos').value = c.seo_autopilot_silos || '';
    document.getElementById('ap-perday').value = c.seo_autopilot_pages_per_day || '8';
    document.getElementById('ap-publish').checked = c.seo_autopilot_publish !== 'false';
    const warn = document.getElementById('ap-dfs-warn');
    warn.innerHTML = c.dataforseo_configured
      ? ''
      : '<div style="background:#FEF3C7;border:1px solid #FCD34D;color:#92400E;border-radius:8px;padding:10px 12px;margin-bottom:12px;font-size:13px">⚠️ DataForSEO nicht konfiguriert — der AutoPilot kann keine neuen Keywords finden. Trage <code>DATAFORSEO_LOGIN</code> und <code>DATAFORSEO_PASSWORD</code> in die <code>.env</code> ein. Generiert wird trotzdem aus bereits angelegten Keywords.</div>';
  }
  document.getElementById('ap-enabled').onchange = (e) => {
    document.getElementById('ap-state').textContent = e.target.checked ? 'AN' : 'aus';
    document.getElementById('ap-state').style.color = e.target.checked ? '#10B981' : 'var(--mute,#888)';
  };
  document.getElementById('ap-save').onclick = async (e) => {
    e.target.disabled = true;
    const body = {
      seo_autopilot_enabled: document.getElementById('ap-enabled').checked,
      seo_autopilot_silos: val('ap-silos'),
      seo_autopilot_pages_per_day: parseInt(document.getElementById('ap-perday').value) || 8,
      seo_autopilot_publish: document.getElementById('ap-publish').checked,
    };
    const r = await API.patch('/superadmin/seo/autopilot', body);
    e.target.disabled = false;
    if (r) { Toast.success('AutoPilot gespeichert'); loadAutopilot(); }
  };

  // ── YouTube-Pool ──
  async function loadYoutubePool() {
    const d = await API.get('/superadmin/seo/youtube-pool');
    const vids = d?.videos || [];
    document.getElementById('yt-count').textContent = vids.length ? `· ${vids.length} Videos` : '';
    const box = document.getElementById('yt-list');
    if (!vids.length) { box.innerHTML = '<p class="text-sm text-muted">Noch keine Videos im Pool.</p>'; return; }
    box.innerHTML = vids.map(v => `
      <div class="card" style="margin-bottom:8px"><div class="card-body" style="display:flex;align-items:center;gap:10px;padding:10px 12px">
        <div style="flex:1;min-width:0">
          <div class="font-semibold text-sm truncate">${H.esc(v.title || v.video_id)}</div>
          <div class="text-sm text-muted truncate">${v.silo ? '[' + H.esc(v.silo) + '] ' : ''}${v.tags ? H.esc(v.tags) + ' · ' : ''}${v.used_count || 0}× genutzt</div>
        </div>
        <a class="btn btn-secondary btn-sm" href="${H.esc(v.url)}" target="_blank" rel="noopener" title="Video öffnen">↗</a>
        <button class="btn btn-danger btn-sm yt-del" data-id="${v.id}">${icon('close')}</button>
      </div></div>`).join('');
    box.querySelectorAll('.yt-del').forEach(b => b.onclick = async () => {
      if (confirm('Video aus Pool entfernen?')) { await API.del('/superadmin/seo/youtube-pool/' + b.dataset.id); loadYoutubePool(); }
    });
  }
  document.getElementById('yt-add').onclick = async (e) => {
    const links = document.getElementById('yt-links').value.trim();
    if (!links) { Toast.error('Mindestens ein Link'); return; }
    e.target.disabled = true; const old = e.target.innerHTML; e.target.innerHTML = '<span class="spinner-sm"></span> Lade Titel…';
    const r = await API.post('/superadmin/seo/youtube-pool', { links, silo: val('yt-silo'), tags: val('yt-tags') });
    e.target.disabled = false; e.target.innerHTML = old;
    if (r) { Toast.success(`${r.added} hinzugefügt, ${r.skipped} doppelt, ${r.failed} ungültig`); document.getElementById('yt-links').value = ''; loadYoutubePool(); }
  };

  // ── Freebie-Kurse (read-only) ──
  async function loadCourses() {
    const d = await API.get('/superadmin/seo/courses');
    const courses = d?.courses || [];
    const box = document.getElementById('fc-list');
    if (!courses.length) {
      box.innerHTML = '<p class="text-sm text-muted">Noch keine Kurse. Lege welche unter <a href="https://community.glulando.de/admin/courses" target="_blank" rel="noopener">Kurse verwalten</a> an.</p>';
      return;
    }
    box.innerHTML = courses.map(c => `
      <div class="card" style="margin-bottom:8px;border-left:4px solid ${c.active == 1 ? '#10B981' : '#D1D5DB'}">
        <div class="card-body" style="display:flex;align-items:center;gap:10px;padding:12px 14px">
          <div style="flex:1;min-width:0">
            <div class="font-semibold text-sm truncate">${H.esc(c.title)}</div>
            <div class="text-sm text-muted truncate">${c.description ? H.esc(c.description) : H.esc(c.keywords || '')}</div>
          </div>
          <span class="badge ${c.active == 1 ? 'badge-success' : 'badge-neutral'}" style="font-size:11px">${c.active == 1 ? 'Live' : 'Entwurf'}</span>
          <a class="btn btn-secondary btn-sm" href="${H.esc(c.access_url)}" target="_blank" rel="noopener" title="Kurs öffnen">↗</a>
        </div></div>`).join('');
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
    if (!pages.length) { list.innerHTML = '<p class="text-sm text-muted">Keine Seiten. AutoPilot anschalten oder oben manuell Keywords anlegen.</p>'; return; }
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
  document.getElementById('seo-discover').onclick = async (e) => {
    const silo = val('seo-silo'); if (!silo) { Toast.error('Silo angeben'); return; }
    // Seed = erste nicht-leere Keyword-Zeile (ohne YouTube-Teil), sonst aus Silo abgeleitet.
    const firstLine = (document.getElementById('seo-kw').value.split('\n').map(l => l.trim()).filter(Boolean)[0] || '').split('|')[0].trim();
    const seed = firstLine || silo.replace(/-/g, ' ');
    e.target.disabled = true; const old = e.target.innerHTML; e.target.innerHTML = '<span class="spinner-sm"></span> Suche…';
    const r = await API.post('/superadmin/seo/discover', { silo, seed });
    e.target.disabled = false; e.target.innerHTML = old;
    if (r) { Toast.success(`${r.created} neue Longtails (${r.found} gefunden, ${r.skipped} verworfen)`); loadPages(); }
  };
  document.getElementById('seo-enrich').onclick = async (e) => {
    const silo = val('seo-silo'); if (!silo) { Toast.error('Silo angeben'); return; }
    e.target.disabled = true; const r = await API.post('/superadmin/seo/enrich', { silo }); e.target.disabled = false;
    if (r) { Toast.success(`${r.updated} Keywords mit Volumen`); loadPages(); }
  };
  document.getElementById('seo-filter').onchange = loadPages;

  loadAutopilot();
  loadYoutubePool();
  loadCourses();
  loadPages();
}

Router.add('/superadmin/seo', PageSuperAdminSeo, { auth: true, superadmin: true });
