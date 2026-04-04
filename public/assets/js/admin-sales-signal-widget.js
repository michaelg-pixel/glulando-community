/**
 * glulando.de — Admin Sales Signal Widget v1.0
 * Zeigt Sales-Signal-Statistiken im Admin-Home Dashboard.
 * Signale erkannt, Replies, Klicks, K\u00e4ufe, Conversion-Rate.
 */
(function() {
    'use strict';

    const WIDGET_ID = 'ah-sales-signal-widget';

    function init() {
        if (document.getElementById(WIDGET_ID)) return;
        const container = document.querySelector('.ah-widgets, .admin-home-widgets, #ah-widget-area');
        if (!container) return;

        const card = document.createElement('div');
        card.id = WIDGET_ID;
        card.className = 'ah-widget-card';
        card.innerHTML = `
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">
                <h3 style="font-size:15px;font-weight:700;margin:0">\uD83C\uDFAF Sales-Signale</h3>
                <select id="ss-period" style="font-size:12px;padding:4px 8px;border-radius:6px;border:1px solid var(--border,#374151);background:var(--bg-card,#1E293B);color:inherit;cursor:pointer">
                    <option value="7d">7 Tage</option>
                    <option value="30d">30 Tage</option>
                    <option value="90d">90 Tage</option>
                </select>
            </div>
            <div id="ss-stats" style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
                <div style="text-align:center;padding:8px;border-radius:8px;background:var(--bg-input,#0F172A)">
                    <div id="ss-signals" style="font-size:22px;font-weight:800;color:#6366f1">-</div>
                    <div style="font-size:11px;color:var(--text-muted,#94A3B8)">Signale</div>
                </div>
                <div style="text-align:center;padding:8px;border-radius:8px;background:var(--bg-input,#0F172A)">
                    <div id="ss-replies" style="font-size:22px;font-weight:800;color:#8b5cf6">-</div>
                    <div style="font-size:11px;color:var(--text-muted,#94A3B8)">Replies</div>
                </div>
                <div style="text-align:center;padding:8px;border-radius:8px;background:var(--bg-input,#0F172A)">
                    <div id="ss-clicks" style="font-size:22px;font-weight:800;color:#f59e0b">-</div>
                    <div style="font-size:11px;color:var(--text-muted,#94A3B8)">Klicks</div>
                </div>
                <div style="text-align:center;padding:8px;border-radius:8px;background:var(--bg-input,#0F172A)">
                    <div id="ss-purchases" style="font-size:22px;font-weight:800;color:#22c55e">-</div>
                    <div style="font-size:11px;color:var(--text-muted,#94A3B8)">K\u00e4ufe</div>
                </div>
            </div>
            <div id="ss-extra" style="margin-top:10px;font-size:12px;color:var(--text-muted,#94A3B8)"></div>
            <div id="ss-bars" style="margin-top:10px;display:flex;gap:3px;align-items:flex-end;height:40px"></div>
        `;
        container.appendChild(card);

        document.getElementById('ss-period').addEventListener('change', () => loadStats());
        loadStats();
    }

    async function loadStats() {
        const period = document.getElementById('ss-period')?.value || '7d';
        const token = localStorage.getItem('token') || '';
        try {
            const r = await fetch(`/api/v1/admin/sales-signals/stats?period=${period}`, {
                headers: { 'Authorization': 'Bearer ' + token }
            });
            if (!r.ok) return;
            const d = (await r.json()).data;
            if (!d) return;

            setText('ss-signals', d.signals_detected);
            setText('ss-replies', d.community_replies + (d.proactive_posts || 0));
            setText('ss-clicks', d.checkout_clicks);
            setText('ss-purchases', d.purchases);

            const extra = [];
            if (d.revenue_eur > 0) extra.push(`\uD83D\uDCB0 ${d.revenue_eur.toFixed(2)} \u20AC Umsatz`);
            if (d.conversion_rate > 0) extra.push(`\uD83D\uDCC8 ${d.conversion_rate}% Conversion`);
            if (d.sales_rooms_created > 0) extra.push(`\uD83D\uDCAC ${d.sales_rooms_created} Chat-R\u00e4ume`);
            if (d.best_hook) extra.push(`\u2B50 Bester Hook: "${d.best_hook.type}" (${d.best_hook.sales} Sales)`);
            const el = document.getElementById('ss-extra');
            if (el) el.innerHTML = extra.join(' &middot; ');

            // Mini-Balkendiagramm
            const bars = document.getElementById('ss-bars');
            if (bars && d.daily_signals?.length) {
                const max = Math.max(...d.daily_signals.map(x => x.signals), 1);
                bars.innerHTML = d.daily_signals.map(x => {
                    const h = Math.max(4, (x.signals / max) * 36);
                    const day = new Date(x.day).toLocaleDateString('de-DE', { weekday: 'short' });
                    return `<div title="${day}: ${x.signals}" style="flex:1;background:#6366f1;border-radius:3px 3px 0 0;height:${h}px;min-width:0;opacity:${0.5 + (x.signals/max)*0.5}"></div>`;
                }).join('');
            }
        } catch (e) { /* silent */ }
    }

    function setText(id, val) {
        const el = document.getElementById(id);
        if (el) el.textContent = val ?? '-';
    }

    // Init wenn auf Admin-Home
    function check() {
        if (location.pathname === '/admin/home') setTimeout(init, 800);
    }
    document.addEventListener('DOMContentLoaded', check);
    window.addEventListener('popstate', check);
    setInterval(() => { if (location.pathname === '/admin/home' && !document.getElementById(WIDGET_ID)) init(); }, 3000);
})();
