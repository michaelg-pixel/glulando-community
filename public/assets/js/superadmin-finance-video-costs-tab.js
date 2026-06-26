/**
 * glulando — SuperAdmin Plans & Billing: Video-Kosten-Tab v1.1
 *
 * Erweitert PageSAFinanceTabs um einen Tab "📺 Video-Kosten".
 * Zeigt geschaetzten Bunny-Stream-Traffic + Kosten pro Tenant (webapp_id),
 * berechnet aus erfassten Watch-Sekunden (video_watch_log.seconds_watched).
 *
 * v1.1 26.06.2026: + ECHTE Bunny-Library-Bandbreite (data.real_bunny) als
 *       Gegenprobe + Drift-Karte (echt vs. Summe Schaetzung). Library-weit,
 *       alle Tenants summiert. Nur sichtbar wenn Bunny-Stats verfuegbar.
 *
 * Endpoint:
 *   GET /api/v1/superadmin/bunny-costs?month=YYYY-MM
 *
 * Architektur: identisches additives Patch-Muster wie der Upsells-Tab.
 * Keine Aenderung an superadmin-finance-tabs.js noetig.
 */
(function () {
    'use strict';
    if (window.__gl_sa_video_costs_v1) return; window.__gl_sa_video_costs_v1 = true;

    const esc = (s) => (typeof H !== 'undefined' && H.esc) ? H.esc(s)
        : String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);

    const fmtEur = (n) => {
        const v = Number(n) || 0;
        try { return v.toLocaleString('de-DE', { style: 'currency', currency: 'EUR', maximumFractionDigits: 2 }); }
        catch (e) { return '\u20AC ' + v.toFixed(2); }
    };
    const fmtNum = (n) => {
        const v = Number(n) || 0;
        try { return v.toLocaleString('de-DE', { maximumFractionDigits: 2 }); }
        catch (e) { return String(v); }
    };

    // Aktueller UTC-Monat als YYYY-MM
    function currentMonth() {
        const d = new Date();
        return d.getUTCFullYear() + '-' + String(d.getUTCMonth() + 1).padStart(2, '0');
    }

    // Letzte 12 Monate als Optionen
    function monthOptions(selected) {
        const opts = [];
        const now = new Date();
        for (let i = 0; i < 12; i++) {
            const d = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - i, 1));
            const ym = d.getUTCFullYear() + '-' + String(d.getUTCMonth() + 1).padStart(2, '0');
            const label = d.toLocaleDateString('de-DE', { month: 'long', year: 'numeric', timeZone: 'UTC' });
            opts.push(`<option value="${ym}"${ym === selected ? ' selected' : ''}>${esc(label)}</option>`);
        }
        return opts.join('');
    }

    // v1.1: Drift-Karte echt vs. Schaetzung
    function renderDrift(data) {
        const rb = data.real_bunny || {};
        if (!rb.available) {
            return `
            <div class="card" style="border:1px dashed var(--border,#1F2937);margin-bottom:16px;">
                <div class="card-body" style="padding:14px 16px;">
                    <p class="text-sm text-muted" style="margin:0;">
                        \u{1F517} <strong>Echte Bunny-Zahl nicht verfuegbar.</strong>
                        Bunny-Library-Statistik konnte nicht geladen werden \u2014 es wird nur die Schaetzung angezeigt.
                    </p>
                </div>
            </div>`;
        }
        const d = data.drift || {};
        const real = Number(rb.gb) || 0;
        const est = Number(d.estimated_gb) || 0;
        const diff = Number(d.diff_gb) || 0;
        const diffAbs = Math.abs(diff);
        // Farbe: gross positiver Drift (echt >> Schaetzung) = Warnung.
        const ratio = est > 0 ? (real / est) : (real > 0 ? 99 : 1);
        const warn = ratio >= 1.5 || (est === 0 && real > 1);
        const col = warn ? '#ef4444' : '#10B981';
        const sign = diff >= 0 ? '+' : '\u2212';

        return `
        <div class="card" style="border-left:3px solid ${col};margin-bottom:16px;">
            <div class="card-header"><h3>\u{1F4E1} Echte Bunny-Bandbreite (gesamt, library-weit)</h3></div>
            <div class="card-body">
                <div class="kpi-grid" style="margin:0;">
                    <div><div class="kpi-label">Echt (Bunny)</div><div class="kpi-value">${fmtNum(real)} GB</div></div>
                    <div><div class="kpi-label">Schaetzung (Summe)</div><div class="kpi-value">${fmtNum(est)} GB</div></div>
                    <div><div class="kpi-label">Differenz</div><div class="kpi-value" style="color:${col};">${sign}${fmtNum(diffAbs)} GB</div></div>
                    <div><div class="kpi-label">Echte Kosten</div><div class="kpi-value" style="color:${col};">${fmtEur(d.real_cost_eur)}</div></div>
                </div>
                ${warn ? `<p class="text-sm" style="color:#b91c1c;margin:12px 0 0;font-weight:600;">\u26A0\uFE0F Echter Traffic liegt deutlich ueber der Schaetzung \u2014 ein Tenant verbraucht mehr als die Logs zeigen. Pruefen.</p>` : `<p class="text-sm text-muted" style="margin:12px 0 0;">\u2705 Echt und Schaetzung liegen plausibel beieinander.</p>`}
            </div>
        </div>`;
    }

    /* ════════ Tab-Renderer ════════ */
    async function renderVideoCosts(host, month) {
        month = month || currentMonth();
        host.innerHTML = '<div class="skeleton" style="height:320px"></div>';

        let data;
        try { data = await API.get('/superadmin/bunny-costs?month=' + encodeURIComponent(month)); }
        catch (e) {
            host.innerHTML = `<div class="empty-state"><div class="icon">\u26A0\uFE0F</div><h3>Video-Kosten nicht ladbar</h3></div>`;
            return;
        }
        if (!data) {
            host.innerHTML = `<div class="empty-state"><div class="icon">\u{1F4FA}</div><h3>Keine Daten</h3></div>`;
            return;
        }

        const tenants = data.tenants || [];
        const a = data.assumptions || {};

        const picker = `
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px;">
            <label class="text-sm text-muted" for="gl-vc-month">Monat:</label>
            <select id="gl-vc-month" class="form-input" style="max-width:200px;font-size:13px;">
                ${monthOptions(month)}
            </select>
        </div>`;

        const kpis = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Traffic gesamt (gesch.)</div><div class="kpi-value">${fmtNum(data.total_traffic_gb)} GB</div></div>
            <div class="card kpi-card"><div class="kpi-label">Bunny-Kosten gesch.</div><div class="kpi-value" style="color:#10B981;">${fmtEur(data.total_cost_eur)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Aktive Tenants</div><div class="kpi-value">${tenants.length}</div></div>
        </div>`;

        const drift = renderDrift(data);

        const table = `
        <div class="card"><div class="card-header"><h3>\u{1F4FA} Geschaetzte Bunny-Kosten pro Tenant</h3></div>
        <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
            <thead><tr>
                <th>Tenant</th><th>Zuschauer</th><th>Stunden</th>
                <th>Traffic (GB)</th><th>Storage (GB)</th><th>Kosten gesch.</th>
            </tr></thead>
            <tbody>${tenants.map(t => `<tr>
                <td><div class="font-semibold">${esc(t.tenant_name)}</div><div class="text-sm text-muted">#${esc(t.webapp_id)}</div></td>
                <td class="text-sm">${esc(t.viewers)}</td>
                <td class="text-sm">${fmtNum(t.hours)}</td>
                <td class="font-semibold">${fmtNum(t.traffic_gb)}</td>
                <td class="text-sm">${fmtNum(t.storage_gb)}</td>
                <td class="font-semibold" style="color:#10B981;">${fmtEur(t.cost_eur)}</td>
            </tr>`).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Noch keine Video-Aufrufe in diesem Monat</td></tr>'}</tbody>
        </table></div></div></div>`;

        const note = `
        <div class="card" style="border:1px dashed var(--border,#1F2937);margin-top:16px;">
            <div class="card-body" style="padding:16px;">
                <p class="text-sm text-muted" style="margin:0;line-height:1.6;">
                    \u{1F4A1} <strong>Pro-Tenant = Schaetzung</strong> auf Basis abgespielter Sekunden
                    (bei geteilter Library kann Bunny nicht pro Tenant trennen).
                    Die <strong>echte Gesamt-Zahl</strong> oben kommt direkt von Bunny.
                    Annahmen: ${esc(a.bitrate_mbps ?? 2.5)} Mbit/s Bitrate,
                    ${fmtEur(a.traffic_eur_per_gb ?? 0.01)}/GB Traffic,
                    ${fmtEur(a.storage_eur_per_gb ?? 0.01)}/GB Storage.
                </p>
            </div>
        </div>`;

        host.innerHTML = picker + kpis + drift + table + note;

        host.querySelector('#gl-vc-month')?.addEventListener('change', (e) => {
            renderVideoCosts(host, e.target.value);
        });
    }

    /* ════════ Tab-Patcher (identisch zum Upsells-Muster) ════════ */
    function patchFinanceTabs() {
        const tabsEl = document.querySelector('.gl-fin-tabs');
        const contentEl = document.getElementById('gl-fin-content');
        if (!tabsEl || !contentEl) return false;
        if (tabsEl.querySelector('[data-tab="videocosts"]')) return true; /* schon da */

        const btn = document.createElement('button');
        btn.className = 'btn btn-ghost btn-sm gl-fin-tab';
        btn.dataset.tab = 'videocosts';
        btn.style.whiteSpace = 'nowrap';
        btn.innerHTML = '\u{1F4FA} Video-Kosten';
        tabsEl.appendChild(btn);

        const setActive = (id) => {
            tabsEl.querySelectorAll('.gl-fin-tab').forEach(b => {
                const isA = b.dataset.tab === id;
                b.classList.toggle('btn-primary', isA);
                b.classList.toggle('btn-ghost', !isA);
            });
            try { localStorage.setItem('gl_finance_tab', id); } catch(_){}
        };

        btn.addEventListener('click', async () => {
            setActive('videocosts');
            await renderVideoCosts(contentEl, currentMonth());
        });

        try {
            if (localStorage.getItem('gl_finance_tab') === 'videocosts') {
                setActive('videocosts');
                renderVideoCosts(contentEl, currentMonth());
            }
        } catch(_){}

        return true;
    }

    const obs = new MutationObserver(() => {
        if (location.pathname.startsWith('/superadmin/finance') ||
            location.pathname.startsWith('/superadmin/revenue')) {
            patchFinanceTabs();
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    let tries = 0;
    const tryPatch = setInterval(() => {
        tries++;
        if (patchFinanceTabs() || tries > 40) clearInterval(tryPatch);
    }, 250);

    console.log('[SA Video-Kosten-Tab v1.1] Loaded');
})();
