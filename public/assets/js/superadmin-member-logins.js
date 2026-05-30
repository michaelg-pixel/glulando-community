/**
 * glulando — SuperAdmin Login-Nachweis v1.0 (IIFE)
 *
 * Zeigt, WANN sich Kaeufer im Mitgliederbereich (glulando.de/mitglied)
 * eingeloggt haben. Quelle: GET /superadmin/member-logins.
 * Mobil-optimiert: Tabelle auf Desktop, Karten auf < 768px.
 *
 * Route: /superadmin/member-logins  (auth + superadmin)
 */
(function () {
    console.log('[sa-member-logins v1.0] Loading…');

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
        return `<tr>
            <td class="font-semibold">${esc(name(r))}</td>
            <td class="text-sm">${esc(r.email || '—')}</td>
            <td class="text-sm" title="${esc(fmtAbs(r.logged_in_at))}">${esc(fmtAbs(r.logged_in_at))}</td>
            <td class="text-sm text-muted">${esc(relTime(r.logged_in_at))}</td>
            <td class="text-sm text-muted">${esc(r.ip_address || '—')}</td>
        </tr>`;
    }

    function cardMobile(r) {
        return `<div class="ml-card">
            <div class="ml-card-top">
                <div class="ml-name">${esc(name(r))}</div>
                <div class="ml-rel">${esc(relTime(r.logged_in_at))}</div>
            </div>
            <div class="ml-email">${esc(r.email || '—')}</div>
            <div class="ml-meta">🕒 ${esc(fmtAbs(r.logged_in_at))}${r.ip_address ? ' · 🌐 ' + esc(r.ip_address) : ''}</div>
        </div>`;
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
                    <thead><tr><th>Name</th><th>E-Mail</th><th>Login-Zeitpunkt</th><th>Wann</th><th>IP</th></tr></thead>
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
    }

    async function PageSAMemberLogins(_, el) {
        if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Login-Nachweis');
        el.innerHTML = `<style>
            .ml-kpi{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:16px;}
            .ml-kpi > div{background:var(--bg-secondary);border-radius:10px;padding:10px 12px;}
            .ml-kpi .lbl{font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.3px;}
            .ml-kpi .val{font-size:20px;font-weight:700;margin-top:2px;}
            .ml-mobile{display:none;}
            .ml-card{background:var(--bg-primary,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:12px 14px;margin-bottom:8px;}
            .ml-card-top{display:flex;justify-content:space-between;align-items:center;gap:8px;}
            .ml-name{font-weight:600;font-size:15px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
            .ml-rel{font-size:12px;color:var(--text-muted);white-space:nowrap;}
            .ml-email{font-size:13px;color:var(--primary,#1e40af);margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
            .ml-meta{font-size:12px;color:var(--text-muted);margin-top:6px;}
            .ml-pager{display:flex;align-items:center;justify-content:center;gap:14px;margin-top:14px;}
            .ml-note{font-size:11px;color:var(--text-muted);margin-top:14px;padding:8px 10px;background:var(--bg-secondary);border-radius:6px;border-left:3px solid var(--primary,#1e40af);}
            @media (max-width:768px){
                .ml-kpi{grid-template-columns:repeat(2,1fr);}
                .ml-desktop{display:none;}
                .ml-mobile{display:block;}
            }
        </style>
        <h1 class="page-title">👁️ Login-Nachweis <span style="font-size:11px;color:#999;font-weight:normal;">Mitgliederbereich</span></h1>
        <div id="sa-ml-area"><div class="skeleton" style="height:400px"></div></div>`;

        render(document.getElementById('sa-ml-area'));
    }

    if (typeof Router !== 'undefined') {
        Router.add('/superadmin/member-logins', PageSAMemberLogins, { auth: true, superadmin: true });
        console.log('[sa-member-logins v1.0] Route registered');
    } else {
        console.error('[sa-member-logins v1.0] Router not available!');
    }
})();
