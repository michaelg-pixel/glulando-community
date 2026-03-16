/**
 * glulando — Admin Branding v1.1
 * Branding + Domain-Verwaltung auf einer Seite
 * 20260316-v002
 */

(function() {
    if (typeof Router !== 'undefined') {
        Router.add('/admin/branding', PageAdminBranding, { auth: true, admin: true });
    }
    const origShell = Layout.shell.bind(Layout);
    Layout.shell = function() {
        let html = origShell();
        const brandingLink = `<a href="/admin/branding" data-link class="${(Router.current||'') === '/admin/branding' ? 'active' : ''}">${icon('target')} Branding</a>`;
        html = html.replace("Domains</a>", "Domains</a>" + brandingLink);
        return html;
    };
})();

async function PageAdminBranding(_, el) {
    Layout.setTitle('Branding');
    el.innerHTML = '<h1 class="page-title">Branding &amp; Design</h1><div class="skeleton" style="height:400px"></div>';
    const data = await API.get('/admin/branding');
    if (!data) return;

    const b = data.branding, fonts = data.allowed_fonts || [], domains = data.domains || [];
    const social = b.social_links || {}, footerLinks = b.footer_links || [];

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Branding &amp; Design</h1>
        <button class="btn btn-primary" id="branding-save">${icon('shield')} Speichern</button>
    </div>
    <div class="grid-2">
      <div>
        <div class="card mb-4"><div class="card-header"><h3>Logo &amp; Favicon</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Logo URL</label><div class="flex gap-2"><input class="form-input" id="br-logo" value="${H.esc(b.logo_url||'')}" placeholder="https://..."><button class="btn btn-secondary btn-sm br-upload" data-field="logo">Upload</button></div>${b.logo_url ? `<img src="${H.esc(b.logo_url)}" style="max-height:48px;margin-top:8px;border-radius:6px;">` : ''}</div>
            <div class="form-group"><label class="form-label">Favicon URL</label><div class="flex gap-2"><input class="form-input" id="br-favicon" value="${H.esc(b.favicon_url||'')}" placeholder="32x32 PNG"><button class="btn btn-secondary btn-sm br-upload" data-field="favicon">Upload</button></div></div>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h3>Farben</h3></div><div class="card-body"><div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
            ${['primary','secondary','accent'].map(c => { const labels = {primary:'Prim&auml;r',secondary:'Sekund&auml;r',accent:'Akzent'}; const defs = {primary:'#1E40AF',secondary:'#6B7280',accent:'#F59E0B'}; const v = b[c+'_color']||defs[c]; return `<div class="form-group"><label class="form-label">${labels[c]}</label><div class="flex items-center gap-2"><input type="color" id="br-${c}" value="${v}" style="width:40px;height:36px;border:none;cursor:pointer;"><input class="form-input br-hex" data-color="${c}" id="br-${c}-hex" value="${v}" style="font-size:13px;" maxlength="7"></div></div>`; }).join('')}
        </div></div></div>

        <div class="card mb-4"><div class="card-header"><h3>Schriftart</h3></div><div class="card-body">
            <select class="form-input" id="br-font">${fonts.map(f => `<option value="${f}" ${f===b.font_family?'selected':''}>${f}</option>`).join('')}</select>
        </div></div>

        <div class="card mb-4"><div class="card-header flex justify-between items-center"><h3>Footer-Links</h3><button class="btn btn-ghost btn-sm" id="br-add-link">${icon('plus')} Link</button></div>
            <div class="card-body" id="br-footer-links">${footerLinks.length ? footerLinks.map((l,i) => footerLinkRow(l,i)).join('') : '<p class="text-muted text-sm">Z.B. Impressum, Datenschutz.</p>'}</div>
        </div>

        <div class="card mb-4"><div class="card-header"><h3>Social Media</h3></div><div class="card-body">
            ${['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].map(s => `<div class="flex items-center gap-2 mb-2"><span style="width:90px;font-size:13px;text-transform:capitalize;">${s}</span><input class="form-input" id="br-social-${s}" value="${H.esc(social[s]||'')}" placeholder="https://..." style="font-size:13px;"></div>`).join('')}
        </div></div>

        <div class="card mb-4"><div class="card-header"><h3>E-Mail Branding</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Absendername</label><input class="form-input" id="br-sender" value="${H.esc(b.sender_name||'')}" placeholder="z.B. Lars Fitness"></div>
            <div class="form-group"><label class="form-label">Reply-To E-Mail</label><input class="form-input" type="email" id="br-reply" value="${H.esc(b.reply_to_email||'')}" placeholder="kontakt@deinedomain.de"></div>
        </div></div>

        <!-- Custom Domain -->
        <div class="card mb-4"><div class="card-header flex justify-between items-center"><h3>${icon('globe')} Eigene Domain</h3><button class="btn btn-primary btn-sm" id="br-add-domain">${icon('plus')} Domain</button></div>
            <div class="card-body" id="br-domains">
                ${domains.length ? domains.map(d => domainRow(d)).join('') : '<p class="text-muted text-sm">Verbinde deine eigene Domain (z.B. app.deinedomain.de) mit deiner Community.</p>'}
            </div>
            <div id="br-domain-form" class="card-body hidden" style="border-top:1px solid var(--border);">
                <div class="form-group"><label class="form-label">Domain</label><input class="form-input" id="br-new-domain" placeholder="app.deinedomain.de"></div>
                <div class="flex gap-2"><button class="btn btn-primary btn-sm" id="br-domain-submit">Hinzuf&uuml;gen</button><button class="btn btn-ghost btn-sm" id="br-domain-cancel">Abbrechen</button></div>
            </div>
        </div>

        <div class="card mb-4"><div class="card-body flex justify-between items-center">
            <div><div class="font-semibold">&quot;Powered by Glulando&quot;</div><div class="text-sm text-muted">Im Footer des Member-Bereichs</div></div>
            <label class="toggle-switch"><input type="checkbox" id="br-powered" ${b.powered_by_visible?'checked':''}><span class="toggle-slider"></span></label>
        </div></div>
      </div>

      <div><div class="card" style="position:sticky;top:80px;"><div class="card-header"><h3>Vorschau</h3></div><div class="card-body" id="br-preview" style="padding:0;overflow:hidden;border-radius:0 0 12px 12px;"></div></div></div>
    </div>`;

    // ── Color Sync ──
    ['primary','secondary','accent'].forEach(c => {
        const p = document.getElementById(`br-${c}`), h = document.getElementById(`br-${c}-hex`);
        p.addEventListener('input', () => { h.value = p.value; updatePreview(); });
        h.addEventListener('input', () => { if (/^#[0-9A-Fa-f]{6}$/.test(h.value)) { p.value = h.value; updatePreview(); }});
    });

    // ── Uploads ──
    el.querySelectorAll('.br-upload').forEach(btn => {
        btn.addEventListener('click', () => {
            const field = btn.dataset.field, inp = document.createElement('input');
            inp.type = 'file'; inp.accept = 'image/*';
            inp.onchange = async () => {
                const file = inp.files[0]; if (!file) return;
                const fd = new FormData(); fd.append('image', file);
                const res = await fetch(API.base + '/admin/upload/image', { method:'POST', headers:{'Authorization':`Bearer ${State.token}`}, body:fd });
                const d = await res.json();
                if (d?.data?.url) { document.getElementById(`br-${field}`).value = d.data.url; Toast.success('Hochgeladen!'); updatePreview(); }
            }; inp.click();
        });
    });

    // ── Footer Links ──
    let links = [...footerLinks];
    document.getElementById('br-add-link').addEventListener('click', () => {
        if (links.length >= 6) { Toast.error('Max. 6 Links'); return; }
        links.push({ label:'', url:'' }); renderFooterLinks();
    });
    function renderFooterLinks() {
        const c = document.getElementById('br-footer-links');
        c.innerHTML = links.map((l,i) => footerLinkRow(l,i)).join('') || '<p class="text-muted text-sm">Keine Links.</p>';
        c.querySelectorAll('.br-link-del').forEach(b => b.addEventListener('click', () => { links.splice(+b.dataset.idx,1); renderFooterLinks(); }));
    }

    // ── Domain Management ──
    let domainList = [...domains];
    document.getElementById('br-add-domain').addEventListener('click', () => {
        if (domainList.length >= 2) { Toast.error('Max. 2 Domains'); return; }
        document.getElementById('br-domain-form').classList.remove('hidden');
    });
    document.getElementById('br-domain-cancel').addEventListener('click', () => {
        document.getElementById('br-domain-form').classList.add('hidden');
        document.getElementById('br-new-domain').value = '';
    });
    document.getElementById('br-domain-submit').addEventListener('click', async () => {
        const domain = document.getElementById('br-new-domain').value.trim();
        if (!domain) { Toast.error('Domain eingeben'); return; }
        const btn = document.getElementById('br-domain-submit');
        btn.disabled = true; btn.textContent = 'Wird hinzugef\u00fcgt...';
        const res = await API.post('/admin/domains', { domain, slot: domainList.length ? 'secondary' : 'primary' });
        btn.disabled = false; btn.textContent = 'Hinzuf\u00fcgen';
        if (res) {
            Toast.success('Domain hinzugef\u00fcgt!');
            domainList.push({ id: res.id, domain: res.domain, slot: res.slot, verified: false, ssl_status: 'pending' });
            renderDomains();
            document.getElementById('br-domain-form').classList.add('hidden');
            document.getElementById('br-new-domain').value = '';
            if (res.setup_instructions) showDnsInstructions(res.domain, res.setup_instructions);
        }
    });

    function renderDomains() {
        const c = document.getElementById('br-domains');
        c.innerHTML = domainList.length ? domainList.map(d => domainRow(d)).join('') : '<p class="text-muted text-sm">Keine Domain verbunden.</p>';
        c.querySelectorAll('.br-domain-verify').forEach(b => b.addEventListener('click', async () => {
            b.disabled = true; b.textContent = 'Pr\u00fcfe...';
            const res = await API.post(`/admin/domains/${b.dataset.id}/verify`);
            if (res?.verified) { Toast.success(res.message || 'Verifiziert!'); const d = domainList.find(x => x.id == b.dataset.id); if(d){ d.verified=true; d.ssl_status=res.ssl_status||'active'; } renderDomains(); }
            else { b.disabled = false; b.textContent = 'DNS pr\u00fcfen'; }
        }));
        c.querySelectorAll('.br-domain-del').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Domain wirklich entfernen?')) return;
            const res = await API.del(`/admin/domains/${b.dataset.id}`);
            if (res) { Toast.success('Entfernt'); domainList = domainList.filter(x => x.id != b.dataset.id); renderDomains(); }
        }));
    }

    function showDnsInstructions(domain, info) {
        Toast.info(`CNAME f\u00fcr "${domain}" auf "cname.glulando.de" setzen, dann "DNS pr\u00fcfen" klicken.`);
    }

    renderDomains();

    // ── Preview ──
    function updatePreview() {
        const p = document.getElementById('br-primary').value, s = document.getElementById('br-secondary').value;
        const a = document.getElementById('br-accent').value, logo = document.getElementById('br-logo').value;
        const font = document.getElementById('br-font').value, name = b.name || 'Deine Community';
        const activeDomain = domainList.find(d => d.verified && d.ssl_status === 'active');
        document.getElementById('br-preview').innerHTML = `
        <div style="font-family:'${font}',sans-serif;background:#f8fafc;min-height:340px;">
            <div style="background:${p};color:#fff;padding:14px 20px;display:flex;align-items:center;gap:12px;">
                ${logo ? `<img src="${H.esc(logo)}" style="height:28px;border-radius:4px;">` : ''}
                <span style="font-weight:600;font-size:15px;">${H.esc(name)}</span>
            </div>
            ${activeDomain ? `<div style="background:#ecfdf5;padding:6px 20px;font-size:11px;color:#065f46;">${icon('globe')} ${H.esc(activeDomain.domain)}</div>` : ''}
            <div style="padding:20px;">
                <div style="background:#fff;border-radius:10px;padding:16px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
                    <div style="font-weight:600;margin-bottom:6px;">Willkommen!</div>
                    <div style="color:${s};font-size:13px;">Dein Member-Bereich mit eigenem Branding.</div>
                    <button style="margin-top:10px;background:${a};color:#fff;border:none;padding:8px 18px;border-radius:6px;font-size:13px;cursor:default;">Jetzt starten</button>
                </div>
            </div>
            <div style="background:#1e293b;color:#94a3b8;padding:12px 20px;font-size:11px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:4px;">
                <span>${getFooterLinksFromDom().map(l => l.label).join(' &middot; ') || 'Impressum &middot; Datenschutz'}</span>
                <span>${document.getElementById('br-powered')?.checked ? 'Powered by Glulando' : ''}</span>
            </div>
        </div>`;
    }
    ['br-font','br-powered'].forEach(id => document.getElementById(id)?.addEventListener('change', updatePreview));
    document.getElementById('br-logo')?.addEventListener('input', updatePreview);
    updatePreview();

    // ── Save ──
    document.getElementById('branding-save').addEventListener('click', async () => {
        const btn = document.getElementById('branding-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const socialData = {};
        ['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].forEach(s => { const v = document.getElementById(`br-social-${s}`).value.trim(); if(v) socialData[s]=v; });
        const payload = {
            logo_url: document.getElementById('br-logo').value.trim(),
            favicon_url: document.getElementById('br-favicon').value.trim(),
            primary_color: document.getElementById('br-primary').value,
            secondary_color: document.getElementById('br-secondary').value,
            accent_color: document.getElementById('br-accent').value,
            font_family: document.getElementById('br-font').value,
            footer_links: getFooterLinksFromDom(),
            social_links: socialData,
            sender_name: document.getElementById('br-sender').value.trim(),
            reply_to_email: document.getElementById('br-reply').value.trim(),
            powered_by_visible: document.getElementById('br-powered').checked,
        };
        const res = await API.patch('/admin/branding', payload);
        btn.disabled = false; btn.innerHTML = `${icon('shield')} Speichern`;
        if (res) Toast.success('Branding gespeichert!');
    });
}

function domainRow(d) {
    const statusBadge = d.verified && d.ssl_status === 'active'
        ? '<span class="badge badge-success">Aktiv</span>'
        : d.verified ? '<span class="badge badge-warning">SSL pending</span>'
        : '<span class="badge badge-neutral">Nicht verifiziert</span>';
    return `<div class="flex justify-between items-center mb-3" style="padding:10px;background:var(--bg-secondary);border-radius:8px;">
        <div style="min-width:0;flex:1;">
            <div class="font-semibold text-sm">${H.esc(d.domain)}</div>
            <div class="flex gap-2 mt-1">${statusBadge}<span class="badge badge-neutral">${d.slot}</span></div>
        </div>
        <div class="flex gap-2">
            ${!d.verified ? `<button class="btn btn-secondary btn-sm br-domain-verify" data-id="${d.id}">DNS pr&uuml;fen</button>` : ''}
            <button class="btn btn-ghost btn-sm br-domain-del" data-id="${d.id}" style="color:#ef4444;">&times;</button>
        </div>
    </div>`;
}

function footerLinkRow(link, idx) {
    return `<div class="flex gap-2 mb-2 items-center">
        <input class="form-input br-link-label" value="${H.esc(link.label||'')}" placeholder="Label" data-idx="${idx}" style="flex:1;font-size:13px;">
        <input class="form-input br-link-url" value="${H.esc(link.url||'')}" placeholder="URL" data-idx="${idx}" style="flex:2;font-size:13px;">
        <button class="btn btn-ghost btn-sm br-link-del" data-idx="${idx}" title="Entfernen" style="color:#ef4444;">&times;</button>
    </div>`;
}

function getFooterLinksFromDom() {
    const labels = document.querySelectorAll('.br-link-label'), urls = document.querySelectorAll('.br-link-url'), r = [];
    labels.forEach((el,i) => { const l = el.value.trim(), u = urls[i]?.value.trim(); if(l&&u) r.push({label:l,url:u}); });
    return r;
}
