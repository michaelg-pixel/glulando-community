/**
 * glulando — SuperAdmin Partners v1.5
 *
 * v1.5 UX-Fix + Hinweis:
 *   + Desktop-Tabelle kompakter (7 statt 11 Spalten)
 *     - # und IP entfernt (IP bleibt im Detail-Modal)
 *     - Klicks/Signups/CR als "Performance"-Spalte zusammengefasst
 *   + Commission-Rate Field: WARN-Hinweis zu Digistore24-Sync
 * v1.4: Klickbare Zeilen + beschriftete Aktions-Buttons
 * v1.3: CSV-fetch + Resize-Dedup + Klick-Log
 */
(function () {
    let filterStatus = '';
    let searchQ = '';
    let currentList = [];
    let resizeTimer = null;
    let resizeBound = false;

    function debounce(fn, ms) {
        let t;
        return function () {
            const args = arguments;
            clearTimeout(t);
            t = setTimeout(() => fn.apply(this, args), ms);
        };
    }

    function convRate(p) {
        const c = parseInt(p.total_clicks) || 0;
        const s = parseInt(p.total_signups) || 0;
        if (!c) return '—';
        return ((s / c) * 100).toFixed(1) + '%';
    }

    async function PageSAPartners(_, el) {
        Layout.setTitle('Affiliate-Partner');
        el.innerHTML = `
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <h1 class="page-title" style="margin:0">🤝 Affiliate-Partner</h1>
            <div class="flex gap-2" style="flex-wrap:wrap;">
                <button class="btn btn-secondary btn-sm" id="pa-csv" title="Gefilterte Liste als CSV exportieren">📥 CSV</button>
                <a href="https://glulando.de/partner" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">↗ /partner</a>
            </div>
        </div>
        <div id="pa-stats" class="mb-4"></div>
        <div class="card mb-3" style="padding:12px;">
            <div class="flex gap-2" style="flex-wrap:wrap;">
                <input class="form-input" id="pa-q" placeholder="Suche Name, E-Mail, DS-ID&hellip;" style="flex:1;min-width:180px;font-size:0.9rem;">
                <select class="form-input" id="pa-status" style="max-width:150px;font-size:0.9rem;">
                    <option value="">Alle Status</option>
                    <option value="active">Aktiv</option>
                    <option value="suspended">Gesperrt</option>
                </select>
            </div>
        </div>
        <div id="pa-area"><div class="skeleton" style="height:280px"></div></div>
        <style>
            #pa-area tr.pa-row{cursor:pointer;transition:background 0.12s;}
            #pa-area tr.pa-row:hover{background:var(--bg-secondary,rgba(255,255,255,0.03));}
            #pa-area tr.pa-row td{vertical-align:middle;}
            #pa-area .card.pa-mcard{cursor:pointer;transition:transform 0.12s;}
            #pa-area .card.pa-mcard:active{transform:scale(0.99);}
            #pa-area .pa-perf{font-size:0.75rem;line-height:1.3;}
            #pa-area .pa-perf strong{font-size:0.85rem;}
        </style>`;

        loadStats();
        loadPartners();

        document.getElementById('pa-q')?.addEventListener('input', debounce(() => {
            searchQ = document.getElementById('pa-q').value.trim();
            loadPartners();
        }, 400));
        document.getElementById('pa-status')?.addEventListener('change', () => {
            filterStatus = document.getElementById('pa-status').value;
            loadPartners();
        });
        document.getElementById('pa-csv')?.addEventListener('click', downloadCsv);

        if (!resizeBound) {
            window.addEventListener('resize', resizeHandler);
            resizeBound = true;
        }
    }

    async function downloadCsv() {
        const qs = new URLSearchParams();
        if (filterStatus) qs.set('status', filterStatus);
        if (searchQ) qs.set('q', searchQ);
        const url = '/api/v1/superadmin/partners/export.csv' + (qs.toString() ? '?' + qs : '');
        try {
            const res = await fetch(url, {
                headers: State.token ? { 'Authorization': 'Bearer ' + State.token } : {},
                credentials: 'include',
            });
            if (!res.ok) { Toast.error('Export fehlgeschlagen (HTTP ' + res.status + ')'); return; }
            const blob = await res.blob();
            const blobUrl = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = blobUrl;
            a.download = 'glulando-partner-' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(blobUrl);
        } catch (e) {
            Toast.error('Netzwerkfehler beim CSV-Export');
        }
    }

    function resizeHandler() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            if (Router.current === '/superadmin/partners' && currentList.length) {
                renderList();
            }
        }, 200);
    }

    async function loadStats() {
        const box = document.getElementById('pa-stats');
        if (!box) return;
        const s = await API.get('/superadmin/partners/stats');
        if (!s) return;
        box.innerHTML = `
        <div class="kpi-grid">
            <div class="card kpi-card"><div class="kpi-label">Partner gesamt</div><div class="kpi-value">${s.total || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Aktiv</div><div class="kpi-value" style="color:var(--success,#22c55e)">${s.active || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Gesperrt</div><div class="kpi-value" style="color:var(--danger,#ef4444)">${s.suspended || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Klicks</div><div class="kpi-value">${s.total_clicks || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Signups</div><div class="kpi-value">${s.total_signups || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">&Oslash; Commission</div><div class="kpi-value">${s.avg_rate || 30}%</div></div>
        </div>`;
    }

    async function loadPartners() {
        const area = document.getElementById('pa-area');
        if (!area) return;
        const qs = new URLSearchParams();
        if (filterStatus) qs.set('status', filterStatus);
        if (searchQ) qs.set('q', searchQ);
        const data = await API.get('/superadmin/partners' + (qs.toString() ? '?' + qs : ''));
        currentList = data?.partners || [];
        renderList();
    }

    function renderList() {
        const area = document.getElementById('pa-area');
        if (!area) return;
        if (!currentList.length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">🤝</div><h3>Keine Partner gefunden</h3><p class="text-muted">Partner registrieren sich &uuml;ber <code>/partner</code>.</p></div>';
            return;
        }
        const isMobile = window.innerWidth < 768;
        area.innerHTML = isMobile ? renderCards(currentList) : renderTable(currentList);
        bindActions(area);
    }

    function renderCards(list) {
        return `<div class="flex flex-col gap-2">${list.map(p => {
            const isActive = p.status === 'active';
            return `<div class="card pa-mcard pa-detail" data-id="${p.id}" style="padding:12px;">
                <div class="flex justify-between items-center mb-2">
                    <div>
                        <strong class="text-sm">${H.esc(p.name)}</strong>
                        <div class="text-xs text-muted">#${p.id} &middot; ${H.esc(p.email)}</div>
                    </div>
                    <span class="badge badge-${isActive ? 'success' : 'neutral'}" style="font-size:0.7rem;">${isActive ? 'Aktiv' : 'Gesperrt'}</span>
                </div>
                <div class="flex gap-2 text-xs mb-2" style="flex-wrap:wrap;">
                    <span>DS-ID: <code style="background:var(--bg-secondary);padding:1px 4px;border-radius:3px;">${H.esc(p.digistore_id)}</code></span>
                    <span><strong>${p.commission_rate}%</strong></span>
                </div>
                <div class="flex gap-3 text-xs text-muted mb-2" style="flex-wrap:wrap;">
                    <span>👆 ${p.total_clicks}</span>
                    <span>✍️ ${p.total_signups}</span>
                    <span>📈 ${convRate(p)}</span>
                </div>
                <div class="text-xs text-muted mb-2">${formatDate(p.created_at)}</div>
                <div class="flex gap-2" style="flex-wrap:wrap;">
                    <button class="btn btn-primary btn-sm pa-detail" data-id="${p.id}" style="font-size:0.75rem;">✏️ Bearbeiten</button>
                    <button class="btn btn-ghost btn-sm pa-toggle" data-id="${p.id}" data-status="${p.status}" style="font-size:0.75rem;">${isActive ? '⏸ Sperren' : '▶ Aktivieren'}</button>
                </div>
            </div>`;
        }).join('')}</div>`;
    }

    function renderTable(list) {
        return `<div class="card"><div class="table-wrap"><table>
            <thead><tr>
                <th>Partner</th>
                <th>DS-ID</th>
                <th style="text-align:center;">Provision</th>
                <th style="text-align:center;" title="Klicks / Signups / Conversion-Rate">Performance</th>
                <th>Registriert</th>
                <th>Status</th>
                <th style="text-align:right;">Aktionen</th>
            </tr></thead>
            <tbody>${list.map(p => {
                const isActive = p.status === 'active';
                return `<tr class="pa-row pa-detail" data-id="${p.id}" title="Klicken zum Bearbeiten">
                    <td>
                        <div class="text-sm font-semibold">${H.esc(p.name)}</div>
                        <div class="text-xs text-muted">${H.esc(p.email)}</div>
                    </td>
                    <td><code class="text-xs" style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(p.digistore_id)}</code></td>
                    <td class="text-sm text-center font-semibold">${p.commission_rate}%</td>
                    <td class="text-center pa-perf">
                        <div><strong>${p.total_clicks}</strong> <span class="text-muted">Klicks</span></div>
                        <div class="text-muted">${p.total_signups} Signup${p.total_signups==1?'':'s'} &middot; ${convRate(p)}</div>
                    </td>
                    <td class="text-xs text-muted">${formatDate(p.created_at)}</td>
                    <td><span class="badge badge-${isActive ? 'success' : 'neutral'}">${isActive ? 'Aktiv' : 'Gesperrt'}</span></td>
                    <td style="white-space:nowrap;text-align:right;">
                        <button class="btn btn-primary btn-sm pa-detail" data-id="${p.id}" style="font-size:0.75rem;">✏️ Bearbeiten</button>
                        <button class="btn btn-ghost btn-sm pa-toggle" data-id="${p.id}" data-status="${p.status}" style="font-size:0.75rem;">${isActive ? '⏸ Sperren' : '▶ Aktivieren'}</button>
                    </td>
                </tr>`;
            }).join('')}</tbody>
        </table></div></div>`;
    }

    function bindActions(area) {
        area.querySelectorAll('.pa-detail').forEach(el => {
            el.addEventListener('click', (e) => {
                if (e.target.closest('.pa-toggle')) return;
                e.preventDefault();
                e.stopPropagation();
                showDetailModal(el.dataset.id);
            });
        });
        area.querySelectorAll('.pa-toggle').forEach(b => {
            b.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                toggleStatus(b.dataset.id, b.dataset.status);
            });
        });
    }

    async function toggleStatus(id, currentStatus) {
        const newStatus = currentStatus === 'active' ? 'suspended' : 'active';
        const res = await API.patch('/superadmin/partners/' + id, { status: newStatus });
        if (res) { Toast.success('Status ge\u00e4ndert!'); loadStats(); loadPartners(); }
    }

    async function showDetailModal(id) {
        const r = await API.get('/superadmin/partners/' + id);
        const p = r?.partner;
        if (!p) return;

        const isActive = p.status === 'active';
        const ov = document.createElement('div');
        ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:560px;">
            <div class="modal-header">
                <h3>Partner #${p.id} &mdash; ${H.esc(p.name)}</h3>
                <button class="btn btn-ghost modal-x">✕</button>
            </div>
            <div class="modal-body">
                <div class="grid gap-3" style="grid-template-columns:1fr;">
                    <div class="flex justify-between items-center" style="gap:8px;flex-wrap:wrap;">
                        <span class="badge badge-${isActive ? 'success' : 'neutral'}">${isActive ? '✓ Aktiv' : '⏸ Gesperrt'}</span>
                        <div class="flex gap-2" style="flex-wrap:wrap;">
                            <button class="btn btn-sm btn-secondary" id="pa-show-clicks">📋 Klick-Log</button>
                            <button class="btn btn-sm ${isActive ? 'btn-secondary' : 'btn-primary'}" id="pa-modal-toggle">${isActive ? '⏸ Sperren' : '▶ Aktivieren'}</button>
                        </div>
                    </div>
                    <div>
                        <div class="text-xs text-muted">E-Mail</div>
                        <div class="text-sm">${H.esc(p.email)}</div>
                    </div>
                    <div>
                        <div class="text-xs text-muted">Digistore24-ID</div>
                        <div class="text-sm"><code>${H.esc(p.digistore_id)}</code></div>
                    </div>
                    <div>
                        <div class="text-xs text-muted">Promo-Link</div>
                        <div class="text-sm" style="word-break:break-all;"><a href="${H.esc(p.promo_link)}" target="_blank" rel="noopener">${H.esc(p.promo_link)}</a></div>
                    </div>
                    <div class="grid gap-2" style="grid-template-columns:1fr 1fr;">
                        <div><div class="text-xs text-muted">IP-Adresse (Signup)</div><div class="text-sm">${p.ip_address || '—'}</div></div>
                        <div><div class="text-xs text-muted">Consent-Zeitpunkt</div><div class="text-sm">${formatDate(p.consent_at) || '—'}</div></div>
                    </div>
                    <div>
                        <div class="text-xs text-muted">User-Agent (Signup)</div>
                        <div class="text-xs" style="background:var(--bg-secondary);padding:6px 8px;border-radius:4px;word-break:break-all;">${H.esc(p.user_agent || '—')}</div>
                    </div>
                    <div class="grid gap-2" style="grid-template-columns:1fr 1fr 1fr;">
                        <div><div class="text-xs text-muted">Klicks</div><div class="text-sm font-semibold">${p.total_clicks}</div></div>
                        <div><div class="text-xs text-muted">Signups</div><div class="text-sm font-semibold">${p.total_signups}</div></div>
                        <div><div class="text-xs text-muted">Conv-Rate</div><div class="text-sm font-semibold">${convRate(p)}</div></div>
                    </div>
                    <hr style="border:none;border-top:1px solid var(--border,#2e2e2e);margin:4px 0;">
                    <div class="form-group">
                        <label class="form-label" style="font-size:0.8rem;">Commission-Rate (%) &mdash; nur intern</label>
                        <input class="form-input" type="number" id="pa-rate" value="${p.commission_rate}" min="0" max="100" step="0.5" style="max-width:140px;">
                        <div style="background:rgba(251,191,36,0.12);border-left:3px solid #f59e0b;padding:8px 10px;border-radius:4px;margin-top:6px;">
                            <div class="text-xs" style="color:#f59e0b;font-weight:600;margin-bottom:2px;">⚠️ Wichtig</div>
                            <div class="text-xs">Dieser Wert ist <strong>nur f&uuml;r deine interne &Uuml;bersicht</strong> (Reports, CSV-Export). Die <strong>tats&auml;chliche Provision</strong> wird in Digistore24 ausgezahlt — dort musst du den Wert separat anpassen (Produkt &rarr; Affiliates &rarr; Custom-Provision).</div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-size:0.8rem;">Notizen (intern)</label>
                        <textarea class="form-input" id="pa-notes" rows="2" placeholder="Interne Notizen zum Partner&hellip;">${H.esc(p.notes || '')}</textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="justify-content:space-between;flex-wrap:wrap;gap:8px;">
                <button class="btn btn-ghost btn-sm" id="pa-delete" style="color:var(--danger,#ef4444);">🗑 L&ouml;schen (DSGVO)</button>
                <div class="flex gap-2">
                    <button class="btn btn-secondary modal-x">Schlie&szlig;en</button>
                    <button class="btn btn-primary" id="pa-save">Speichern</button>
                </div>
            </div>
        </div>`;
        document.body.appendChild(ov);

        const close = () => ov.remove();
        ov.querySelectorAll('.modal-x').forEach(b => b.addEventListener('click', close));
        ov.addEventListener('click', e => { if (e.target === ov) close(); });

        document.getElementById('pa-modal-toggle')?.addEventListener('click', async () => {
            await toggleStatus(id, p.status);
            close();
        });

        document.getElementById('pa-show-clicks')?.addEventListener('click', () => showClicksModal(id, p.name));

        document.getElementById('pa-save')?.addEventListener('click', async () => {
            const rateRaw = document.getElementById('pa-rate').value;
            const rate = parseFloat(rateRaw);
            if (isNaN(rate) || rate < 0 || rate > 100) {
                Toast.error('Commission-Rate zwischen 0 und 100 angeben.');
                return;
            }
            const notes = document.getElementById('pa-notes').value.trim();
            const btn = document.getElementById('pa-save');
            btn.disabled = true;
            const res = await API.patch('/superadmin/partners/' + id, {
                commission_rate: rate,
                notes: notes,
            });
            if (res) { Toast.success('Partner gespeichert!'); close(); loadStats(); loadPartners(); }
            else btn.disabled = false;
        });

        document.getElementById('pa-delete')?.addEventListener('click', async () => {
            const c = parseInt(p.total_clicks) || 0;
            const s = parseInt(p.total_signups) || 0;
            let msg = `Partner "${p.name}" unwiderruflich l\u00f6schen?\n\n`;
            if (s > 0) {
                msg += `\u26a0\ufe0f ACHTUNG: ${s} Signups und ${c} Klicks verkn\u00fcpft!\n`;
                msg += `Die /r/${p.digistore_id}-Links funktionieren danach nicht mehr.\n\n`;
            } else if (c > 0) {
                msg += `Hinweis: ${c} Klicks bisher. Keine Signups.\n\n`;
            }
            msg += 'Wirklich l\u00f6schen? (DSGVO-konform, kann nicht r\u00fcckg\u00e4ngig gemacht werden)';
            if (!confirm(msg)) return;
            const res = await API.del('/superadmin/partners/' + id);
            if (res) { Toast.success('Partner gel\u00f6scht!'); close(); loadStats(); loadPartners(); }
        });
    }

    async function showClicksModal(partnerId, partnerName) {
        const data = await API.get('/superadmin/partners/' + partnerId + '/clicks');
        if (!data) return;
        const clicks = data.clicks || [];
        const f = data.fraud || {};

        const ov = document.createElement('div');
        ov.className = 'modal-overlay';
        ov.style.zIndex = '10000';
        ov.innerHTML = `<div class="modal" style="max-width:720px;">
            <div class="modal-header">
                <h3>Klick-Log &mdash; ${H.esc(partnerName)}</h3>
                <button class="btn btn-ghost modal-x">✕</button>
            </div>
            <div class="modal-body">
                <div class="kpi-grid mb-3" style="grid-template-columns:repeat(auto-fit,minmax(110px,1fr));">
                    <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${f.total || 0}</div></div>
                    <div class="card kpi-card"><div class="kpi-label">Unique IPs</div><div class="kpi-value">${f.unique_ips || 0}</div></div>
                    <div class="card kpi-card"><div class="kpi-label">Letzte 24h</div><div class="kpi-value">${f.last_24h || 0}</div></div>
                    ${f.top_ip ? `<div class="card kpi-card"><div class="kpi-label">H&auml;ufigste IP</div><div class="text-xs font-semibold" style="word-break:break-all;">${H.esc(f.top_ip.ip)}</div><div class="text-xs text-muted">${f.top_ip.count}&times;</div></div>` : ''}
                </div>
                ${!clicks.length ? '<div class="empty-state"><div class="icon">📋</div><h3>Keine Klicks bisher</h3></div>' : `
                <div class="table-wrap"><table>
                    <thead><tr>
                        <th>Zeitpunkt</th><th>IP</th><th>Referer</th><th>UTM</th><th>Flow</th>
                    </tr></thead>
                    <tbody>${clicks.map(c => `<tr>
                        <td class="text-xs">${formatDate(c.created_at)}</td>
                        <td class="text-xs text-muted">${H.esc(c.ip_address || '—')}</td>
                        <td class="text-xs text-muted" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${H.esc(c.referer || '')}">${H.esc(c.referer || '—')}</td>
                        <td class="text-xs text-muted">${c.utm_source ? H.esc(c.utm_source) : '—'}${c.utm_campaign ? ' / ' + H.esc(c.utm_campaign) : ''}</td>
                        <td>${c.is_admin_flow == 1 ? '<span class="badge badge-info" style="font-size:0.65rem;">Admin</span>' : '<span class="badge badge-neutral" style="font-size:0.65rem;">Member</span>'}</td>
                    </tr>`).join('')}</tbody>
                </table></div>
                <div class="text-xs text-muted mt-2">Letzte 50 Klicks. Bei viel Traffic aus gleicher IP kann das Fraud-Signal sein.</div>
                `}
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-x">Schlie&szlig;en</button>
            </div>
        </div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        ov.querySelectorAll('.modal-x').forEach(b => b.addEventListener('click', close));
        ov.addEventListener('click', e => { if (e.target === ov) close(); });
    }

    function formatDate(s) {
        if (!s) return '';
        try {
            const d = new Date(s);
            return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' })
                + ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
        } catch (e) { return s; }
    }

    Router.add('/superadmin/partners', PageSAPartners, { auth: true, superadmin: true });
})();
