/**
 * glulando — Admin Bubble Revenue Dashboard v1.0
 * ROI-Anzeige: Credits vs. Verkaeufe, Klicks, Reaktivierungen
 * Route: /admin/bubble-revenue
 */

Router.add('/admin/bubble-revenue', async () => {
    Layout.setTitle('Bubble Revenue');
    const wrap = document.getElementById('content') || document.getElementById('app');
    wrap.innerHTML = '<div style="max-width:800px;margin:0 auto;padding:24px 16px;"><p style="text-align:center;color:var(--text-muted)">Lade Dashboard...</p></div>';

    const period = new URLSearchParams(location.search).get('period') || 'week';
    let data = {};
    try {
        data = await API.get('/admin/bubble/revenue?period=' + period) || {};
    } catch(e) {
        wrap.querySelector('div').innerHTML = '<p style="color:#ef4444">Fehler beim Laden.</p>';
        return;
    }

    const roi = data.roi || {};
    const sales = data.sales || {};
    const recs = data.recommendations || {};
    const eng = data.engagement || {};
    const push = data.push || {};

    const c = wrap.querySelector('div');
    c.innerHTML = `
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px;">
            <div>
                <h1 style="font-size:22px;font-weight:700;margin:0;">Bubble Revenue</h1>
                <p style="color:var(--text-muted,#94A3B8);font-size:13px;margin-top:2px;">ROI deiner KI-Bubble</p>
            </div>
            <div style="display:flex;gap:6px;" id="br-period-btns">
                ${['day','week','month','all'].map(p =>
                    '<button data-p="' + p + '" style="padding:6px 14px;border-radius:8px;border:1px solid var(--border,rgba(255,255,255,.1));background:' + (p === period ? 'var(--primary,#6366f1)' : 'transparent') + ';color:' + (p === period ? '#fff' : 'var(--text-muted,#94A3B8)') + ';cursor:pointer;font-size:12px;">' + ({day:'Heute',week:'Woche',month:'Monat',all:'Gesamt'}[p]) + '</button>'
                ).join('')}
            </div>
        </div>

        <!-- ROI Card -->
        <div style="background:linear-gradient(135deg,#6366f1 0%,#8b5cf6 100%);border-radius:16px;padding:24px;margin-bottom:20px;color:#fff;">
            <div style="font-size:13px;opacity:.8;margin-bottom:4px;">Bubble-ROI</div>
            <div style="font-size:42px;font-weight:800;line-height:1;">${roi.roi_factor || 0}x</div>
            <div style="display:flex;gap:24px;margin-top:16px;flex-wrap:wrap;">
                <div><div style="font-size:11px;opacity:.6;">Credits verbraucht</div><div style="font-size:18px;font-weight:600;">${roi.credits_used || 0} (${(roi.credit_cost_eur || 0).toFixed(2)} &euro;)</div></div>
                <div><div style="font-size:11px;opacity:.6;">Revenue</div><div style="font-size:18px;font-weight:600;">${(roi.revenue_eur || 0).toFixed(2)} &euro;</div></div>
            </div>
        </div>

        <!-- KPI Grid -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:20px;">
            ${kpiCard('Verkaeufe', sales.count || 0, (sales.revenue_eur || 0).toFixed(2) + ' &euro;', '#22c55e')}
            ${kpiCard('Empfehlungen', recs.shown || 0, 'CTR: ' + (recs.ctr || 0) + '%', '#6366f1')}
            ${kpiCard('Klicks', recs.clicked || 0, '', '#3b82f6')}
            ${kpiCard('Interaktionen', eng.interactions || 0, eng.questions_answered + ' beantwortet', '#f59e0b')}
            ${kpiCard('Reaktiviert', eng.members_reactivated || 0, '', '#06b6d4')}
            ${kpiCard('Streaks gerettet', eng.streaks_saved || 0, '', '#10b981')}
            ${kpiCard('Push gesendet', push.sent || 0, push.clicked + ' geklickt', '#8b5cf6')}
        </div>
    `;

    // Period-Buttons
    document.getElementById('br-period-btns')?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-p]');
        if (btn) Router.navigate('/admin/bubble-revenue?period=' + btn.dataset.p);
    });
});

function kpiCard(label, value, sub, color) {
    return '<div style="background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:12px;padding:16px;">' +
        '<div style="font-size:11px;color:var(--text-muted,#94A3B8);margin-bottom:4px;">' + label + '</div>' +
        '<div style="font-size:24px;font-weight:700;color:' + color + ';">' + value + '</div>' +
        (sub ? '<div style="font-size:11px;color:var(--text-muted,#94A3B8);margin-top:2px;">' + sub + '</div>' : '') +
        '</div>';
}
