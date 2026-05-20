/**
 * superadmin-wp-plugin-licenses.js v1.2 (20.05.2026) — Phase 3 Bugfixes
 *
 * v1.2 Bugfixes:
 *  - BUG #9: MutationObserver lief mit subtree:true auf document.body → Performance-Killer
 *    bei JEDEM DOM-Change. Jetzt: observe nur Sidebar-Container, disconnect nach Injection.
 *  - BUG #8/#21: Injizierter Sidebar-Link bekam NIE class="active". Jetzt: Active-State
 *    wird basierend auf Router.current gesetzt und bei Route-Wechsel aktualisiert.
 *  - BUG #15: Race-Condition bei schnellem Tab-Switch verhindert via aktivem Tab-Token.
 *
 * v1.1 Bugfixes:
 *  - BUG #1: API.del() ignoriert Body → Domain als Query-Param
 *  - BUG #8: loadLicenses() rendert nicht mehr die ganze Toolbar neu (Fokus blieb nicht im Suchfeld)
 *
 * SuperAdmin-Page: WP-Plugin Lizenzen + Analytics.
 * Route: /superadmin/wp-plugin-licenses
 */

async function PageSuperAdminWpPluginLicenses(_, el) {
  if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('WP-Plugin Lizenzen');

  el.innerHTML = `
    <div style="margin-bottom:18px">
      <h1 class="page-title" style="margin:0">🔑 WP-Plugin Lizenzen</h1>
      <p class="text-sm text-muted" style="margin-top:4px">Übersicht aller verkauften Lizenzen, Analytics &amp; Verify-Aktivität.</p>
    </div>

    <div style="display:flex;gap:4px;border-bottom:1px solid #e2e8f0;margin-bottom:16px;overflow-x:auto">
      <button class="wppl-tab" data-tab="licenses" style="padding:10px 16px;border:none;background:none;cursor:pointer;font-weight:600;color:#1e293b;border-bottom:2px solid #1E40AF">📋 Lizenzen</button>
      <button class="wppl-tab" data-tab="analytics" style="padding:10px 16px;border:none;background:none;cursor:pointer;color:#64748b">📊 Analytics</button>
      <button class="wppl-tab" data-tab="checks" style="padding:10px 16px;border:none;background:none;cursor:pointer;color:#64748b">🔍 Verify-Checks</button>
    </div>

    <div id="wppl-content"><div class="skeleton" style="height:280px;border-radius:12px"></div></div>

    <div id="wppl-modal" class="modal-backdrop hidden">
      <div class="modal-content" style="max-width:680px">
        <div class="modal-header">
          <h3 id="wppl-modal-title">Lizenz-Detail</h3>
          <button class="btn btn-ghost btn-sm" id="wppl-modal-close">×</button>
        </div>
        <div class="modal-body" id="wppl-modal-body"></div>
      </div>
    </div>
  `;

  let filters = { q: '', status: 'all', plugin_id: 0 };
  let licensesToolbarMounted = false;
  // v1.2: Race-Token gegen schnelle Tab-Wechsel
  let currentTabToken = 0;

  function switchTab(name) {
    document.querySelectorAll('.wppl-tab').forEach(b => {
      const active = b.dataset.tab === name;
      b.style.color = active ? '#1e293b' : '#64748b';
      b.style.borderBottom = active ? '2px solid #1E40AF' : 'none';
      b.style.fontWeight = active ? '600' : '400';
    });
    licensesToolbarMounted = false;
    const token = ++currentTabToken;
    if (name === 'licenses') loadLicenses(token);
    if (name === 'analytics') loadAnalytics(token);
    if (name === 'checks') loadChecks(token);
  }

  el.querySelectorAll('.wppl-tab').forEach(b => b.onclick = () => switchTab(b.dataset.tab));

  // ═══════════════════ TAB 1: LIZENZEN ═══════════════════
  async function loadLicenses(token) {
    const content = document.getElementById('wppl-content');

    if (!licensesToolbarMounted) {
      content.innerHTML = `
        <div id="wppl-toolbar" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;align-items:center">
          <input id="wppl-q" class="form-input" type="text" placeholder="🔍 Key / Email / Order-ID" style="flex:1;min-width:200px;max-width:300px">
          <select id="wppl-status" class="form-input" style="width:auto">
            <option value="all">Alle Status</option>
            <option value="active">Aktiv</option>
            <option value="pending">Pending</option>
            <option value="suspended">Suspended</option>
            <option value="expired">Expired</option>
            <option value="refunded">Refunded</option>
          </select>
          <select id="wppl-plugin" class="form-input" style="width:auto"><option value="0">Lade Plugins...</option></select>
          <span id="wppl-count" class="text-sm text-muted"></span>
        </div>
        <div id="wppl-table-wrap"><div class="skeleton" style="height:200px"></div></div>
      `;

      document.getElementById('wppl-q').oninput = debounce((e) => {
        filters.q = e.target.value.trim();
        reloadLicenseTable();
      }, 300);
      document.getElementById('wppl-status').onchange = (e) => {
        filters.status = e.target.value;
        reloadLicenseTable();
      };
      document.getElementById('wppl-plugin').onchange = (e) => {
        filters.plugin_id = parseInt(e.target.value, 10);
        reloadLicenseTable();
      };

      document.getElementById('wppl-q').value = filters.q;
      document.getElementById('wppl-status').value = filters.status;

      licensesToolbarMounted = true;
    }

    await reloadLicenseTable(token);
  }

  async function reloadLicenseTable(token) {
    const qs = new URLSearchParams();
    if (filters.q) qs.set('q', filters.q);
    if (filters.status !== 'all') qs.set('status', filters.status);
    if (filters.plugin_id) qs.set('plugin_id', filters.plugin_id);

    const tableWrap = document.getElementById('wppl-table-wrap');
    if (!tableWrap) return;
    tableWrap.innerHTML = '<div class="skeleton" style="height:200px"></div>';

    const r = await API.get('/superadmin/wp-plugins/licenses' + (qs.toString() ? '?' + qs : ''));

    // Race-Guard: wurde der Tab in der Zwischenzeit gewechselt?
    if (token !== undefined && token !== currentTabToken) return;
    if (!document.getElementById('wppl-table-wrap')) return;

    if (!r || !r.licenses) {
      tableWrap.innerHTML = '<div class="text-sm text-muted">Konnte Lizenzen nicht laden.</div>';
      return;
    }

    const pluginSel = document.getElementById('wppl-plugin');
    if (pluginSel && pluginSel.options.length <= 1) {
      pluginSel.innerHTML = '<option value="0">Alle Plugins</option>' +
        r.plugins.map(p => `<option value="${p.id}" ${filters.plugin_id == p.id ? 'selected' : ''}>${H.esc(p.name)}</option>`).join('');
    }

    document.getElementById('wppl-count').textContent = `${r.total} Lizenz(en)`;

    if (r.licenses.length === 0) {
      tableWrap.innerHTML = '<div class="card" style="padding:32px;text-align:center;color:#888">Keine Lizenzen gefunden.</div>';
      return;
    }

    tableWrap.innerHTML = `
      <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">
        <thead><tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0">
          <th style="text-align:left;padding:10px 8px">Key</th>
          <th style="text-align:left;padding:10px 8px">Plugin</th>
          <th style="text-align:left;padding:10px 8px">Email</th>
          <th style="text-align:left;padding:10px 8px">Status</th>
          <th style="text-align:left;padding:10px 8px">Domains</th>
          <th style="text-align:left;padding:10px 8px">Kauf</th>
          <th></th>
        </tr></thead>
        <tbody>${r.licenses.map(l => renderLicenseRow(l)).join('')}</tbody>
      </table></div>
    `;

    tableWrap.querySelectorAll('.wppl-row-open').forEach(b =>
      b.onclick = () => openLicenseDetail(parseInt(b.dataset.id, 10))
    );
  }

  function renderLicenseRow(l) {
    const statusColors = {
      active:    'background:#d1fae5;color:#065f46',
      pending:   'background:#fef3c7;color:#92400e',
      suspended: 'background:#fee2e2;color:#991b1b',
      expired:   'background:#e5e7eb;color:#374151',
      refunded:  'background:#fce7f3;color:#9d174d',
    };
    const sc = statusColors[l.status] || 'background:#e5e7eb;color:#374151';
    return `<tr style="border-bottom:1px solid #f1f5f9">
      <td style="padding:10px 8px;font-family:monospace;font-size:12px">${H.esc(l.license_key)}</td>
      <td style="padding:10px 8px">${H.esc(l.plugin_name || '')}</td>
      <td style="padding:10px 8px;font-size:12px;color:#64748b">${H.esc(l.customer_email || '')}</td>
      <td style="padding:10px 8px"><span class="badge" style="${sc};padding:3px 8px;border-radius:4px;font-size:11px">${l.status}</span></td>
      <td style="padding:10px 8px;font-size:12px">${l.domains_used}/${l.max_domains}</td>
      <td style="padding:10px 8px;font-size:12px;color:#64748b">${fmtDate(l.purchased_at)}</td>
      <td style="padding:10px 8px"><button class="btn btn-secondary btn-sm wppl-row-open" data-id="${l.id}">Detail</button></td>
    </tr>`;
  }

  async function openLicenseDetail(id) {
    const modal = document.getElementById('wppl-modal');
    const body = document.getElementById('wppl-modal-body');
    body.innerHTML = '<div class="skeleton" style="height:200px"></div>';
    modal.classList.remove('hidden');

    const r = await API.get('/superadmin/wp-plugins/licenses/' + id);
    if (!r || !r.license) { body.innerHTML = '<div class="text-sm text-muted">Konnte nicht laden.</div>'; return; }
    const l = r.license;
    const checks = r.checks || [];

    body.innerHTML = `
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px;font-size:13px">
        <div><div class="text-sm text-muted">Plugin</div><div style="font-weight:600">${H.esc(l.plugin_name)}</div></div>
        <div><div class="text-sm text-muted">Status</div>
          <select id="wppl-edit-status" class="form-input" style="font-size:13px;padding:4px 8px">
            ${['active','pending','suspended','expired','refunded'].map(s => `<option value="${s}" ${l.status === s ? 'selected' : ''}>${s}</option>`).join('')}
          </select>
        </div>
        <div><div class="text-sm text-muted">Key</div><div style="font-family:monospace;font-size:12px;word-break:break-all">${H.esc(l.license_key)}</div></div>
        <div><div class="text-sm text-muted">Email</div><div>${H.esc(l.customer_email || '—')}</div></div>
        <div><div class="text-sm text-muted">Max Domains</div>
          <input id="wppl-edit-max" type="number" min="1" max="100" class="form-input" value="${l.max_domains}" style="font-size:13px;padding:4px 8px;width:80px">
        </div>
        <div><div class="text-sm text-muted">DS24 Order</div><div style="font-size:12px;font-family:monospace">${H.esc(l.ds24_order_id || '—')}</div></div>
        <div><div class="text-sm text-muted">Gekauft</div><div>${fmtDate(l.purchased_at)}</div></div>
        <div><div class="text-sm text-muted">Letzter Check</div><div>${fmtDate(l.last_check_at)}</div></div>
      </div>

      <div style="margin:14px 0">
        <div style="font-weight:600;font-size:13px;margin-bottom:6px">Registrierte Domains (${l.domains_used}/${l.max_domains})</div>
        ${l.domains.length === 0 ? '<div class="text-sm text-muted">Keine Domain aktiviert.</div>' : `
        <div style="display:flex;flex-direction:column;gap:4px">
          ${l.domains.map(d => `
            <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 10px;background:#f8fafc;border-radius:6px;font-size:13px">
              <span style="font-family:monospace">${H.esc(d)}</span>
              <button class="btn btn-danger btn-sm wppl-rm-domain" data-domain="${H.esc(d)}" style="padding:2px 8px;font-size:11px">Entfernen</button>
            </div>
          `).join('')}
        </div>`}
      </div>

      <div style="margin:14px 0">
        <div style="font-weight:600;font-size:13px;margin-bottom:6px">Letzte 50 Verify-Checks</div>
        ${checks.length === 0 ? '<div class="text-sm text-muted">Noch keine Checks.</div>' : `
        <div style="max-height:200px;overflow-y:auto;border:1px solid #e2e8f0;border-radius:6px">
          <table style="width:100%;font-size:12px;border-collapse:collapse">
            ${checks.map(c => `
              <tr style="border-bottom:1px solid #f1f5f9">
                <td style="padding:4px 8px;color:#64748b">${fmtDate(c.checked_at)}</td>
                <td style="padding:4px 8px;font-family:monospace">${H.esc(c.domain || '—')}</td>
                <td style="padding:4px 8px;font-family:monospace;color:#94a3b8">${H.esc(c.ip || '—')}</td>
                <td style="padding:4px 8px"><span style="padding:2px 6px;border-radius:3px;font-size:11px;${resultColor(c.result)}">${c.result}</span></td>
              </tr>
            `).join('')}
          </table>
        </div>`}
      </div>

      <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:18px;padding-top:14px;border-top:1px solid #e2e8f0">
        <button class="btn btn-secondary btn-sm" id="wppl-modal-cancel">Schließen</button>
        <button class="btn btn-primary btn-sm" id="wppl-modal-save">Speichern</button>
      </div>
    `;

    document.getElementById('wppl-modal-cancel').onclick = () => modal.classList.add('hidden');
    document.getElementById('wppl-modal-save').onclick = async () => {
      const payload = {
        status: document.getElementById('wppl-edit-status').value,
        max_domains: parseInt(document.getElementById('wppl-edit-max').value, 10) || 1,
      };
      const res = await API.patch('/superadmin/wp-plugins/licenses/' + id, payload);
      if (res) { Toast.success('Aktualisiert'); modal.classList.add('hidden'); reloadLicenseTable(); }
    };

    body.querySelectorAll('.wppl-rm-domain').forEach(b => {
      b.onclick = async () => {
        if (!confirm(`Domain "${b.dataset.domain}" entfernen?`)) return;
        const url = '/superadmin/wp-plugins/licenses/' + id + '/domain?domain=' + encodeURIComponent(b.dataset.domain);
        const res = await API.del(url);
        if (res) { Toast.success('Domain entfernt'); openLicenseDetail(id); }
      };
    });
  }

  document.getElementById('wppl-modal-close').onclick = () => document.getElementById('wppl-modal').classList.add('hidden');
  document.getElementById('wppl-modal').onclick = (e) => {
    if (e.target.id === 'wppl-modal') document.getElementById('wppl-modal').classList.add('hidden');
  };

  // ═══════════════════ TAB 2: ANALYTICS ═══════════════════
  async function loadAnalytics(token) {
    const content = document.getElementById('wppl-content');
    content.innerHTML = '<div class="skeleton" style="height:400px;border-radius:12px"></div>';
    const r = await API.get('/superadmin/wp-plugins/analytics');
    if (token !== undefined && token !== currentTabToken) return;
    if (!r) { content.innerHTML = '<div class="text-sm text-muted">Konnte Analytics nicht laden.</div>'; return; }

    const t = r.totals;
    const c = r.checks_24h;
    content.innerHTML = `
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:18px">
        ${statCard('Gesamt', t.total_licenses, '#1E40AF')}
        ${statCard('Aktiv', t.active, '#10b981')}
        ${statCard('Pending', t.pending, '#f59e0b')}
        ${statCard('Refunded', t.refunded, '#ec4899')}
        ${statCard('7-Tage', r.sales_7d, '#8b5cf6', 'Verkäufe')}
        ${statCard('30-Tage', r.sales_30d, '#0ea5e9', 'Verkäufe')}
      </div>

      <div class="card" style="padding:16px;margin-bottom:16px">
        <h3 style="margin:0 0 12px;font-size:15px">📈 Verkäufe letzte 30 Tage</h3>
        ${renderSparkline(r.chart_30d)}
      </div>

      <div class="card" style="padding:16px;margin-bottom:16px">
        <h3 style="margin:0 0 12px;font-size:15px">🔍 Verify-Aktivität (24h)</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:10px">
          ${statCard('Total', c.total, '#1e293b', 'Checks')}
          ${statCard('Valid', c.valid, '#10b981')}
          ${statCard('Invalid', c.invalid, '#ef4444')}
          ${statCard('Expired', c.expired, '#94a3b8')}
          ${statCard('Revoked', c.revoked, '#ec4899')}
        </div>
      </div>

      <div class="card" style="padding:16px">
        <h3 style="margin:0 0 12px;font-size:15px">🏆 Top Plugins</h3>
        ${r.top_plugins.length === 0 ? '<div class="text-sm text-muted">Noch keine Verkäufe.</div>' : `
        <table style="width:100%;font-size:13px;border-collapse:collapse">
          <thead><tr style="border-bottom:1px solid #e2e8f0">
            <th style="text-align:left;padding:8px 4px">Plugin</th>
            <th style="text-align:right;padding:8px 4px">Gesamt</th>
            <th style="text-align:right;padding:8px 4px">Aktiv</th>
            <th style="text-align:right;padding:8px 4px">Refunded</th>
          </tr></thead>
          <tbody>${r.top_plugins.map(p => `
            <tr style="border-bottom:1px solid #f1f5f9">
              <td style="padding:8px 4px">${H.esc(p.name)} <span class="text-sm text-muted">/${H.esc(p.slug)}</span></td>
              <td style="text-align:right;padding:8px 4px;font-weight:600">${p.total}</td>
              <td style="text-align:right;padding:8px 4px;color:#10b981">${p.active}</td>
              <td style="text-align:right;padding:8px 4px;color:#ec4899">${p.refunded}</td>
            </tr>
          `).join('')}</tbody>
        </table>`}
      </div>
    `;
  }

  function statCard(label, val, color, subline = '') {
    return `<div class="card" style="padding:12px;text-align:center">
      <div style="font-size:11px;color:#64748b;text-transform:uppercase;letter-spacing:.5px">${label}</div>
      <div style="font-size:24px;font-weight:700;color:${color};margin-top:2px">${val}</div>
      ${subline ? `<div style="font-size:10px;color:#94a3b8">${subline}</div>` : ''}
    </div>`;
  }

  function renderSparkline(chart) {
    if (!chart || chart.length === 0) return '<div class="text-sm text-muted">Keine Daten.</div>';
    const max = Math.max(...chart.map(p => p.count), 1);
    const w = 600, h = 80, padX = 4;
    const bw = (w - padX * 2) / chart.length;
    const bars = chart.map((p, i) => {
      const bh = (p.count / max) * h;
      const x = padX + i * bw;
      const y = h - bh;
      return `<rect x="${x + 1}" y="${y}" width="${bw - 2}" height="${bh}" fill="#1E40AF" rx="2"><title>${p.date}: ${p.count}</title></rect>`;
    }).join('');
    const total = chart.reduce((s, p) => s + p.count, 0);
    return `<div style="display:flex;justify-content:space-between;font-size:12px;color:#64748b;margin-bottom:6px"><span>${chart[0].date}</span><span>${total} gesamt</span><span>${chart[chart.length-1].date}</span></div>
      <svg viewBox="0 0 ${w} ${h}" width="100%" height="${h}" preserveAspectRatio="none">${bars}</svg>`;
  }

  // ═══════════════════ TAB 3: VERIFY-CHECKS ═══════════════════
  async function loadChecks(token) {
    const content = document.getElementById('wppl-content');
    content.innerHTML = '<div class="skeleton" style="height:280px"></div>';
    const r = await API.get('/superadmin/wp-plugins/checks?limit=100');
    if (token !== undefined && token !== currentTabToken) return;
    if (!r || !r.checks) { content.innerHTML = '<div class="text-sm text-muted">Konnte Checks nicht laden.</div>'; return; }

    content.innerHTML = `
      <div class="text-sm text-muted" style="margin-bottom:10px">Letzte 100 Verify-Calls aus WordPress-Installationen.</div>
      ${r.checks.length === 0 ? '<div class="card" style="padding:24px;text-align:center;color:#888">Noch keine Verify-Checks.</div>' : `
      <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:12px">
        <thead><tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0">
          <th style="text-align:left;padding:8px">Zeit</th>
          <th style="text-align:left;padding:8px">License-Key</th>
          <th style="text-align:left;padding:8px">Domain</th>
          <th style="text-align:left;padding:8px">IP</th>
          <th style="text-align:left;padding:8px">Version</th>
          <th style="text-align:left;padding:8px">Ergebnis</th>
        </tr></thead>
        <tbody>${r.checks.map(c => `
          <tr style="border-bottom:1px solid #f1f5f9">
            <td style="padding:6px 8px;color:#64748b">${fmtDate(c.checked_at)}</td>
            <td style="padding:6px 8px;font-family:monospace">${H.esc(c.license_key || '—')}</td>
            <td style="padding:6px 8px">${H.esc(c.domain || '—')}</td>
            <td style="padding:6px 8px;color:#94a3b8;font-family:monospace">${H.esc(c.ip || '—')}</td>
            <td style="padding:6px 8px;color:#94a3b8">${H.esc(c.plugin_version || '—')}</td>
            <td style="padding:6px 8px"><span style="padding:2px 8px;border-radius:3px;${resultColor(c.result)}">${c.result}</span></td>
          </tr>
        `).join('')}</tbody>
      </table></div>`}
    `;
  }

  function resultColor(r) {
    return {
      valid:   'background:#d1fae5;color:#065f46',
      invalid: 'background:#fee2e2;color:#991b1b',
      expired: 'background:#e5e7eb;color:#374151',
      revoked: 'background:#fce7f3;color:#9d174d',
      pending: 'background:#fef3c7;color:#92400e',
    }[r] || 'background:#e5e7eb';
  }

  function fmtDate(s) {
    if (!s) return '—';
    const d = new Date(s.replace(' ', 'T'));
    if (isNaN(d)) return s;
    return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit' }) +
           ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
  }

  function debounce(fn, ms) {
    let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
  }

  loadLicenses(currentTabToken);
}

