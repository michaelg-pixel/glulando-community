/**
 * glulando — Admin Branding v1.0
 * Branding-Seite: Logo, Farben, Favicon, Footer-Links, Social, Font, E-Mail
 * 20260316-v001
 */

(function() {
    // ── Route + Sidebar registrieren ──
    if (typeof Router !== 'undefined') {
        Router.add('/admin/branding', PageAdminBranding, { auth: true, admin: true });
    }

    // Sidebar-Patch: "Branding" nach "Domains" einfügen
    const origShell = Layout.shell.bind(Layout);
    Layout.shell = function() {
        let html = origShell();
        const domainsLink = "Domains</a>";
        const brandingLink = `<a href="/admin/branding" data-link class="${(Router.current||'') === '/admin/branding' ? 'active' : ''}">${icon('target')} Branding</a>`;
        html = html.replace(domainsLink, domainsLink + brandingLink);
        return html;
    };
})();

async function PageAdminBranding(_, el) {
    Layout.setTitle('Branding');
    el.innerHTML = '<h1 class="page-title">Branding &amp; Design</h1><div class="skeleton" style="height:400px" id="branding-loading"></div>';

    const data = await API.get('/admin/branding');
    if (!data) return;

    const b = data.branding;
    const fonts = data.allowed_fonts || [];
    const domains = data.domains || [];
    const social = b.social_links || {};
    const footerLinks = b.footer_links || [];

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Branding &amp; Design</h1>
        <button class="btn btn-primary" id="branding-save">${icon('shield')} Speichern</button>
    </div>

    <div class="grid-2">
        <!-- Linke Spalte: Einstellungen -->
        <div>
            <!-- Logo & Favicon -->
            <div class="card mb-4">
                <div class="card-header"><h3>Logo &amp; Favicon</h3></div>
                <div class="card-body">
                    <div class="form-group">
                        <label class="form-label">Logo URL</label>
                        <div class="flex gap-2">
                            <input class="form-input" id="br-logo" value="${H.esc(b.logo_url||'')}" placeholder="https://...">
                            <button class="btn btn-secondary btn-sm" id="br-logo-upload">Upload</button>
                        </div>
                        ${b.logo_url ? `<img src="${H.esc(b.logo_url)}" style="max-height:48px;margin-top:8px;border-radius:6px;">` : ''}
                    </div>
                    <div class="form-group">
                        <label class="form-label">Favicon URL</label>
                        <div class="flex gap-2">
                            <input class="form-input" id="br-favicon" value="${H.esc(b.favicon_url||'')}" placeholder="https://... (32x32 PNG)">
                            <button class="btn btn-secondary btn-sm" id="br-favicon-upload">Upload</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Farben -->
            <div class="card mb-4">
                <div class="card-header"><h3>Farben</h3></div>
                <div class="card-body">
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;">
                        <div class="form-group">
                            <label class="form-label">Prim&auml;r</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="br-primary" value="${b.primary_color||'#1E40AF'}" style="width:40px;height:36px;border:none;cursor:pointer;">
                                <input class="form-input" id="br-primary-hex" value="${b.primary_color||'#1E40AF'}" style="font-size:13px;" maxlength="7">
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Sekund&auml;r</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="br-secondary" value="${b.secondary_color||'#6B7280'}" style="width:40px;height:36px;border:none;cursor:pointer;">
                                <input class="form-input" id="br-secondary-hex" value="${b.secondary_color||'#6B7280'}" style="font-size:13px;" maxlength="7">
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Akzent</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="br-accent" value="${b.accent_color||'#F59E0B'}" style="width:40px;height:36px;border:none;cursor:pointer;">
                                <input class="form-input" id="br-accent-hex" value="${b.accent_color||'#F59E0B'}" style="font-size:13px;" maxlength="7">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Font -->
            <div class="card mb-4">
                <div class="card-header"><h3>Schriftart</h3></div>
                <div class="card-body">
                    <select class="form-input" id="br-font">
                        ${fonts.map(f => `<option value="${f}" ${f === b.font_family ? 'selected' : ''} style="font-family:'${f}',sans-serif">${f}</option>`).join('')}
                    </select>
                </div>
            </div>

            <!-- Footer-Links -->
            <div class="card mb-4">
                <div class="card-header flex justify-between items-center">
                    <h3>Footer-Links</h3>
                    <button class="btn btn-ghost btn-sm" id="br-add-link">${icon('plus')} Link</button>
                </div>
                <div class="card-body" id="br-footer-links">
                    ${footerLinks.map((l,i) => footerLinkRow(l,i)).join('')}
                    ${footerLinks.length === 0 ? '<p class="text-muted text-sm">Noch keine Links. Z.B. Impressum, Datenschutz, Social Media.</p>' : ''}
                </div>
            </div>

            <!-- Social Media -->
            <div class="card mb-4">
                <div class="card-header"><h3>Social Media</h3></div>
                <div class="card-body">
                    ${['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].map(s => `
                    <div class="form-group" style="margin-bottom:8px;">
                        <div class="flex items-center gap-2">
                            <span style="width:90px;font-size:13px;text-transform:capitalize;">${s}</span>
                            <input class="form-input" id="br-social-${s}" value="${H.esc(social[s]||'')}" placeholder="https://..." style="font-size:13px;">
                        </div>
                    </div>`).join('')}
                </div>
            </div>

            <!-- E-Mail Branding -->
            <div class="card mb-4">
                <div class="card-header"><h3>E-Mail Branding</h3></div>
                <div class="card-body">
                    <div class="form-group">
                        <label class="form-label">Absendername</label>
                        <input class="form-input" id="br-sender" value="${H.esc(b.sender_name||'')}" placeholder="z.B. Lars Fitness">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Reply-To E-Mail</label>
                        <input class="form-input" type="email" id="br-reply" value="${H.esc(b.reply_to_email||'')}" placeholder="kontakt@deinedomain.de">
                    </div>
                </div>
            </div>

            <!-- Powered by -->
            <div class="card mb-4">
                <div class="card-body flex justify-between items-center">
                    <div>
                        <div class="font-semibold">&quot;Powered by Glulando&quot; anzeigen</div>
                        <div class="text-sm text-muted">Im Footer des Member-Bereichs</div>
                    </div>
                    <label class="toggle-switch">
                        <input type="checkbox" id="br-powered" ${b.powered_by_visible ? 'checked' : ''}>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Rechte Spalte: Live-Preview -->
        <div>
            <div class="card" style="position:sticky;top:80px;">
                <div class="card-header"><h3>Vorschau</h3></div>
                <div class="card-body" id="br-preview" style="padding:0;overflow:hidden;border-radius:0 0 12px 12px;">
                </div>
            </div>
        </div>
    </div>`;

    // ── Color Sync ──
    ['primary','secondary','accent'].forEach(c => {
        const picker = document.getElementById(`br-${c}`);
        const hex = document.getElementById(`br-${c}-hex`);
        picker.addEventListener('input', () => { hex.value = picker.value; updatePreview(); });
        hex.addEventListener('input', () => { if (/^#[0-9A-Fa-f]{6}$/.test(hex.value)) { picker.value = hex.value; updatePreview(); }});
    });

    // ── Upload Buttons ──
    ['logo','favicon'].forEach(field => {
        document.getElementById(`br-${field}-upload`).addEventListener('click', () => {
            const input = document.createElement('input');
            input.type = 'file'; input.accept = 'image/*';
            input.onchange = async () => {
                const file = input.files[0]; if (!file) return;
                const fd = new FormData(); fd.append('image', file);
                const res = await fetch(API.base + '/admin/upload/image', {
                    method: 'POST', headers: { 'Authorization': `Bearer ${State.token}` }, body: fd
                });
                const data = await res.json();
                if (data?.data?.url) {
                    document.getElementById(`br-${field}`).value = data.data.url;
                    Toast.success('Hochgeladen!');
                    updatePreview();
                }
            };
            input.click();
        });
    });

    // ── Footer Links ──
    let links = [...footerLinks];
    document.getElementById('br-add-link').addEventListener('click', () => {
        if (links.length >= 6) { Toast.error('Maximal 6 Links'); return; }
        links.push({ label: '', url: '' });
        renderFooterLinks();
    });

    function renderFooterLinks() {
        const container = document.getElementById('br-footer-links');
        container.innerHTML = links.map((l,i) => footerLinkRow(l,i)).join('') || '<p class="text-muted text-sm">Keine Links.</p>';
        container.querySelectorAll('.br-link-del').forEach(btn => {
            btn.addEventListener('click', () => { links.splice(parseInt(btn.dataset.idx), 1); renderFooterLinks(); });
        });
    }

    // ── Preview ──
    function updatePreview() {
        const p = document.getElementById('br-primary').value;
        const s = document.getElementById('br-secondary').value;
        const a = document.getElementById('br-accent').value;
        const logo = document.getElementById('br-logo').value;
        const font = document.getElementById('br-font').value;
        const name = b.name || 'Deine Community';
        const preview = document.getElementById('br-preview');
        preview.innerHTML = `
        <div style="font-family:'${font}',sans-serif;background:#f8fafc;min-height:320px;">
            <div style="background:${p};color:#fff;padding:14px 20px;display:flex;align-items:center;gap:12px;">
                ${logo ? `<img src="${H.esc(logo)}" style="height:28px;border-radius:4px;">` : ''}
                <span style="font-weight:600;font-size:15px;">${H.esc(name)}</span>
            </div>
            <div style="padding:20px;">
                <div style="background:#fff;border-radius:10px;padding:16px;margin-bottom:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);">
                    <div style="font-weight:600;margin-bottom:6px;">Willkommen!</div>
                    <div style="color:${s};font-size:13px;">Dein Member-Bereich mit eigenem Branding.</div>
                    <button style="margin-top:10px;background:${a};color:#fff;border:none;padding:8px 18px;border-radius:6px;font-size:13px;cursor:default;">Jetzt starten</button>
                </div>
            </div>
            <div style="background:#1e293b;color:#94a3b8;padding:12px 20px;font-size:11px;display:flex;justify-content:space-between;">
                <span>${getFooterLinksFromDom().map(l => l.label).join(' &middot; ') || 'Impressum &middot; Datenschutz'}</span>
                <span>${document.getElementById('br-powered')?.checked ? 'Powered by Glulando' : ''}</span>
            </div>
        </div>`;
    }

    document.getElementById('br-font').addEventListener('change', updatePreview);
    document.getElementById('br-logo').addEventListener('input', updatePreview);
    document.getElementById('br-powered').addEventListener('change', updatePreview);
    updatePreview();

    // ── Save ──
    document.getElementById('branding-save').addEventListener('click', async () => {
        const btn = document.getElementById('branding-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';

        const socialData = {};
        ['instagram','youtube','tiktok','facebook','linkedin','twitter','website'].forEach(s => {
            const v = document.getElementById(`br-social-${s}`).value.trim();
            if (v) socialData[s] = v;
        });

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

function footerLinkRow(link, idx) {
    return `<div class="flex gap-2 mb-2 items-center">
        <input class="form-input br-link-label" value="${H.esc(link.label||'')}" placeholder="Label" data-idx="${idx}" style="flex:1;font-size:13px;">
        <input class="form-input br-link-url" value="${H.esc(link.url||'')}" placeholder="URL" data-idx="${idx}" style="flex:2;font-size:13px;">
        <button class="btn btn-ghost btn-sm br-link-del" data-idx="${idx}" title="Entfernen" style="color:#ef4444;">&times;</button>
    </div>`;
}

function getFooterLinksFromDom() {
    const labels = document.querySelectorAll('.br-link-label');
    const urls = document.querySelectorAll('.br-link-url');
    const result = [];
    labels.forEach((el, i) => {
        const label = el.value.trim();
        const url = urls[i]?.value.trim();
        if (label && url) result.push({ label, url });
    });
    return result;
}
