/**
 * glulando — SuperAdmin Tenant Detail Panel v1.1
 *
 * v1.1 12.05.2026:
 *  - Neue Section "Rechtliches" mit AGB-Akzeptanz + Widerrufsverzicht-Status
 *    (§ 356 Abs. 5 BGB). Felder kommen aus
 *    SuperAdminTenantPanelController::panel() v1.3+.
 * v1.0: Initial
 */
(function() {
'use strict';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
const fmtDate = (iso) => {
    if (!iso) return '\u2014';
    try { return new Date(String(iso).replace(' ', 'T')).toLocaleDateString('de-DE'); }
    catch(e) { return '\u2014'; }
};
const fmtDateTime = (iso) => {
    if (!iso) return '\u2014';
    try {
        const d = new Date(String(iso).replace(' ', 'T'));
        return d.toLocaleDateString('de-DE') + ' ' + d.toLocaleTimeString('de-DE', {hour:'2-digit', minute:'2-digit'});
    } catch(e) { return '\u2014'; }
};

async function apiCall(method, path, body) {
    const token = localStorage.getItem('gl_token') || '';
    const apiBase = (window.API && window.API.base) || '/api/v1';
    const opts = {
        method: method,
        headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' },
        credentials: 'include'
    };
    if (body) opts.body = JSON.stringify(body);
    const res = await fetch(apiBase + path, opts);
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(json?.message || ('HTTP ' + res.status));
    return json?.data || json;
}

function toast(msg, type) {
    if (typeof Toast !== 'undefined') {
        if (type === 'error') Toast.error(msg); else Toast.success(msg);
    } else {
        alert(msg);
    }
}

function injectStyles() {
    if (document.getElementById('satd-styles')) return;
    const s = document.createElement('style');
    s.id = 'satd-styles';
    s.textContent = `
.satd-backdrop{position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:9998;opacity:0;transition:opacity .2s;}
.satd-backdrop.open{opacity:1;}
.satd-panel{position:fixed;top:0;right:0;bottom:0;width:min(520px,100vw);background:#fff;z-index:9999;box-shadow:-8px 0 32px rgba(0,0,0,.15);overflow-y:auto;transform:translateX(100%);transition:transform .25s cubic-bezier(.4,0,.2,1);}
.satd-panel.open{transform:translateX(0);}
.satd-head{position:sticky;top:0;background:#fff;border-bottom:1px solid #e5e7eb;padding:16px 20px;display:flex;align-items:center;justify-content:space-between;z-index:2;}
.satd-head h2{margin:0;font-size:16px;font-weight:600;}
.satd-head .sub{font-size:12px;color:#64748b;margin-top:2px;}
.satd-close{background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;padding:0 4px;}
.satd-body{padding:16px 20px 32px;}
.satd-section{margin-bottom:20px;}
.satd-section h3{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#64748b;margin:0 0 8px;}
.satd-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;}
.satd-stat{background:#f8fafc;border-radius:8px;padding:10px 12px;}
.satd-stat .v{font-size:18px;font-weight:700;color:#0f172a;}
.satd-stat .l{font-size:11px;color:#64748b;margin-top:2px;}
.satd-row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:13px;}
.satd-row:last-child{border-bottom:none;}
.satd-row .k{color:#64748b;}
.satd-row .v{color:#0f172a;font-weight:500;text-align:right;word-break:break-all;max-width:60%;}
.satd-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:20px;}
.satd-actions button{padding:10px 12px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;cursor:pointer;font-size:13px;font-weight:500;display:flex;align-items:center;justify-content:center;gap:6px;transition:all .15s;}
.satd-actions button:hover{background:#f8fafc;border-color:#cbd5e1;}
.satd-actions button.primary{background:#1E40AF;color:#fff;border-color:#1E40AF;}
.satd-actions button.primary:hover{background:#1e3a8a;}
.satd-actions button.danger{color:#dc2626;border-color:#fecaca;}
.satd-actions button.danger:hover{background:#fef2f2;}
.satd-feature-chip{display:inline-block;background:#eef2ff;color:#3730a3;padding:3px 8px;border-radius:4px;font-size:11px;margin:2px;}
.satd-ticket{background:#fffbeb;border-left:3px solid #f59e0b;padding:8px 10px;border-radius:4px;margin-bottom:6px;font-size:12px;}
.satd-empty{color:#94a3b8;font-size:12px;font-style:italic;text-align:center;padding:12px;}
.satd-legal-ok{color:#047857;font-weight:600;}
.satd-legal-warn{color:#b45309;font-weight:600;}
.satd-legal-bad{color:#b91c1c;font-weight:600;}
.satd-modal-form{padding:16px;}
.satd-modal-form label{display:block;font-size:12px;font-weight:600;margin-bottom:4px;color:#475569;}
.satd-modal-form input,.satd-modal-form textarea{width:100%;padding:10px;border:1px solid #e2e8f0;border-radius:6px;font-size:14px;font-family:inherit;margin-bottom:12px;box-sizing:border-box;}
.satd-modal-form textarea{min-height:120px;resize:vertical;}
.satd-chip-line{display:flex;flex-wrap:wrap;gap:4px;}
@media (max-width:640px){.satd-panel{width:100vw;}.satd-actions{grid-template-columns:1fr;}}
`;
    document.head.appendChild(s);
}

let currentTenantId = null;
let currentOwnerEmail = null;

function closePanel() {
    const bd = document.getElementById('satd-backdrop');
    const pn = document.getElementById('satd-panel');
    if (bd) bd.classList.remove('open');
    if (pn) pn.classList.remove('open');
    setTimeout(() => {
        if (bd) bd.remove();
        if (pn) pn.remove();
    }, 250);
    currentTenantId = null;
    currentOwnerEmail = null;
}

async function openPanel(tenantId) {
    injectStyles();
    currentTenantId = tenantId;

    document.getElementById('satd-backdrop')?.remove();
    document.getElementById('satd-panel')?.remove();

    const bd = document.createElement('div');
    bd.id = 'satd-backdrop';
    bd.className = 'satd-backdrop';
    bd.addEventListener('click', closePanel);
    document.body.appendChild(bd);

    const pn = document.createElement('div');
    pn.id = 'satd-panel';
    pn.className = 'satd-panel';
    pn.innerHTML = `<div class="satd-head"><div><h2>Lade\u2026</h2></div><button class="satd-close">&times;</button></div><div class="satd-body"><div class="satd-empty">Daten werden geladen\u2026</div></div>`;
    document.body.appendChild(pn);
    pn.querySelector('.satd-close').addEventListener('click', closePanel);

    setTimeout(() => { bd.classList.add('open'); pn.classList.add('open'); }, 10);

    let data;
    try {
        data = await apiCall('GET', `/superadmin/tenants/${tenantId}/panel`);
    } catch (e) {
        pn.querySelector('.satd-body').innerHTML = `<div class="satd-empty" style="color:#ef4444;">Fehler: ${esc(e.message)}</div>`;
        return;
    }

    render(pn, data);
}

function render(pn, data) {
    const t = data.tenant || {};
    currentOwnerEmail = t.email;
    const isActive = t.status === 'active';
    const sub = t.subdomain || '';
    const ownerName = (t.first_name || '') + ' ' + (t.last_name || '');
    const features = data.features || [];
    const tickets = data.tickets || [];
    const a = data.activity || {};

    // v1.1: Widerrufsverzicht-Status berechnen (§ 356 Abs. 5 BGB)
    const waiverAt = t.withdrawal_waiver_at;
    const waiverIp = t.withdrawal_waiver_ip;
    const tosAt   = t.tos_accepted_at;
    const legalRows = [];
    legalRows.push(`<div class="satd-row"><span class="k">AGB akzeptiert</span><span class="v">${tosAt ? '<span class="satd-legal-ok">\u2713 ' + fmtDateTime(tosAt) + '</span>' : '<span class="satd-legal-bad">\u2717 fehlt</span>'}</span></div>`);
    if (waiverAt) {
        legalRows.push(`<div class="satd-row"><span class="k">Widerrufsverzicht<br><small style="color:#94a3b8;font-weight:400">\xA7 356 Abs. 5 BGB</small></span><span class="v"><span class="satd-legal-ok">\u2713 ${fmtDateTime(waiverAt)}</span>${waiverIp ? '<br><small style="color:#94a3b8;font-weight:400">IP: ' + esc(waiverIp) + '</small>' : ''}</span></div>`);
    } else {
        legalRows.push(`<div class="satd-row"><span class="k">Widerrufsverzicht<br><small style="color:#94a3b8;font-weight:400">\xA7 356 Abs. 5 BGB</small></span><span class="v"><span class="satd-legal-warn">\u26A0 nicht erteilt</span><br><small style="color:#94a3b8;font-weight:400">Altdaten vor 12.05.2026</small></span></div>`);
    }

    pn.querySelector('.satd-head').innerHTML = `
        <div>
            <h2>${esc(ownerName.trim() || t.name || '\u2014')}</h2>
            ${sub ? `<div class="sub"><a href="https://${esc(sub)}.glulando.de" target="_blank" style="color:#1E40AF;text-decoration:none;">${esc(sub)}.glulando.de \u2197</a></div>` : ''}
        </div>
        <button class="satd-close">&times;</button>
    `;
    pn.querySelector('.satd-close').addEventListener('click', closePanel);

    const featureHtml = features.length
        ? `<div class="satd-chip-line">${features.map(f => `<span class="satd-feature-chip">${esc(f.icon || '')} ${esc(f.label)}</span>`).join('')}</div>`
        : `<div class="satd-empty">Keine Platform-Features aktiv</div>`;

    const ticketHtml = tickets.length
        ? tickets.map(tk => `<div class="satd-ticket"><strong>#${tk.id} ${esc(tk.subject || 'Kein Betreff')}</strong><br><span style="color:#64748b;">${esc(tk.status)} \u00b7 ${fmtDate(tk.created_at)}</span></div>`).join('')
        : `<div class="satd-empty">Keine offenen Tickets</div>`;

    pn.querySelector('.satd-body').innerHTML = `
        <div class="satd-actions">
            <button class="primary" data-action="email">\u2709\uFE0F E-Mail</button>
            <button data-action="push">\uD83D\uDD14 Push senden</button>
            <button data-action="impersonate">\uD83D\uDC64 Einloggen</button>
            <button data-action="dsgvo">\uD83D\uDCE5 DSGVO-Export</button>
            <button data-action="toggle">${isActive ? '\uD83D\uDD12 Sperren' : '\uD83D\uDD13 Reaktivieren'}</button>
            <button class="danger" data-action="delete">\uD83D\uDDD1\uFE0F L\u00f6schen</button>
        </div>

        <div class="satd-section">
            <h3>\u00dcbersicht</h3>
            <div class="satd-grid">
                <div class="satd-stat"><div class="v">\u20AC${(data.total_revenue || 0).toFixed(0)}</div><div class="l">Revenue gesamt</div></div>
                <div class="satd-stat"><div class="v">${t.member_count || 0}</div><div class="l">Mitglieder</div></div>
                <div class="satd-stat"><div class="v">${features.length}</div><div class="l">Features aktiv</div></div>
                <div class="satd-stat"><div class="v">${t.push_subs || 0}</div><div class="l">Push-Abos</div></div>
            </div>
        </div>

        <div class="satd-section">
            <h3>Aktivit\u00e4t (7 Tage)</h3>
            <div class="satd-row"><span class="k">Aktive User</span><span class="v">${a.active_users_7d || 0}</span></div>
            <div class="satd-row"><span class="k">Posts</span><span class="v">${a.posts_7d || 0}</span></div>
            <div class="satd-row"><span class="k">Chat-Nachrichten</span><span class="v">${a.messages_7d || 0}</span></div>
            <div class="satd-row"><span class="k">Letzter Login</span><span class="v">${fmtDateTime(t.last_login_at)}</span></div>
        </div>

        <div class="satd-section">
            <h3>Stammdaten</h3>
            <div class="satd-row"><span class="k">E-Mail</span><span class="v">${esc(t.email || '\u2014')}</span></div>
            <div class="satd-row"><span class="k">Status</span><span class="v">${esc(t.status || '\u2014')}</span></div>
            <div class="satd-row"><span class="k">Angelegt</span><span class="v">${fmtDate(t.created_at)}</span></div>
            ${t.referral_digistore_id ? `<div class="satd-row"><span class="k">Geworben von</span><span class="v">\uD83E\uDD1D ${esc(t.referral_digistore_id)}</span></div>` : ''}
            ${data.referred_count > 0 ? `<div class="satd-row"><span class="k">Members via Partner</span><span class="v">${data.referred_count}</span></div>` : ''}
            ${t.lifetime_granted_at ? `<div class="satd-row"><span class="k">Lifetime seit</span><span class="v">${fmtDate(t.lifetime_granted_at)}</span></div>` : ''}
        </div>

        <div class="satd-section">
            <h3>Rechtliches</h3>
            ${legalRows.join('')}
        </div>

        <div class="satd-section">
            <h3>Aktive Features (${features.length})</h3>
            ${featureHtml}
        </div>

        <div class="satd-section">
            <h3>Support-Tickets</h3>
            ${ticketHtml}
        </div>
    `;

    pn.querySelectorAll('.satd-actions button').forEach(btn => {
        btn.addEventListener('click', () => handleAction(btn.dataset.action, t));
    });
}

async function handleAction(action, tenant) {
    switch (action) {
        case 'email': return openEmailModal(tenant);
        case 'push':  return openPushModal(tenant);
        case 'impersonate': return doImpersonate(tenant);
        case 'dsgvo': return doDsgvoExport(tenant);
        case 'toggle': return doToggleStatus(tenant);
        case 'delete': return doDelete(tenant);
    }
}

function openModal(title, formHtml, onSubmit) {
    const m = document.createElement('div');
    m.className = 'modal-overlay';
    m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10001;display:flex;align-items:center;justify-content:center;padding:16px;';
    m.innerHTML = `<div style="background:#fff;border-radius:12px;max-width:480px;width:100%;max-height:90vh;overflow-y:auto;">
        <div style="padding:16px 20px;border-bottom:1px solid #e5e7eb;display:flex;justify-content:space-between;align-items:center;">
            <h3 style="margin:0;font-size:16px;">${title}</h3>
            <button class="satd-m-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;">&times;</button>
        </div>
        <div class="satd-modal-form">${formHtml}</div>
        <div style="padding:12px 20px;border-top:1px solid #e5e7eb;display:flex;justify-content:flex-end;gap:8px;">
            <button class="satd-m-cancel" style="padding:8px 16px;border:1px solid #e2e8f0;background:#fff;border-radius:6px;cursor:pointer;">Abbrechen</button>
            <button class="satd-m-submit" style="padding:8px 16px;border:none;background:#1E40AF;color:#fff;border-radius:6px;cursor:pointer;font-weight:500;">Senden</button>
        </div>
    </div>`;
    document.body.appendChild(m);
    const close = () => m.remove();
    m.querySelector('.satd-m-close').addEventListener('click', close);
    m.querySelector('.satd-m-cancel').addEventListener('click', close);
    m.addEventListener('click', e => { if (e.target === m) close(); });
    m.querySelector('.satd-m-submit').addEventListener('click', async () => {
        const btn = m.querySelector('.satd-m-submit');
        btn.disabled = true; btn.textContent = '\u2026';
        try { await onSubmit(m); close(); }
        catch (e) { toast(e.message, 'error'); btn.disabled = false; btn.textContent = 'Senden'; }
    });
}

function openEmailModal(tenant) {
    openModal(`E-Mail an ${tenant.email}`, `
        <label>Betreff</label>
        <input id="satd-em-subj" placeholder="Betreff">
        <label>Nachricht</label>
        <textarea id="satd-em-body" placeholder="Hallo,&#10;&#10;..."></textarea>
    `, async (m) => {
        const subject = m.querySelector('#satd-em-subj').value.trim();
        const body    = m.querySelector('#satd-em-body').value.trim();
        if (!subject || !body) throw new Error('Betreff und Nachricht erforderlich');
        await apiCall('POST', `/superadmin/tenants/${currentTenantId}/send-message`, { subject, body });
        toast('E-Mail gesendet');
    });
}

function openPushModal(tenant) {
    openModal(`Push an ${tenant.first_name || 'Owner'}`, `
        <label>Titel</label>
        <input id="satd-pu-title" placeholder="Kurzer Titel" maxlength="50">
        <label>Nachricht</label>
        <textarea id="satd-pu-body" placeholder="Push-Text" maxlength="200" style="min-height:80px;"></textarea>
        <label>Link (optional)</label>
        <input id="satd-pu-url" placeholder="/admin/home" value="/admin/home">
    `, async (m) => {
        const title = m.querySelector('#satd-pu-title').value.trim();
        const body  = m.querySelector('#satd-pu-body').value.trim();
        const url   = m.querySelector('#satd-pu-url').value.trim() || '/admin/home';
        if (!title || !body) throw new Error('Titel und Nachricht erforderlich');
        await apiCall('POST', `/superadmin/tenants/${currentTenantId}/send-push`, { title, body, url });
        toast('Push gesendet');
    });
}

async function doImpersonate(tenant) {
    if (!confirm(`Als "${tenant.first_name || tenant.email}" einloggen? Wird protokolliert.`)) return;
    try {
        const res = await apiCall('POST', `/superadmin/tenants/${currentTenantId}/impersonate`);
        if (res?.token && res?.subdomain) {
            const url = `https://${res.subdomain}.glulando.de/?gl_impersonate=${encodeURIComponent(res.token)}`;
            window.open(url, '_blank');
            toast('Tab ge\u00f6ffnet. Falls Login-Maske erscheint: Seite einmal neu laden.');
        }
    } catch (e) { toast(e.message, 'error'); }
}

async function doDsgvoExport(tenant) {
    if (!confirm(`DSGVO-Export (Art. 15/20) f\u00fcr "${tenant.name || tenant.email}"?`)) return;
    try {
        const data = await apiCall('POST', `/superadmin/tenants/${currentTenantId}/data-export`);
        const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        const fname = (tenant.subdomain || 'tenant') + '-dsgvo-' + Date.now() + '.json';
        a.href = url; a.download = fname; a.click();
        URL.revokeObjectURL(url);
        toast('Export heruntergeladen');
    } catch (e) { toast(e.message, 'error'); }
}

async function doToggleStatus(tenant) {
    const newStatus = tenant.status === 'active' ? 'suspended' : 'active';
    if (!confirm(`Status auf "${newStatus}" \u00e4ndern?`)) return;
    try {
        await apiCall('PATCH', `/superadmin/tenants/${currentTenantId}`, { status: newStatus });
        toast('Status ge\u00e4ndert');
        closePanel();
        if (typeof Router !== 'undefined') Router.navigate('/superadmin/tenants');
    } catch (e) { toast(e.message, 'error'); }
}

async function doDelete(tenant) {
    if (!confirm(`\u26A0\uFE0F "${tenant.name || tenant.email}" UNWIDERRUFLICH l\u00f6schen?\n\nDSGVO Art. 17 \u2014 entfernt Users, Webapps, Push-Abos, Credits.`)) return;
    if (!confirm(`Letzte Best\u00e4tigung: "${tenant.name || tenant.email}"?`)) return;
    try {
        await apiCall('DELETE', `/superadmin/tenants/${currentTenantId}`);
        toast('Kunde gel\u00f6scht');
        closePanel();
        if (typeof Router !== 'undefined') Router.navigate('/superadmin/tenants');
    } catch (e) { toast(e.message, 'error'); }
}

function patchCardsClickable() {
    const cards = document.querySelectorAll('.satc-card');
    cards.forEach(card => {
        if (card.dataset.detailPanelAttached === '1') return;
        card.dataset.detailPanelAttached = '1';

        const actions = card.querySelector('.satc-actions');
        const imp = card.querySelector('.satc-imp');
        const tenantId = imp ? imp.dataset.id : null;
        if (!tenantId || !actions) return;

        actions.innerHTML = `<button class="btn btn-primary btn-sm" data-detail-id="${tenantId}" title="Details \u00f6ffnen" style="padding:6px 12px;font-size:12px;">Details \u2192</button>`;
        actions.querySelector('button').addEventListener('click', (e) => {
            e.stopPropagation();
            openPanel(tenantId);
        });

        card.style.cursor = 'pointer';
        card.addEventListener('click', (e) => {
            if (e.target.closest('a, button, .satc-reveal')) return;
            openPanel(tenantId);
        });
    });
}

function observe() {
    const target = document.getElementById('app') || document.body;
    if (!target) { setTimeout(observe, 200); return; }
    let timer = null;
    const scheduled = () => {
        if (location.pathname !== '/superadmin/tenants') return;
        clearTimeout(timer);
        timer = setTimeout(patchCardsClickable, 200);
    };
    new MutationObserver(scheduled).observe(target, { childList: true, subtree: true });
    if (location.pathname === '/superadmin/tenants') {
        setTimeout(patchCardsClickable, 400);
        setTimeout(patchCardsClickable, 1500);
    }

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && document.getElementById('satd-panel')) closePanel();
    });

    console.log('[sa-tenant-detail v1.1] observer attached');
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', observe);
} else {
    observe();
}

})();
