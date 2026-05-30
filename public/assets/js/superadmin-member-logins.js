/**
 * glulando — SuperAdmin Login-Nachweis v1.1 (IIFE)
 *
 * Zeigt, WANN sich Kaeufer im Mitgliederbereich (glulando.de/mitglied)
 * eingeloggt haben. Quelle: GET /superadmin/member-logins.
 * v1.1: Eintraege klickbar -> Detail-Modal mit vollstaendiger Login-Historie
 *       + DS24-Bestelldaten (course_enrollments) als Nachweis.
 *       Quelle Detail: GET /superadmin/member-logins/{userId}.
 * Mobil-optimiert: Tabelle auf Desktop, Karten auf < 768px.
 *
 * Route: /superadmin/member-logins  (auth + superadmin)
 */
(function () {
    console.log('[sa-member-logins v1.1] Loading…');

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    const relTime = (iso) => {
        if (!iso) return 'nie';
        try {
            const d = new Date(String(iso).replace(' ', 'T'));
            if (isNaN(d.getTime())) return '—';
            const diff = (Date.now() - d.getTime()) / 1000;
            if (diff < 60) return 'gerade eben';
            if (diff < 3600) return Math.floor(diff / 60) + ' Min';
            if (diff < 86400) return Math.floor(diff / 3600) + ' Std';
            if (diff < 2592000) return Math.floor(diff / 86400) + ' Tg';
            return d.toLocaleDateString('de-DE');
        } catch (e) { return '—'; }
    };

    const fmtAbs = (iso) => {
        if (!iso) return '—';
        try {
            const d = new Date(String(iso).replace(' ', 'T'));
            if (isNaN(d.getTime())) return '—';
            return d.toLocaleString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        } catch (e) { return '—'; }
    };

    const name = (r) => {
        const n = ((r.first_name || '') + ' ' + (r.last_name || '')).trim();
        return n || '—';
    };

    let state = { page: 1, search: '' };

    async function fetchData() {
        const qs = [];
        if (state.search) qs.push('search=' + encodeURIComponent(state.search));
        if (state.page > 1) qs.push('page=' + state.page);
        return await API.get('/superadmin/member-logins' + (qs.length ? '?' + qs.join('&') : ''));
    }

    function rowDesktop(r) {
        return `<tr class="ml-row" data-uid="${esc(r.user_id)}" style="cursor:pointer;">
            <td class="font-semibold">${esc(name(r))}</td>
            <td class="text-sm">${esc(r.email || '—')}</td>
            <td class="text-sm" title="${esc(fmtAbs(r.logged_in_at))}">${esc(fmtAbs(r.logged_in_at))}</td>
            <td class="text-sm text-muted">${esc(relTime(r.logged_in_at))}</td>
            <td class="text-sm text-muted">${esc(r.ip_address || '—')}</td>
            <td class="text-sm" style="color:var(--primary,#1e40af);">Details →</td>
        </tr>`;
    }

    function cardMobile(r) {
        return `<div class="ml-card ml-row" data-uid="${esc(r.user_id)}" style="cursor:pointer;">
            <div class="ml-card-top">
                <div class="ml-name">${esc(name(r))}</div>
                <div class="ml-rel">${esc(relTime(r.logged_in_at))}</div>
            </div>
            <div class="ml-email">${esc(r.email || '—')}</div>
            <div class="ml-meta">🕒 ${esc(fmtAbs(r.logged_in_at))}${r.ip_address ? ' · 🌐 ' + esc(r.ip_address) : ''}</div>
            <div class="ml-meta" style="color:var(--primary,#1e40af);margin-top:4px;">Details ansehen →</div>
        </div>`;
    }

    // ── Detail-Modal ────────────────────────────────────────────────
    function sourceLabel(s) {
        return ({ digistore24: 'Digistore24', stripe: 'Stripe', manual: 'Manuell', funnel: 'Funnel', points: 'Punkte', free: 'Gratis' })[s] || (s || '—');
    }

    function orderRow(o) {
        return `<tr>
            <td class="text-sm font-semibold">${esc(o.order_id || '—')}</td>
            <td class="text-sm">${esc(sourceLabel(o.source))}</td>
            <td class="text-sm">${esc(o.course_title || '—')}</td>
            <td class="text-sm text-muted">${esc(fmtAbs(o.enrolled_at))}</td>
            <td class="text-sm">${o.status === 'active' ? '✅ aktiv' : '⛔ ' + esc(o.status || '—')}</td>
        </tr>`;
    }

    function loginRow(l) {
        return `<tr>
            <td class="text-sm">${esc(fmtAbs(l.logged_in_at))}</td>
            <td class="text-sm text-muted">${esc(l.ip_address || '—')}</td>
            <td class="text-sm text-muted" style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${esc(l.user_agent || '')}">${esc(l.user_agent || '—')}</td>
        </tr>`;
    }

    function closeModal() {
        const m = document.getElementById('ml-modal');
        if (m) m.remove();
    }

    async function openDetail(uid) {
        // Overlay sofort mit Skeleton
        closeModal();
        const ov = document.createElement('div');
        ov.id = 'ml-modal';
        ov.className = 'ml-overlay';
        ov.innerHTML = `<div class="ml-modal"><div class="ml-modal-head"><h3>Login-Nachweis</h3><button class="ml-x" id="ml-close">✕</button></div><div class="ml-modal-body"><div class="skeleton" style="height:200px"></div></div></div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', (e) => { if (e.target === ov) closeModal(); });
        document.getElementById('ml-close')?.addEventListener('click', closeModal);

        let d;
        try { d = await API.get('/superadmin/member-logins/' + encodeURIComponent(uid)); }
        catch (e) {
            const body = ov.querySelector('.ml-modal-body');
            if (body) body.innerHTML = `<div class="empty-state"><div class="icon">⚠️</div><h3>Fehler</h3><div class="text-sm text-muted">${esc(e?.message || e)}</div></div>`;
            return;
        }

        const u = d.user || {};
        const sum = d.summary || {};
        const logins = d.logins || [];
        const orders = d.orders || [];
        const fullName = ((u.first_name || '') + ' ' + (u.last_name || '')).trim() || '—';

        const body = ov.querySelector('.ml-modal-body');
        if (!body) return;
        body.innerHTML = `
            <div class="ml-detail-grid">
                <div><span class="lbl">Name</span><span class="val">${esc(fullName)}${u.deleted ? ' <em style="color:#b91c1c;">(gelöscht)</em>' : ''}</span></div>
                <div><span class="lbl">E-Mail</span><span class="val">${esc(u.email || '—')}</span></div>
                <div><span class="lbl">User-ID</span><span class="val">#${esc(u.id)}</span></div>
                <div><span class="lbl">Registriert</span><span class="val">${esc(fmtAbs(u.created_at))}</span></div>
                <div><span class="lbl">Logins gesamt</span><span class="val">${sum.total_logins ?? 0}</span></div>
                <div><span class="lbl">Erster Login</span><span class="val">${esc(fmtAbs(sum.first_login))}</span></div>
                <div><span class="lbl">Letzter Login</span><span class="val">${esc(fmtAbs(sum.last_login))}</span></div>
            </div>

            <h4 class="ml-sec">🛒 Bestellungen / Kurs-Zugänge (DS24-Nachweis)</h4>
            ${orders.length === 0
                ? `<div class="text-sm text-muted" style="padding:8px 0;">Keine Bestellungen verknüpft.</div>`
                : `<div class="table-wrap"><table><thead><tr><th>Bestell-Nr.</th><th>Quelle</th><th>Kurs</th><th>Datum</th><th>Status</th></tr></thead><tbody>${orders.map(orderRow).join('')}</tbody></table></div>`
            }

            <h4 class="ml-sec">🕒 Login-Historie (${logins.length})</h4>
            ${logins.length === 0
                ? `<div class="text-sm text-muted" style="padding:8px 0;">Keine Logins erfasst.</div>`
                : `<div class="table-wrap" style="max-height:260px;overflow-y:auto;"><table><thead><tr><th>Zeitpunkt</th><th>IP</th><th>Gerät</th></tr></thead><tbody>${logins.map(loginRow).join('')}</tbody></table></div>`
            }

            <div class="ml-note" style="margin-top:14px;">🔒 Dieser Nachweis (Login-Zeitpunkte + Bestelldaten) belegt die tatsächliche Nutzung. Bei einem Digistore24-Dispute manuell im DS24-Dashboard hochladen.</div>
        `;
    }

    async function render(area) {
        area.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        let data;
        try { data = await fetchData(); }
        catch (e) {
            area.innerHTML = `<div class="empty-state"><div class="icon">⚠️</div><h3>API-Fehler</h3><div class="text-sm text-muted">${esc(e?.message || e)}</div></div>`;
            return;
        }
        if (!data) {
            area.innerHTML = `<div class="empty-state"><div class="icon">⚠️</div><h3>Keine Daten</h3></div>`;
            return;
        }

        const logins = data.logins || [];
        const s = data.stats || {};
        const pg = data.pagination || { page: 1, limit: 50, total: 0 };
        const totalPages = Math.max(1, Math.ceil((pg.total || 0) / (pg.limit || 50)));

        area.innerHTML = `
        <div class="ml-kpi">
            <div><div class="lbl">Logins gesamt</div><div class="val">${s.total_logins ?? 0}</div></div>
            <div><div class="lbl">Eindeutige Mitglieder</div><div class="val">${s.unique_members ?? 0}</div></div>
            <div><div class="lbl">Letzte 24h</div><div class="val">${s.logins_24h ?? 0}</div></div>
            <div><div class="lbl">Letzte 7 Tage</div><div class="val">${s.logins_7d ?? 0}</div></div>
        </div>

        <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
            <input class="form-input" id="ml-search" placeholder="E-Mail suchen…" value="${esc(state.search)}" style="max-width:280px;">
            <div class="text-sm text-muted">${pg.total ?? 0} Eintr&auml;ge</div>
        </div>

        ${logins.length === 0
            ? `<div class="empty-state" style="padding:40px;text-align:center;color:var(--text-muted);"><div class="icon">📭</div><h3>Noch keine Logins</h3><div class="text-sm">Sobald sich ein K&auml;ufer unter glulando.de/mitglied einloggt, erscheint er hier.</div></div>`
            : `
            <div class="ml-desktop">
                <div class="card"><div class="table-wrap"><table>
                    <thead><tr><th>Name</th><th>E-Mail</th><th>Login-Zeitpunkt</th><th>Wann</th><th>IP</th><th></th></tr></thead>
                    <tbody>${logins.map(rowDesktop).join('')}</tbody>
                </table></div></div>
            </div>
            <div class="ml-mobile">${logins.map(cardMobile).join('')}</div>
            ${totalPages > 1 ? `<div class="ml-pager">
                <button class="btn btn-ghost btn-sm" id="ml-prev" ${pg.page <= 1 ? 'disabled' : ''}>← Zur&uuml;ck</button>
                <span class="text-sm text-muted">Seite ${pg.page} / ${totalPages}</span>
                <button class="btn btn-ghost btn-sm" id="ml-next" ${pg.page >= totalPages ? 'disabled' : ''}>Weiter →</button>
            </div>` : ''}
            `
        }
        <div class="ml-note">🔒 <strong>DSGVO:</strong> Login-Zeitpunkte dienen dem Kauf-/Nutzungsnachweis. IP-Adressen werden gem&auml;&szlig; Art. 6 Abs. 1 lit. f gespeichert.</div>`;

        // Suche (debounced)
        let t;
        document.getElementById('ml-search')?.addEventListener('input', (e) => {
            clearTimeout(t);
            const v = e.target.value;
            t = setTimeout(() => { state.search = v.trim(); state.page = 1; render(area); }, 350);
        });
        document.getElementById('ml-prev')?.addEventListener('click', () => { if (state.page > 1) { state.page--; render(area); } });
        document.getElementById('ml-next')?.addEventListener('click', () => { state.page++; render(area); });

        // Zeilen/Karten klickbar -> Detail
        area.querySelectorAll('.ml-row').forEach(el => {
            el.addEventListener('click', () => {
                const uid = el.getAttribute('data-uid');
                if (uid) openDetail(uid);
            });
        });
    }

    async function PageSAMemberLogins(_, el) {
        if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Login-Nachweis');
        el.innerHTML = `<style>
            .ml-kpi{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:16px;}
            .ml-kpi > div{background:var(--bg-secondary);border-radius:10px;padding:10px 12px;}
            .ml-kpi .lbl{font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.3px;}
            .ml-kpi .val{font-size:20px;font-weight:700;margin-top:2px;}
            .ml-row:hover{background:var(--bg-secondary,#f8fafc);}
            .ml-mobile{display:none;}
            .ml-card{background:var(--bg-primary,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:12px 14px;margin-bottom:8px;}
            .ml-card-top{display:flex;justify-content:space-between;align-items:center;gap:8px;}
            .ml-name{font-weight:600;font-size:15px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
            .ml-rel{font-size:12px;color:var(--text-muted);white-space:nowrap;}
            .ml-email{font-size:13px;color:var(--primary,#1e40af);margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
            .ml-meta{font-size:12px;color:var(--text-muted);margin-top:6px;}
            .ml-pager{display:flex;align-items:center;justify-content:center;gap:14px;margin-top:14px;}
            .ml-note{font-size:11px;color:var(--text-muted);margin-top:14px;padding:8px 10px;background:var(--bg-secondary);border-radius:6px;border-left:3px solid var(--primary,#1e40af);}
            /* Modal */
            .ml-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-start;justify-content:center;padding:24px 12px;overflow-y:auto;}
            .ml-modal{background:var(--bg-primary,#fff);border-radius:14px;max-width:680px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);margin:auto;}
            .ml-modal-head{display:flex;justify-content:space-between;align-items:center;padding:16px 18px;border-bottom:1px solid var(--border,#e5e7eb);position:sticky;top:0;background:var(--bg-primary,#fff);border-radius:14px 14px 0 0;}
            .ml-modal-head h3{margin:0;font-size:17px;}
            .ml-x{background:var(--bg-secondary,#f1f5f9);border:none;width:32px;height:32px;border-radius:8px;cursor:pointer;font-size:15px;color:var(--text-muted);}
            .ml-modal-body{padding:16px 18px;}
            .ml-detail-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:10px 16px;margin-bottom:8px;}
            .ml-detail-grid > div{display:flex;flex-direction:column;}
            .ml-detail-grid .lbl{font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.3px;}
            .ml-detail-grid .val{font-size:14px;font-weight:600;word-break:break-word;}
            .ml-sec{font-size:14px;margin:18px 0 8px;}
            @media (max-width:768px){
                .ml-kpi{grid-template-columns:repeat(2,1fr);}
                .ml-desktop{display:none;}
                .ml-mobile{display:block;}
                .ml-detail-grid{grid-template-columns:1fr;}
                .ml-modal{border-radius:12px;}
            }
        </style>
        <h1 class="page-title">👁️ Login-Nachweis <span style="font-size:11px;color:#999;font-weight:normal;">Mitgliederbereich</span></h1>
        <div id="sa-ml-area"><div class="skeleton" style="height:400px"></div></div>`;

        render(document.getElementById('sa-ml-area'));
    }

    if (typeof Router !== 'undefined') {
        Router.add('/superadmin/member-logins', PageSAMemberLogins, { auth: true, superadmin: true });
        console.log('[sa-member-logins v1.1] Route registered');
    } else {
        console.error('[sa-member-logins v1.1] Router not available!');
    }
})();
