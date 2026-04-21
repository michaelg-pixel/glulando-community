/**
 * glulando — SuperAdmin Audit-Log Fix v1.0 (21.04.2026)
 *
 * Fix fuer PageSuperAdminAudit aus missing-routes-patch.js:
 * - URL: /superadmin/audit  ->  /superadmin/audit-log
 * - Response: data.entries  ->  data.logs
 * - Felder: user_email/user_id  ->  admin_email/admin_user_id
 * - Client-Side Filter (Action + Search), da Backend Filter noch nicht unterstuetzt
 * - Mobile-optimiert (horizontaler Scroll + kompakte Zellen)
 *
 * Laedt NACH missing-routes-patch.js => ueberschreibt Route (last-registered wins).
 */
(function () {
    'use strict';
    if (typeof Router === 'undefined' || typeof API === 'undefined') return;

    async function PageSuperAdminAuditFixed(_, el) {
        Layout.setTitle('Audit-Log');
        el.innerHTML = `
        <div style="max-width:1100px;margin:0 auto;padding:20px 12px;">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
                <h1 style="font-size:22px;margin:0;">&#128203; Audit-Log</h1>
                <span id="audit-total" class="badge badge-neutral" style="font-size:12px;">Lade...</span>
            </div>
            <div class="card" style="margin-bottom:12px;padding:12px;">
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <input class="form-input" id="audit-search" placeholder="Suche (Email, Aktion, Entity)..." style="flex:1;min-width:180px;">
                    <select class="form-select" id="audit-action" style="min-width:160px;">
                        <option value="">Alle Aktionen</option>
                    </select>
                    <button class="btn btn-secondary btn-sm" id="audit-reload">&#128260; Neu laden</button>
                </div>
            </div>
            <div class="card">
                <div id="audit-table"><div class="skeleton" style="height:400px"></div></div>
                <div id="audit-pager" style="display:flex;justify-content:space-between;align-items:center;padding:12px 16px;border-top:1px solid var(--border);display:none;">
                    <button class="btn btn-ghost btn-sm" id="audit-prev">&larr; Zurueck</button>
                    <span id="audit-page-info" style="font-size:13px;color:var(--text-muted);"></span>
                    <button class="btn btn-ghost btn-sm" id="audit-next">Weiter &rarr;</button>
                </div>
            </div>
        </div>`;

        let state = { page: 1, logs: [], total: 0 };

        function fmtVal(v) {
            if (v === null || v === undefined || v === '') return '';
            if (typeof v === 'object') { try { return JSON.stringify(v); } catch (_) { return String(v); } }
            return String(v);
        }

        function applyFilter() {
            const s = (document.getElementById('audit-search').value || '').trim().toLowerCase();
            const a = document.getElementById('audit-action').value;
            let list = state.logs;
            if (a) list = list.filter(e => (e.action || '') === a);
            if (s) list = list.filter(e => {
                const hay = [e.admin_email, e.admin_name, e.action, e.entity_type, fmtVal(e.new_value), fmtVal(e.old_value), e.ip_address]
                    .map(x => (x || '').toString().toLowerCase()).join(' ');
                return hay.includes(s);
            });
            renderTable(list);
        }

        function renderTable(entries) {
            const area = document.getElementById('audit-table');
            if (!entries.length) {
                area.innerHTML = '<div class="empty-state" style="padding:48px 16px;"><div class="icon">&#128203;</div><h3>Keine Eintraege</h3><p class="text-muted" style="font-size:13px;">Filter anpassen oder "Neu laden" klicken.</p></div>';
                return;
            }
            area.innerHTML = `<div class="table-wrap"><table><thead><tr>
                <th style="white-space:nowrap;">Zeit</th>
                <th>Aktion</th>
                <th>Admin</th>
                <th>Entity</th>
                <th>Details</th>
                <th style="white-space:nowrap;">IP</th>
            </tr></thead><tbody>
            ${entries.map(e => {
                const detail = e.new_value ? fmtVal(e.new_value) : (e.old_value ? fmtVal(e.old_value) : '');
                const shortDetail = H.esc(detail.length > 120 ? detail.substring(0, 120) + '...' : detail);
                const adminLabel = e.admin_email || (e.admin_user_id ? ('#' + e.admin_user_id) : '-');
                return `<tr>
                    <td style="white-space:nowrap;font-size:12px;color:var(--text-muted);" title="${H.esc(e.created_at || '')}">${H.ago(e.created_at)}</td>
                    <td><span class="badge badge-neutral" style="font-size:11px;">${H.esc(e.action || '-')}</span></td>
                    <td style="font-size:13px;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${H.esc(adminLabel)}">${H.esc(adminLabel)}</td>
                    <td style="font-size:12px;white-space:nowrap;">${H.esc(e.entity_type || '')}${e.entity_id ? ' #' + e.entity_id : ''}</td>
                    <td style="font-size:12px;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-family:ui-monospace,monospace;" title="${H.esc(detail)}">${shortDetail || '-'}</td>
                    <td style="font-size:11px;color:var(--text-muted);font-family:ui-monospace,monospace;">${H.esc(e.ip_address || '-')}</td>
                </tr>`;
            }).join('')}
            </tbody></table></div>`;
        }

        function updateActionOptions() {
            const sel = document.getElementById('audit-action');
            const actions = [...new Set(state.logs.map(e => e.action).filter(Boolean))].sort();
            const cur = sel.value;
            sel.innerHTML = '<option value="">Alle Aktionen</option>' + actions.map(a => `<option value="${H.esc(a)}"${a === cur ? ' selected' : ''}>${H.esc(a)}</option>`).join('');
        }

        async function loadPage() {
            document.getElementById('audit-table').innerHTML = '<div class="skeleton" style="height:400px"></div>';
            const data = await API.get('/superadmin/audit-log?page=' + state.page);
            if (!data) { document.getElementById('audit-table').innerHTML = '<div class="empty-state" style="padding:48px 16px;"><div class="icon">&#9888;</div><h3>Fehler beim Laden</h3></div>'; return; }
            state.logs = data.logs || [];
            state.total = (data.pagination && data.pagination.total) || 0;

            document.getElementById('audit-total').textContent = state.total + ' Eintraege gesamt';
            updateActionOptions();
            applyFilter();

            const pager = document.getElementById('audit-pager');
            const pageSize = 50;
            const pages = Math.max(1, Math.ceil(state.total / pageSize));
            if (state.total > pageSize) {
                pager.style.display = 'flex';
                document.getElementById('audit-page-info').textContent = 'Seite ' + state.page + ' / ' + pages;
                document.getElementById('audit-prev').disabled = state.page <= 1;
                document.getElementById('audit-next').disabled = state.page >= pages;
            } else {
                pager.style.display = 'none';
            }
        }

        document.getElementById('audit-reload').addEventListener('click', loadPage);
        document.getElementById('audit-search').addEventListener('input', applyFilter);
        document.getElementById('audit-action').addEventListener('change', applyFilter);
        document.getElementById('audit-prev').addEventListener('click', () => { if (state.page > 1) { state.page--; loadPage(); } });
        document.getElementById('audit-next').addEventListener('click', () => { state.page++; loadPage(); });

        loadPage();
    }

    // Ueberschreibt die Route aus missing-routes-patch.js (last-registered wins)
    Router.add('/superadmin/audit', PageSuperAdminAuditFixed, { auth: true, superadmin: true });

    // Global verfuegbar machen (fuer Debugging / anderweitige Aufrufe)
    window.PageSuperAdminAudit = PageSuperAdminAuditFixed;
})();