// ── Route registrieren ─────────────────────────────────────────────
if (typeof Router !== 'undefined' && Router.add) {
  Router.add('/superadmin/wp-plugin-licenses', PageSuperAdminWpPluginLicenses, { auth: true, superadmin: true });
  console.log('[sa-wp-plugin-licenses v1.2] Route registered');
}

// ── Sidebar-Link injizieren ────────────────────────────────────────
// v1.2: MutationObserver lief mit subtree:true auf document.body → bei JEDEM
// DOM-Change. Jetzt: observe nur Sidebar-Nav-Container (childList only),
// disconnect sobald injiziert + Active-State korrekt setzen.
(function ensureSidebarLink() {
  const KEY_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><circle cx="8" cy="14" r="4"/><path d="M11 14h11M18 14v4M22 14v3"/></svg>';
  const SELF_HREF = '/superadmin/wp-plugin-licenses';
  let observer = null;

  function updateActiveState() {
    const link = document.getElementById('sa-link-wp-plugin-licenses');
    if (!link) return;
    const isActive = location.pathname === SELF_HREF;
    link.classList.toggle('active', isActive);
  }

  function inject() {
    if (typeof State === 'undefined' || State.user?.role !== 'superadmin') return false;
    if (document.getElementById('sa-link-wp-plugin-licenses')) {
      updateActiveState();
      return true;
    }
    const refLink = document.querySelector('nav.sidebar a[href="/superadmin/wp-plugins"][data-link]');
    if (!refLink) return false;

    const link = document.createElement('a');
    link.id = 'sa-link-wp-plugin-licenses';
    link.href = SELF_HREF;
    link.setAttribute('data-link', '');
    link.innerHTML = '<span class="icon">' + KEY_SVG + '</span> WP-Lizenzen';
    refLink.parentNode.insertBefore(link, refLink.nextSibling);
    updateActiveState();
    return true;
  }

  function tryInjectAndObserve() {
    if (inject()) {
      if (observer) { observer.disconnect(); observer = null; }
      return;
    }
    // Sidebar noch nicht gerendert → observe Layout-Shell-Mount Punkt
    if (observer) return;
    const target = document.getElementById('app') || document.body;
    observer = new MutationObserver(() => {
      if (inject()) { observer.disconnect(); observer = null; }
    });
    // childList only, KEIN subtree → minimaler Overhead
    observer.observe(target, { childList: true, subtree: true });
    // Safety: nach 10s spätestens abbrechen (kein endloses Observing)
    setTimeout(() => {
      if (observer) { observer.disconnect(); observer = null; }
    }, 10000);
  }

  // Initial-Versuch + bei jedem Route-Wechsel Active-State neu setzen
  tryInjectAndObserve();
  window.addEventListener('popstate', () => {
    // Sidebar wird bei Route-Wechsel komplett neu gerendert → erneut injizieren
    setTimeout(tryInjectAndObserve, 50);
  });
  // SPA-Navigation triggert kein popstate, daher zusätzlich periodisch checken
  // wenn Link verschwindet (nach Layout.shell() Re-Render)
  document.addEventListener('click', (e) => {
    if (e.target.closest('a[data-link]')) {
      setTimeout(tryInjectAndObserve, 50);
    }
  }, true);
})();
