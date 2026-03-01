/**
 * glulando — Admin Analytics v1.0
 * Seite: /admin/analytics (#18)
 * 30-Tage Übersicht mit KPIs + Engagement-Trends
 */

async function PageAdminAnalytics(_, el) {
    Layout.setTitle('Analytics');
    el.innerHTML = '<h1 class="page-title">Analytics — 30-Tage Uebersicht</h1><div id="analytics-area"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/admin/analytics');
    const area = document.getElementById('analytics-area');

    if (!data) {
        area.innerHTML = '<div class="empty-state"><div class="icon">📊</div><h3>Keine Daten verfuegbar</h3></div>';
        return;
    }

    const m = data.members || {};
    const eng = data.engagement || {};
    const cr = data.credits || {};
    const content = data.content || {};
    const growth = data.growth || {};
    const support = data.support || {};

    area.innerHTML = `
        <div class="kpi-grid">
            <div class="card kpi-card"><div class="kpi-label">Mitglieder gesamt</div><div class="kpi-value">${m.total || 0}</div><div class="text-sm text-muted">${m.new_30d || 0} neue (30T)</div></div>
            <div class="card kpi-card"><div class="kpi-label">Aktiv (7 Tage)</div><div class="kpi-value">${m.active_7d || 0}</div><div class="text-sm text-muted">${m.active_today || 0} heute</div></div>
            <div class="card kpi-card"><div class="kpi-label">Premium</div><div class="kpi-value">${m.premium || 0}</div><div class="text-sm text-muted">${m.total ? Math.round((m.premium / m.total) * 100) : 0}% Rate</div></div>
            <div class="card kpi-card"><div class="kpi-label">Credits verbraucht (30T)</div><div class="kpi-value">${cr.usage_30d || 0}</div><div class="text-sm text-muted">${cr.balance || 0} Guthaben</div></div>
        </div>

        <h2 class="font-semibold mb-3 mt-6">Engagement</h2>
        <div class="kpi-grid">
            <div class="card kpi-card"><div class="kpi-label">Chat-Nachrichten (24h)</div><div class="kpi-value">${eng.chats_24h || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Posts (24h)</div><div class="kpi-value">${eng.posts_24h || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Likes (24h)</div><div class="kpi-value">${eng.likes_24h || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Kommentare (24h)</div><div class="kpi-value">${eng.comments_24h || 0}</div></div>
        </div>

        <h2 class="font-semibold mb-3 mt-6">Content</h2>
        <div class="kpi-grid">
            <div class="card kpi-card"><div class="kpi-label">Kurse</div><div class="kpi-value">${content.courses || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Webinare</div><div class="kpi-value">${content.webinars || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">VSLs</div><div class="kpi-value">${content.vsls || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Landing Pages</div><div class="kpi-value">${content.landing_pages || 0}</div></div>
        </div>

        ${growth.daily ? `
        <h2 class="font-semibold mb-3 mt-6">Wachstum (letzte 14 Tage)</h2>
        <div class="card"><div class="card-body">
            <div style="display:flex;align-items:flex-end;gap:4px;height:120px;padding:8px 0;">
                ${(growth.daily || []).slice(-14).map(d => {
                    const max = Math.max(...growth.daily.map(x => x.count || 0), 1);
                    const h = Math.max(((d.count || 0) / max) * 100, 4);
                    return `<div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;">
                        <span class="text-sm font-semibold" style="font-size:10px;">${d.count || 0}</span>
                        <div style="width:100%;height:${h}%;background:var(--primary);border-radius:4px;min-height:4px;"></div>
                        <span class="text-muted" style="font-size:9px;">${d.date ? new Date(d.date).getDate() + '.' : ''}</span>
                    </div>`;
                }).join('')}
            </div>
        </div></div>` : ''}

        ${support ? `
        <h2 class="font-semibold mb-3 mt-6">Support</h2>
        <div class="kpi-grid">
            <div class="card kpi-card"><div class="kpi-label">Offene Tickets</div><div class="kpi-value">${support.open || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Geloest (30T)</div><div class="kpi-value">${support.resolved_30d || 0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Ø Antwortzeit</div><div class="kpi-value">${support.avg_response_hours ? support.avg_response_hours + 'h' : '-'}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Zufriedenheit</div><div class="kpi-value">${support.avg_rating ? support.avg_rating.toFixed(1) + '/5' : '-'}</div></div>
        </div>` : ''}
    `;
}

if (typeof Router !== 'undefined') {
    Router.add('/admin/analytics', PageAdminAnalytics, { auth: true, admin: true });
}
