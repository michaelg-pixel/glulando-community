/**
 * glulando — Admin Dashboard Config v1.0
 * Coach konfiguriert: Welcome Video/Text + Featured Content
 * 20260319-v001
 */

Router.add('/admin/dashboard-config', async function PageAdminDashboardConfig(_, el) {
    Layout.setTitle('Dashboard konfigurieren');
    el.innerHTML = '<h1 class="page-title">Member-Dashboard</h1><div class="skeleton" style="height:200px"></div>';

    const data = await API.get('/admin/branding');
    if (!data) return;
    const b = data.branding;
    const feat = b.dashboard_featured || {};

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Member-Dashboard</h1>
    </div>
    <p class="text-muted mb-4" style="max-width:600px;line-height:1.5;">
        Konfiguriere, was deine Members auf dem Dashboard sehen.
        Das Welcome wird einmalig beim ersten Besuch angezeigt.
        Featured Content ist dauerhaft sichtbar.
    </p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;max-width:900px;">
      <div class="card">
        <div class="card-header"><h3>👋 Willkommen (einmalig)</h3></div>
        <div class="card-body">
          <div class="form-group"><label class="form-label">Begrüßungs-Video</label>
            <div style="display:flex;gap:8px;">
              <input class="form-input" id="dc-welcome-video" value="${H.esc(b.dashboard_welcome_video||'')}" placeholder="https://... (MP4, YouTube, Bunny)">
              <button class="btn btn-secondary btn-sm" id="dc-upload-video">Upload</button>
            </div>
            <p class="text-sm text-muted" style="margin-top:4px;">Einmaliges Video beim ersten Dashboard-Besuch. Member kann es schließen.</p>
          </div>
          <div class="form-group"><label class="form-label">Willkommenstext</label>
            <textarea class="form-input" id="dc-welcome-text" rows="3" maxlength="500" placeholder="Hey, schön dass du dabei bist!">${H.esc(b.dashboard_welcome_text||'')}</textarea>
          </div>
          <button class="btn btn-primary btn-sm btn-block" id="dc-save-welcome">Speichern</button>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><h3>📌 Featured Content</h3></div>
        <div class="card-body">
          <p class="text-sm text-muted mb-3">Empfehle einen Kurs, ein Webinar oder eine eigene Nachricht.</p>
          <div class="form-group"><label class="form-label">Typ</label>
            <select class="form-input" id="dc-feat-type">
              <option value="">— Kein Featured Content —</option>
              <option value="course" ${feat.type==='course'?'selected':''}>Kurs empfehlen</option>
              <option value="webinar" ${feat.type==='webinar'?'selected':''}>Webinar empfehlen</option>
              <option value="custom" ${feat.type==='custom'?'selected':''}>Eigene Nachricht</option>
            </select>
          </div>
          <div id="dc-feat-fields" class="${feat.type?'':'hidden'}">
            <div class="form-group"><label class="form-label">Titel</label>
              <input class="form-input" id="dc-feat-title" value="${H.esc(feat.title||'')}" placeholder="z.B. Neuer Kurs: Ernährung 2.0" maxlength="200">
            </div>
            <div class="form-group"><label class="form-label">Beschreibung</label>
              <input class="form-input" id="dc-feat-desc" value="${H.esc(feat.description||'')}" placeholder="Kurze Beschreibung" maxlength="500">
            </div>
            <div class="form-group"><label class="form-label">Link</label>
              <input class="form-input" id="dc-feat-link" value="${H.esc(feat.link||'')}" placeholder="/courses/1 oder /webinars/5">
            </div>
            <div class="form-group"><label class="form-label">Bild (optional)</label>
              <div style="display:flex;gap:8px;">
                <input class="form-input" id="dc-feat-image" value="${H.esc(feat.image_url||'')}" placeholder="https://...">
                <button class="btn btn-secondary btn-sm" id="dc-upload-feat">Upload</button>
              </div>
            </div>
          </div>
          <button class="btn btn-primary btn-sm btn-block" id="dc-save-feat">Speichern</button>
        </div>
      </div>
    </div>
    <div class="card" style="margin-top:20px;max-width:900px;">
      <div class="card-header"><h3>👁 Vorschau</h3></div>
      <div class="card-body" id="dc-preview" style="background:var(--bg-secondary);border-radius:0 0 12px 12px;padding:20px;"></div>
    </div>`;

    // Toggle featured fields
    el.querySelector('#dc-feat-type').addEventListener('change', function() {
        el.querySelector('#dc-feat-fields').classList.toggle('hidden', !this.value);
        _dcPreview(el);
    });

    // Uploads
    el.querySelector('#dc-upload-video')?.addEventListener('click', () => _dcUpload('dc-welcome-video'));
    el.querySelector('#dc-upload-feat')?.addEventListener('click', () => _dcUpload('dc-feat-image'));

    // Save Welcome
    el.querySelector('#dc-save-welcome').addEventListener('click', async function() {
        this.disabled = true; this.textContent = 'Speichern...';
        await API.patch('/admin/branding', {
            dashboard_welcome_video: el.querySelector('#dc-welcome-video').value.trim(),
            dashboard_welcome_text: el.querySelector('#dc-welcome-text').value.trim(),
        });
        this.disabled = false; this.textContent = 'Speichern';
        Toast.success('Welcome gespeichert!');
    });

    // Save Featured
    el.querySelector('#dc-save-feat').addEventListener('click', async function() {
        this.disabled = true; this.textContent = 'Speichern...';
        const type = el.querySelector('#dc-feat-type').value;
        const payload = type ? { dashboard_featured: {
            type,
            title: el.querySelector('#dc-feat-title').value.trim(),
            description: el.querySelector('#dc-feat-desc').value.trim(),
            link: el.querySelector('#dc-feat-link').value.trim(),
            image_url: el.querySelector('#dc-feat-image').value.trim(),
        }} : { dashboard_featured: {} };
        await API.patch('/admin/branding', payload);
        this.disabled = false; this.textContent = 'Speichern';
        Toast.success('Featured Content gespeichert!');
    });

    // Live preview
    ['dc-welcome-video','dc-welcome-text','dc-feat-type','dc-feat-title','dc-feat-desc','dc-feat-link','dc-feat-image'].forEach(id => {
        const inp = el.querySelector('#' + id);
        if (inp) { inp.addEventListener('input', () => _dcPreview(el)); inp.addEventListener('change', () => _dcPreview(el)); }
    });
    _dcPreview(el);
}, { auth: true, admin: true });

function _dcPreview(el) {
    const prev = el.querySelector('#dc-preview');
    if (!prev) return;
    let html = '';
    const wV = el.querySelector('#dc-welcome-video')?.value.trim();
    const wT = el.querySelector('#dc-welcome-text')?.value.trim();
    if (wV || wT) {
        html += `<div style="background:linear-gradient(135deg,var(--primary,#1E40AF),var(--accent,#7C3AED));border-radius:14px;padding:20px;color:#fff;margin-bottom:16px;position:relative;">
            <div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap;">
                ${wV ? '<div style="width:180px;height:100px;background:rgba(0,0,0,.3);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:28px;flex-shrink:0;">▶</div>' : ''}
                <div style="flex:1;min-width:160px;">
                    <h3 style="margin:0 0 6px;font-size:18px;font-weight:700;">Willkommen! 👋</h3>
                    ${wT ? `<p style="margin:0;font-size:14px;opacity:.85;line-height:1.5;">${H.esc(wT)}</p>` : ''}
                </div>
            </div></div>`;
    }
    const fT = el.querySelector('#dc-feat-type')?.value;
    if (fT) {
        const ti = el.querySelector('#dc-feat-title')?.value || 'Empfohlen';
        const de = el.querySelector('#dc-feat-desc')?.value || '';
        const im = el.querySelector('#dc-feat-image')?.value || '';
        html += `<div style="background:var(--bg-card,#fff);border:1px solid var(--border,#e2e8f0);border-radius:14px;padding:18px 22px;">
            <div style="font-size:16px;font-weight:700;margin-bottom:10px;">Guten Tag, Member!</div>
            <div style="display:flex;gap:14px;align-items:flex-start;">
                ${im ? `<img src="${H.esc(im)}" style="width:90px;height:58px;object-fit:cover;border-radius:8px;">` : ''}
                <div>
                    <div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;color:var(--primary,#1E40AF);margin-bottom:3px;">📌 Empfohlen</div>
                    <div style="font-size:15px;font-weight:600;">${H.esc(ti)}</div>
                    ${de ? `<div style="font-size:13px;color:var(--text-muted,#64748b);margin-top:2px;">${H.esc(de)}</div>` : ''}
                </div>
            </div></div>`;
    }
    if (!html) html = '<p class="text-muted text-center" style="padding:30px;">Standard-Dashboard: Nächster Kurs-Schritt + neueste Coach-Posts.</p>';
    prev.innerHTML = html;
}

async function _dcUpload(targetId) {
    const inp = document.createElement('input');
    inp.type = 'file'; inp.accept = 'image/*,video/mp4';
    inp.onchange = async () => {
        const file = inp.files[0]; if (!file) return;
        const fd = new FormData(); fd.append('file', file); fd.append('purpose', 'branding');
        const res = await fetch(API.base + '/admin/upload/image', { method: 'POST', headers: { 'Authorization': 'Bearer ' + State.token }, body: fd });
        const d = await res.json();
        if (d?.data?.url) { document.getElementById(targetId).value = d.data.url; document.getElementById(targetId).dispatchEvent(new Event('input')); Toast.success('Hochgeladen!'); }
        else Toast.error(d?.error || 'Upload fehlgeschlagen');
    };
    inp.click();
}

// ── Sidebar-Link einfügen ──
(function() {
    const _dcSidebarCheck = setInterval(() => {
        const sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        const isAdmin = State?.user?.role === 'admin' || State?.user?.role === 'superadmin';
        if (!isAdmin) return;
        if (sidebar.querySelector('a[href="/admin/dashboard-config"]')) { clearInterval(_dcSidebarCheck); return; }
        const ref = sidebar.querySelector('a[href="/admin/branding"]');
        if (!ref) return;
        const a = document.createElement('a');
        a.href = '/admin/dashboard-config';
        a.setAttribute('data-link', '');
        a.innerHTML = '<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg></span> Dashboard Config';
        if (location.pathname === '/admin/dashboard-config') a.classList.add('active');
        ref.parentNode.insertBefore(a, ref.nextSibling);
        clearInterval(_dcSidebarCheck);
    }, 500);
})();
