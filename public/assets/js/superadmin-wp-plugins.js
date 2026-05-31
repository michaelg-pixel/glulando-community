/**
 * glulando — SuperAdmin WP-Plugins v1.0 (31.05.2026)
 *
 * Verwaltung der verkauften WordPress-Plugins:
 *   - Liste mit Health-Kennzahlen pro Plugin
 *   - Detail: Versionen, Health-Charts (WP/PHP/Plugin-Verteilung), letzte Checks
 *   - Neue Version hochladen (ZIP) mit Rollout-Settings
 *   - Rollout-Phase/% live nachjustieren (Slider/Buttons)
 *   - Notice-Push an einzelne Plugins oder global
 *
 * Routes:
 *   /superadmin/wp-plugins         Liste + globale Health-Matrix
 *   /superadmin/wp-plugins/{slug}  Detail
 *   /superadmin/wp-plugin-notices  Notice-Verwaltung
 */
(function () {
    const State_pl = {
        list: [],
        health: null,
    };

    // ─────────────────────────────────────────────────────────────
    // LISTE + HEALTH-MATRIX
    // ─────────────────────────────────────────────────────────────
    async function PageSAPlugins(_, el) {
        Layout.setTitle('WP-Plugins');
        el.innerHTML = `
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <h1 class="page-title" style="margin:0">🧩 WordPress-Plugins</h1>
            <div class="flex gap-2" style="flex-wrap:wrap;">
                <a href="#/superadmin/wp-plugin-notices" class="btn btn-secondary btn-sm">📢 Notices</a>
            </div>
        </div>
        <div id="wpp-health" class="mb-4"></div>
        <div id="wpp-list"><div class="skeleton" style="height:240px"></div></div>
        <style>
            .wpp-row{cursor:pointer;transition:background 0.12s;}
            .wpp-row:hover{background:var(--bg-secondary,rgba(255,255,255,0.03));}
            .wpp-bar{display:inline-block;height:8px;background:var(--bg-secondary,#2a2a2a);border-radius:4px;overflow:hidden;width:100%;max-width:160px;vertical-align:middle;}
            .wpp-bar-fill{display:block;height:100%;background:linear-gradient(90deg,#22c55e,#16a34a);}
            .wpp-bar-fill.warn{background:linear-gradient(90deg,#f59e0b,#d97706);}
            .wpp-bar-fill.bad{background:linear-gradient(90deg,#ef4444,#b91c1c);}
            .wpp-dist-row{display:flex;align-items:center;gap:8px;padding:4px 0;font-size:0.8rem;}
            .wpp-dist-row .wpp-dist-label{min-width:80px;font-weight:600;}
            .wpp-dist-row .wpp-dist-count{min-width:50px;text-align:right;color:var(--text-muted,#999);}
        </style>`;
        loadHealthAndList();
    }

    async function loadHealthAndList() {
        const [health, data] = await Promise.all([
            API.get('/superadmin/wp-plugins/health'),
            API.get('/superadmin/wp-plugins'),
        ]);
        State_pl.health = health;
        State_pl.list = data?.plugins || [];
        renderHealth();
        renderList();
    }

    function renderHealth() {
        const box = document.getElementById('wpp-health');
        if (!box || !State_pl.health) return;
        const t = State_pl.health.totals || {};
        const wp = State_pl.health.by_wp || [];
        const php = State_pl.health.by_php || [];

        const wpMax = wp.reduce((a,b) => Math.max(a, parseInt(b.installs)||0), 0) || 1;
        const phpMax = php.reduce((a,b) => Math.max(a, parseInt(b.installs)||0), 0) || 1;

        const wpRows = wp.slice(0, 8).map(r => {
            const pct = Math.round((parseInt(r.installs)||0) * 100 / wpMax);
            return `<div class="wpp-dist-row">
                <span class="wpp-dist-label">WP ${H.esc(r.wp_version)}</span>
                <span class="wpp-bar"><span class="wpp-bar-fill" style="width:${pct}%"></span></span>
                <span class="wpp-dist-count">${r.installs}</span>
            </div>`;
        }).join('');

        const phpRows = php.slice(0, 8).map(r => {
            const installs = parseInt(r.installs)||0;
            const pct = Math.round(installs * 100 / phpMax);
            // PHP < 8.0 als bad markieren
            const isBad = r.php_version && (function(){
                const m = String(r.php_version).match(/^(\d+)\.(\d+)/);
                if (!m) return false;
                return (parseInt(m[1]) < 8) || (parseInt(m[1]) == 8 && parseInt(m[2]) < 1);
            })();
            const cls = isBad ? 'bad' : '';
            return `<div class="wpp-dist-row">
                <span class="wpp-dist-label">PHP ${H.esc(r.php_version)}</span>
                <span class="wpp-bar"><span class="wpp-bar-fill ${cls}" style="width:${pct}%"></span></span>
                <span class="wpp-dist-count">${r.installs}</span>
            </div>`;
        }).join('');

        box.innerHTML = `
        <div class="kpi-grid mb-3">
            <div class="card kpi-card"><div class="kpi-label">Aktive Installationen (30T)</div><div class="kpi-value">${t.total_installs || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Unique Domains</div><div class="kpi-value">${t.unique_domains || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Stale (&gt;30T)</div><div class="kpi-value" style="color:var(--text-muted)">${t.stale || 0}</div></div>
        </div>
        <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr));">
            <div class="card" style="padding:14px;">
                <h3 class="text-sm font-semibold mb-2">WordPress-Versionen</h3>
                ${wp.length ? wpRows : '<div class="text-xs text-muted">Noch keine Daten.</div>'}
            </div>
            <div class="card" style="padding:14px;">
                <h3 class="text-sm font-semibold mb-2">PHP-Versionen <span class="text-xs text-muted">(rot = &lt; 8.1)</span></h3>
                ${php.length ? phpRows : '<div class="text-xs text-muted">Noch keine Daten.</div>'}
            </div>
        </div>`;
    }

    function renderList() {
        const box = document.getElementById('wpp-list');
        if (!box) return;
        if (!State_pl.list.length) {
            box.innerHTML = '<div class="empty-state"><div class="icon">🧩</div><h3>Noch keine Plugins angelegt</h3><p class="text-muted">Plugins werden ueber die DB-Zeile <code>wp_plugins</code> oder per DS24-Webhook angelegt.</p></div>';
            return;
        }
        const isMobile = window.innerWidth < 768;
        box.innerHTML = isMobile ? renderListCards() : renderListTable();
        bindListActions(box);
    }

    function renderListTable() {
        return `<div class="card"><div class="table-wrap"><table>
            <thead><tr>
                <th>Plugin</th>
                <th>Aktuelle Version</th>
                <th style="text-align:center;">Lizenzen aktiv</th>
                <th style="text-align:center;">Installs (30T)</th>
                <th style="text-align:center;">Versionen</th>
                <th>Status</th>
            </tr></thead>
            <tbody>${State_pl.list.map(p => `
                <tr class="wpp-row wpp-detail" data-id="${p.id}" title="Detail oeffnen">
                    <td>
                        <div class="text-sm font-semibold">${H.esc(p.name)}</div>
                        <div class="text-xs text-muted"><code>${H.esc(p.slug)}</code></div>
                    </td>
                    <td><code class="text-xs">${H.esc(p.current_version || '—')}</code></td>
                    <td class="text-center">${p.active_licenses || 0}</td>
                    <td class="text-center">${p.active_installs || 0}</td>
                    <td class="text-center text-xs text-muted">${p.version_count || 0}</td>
                    <td><span class="badge badge-${p.status === 'active' ? 'success' : (p.status === 'beta' ? 'info' : 'neutral')}">${H.esc(p.status)}</span></td>
                </tr>
            `).join('')}</tbody>
        </table></div></div>`;
    }

    function renderListCards() {
        return `<div class="flex flex-col gap-2">${State_pl.list.map(p => `
            <div class="card wpp-detail" data-id="${p.id}" style="padding:12px;cursor:pointer;">
                <div class="flex justify-between items-center mb-2">
                    <div>
                        <strong class="text-sm">${H.esc(p.name)}</strong>
                        <div class="text-xs text-muted"><code>${H.esc(p.slug)}</code></div>
                    </div>
                    <span class="badge badge-${p.status === 'active' ? 'success' : (p.status === 'beta' ? 'info' : 'neutral')}">${H.esc(p.status)}</span>
                </div>
                <div class="flex gap-3 text-xs text-muted" style="flex-wrap:wrap;">
                    <span>v${H.esc(p.current_version || '—')}</span>
                    <span>${p.active_licenses || 0} Lizenzen</span>
                    <span>${p.active_installs || 0} Installs</span>
                </div>
            </div>
        `).join('')}</div>`;
    }

    function bindListActions(box) {
        box.querySelectorAll('.wpp-detail').forEach(el => {
            el.addEventListener('click', () => {
                location.hash = '#/superadmin/wp-plugins/' + el.dataset.id;
            });
        });
    }

    // ─────────────────────────────────────────────────────────────
    // DETAIL
    // ─────────────────────────────────────────────────────────────
    async function PageSAPluginDetail(params, el) {
        const id = params.id;
        Layout.setTitle('Plugin Detail');
        el.innerHTML = '<div class="skeleton" style="height:280px"></div>';

        const data = await API.get('/superadmin/wp-plugins/' + id);
        if (!data || !data.plugin) {
            el.innerHTML = '<div class="empty-state"><div class="icon">❌</div><h3>Plugin nicht gefunden</h3><p><a href="#/superadmin/wp-plugins" class="btn btn-secondary">Zurueck zur Liste</a></p></div>';
            return;
        }
        renderDetail(el, data);
    }

    function renderDetail(el, data) {
        const p = data.plugin;
        const versions = data.versions || [];
        const h = data.health || {};
        const dls = data.downloads_30d || {};
        const recent = data.recent_checks || [];

        el.innerHTML = `
        <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
            <div>
                <a href="#/superadmin/wp-plugins" class="text-xs text-muted">&larr; alle Plugins</a>
                <h1 class="page-title" style="margin:4px 0 0 0;">🧩 ${H.esc(p.name)}</h1>
                <div class="text-xs text-muted"><code>${H.esc(p.slug)}</code> &middot; v${H.esc(p.current_version || '—')} &middot; <span class="badge badge-${p.status === 'active' ? 'success' : (p.status === 'beta' ? 'info' : 'neutral')}" style="font-size:0.65rem;">${H.esc(p.status)}</span></div>
            </div>
            <div class="flex gap-2" style="flex-wrap:wrap;">
                <button class="btn btn-primary btn-sm" id="wpp-upload-btn">⬆ Neue Version</button>
                <button class="btn btn-secondary btn-sm" id="wpp-edit-btn">✏️ Plugin-Daten</button>
            </div>
        </div>

        <div class="kpi-grid mb-3">
            <div class="card kpi-card"><div class="kpi-label">Versionen</div><div class="kpi-value">${versions.length}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Downloads (30T)</div><div class="kpi-value">${dls.total || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Unique Lizenzen</div><div class="kpi-value">${dls.unique_licenses || 0}</div></div>
        </div>

        <div class="grid gap-3 mb-4" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr));">
            ${distCard('Plugin-Versionen', (h.plugin_versions || []).map(r => ({label:'v'+(r.plugin_version||'?'), count:r.installs})))}
            ${distCard('WordPress', (h.wp_versions || []).map(r => ({label:'WP '+r.wp_version, count:r.installs})))}
            ${distCard('PHP', (h.php_versions || []).map(r => ({label:'PHP '+r.php_version, count:r.installs, bad:isPhpOld(r.php_version)})))}
        </div>

        <div class="card mb-4" style="padding:16px;">
            <h3 class="text-sm font-semibold mb-3">Versionen &amp; Rollout</h3>
            <div id="wpp-versions">${renderVersions(versions, p.id)}</div>
        </div>

        <div class="card" style="padding:16px;">
            <h3 class="text-sm font-semibold mb-3">Letzte Check-Events</h3>
            ${recent.length ? `<div class="table-wrap"><table>
                <thead><tr><th>Zeit</th><th>Domain</th><th>Plugin</th><th>WP</th><th>PHP</th><th>Ergebnis</th></tr></thead>
                <tbody>${recent.map(c => `<tr>
                    <td class="text-xs">${formatDateShort(c.checked_at)}</td>
                    <td class="text-xs">${H.esc(c.domain || '—')}</td>
                    <td class="text-xs"><code>${H.esc(c.plugin_version || '—')}</code></td>
                    <td class="text-xs">${H.esc(c.wp_version || '—')}</td>
                    <td class="text-xs">${H.esc(c.php_version || '—')}</td>
                    <td><span class="badge badge-${c.result === 'valid' ? 'success' : (c.result === 'invalid' ? 'danger' : 'neutral')}" style="font-size:0.65rem;">${H.esc(c.result)}</span></td>
                </tr>`).join('')}</tbody>
            </table></div>` : '<div class="text-xs text-muted">Noch keine Checks.</div>'}
        </div>`;

        document.getElementById('wpp-upload-btn').addEventListener('click', () => showUploadModal(p));
        document.getElementById('wpp-edit-btn').addEventListener('click', () => showEditModal(p));
        bindVersionActions(p.id);
    }

    function distCard(title, rows) {
        if (!rows || !rows.length) {
            return `<div class="card" style="padding:14px;">
                <h3 class="text-sm font-semibold mb-2">${title}</h3>
                <div class="text-xs text-muted">Noch keine Daten.</div>
            </div>`;
        }
        const max = rows.reduce((a,b) => Math.max(a, parseInt(b.count)||0), 0) || 1;
        return `<div class="card" style="padding:14px;">
            <h3 class="text-sm font-semibold mb-2">${title}</h3>
            ${rows.slice(0, 6).map(r => {
                const pct = Math.round((parseInt(r.count)||0) * 100 / max);
                return `<div class="wpp-dist-row">
                    <span class="wpp-dist-label">${H.esc(r.label)}</span>
                    <span class="wpp-bar"><span class="wpp-bar-fill ${r.bad ? 'bad' : ''}" style="width:${pct}%"></span></span>
                    <span class="wpp-dist-count">${r.count}</span>
                </div>`;
            }).join('')}
        </div>`;
    }

    function isPhpOld(v) {
        const m = String(v||'').match(/^(\d+)\.(\d+)/);
        if (!m) return false;
        return (parseInt(m[1]) < 8) || (parseInt(m[1]) == 8 && parseInt(m[2]) < 1);
    }

    function renderVersions(versions, pluginId) {
        if (!versions.length) {
            return '<div class="text-xs text-muted">Noch keine Versionen hochgeladen. Klick &laquo;Neue Version&raquo;.</div>';
        }
        return versions.map(v => {
            const phase = String(v.rollout_phase || 'full');
            const pct = parseInt(v.rollout_percent) || 0;
            const phaseBadge = phase === 'paused'
                ? '<span class="badge badge-neutral">⏸ Pausiert</span>'
                : (phase === 'full'
                    ? '<span class="badge badge-success">✓ 100%</span>'
                    : `<span class="badge badge-info">📊 ${pct}%</span>`);
            const startedAgo = v.rollout_started_at ? humanAgo(v.rollout_started_at) : null;
            const size = v.file_size ? (Math.round((v.file_size/1024/1024)*10)/10) + ' MB' : '—';
            return `<div class="card mb-2" style="padding:12px;background:var(--bg-secondary,rgba(255,255,255,0.02));">
                <div class="flex justify-between items-center mb-2" style="flex-wrap:wrap;gap:8px;">
                    <div>
                        <strong>v${H.esc(v.version)}</strong>
                        ${v.is_stable == 1 ? '' : '<span class="badge badge-neutral" style="font-size:0.65rem;">Beta</span>'}
                        ${phaseBadge}
                        <div class="text-xs text-muted">
                            ${formatDateShort(v.released_at)} &middot; ${size}
                            ${v.min_wp_version ? ` &middot; WP&ge;${H.esc(v.min_wp_version)}` : ''}
                            ${v.min_php_version ? ` &middot; PHP&ge;${H.esc(v.min_php_version)}` : ''}
                            ${startedAgo ? ' &middot; Rollout vor ' + startedAgo : ''}
                        </div>
                    </div>
                    <div class="flex gap-2" style="flex-wrap:wrap;">
                        <button class="btn btn-ghost btn-sm wpp-roll" data-vid="${v.id}" data-phase="paused"  title="Rollout pausieren">⏸</button>
                        <button class="btn btn-ghost btn-sm wpp-roll" data-vid="${v.id}" data-phase="staged" data-pct="10"  title="10% Rollout">10%</button>
                        <button class="btn btn-ghost btn-sm wpp-roll" data-vid="${v.id}" data-phase="staged" data-pct="50"  title="50% Rollout">50%</button>
                        <button class="btn btn-primary btn-sm wpp-roll" data-vid="${v.id}" data-phase="full"   title="100% an alle">100%</button>
                        <button class="btn btn-ghost btn-sm wpp-del" data-vid="${v.id}" title="Loeschen" style="color:var(--danger,#ef4444);">🗑</button>
                    </div>
                </div>
                ${v.changelog ? `<details class="text-xs"><summary class="text-muted" style="cursor:pointer;">Changelog</summary><pre style="white-space:pre-wrap;background:var(--bg,#1a1a1a);padding:8px;border-radius:4px;margin-top:4px;">${H.esc(v.changelog)}</pre></details>` : ''}
            </div>`;
        }).join('');
    }

    function bindVersionActions(pluginId) {
        document.querySelectorAll('.wpp-roll').forEach(b => {
            b.addEventListener('click', async () => {
                const vid = b.dataset.vid;
                const phase = b.dataset.phase;
                const pct = parseInt(b.dataset.pct || '');
                const body = { rollout_phase: phase };
                if (phase === 'staged' && !isNaN(pct)) body.rollout_percent = pct;
                if (phase === 'full') body.rollout_percent = 100;
                if (phase === 'paused') body.rollout_percent = 0;
                const res = await API.patch('/superadmin/wp-plugins/' + pluginId + '/versions/' + vid, body);
                if (res) { Toast.success('Rollout aktualisiert.'); reloadDetail(pluginId); }
            });
        });
        document.querySelectorAll('.wpp-del').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Diese Version wirklich loeschen?')) return;
                const vid = b.dataset.vid;
                const res = await API.del('/superadmin/wp-plugins/' + pluginId + '/versions/' + vid);
                if (res) { Toast.success('Version geloescht.'); reloadDetail(pluginId); }
            });
        });
    }

    async function reloadDetail(id) {
        const el = document.getElementById('app') || document.querySelector('main') || document.body;
        // einfach den aktuellen Container neu rendern
        const data = await API.get('/superadmin/wp-plugins/' + id);
        const root = document.querySelector('.page-title')?.closest('main') || document.getElementById('app') || el;
        if (data && root) renderDetail(root, data);
    }

    // ─────────────────────────────────────────────────────────────
    // UPLOAD-MODAL (multipart/form-data)
    // ─────────────────────────────────────────────────────────────
    function showUploadModal(p) {
        const ov = document.createElement('div');
        ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:600px;">
            <div class="modal-header">
                <h3>Neue Version &mdash; ${H.esc(p.name)}</h3>
                <button class="btn btn-ghost modal-x">✕</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">ZIP-Datei *</label>
                    <input type="file" class="form-input" id="wpp-up-zip" accept=".zip,application/zip">
                </div>
                <div class="grid gap-3" style="grid-template-columns:1fr 1fr;">
                    <div class="form-group">
                        <label class="form-label">Version *</label>
                        <input class="form-input" id="wpp-up-ver" placeholder="1.2.3">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Mindest-WP</label>
                        <input class="form-input" id="wpp-up-wp" placeholder="6.0">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Mindest-PHP</label>
                    <input class="form-input" id="wpp-up-php" placeholder="8.1" style="max-width:160px;">
                </div>
                <div class="form-group">
                    <label class="form-label">Changelog</label>
                    <textarea class="form-input" id="wpp-up-log" rows="5" placeholder="- Neues Feature X&#10;- Bugfix Y"></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">Rollout-Strategie</label>
                    <select class="form-input" id="wpp-up-phase" style="max-width:220px;">
                        <option value="staged" selected>Staged (10% &rarr; 50% &rarr; 100%)</option>
                        <option value="paused">Pausiert (nur intern verfuegbar)</option>
                        <option value="full">Sofort an alle (100%)</option>
                    </select>
                </div>
                <div class="form-group" id="wpp-up-pct-row">
                    <label class="form-label">Start-Prozent (Staged)</label>
                    <input class="form-input" type="number" id="wpp-up-pct" value="10" min="0" max="100" style="max-width:120px;">
                    <div class="text-xs text-muted mt-1">Klassischer Plan: Start bei 10%, dann manuell auf 50%/100% hochziehen.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-x">Abbrechen</button>
                <button class="btn btn-primary" id="wpp-up-save">Hochladen</button>
            </div>
        </div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        ov.querySelectorAll('.modal-x').forEach(b => b.addEventListener('click', close));
        ov.addEventListener('click', e => { if (e.target === ov) close(); });

        const phaseSel = document.getElementById('wpp-up-phase');
        const pctRow = document.getElementById('wpp-up-pct-row');
        const togglePct = () => pctRow.style.display = (phaseSel.value === 'staged') ? '' : 'none';
        phaseSel.addEventListener('change', togglePct);
        togglePct();

        document.getElementById('wpp-up-save').addEventListener('click', async () => {
            const fileEl = document.getElementById('wpp-up-zip');
            const file = fileEl.files && fileEl.files[0];
            const ver = document.getElementById('wpp-up-ver').value.trim();
            if (!file) { Toast.error('Bitte ZIP auswaehlen.'); return; }
            if (!ver) { Toast.error('Versionsnummer fehlt.'); return; }

            const fd = new FormData();
            fd.append('zip', file);
            fd.append('version', ver);
            fd.append('changelog', document.getElementById('wpp-up-log').value);
            fd.append('min_wp_version', document.getElementById('wpp-up-wp').value.trim());
            fd.append('min_php_version', document.getElementById('wpp-up-php').value.trim());
            fd.append('rollout_phase', phaseSel.value);
            fd.append('rollout_percent', phaseSel.value === 'full' ? '100'
                                       : phaseSel.value === 'paused' ? '0'
                                       : document.getElementById('wpp-up-pct').value);

            const btn = document.getElementById('wpp-up-save');
            btn.disabled = true; btn.textContent = 'Lade hoch…';
            try {
                const res = await fetch('/api/v1/superadmin/wp-plugins/' + p.id + '/versions', {
                    method: 'POST',
                    headers: State.token ? { 'Authorization': 'Bearer ' + State.token } : {},
                    credentials: 'include',
                    body: fd,
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    Toast.error((data && (data.error || data.message)) || ('HTTP ' + res.status));
                    btn.disabled = false; btn.textContent = 'Hochladen';
                    return;
                }
                Toast.success('Version hochgeladen!');
                close();
                reloadDetail(p.id);
            } catch (e) {
                Toast.error('Upload fehlgeschlagen.');
                btn.disabled = false; btn.textContent = 'Hochladen';
            }
        });
    }

    // ─────────────────────────────────────────────────────────────
    // EDIT-MODAL (Plugin-Stamm)
    // ─────────────────────────────────────────────────────────────
    function showEditModal(p) {
        const ov = document.createElement('div');
        ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:560px;">
            <div class="modal-header">
                <h3>Plugin-Daten &mdash; ${H.esc(p.name)}</h3>
                <button class="btn btn-ghost modal-x">✕</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Slug *</label>
                    <input class="form-input" id="wpp-ed-slug" value="${H.esc(p.slug)}">
                    <div class="text-xs text-muted mt-1">Muss exakt zur Konstante <code>PLUGIN_SLUG</code> im Plugin passen.</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Name</label>
                    <input class="form-input" id="wpp-ed-name" value="${H.esc(p.name || '')}">
                </div>
                <div class="form-group">
                    <label class="form-label">DS24-Produkt-ID</label>
                    <input class="form-input" id="wpp-ed-ds" value="${H.esc(p.ds24_product_id || '')}" placeholder="54477">
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select class="form-input" id="wpp-ed-status" style="max-width:200px;">
                        <option value="active" ${p.status === 'active' ? 'selected':''}>Aktiv</option>
                        <option value="beta" ${p.status === 'beta' ? 'selected':''}>Beta</option>
                        <option value="disabled" ${p.status === 'disabled' ? 'selected':''}>Deaktiviert</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Beschreibung</label>
                    <textarea class="form-input" id="wpp-ed-desc" rows="3">${H.esc(p.description || '')}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-x">Abbrechen</button>
                <button class="btn btn-primary" id="wpp-ed-save">Speichern</button>
            </div>
        </div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        ov.querySelectorAll('.modal-x').forEach(b => b.addEventListener('click', close));
        ov.addEventListener('click', e => { if (e.target === ov) close(); });

        document.getElementById('wpp-ed-save').addEventListener('click', async () => {
            const body = {
                slug:            document.getElementById('wpp-ed-slug').value.trim(),
                name:            document.getElementById('wpp-ed-name').value.trim(),
                ds24_product_id: document.getElementById('wpp-ed-ds').value.trim(),
                status:          document.getElementById('wpp-ed-status').value,
                description:     document.getElementById('wpp-ed-desc').value,
            };
            const res = await API.patch('/superadmin/wp-plugins/' + p.id, body);
            if (res) { Toast.success('Plugin gespeichert.'); close(); reloadDetail(p.id); }
        });
    }

    // ─────────────────────────────────────────────────────────────
    // NOTICES-PAGE
    // ─────────────────────────────────────────────────────────────
    async function PageSANotices(_, el) {
        Layout.setTitle('Plugin-Notices');
        el.innerHTML = `
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <div>
                <a href="#/superadmin/wp-plugins" class="text-xs text-muted">&larr; alle Plugins</a>
                <h1 class="page-title" style="margin:4px 0 0 0;">📢 Plugin-Notices</h1>
            </div>
            <button class="btn btn-primary btn-sm" id="wppn-new">+ Neue Notice</button>
        </div>
        <div class="text-sm text-muted mb-3">Notices erscheinen im WP-Admin-Backend der Kunden als Hinweis ueber den Lizenz-Heartbeat (taeglich).</div>
        <div id="wppn-list"><div class="skeleton" style="height:200px"></div></div>`;
        const plugins = (await API.get('/superadmin/wp-plugins'))?.plugins || [];
        loadNotices(plugins);
        document.getElementById('wppn-new').addEventListener('click', () => showNoticeModal(null, plugins));
    }

    async function loadNotices(plugins) {
        const data = await API.get('/superadmin/wp-plugins/notices');
        const list = data?.notices || [];
        const box = document.getElementById('wppn-list');
        if (!box) return;
        if (!list.length) {
            box.innerHTML = '<div class="empty-state"><div class="icon">📢</div><h3>Keine Notices</h3><p class="text-muted">Erstelle eine Nachricht, die im WP-Admin deiner Kunden erscheint.</p></div>';
            return;
        }
        box.innerHTML = `<div class="flex flex-col gap-2">${list.map(n => `
            <div class="card" style="padding:12px;border-left:3px solid ${levelColor(n.level)};">
                <div class="flex justify-between items-center mb-1" style="gap:8px;flex-wrap:wrap;">
                    <strong>${H.esc(n.title)}</strong>
                    <div class="flex gap-2">
                        <span class="badge badge-${n.active == 1 ? 'success' : 'neutral'}" style="font-size:0.65rem;">${n.active == 1 ? 'Aktiv' : 'Inaktiv'}</span>
                        <button class="btn btn-ghost btn-sm wppn-toggle" data-id="${n.id}" data-active="${n.active}">${n.active == 1 ? 'Deaktivieren' : 'Aktivieren'}</button>
                        <button class="btn btn-ghost btn-sm wppn-edit" data-id="${n.id}">Bearbeiten</button>
                        <button class="btn btn-ghost btn-sm wppn-del" data-id="${n.id}" style="color:var(--danger,#ef4444);">🗑</button>
                    </div>
                </div>
                <div class="text-sm mb-1">${H.esc(n.message)}</div>
                <div class="text-xs text-muted">
                    Plugin: ${n.plugin_name ? H.esc(n.plugin_name) : '<em>alle</em>'} &middot;
                    Level: <strong>${H.esc(n.level)}</strong> &middot;
                    ${n.starts_at ? 'Ab ' + formatDateShort(n.starts_at) : ''}
                    ${n.expires_at ? ' bis ' + formatDateShort(n.expires_at) : ''}
                </div>
            </div>
        `).join('')}</div>`;
        bindNoticeActions(plugins);
    }

    function bindNoticeActions(plugins) {
        document.querySelectorAll('.wppn-toggle').forEach(b => b.addEventListener('click', async () => {
            const id = b.dataset.id;
            const active = b.dataset.active == '1' ? 0 : 1;
            const res = await API.patch('/superadmin/wp-plugins/notices/' + id, { active });
            if (res) { Toast.success('Aktualisiert.'); loadNotices(plugins); }
        }));
        document.querySelectorAll('.wppn-edit').forEach(b => b.addEventListener('click', async () => {
            const all = (await API.get('/superadmin/wp-plugins/notices'))?.notices || [];
            const n = all.find(x => x.id == b.dataset.id);
            if (n) showNoticeModal(n, plugins);
        }));
        document.querySelectorAll('.wppn-del').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Notice loeschen?')) return;
            const res = await API.del('/superadmin/wp-plugins/notices/' + b.dataset.id);
            if (res) { Toast.success('Geloescht.'); loadNotices(plugins); }
        }));
    }

    function showNoticeModal(notice, plugins) {
        const isNew = !notice;
        const n = notice || {
            plugin_id: '', title: '', message: '', level: 'info',
            cta_label: '', cta_url: '', starts_at: '', expires_at: '', active: 1,
        };
        const ov = document.createElement('div');
        ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:580px;">
            <div class="modal-header">
                <h3>${isNew ? 'Neue Notice' : 'Notice bearbeiten'}</h3>
                <button class="btn btn-ghost modal-x">✕</button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Plugin</label>
                    <select class="form-input" id="wppn-plugin">
                        <option value="">— Alle Plugins —</option>
                        ${plugins.map(p => `<option value="${p.id}" ${n.plugin_id == p.id ? 'selected':''}>${H.esc(p.name)}</option>`).join('')}
                    </select>
                </div>
                <div class="grid gap-3" style="grid-template-columns:1fr 1fr;">
                    <div class="form-group">
                        <label class="form-label">Level</label>
                        <select class="form-input" id="wppn-level">
                            ${['info','success','warning','error'].map(l => `<option value="${l}" ${n.level === l ? 'selected':''}>${l}</option>`).join('')}
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Aktiv</label>
                        <select class="form-input" id="wppn-active">
                            <option value="1" ${n.active == 1 ? 'selected':''}>Ja</option>
                            <option value="0" ${n.active == 0 ? 'selected':''}>Nein</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Titel *</label>
                    <input class="form-input" id="wppn-title" value="${H.esc(n.title || '')}">
                </div>
                <div class="form-group">
                    <label class="form-label">Nachricht *</label>
                    <textarea class="form-input" id="wppn-message" rows="4">${H.esc(n.message || '')}</textarea>
                </div>
                <div class="grid gap-3" style="grid-template-columns:1fr 2fr;">
                    <div class="form-group">
                        <label class="form-label">Button-Text</label>
                        <input class="form-input" id="wppn-cta" value="${H.esc(n.cta_label || '')}" placeholder="Mehr">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Button-Link</label>
                        <input class="form-input" id="wppn-url" value="${H.esc(n.cta_url || '')}" placeholder="https://glulando.de/...">
                    </div>
                </div>
                <div class="grid gap-3" style="grid-template-columns:1fr 1fr;">
                    <div class="form-group">
                        <label class="form-label">Ab</label>
                        <input type="datetime-local" class="form-input" id="wppn-from" value="${toDtLocal(n.starts_at)}">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Bis</label>
                        <input type="datetime-local" class="form-input" id="wppn-to" value="${toDtLocal(n.expires_at)}">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-x">Abbrechen</button>
                <button class="btn btn-primary" id="wppn-save">${isNew ? 'Anlegen' : 'Speichern'}</button>
            </div>
        </div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        ov.querySelectorAll('.modal-x').forEach(b => b.addEventListener('click', close));
        ov.addEventListener('click', e => { if (e.target === ov) close(); });

        document.getElementById('wppn-save').addEventListener('click', async () => {
            const body = {
                plugin_id:  document.getElementById('wppn-plugin').value ? parseInt(document.getElementById('wppn-plugin').value) : null,
                level:      document.getElementById('wppn-level').value,
                active:     parseInt(document.getElementById('wppn-active').value),
                title:      document.getElementById('wppn-title').value.trim(),
                message:    document.getElementById('wppn-message').value.trim(),
                cta_label:  document.getElementById('wppn-cta').value.trim(),
                cta_url:    document.getElementById('wppn-url').value.trim(),
                starts_at:  fromDtLocal(document.getElementById('wppn-from').value),
                expires_at: fromDtLocal(document.getElementById('wppn-to').value),
            };
            if (!body.title || !body.message) { Toast.error('Titel und Nachricht sind Pflicht.'); return; }
            const res = isNew
                ? await API.post('/superadmin/wp-plugins/notices', body)
                : await API.patch('/superadmin/wp-plugins/notices/' + notice.id, body);
            if (res) {
                Toast.success(isNew ? 'Notice angelegt.' : 'Notice gespeichert.');
                close();
                loadNotices(plugins);
            }
        });
    }

    function levelColor(l) {
        return l === 'error' ? '#ef4444'
             : l === 'warning' ? '#f59e0b'
             : l === 'success' ? '#22c55e'
             : '#3b82f6';
    }

    function toDtLocal(s) {
        if (!s) return '';
        try {
            const d = new Date(s);
            // YYYY-MM-DDTHH:MM
            const pad = n => String(n).padStart(2, '0');
            return d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
        } catch (e) { return ''; }
    }
    function fromDtLocal(s) {
        if (!s) return null;
        try { return new Date(s).toISOString().slice(0, 19).replace('T', ' '); } catch(e) { return null; }
    }

    function formatDateShort(s) {
        if (!s) return '';
        try {
            const d = new Date(s);
            return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit' })
                + ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
        } catch (e) { return s; }
    }

    function humanAgo(s) {
        try {
            const sec = Math.max(0, (Date.now() - new Date(s).getTime())/1000);
            if (sec < 3600)   return Math.round(sec/60) + ' Min';
            if (sec < 86400)  return Math.round(sec/3600) + ' Std';
            return Math.round(sec/86400) + ' Tagen';
        } catch (e) { return s; }
    }

    // Routes registrieren
    Router.add('/superadmin/wp-plugins', PageSAPlugins, { auth: true, superadmin: true });
    Router.add('/superadmin/wp-plugins/{id}', PageSAPluginDetail, { auth: true, superadmin: true });
    Router.add('/superadmin/wp-plugin-notices', PageSANotices, { auth: true, superadmin: true });
})();
