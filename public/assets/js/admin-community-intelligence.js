/**
 * admin-community-intelligence.js v1.0
 * KI-Community Dashboard: Health Score, Notifications, Challenges, Icebreaker, Spotlights, FAQ
 * Admin wird IMMER informiert bevor KI etwas postet
 */
(function() {
    if (typeof Router === 'undefined') return;

    // ─── Admin: Community Intelligence Dashboard ───────────────
    Router.add('/admin/community-intelligence', async () => {
        Layout.setTitle('KI-Community Intelligence');
        const ct = document.getElementById('content');
        ct.innerHTML = `<div class="ci-dash" style="max-width:900px;margin:0 auto;padding:16px">
            <h2 style="margin:0 0 8px">KI-Community Intelligence</h2>
            <p style="color:var(--text-secondary);margin:0 0 20px;font-size:14px">Die KI analysiert deine Community und informiert dich vor jeder Aktion.</p>
            <div id="ci-health" class="ci-card"></div>
            <div id="ci-notifs" class="ci-card"></div>
            <div class="ci-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px;margin-top:12px">
                <div id="ci-challenges" class="ci-card"></div>
                <div id="ci-icebreaker" class="ci-card"></div>
                <div id="ci-spotlight" class="ci-card"></div>
                <div id="ci-faq" class="ci-card"></div>
                <div id="ci-paths" class="ci-card"></div>
                <div id="ci-reviews" class="ci-card"></div>
            </div>
        </div>`;
        addCiStyles();
        loadHealth(); loadNotifications(); loadChallenges();
        loadIcebreakers(); loadSpotlights(); loadFaq(); loadPaths(); loadReviews();
    });

    async function loadHealth() {
        const el = document.getElementById('ci-health');
        if (!el) return;
        try {
            const d = await API.get('/api/v1/admin/community-intel/health');
            const color = d.score >= 70 ? '#22c55e' : d.score >= 40 ? '#f59e0b' : '#ef4444';
            const trend = d.engagement_trend > 0 ? '+' + d.engagement_trend + '%' : d.engagement_trend + '%';
            el.innerHTML = `<div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
                <div style="width:80px;height:80px;border-radius:50%;border:4px solid ${color};display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <span style="font-size:28px;font-weight:700;color:${color}">${d.score}</span>
                </div>
                <div style="flex:1;min-width:200px">
                    <h3 style="margin:0 0 4px">Community Health Score</h3>
                    <div style="font-size:13px;color:var(--text-secondary)">
                        Aktiv: ${Math.round(d.active_ratio * 100)}% &bull; Trend: ${trend} &bull; Churn-Risiko: ${d.churn_risk}
                    </div>
                    ${d.recommendations.length ? `<div style="margin-top:8px">${d.recommendations.map(r => `<div style="font-size:12px;padding:4px 8px;background:var(--bg-secondary);border-radius:6px;margin:4px 0">${icon('alert-triangle','14')} ${r}</div>`).join('')}</div>` : ''}
                </div>
            </div>`;
        } catch(e) { el.innerHTML = '<p style="color:var(--text-secondary);font-size:13px">Health Score nicht verfuegbar</p>'; }
    }

    async function loadNotifications() {
        const el = document.getElementById('ci-notifs');
        if (!el) return;
        try {
            const rows = await API.get('/api/v1/admin/community-intel/notifications?pending=1');
            if (!rows.length) { el.innerHTML = '<p style="font-size:13px;color:var(--text-secondary);padding:8px">' + icon('check-circle','14') + ' Keine ausstehenden KI-Aktionen</p>'; return; }
            el.innerHTML = `<h3 style="margin:0 0 8px">${icon('bell','16')} Ausstehende KI-Aktionen (${rows.length})</h3>
                ${rows.map(n => `<div class="ci-notif-item" style="display:flex;align-items:center;gap:8px;padding:8px;background:var(--bg-secondary);border-radius:8px;margin:6px 0;flex-wrap:wrap">
                    <span class="ci-badge">${n.action_type}</span>
                    <div style="flex:1;min-width:150px">
                        <div style="font-weight:600;font-size:13px">${H.esc(n.title)}</div>
                        <div style="font-size:12px;color:var(--text-secondary)">${H.esc(n.description || '')}</div>
                    </div>
                    <div style="display:flex;gap:6px">
                        <button class="btn btn-sm btn-primary" onclick="window._ciApprove(${n.id})">${icon('check','14')} Freigeben</button>
                        <button class="btn btn-sm btn-ghost" onclick="window._ciReject(${n.id})">${icon('x','14')}</button>
                    </div>
                </div>`).join('')}`;
        } catch(e) { el.innerHTML = ''; }
    }

    window._ciApprove = async (id) => {
        await API.post(`/api/v1/admin/community-intel/notifications/${id}/approve`);
        Toast.success('Freigegeben');
        loadNotifications(); loadChallenges(); loadIcebreakers(); loadSpotlights();
    };
    window._ciReject = async (id) => {
        await API.post(`/api/v1/admin/community-intel/notifications/${id}/reject`);
        Toast.info('Abgelehnt');
        loadNotifications();
    };

    async function loadChallenges() {
        const el = document.getElementById('ci-challenges');
        if (!el) return;
        try {
            const rows = await API.get('/api/v1/admin/community-intel/challenges');
            el.innerHTML = `<h3 style="margin:0 0 8px">${icon('zap','16')} KI-Challenges</h3>
                ${rows.length ? rows.slice(0,3).map(c => `<div style="padding:6px 0;border-bottom:1px solid var(--border);font-size:13px">
                    <strong>${H.esc(c.title)}</strong> <span class="ci-badge">${c.status}</span>
                    <div style="color:var(--text-secondary)">${c.participants || 0} Teilnehmer &bull; ${c.duration_days} Tage</div>
                </div>`).join('') : '<p style="font-size:13px;color:var(--text-secondary)">Noch keine Challenges</p>'}
                <button class="btn btn-sm btn-outline" style="margin-top:8px" onclick="window._ciNewChallenge()">${icon('plus','14')} Neue Challenge</button>`;
        } catch(e) { el.innerHTML = ''; }
    }

    window._ciNewChallenge = async () => {
        const topic = prompt('Challenge-Thema (z.B. "7-Tage Kaltakquise")');
        if (!topic) return;
        Toast.info('KI erstellt Challenge...');
        const res = await API.post('/api/v1/admin/community-intel/challenges', { topic, days: 7 });
        Toast.success('Challenge erstellt — warte auf deine Freigabe');
        loadChallenges(); loadNotifications();
    };

    async function loadIcebreakers() {
        const el = document.getElementById('ci-icebreaker');
        if (!el) return;
        try {
            const rows = await API.get('/api/v1/admin/community-intel/icebreakers');
            el.innerHTML = `<h3 style="margin:0 0 8px">${icon('message-circle','16')} KI-Icebreaker</h3>
                ${rows.slice(0,3).map(i => `<div style="padding:6px 0;font-size:13px;border-bottom:1px solid var(--border)">
                    "${H.esc(i.content?.substring(0,80))}..." <span class="ci-badge">${i.status}</span>
                </div>`).join('') || '<p style="font-size:13px;color:var(--text-secondary)">Keine Icebreaker</p>'}
                <button class="btn btn-sm btn-outline" style="margin-top:8px" onclick="window._ciGenIcebreaker()">${icon('sparkles','14')} Generieren</button>`;
        } catch(e) { el.innerHTML = ''; }
    }

    window._ciGenIcebreaker = async () => {
        Toast.info('KI erstellt Diskussionsimpuls...');
        await API.post('/api/v1/admin/community-intel/icebreakers/generate');
        Toast.success('Icebreaker erstellt — warte auf deine Freigabe');
        loadIcebreakers(); loadNotifications();
    };

    async function loadSpotlights() {
        const el = document.getElementById('ci-spotlight');
        if (!el) return;
        try {
            const rows = await API.get('/api/v1/admin/community-intel/spotlights');
            el.innerHTML = `<h3 style="margin:0 0 8px">${icon('star','16')} KI-Spotlights</h3>
                ${rows.length ? rows.slice(0,3).map(s => `<div style="padding:6px 0;font-size:13px;border-bottom:1px solid var(--border)">
                    <strong>${H.esc(s.member_name)}</strong> — ${s.period} <span class="ci-badge">${s.admin_approved ? 'aktiv' : 'warte'}</span>
                </div>`).join('') : '<p style="font-size:13px;color:var(--text-secondary)">Noch keine Spotlights</p>'}
                <button class="btn btn-sm btn-outline" style="margin-top:8px" onclick="window._ciGenSpotlight()">${icon('award','14')} Member des Monats</button>`;
        } catch(e) { el.innerHTML = ''; }
    }

    window._ciGenSpotlight = async () => {
        Toast.info('KI waehlt Member des Monats...');
        const res = await API.post('/api/v1/admin/community-intel/spotlights/generate');
        if (res.error) { Toast.error(res.error); return; }
        Toast.success(`Vorschlag: ${res.member} — warte auf deine Freigabe`);
        loadSpotlights(); loadNotifications();
    };

    async function loadFaq() {
        const el = document.getElementById('ci-faq');
        if (!el) return;
        try {
            const rows = await API.get('/api/v1/admin/community-intel/faq');
            el.innerHTML = `<h3 style="margin:0 0 8px">${icon('help-circle','16')} Smart FAQ (${rows.length})</h3>
                ${rows.slice(0,3).map(f => `<div style="padding:6px 0;font-size:13px;border-bottom:1px solid var(--border)">
                    <strong>F:</strong> ${H.esc(f.question?.substring(0,60))}...
                </div>`).join('') || '<p style="font-size:13px;color:var(--text-secondary)">Noch keine FAQ</p>'}
                <button class="btn btn-sm btn-outline" style="margin-top:8px" onclick="window._ciBuildFaq()">${icon('database','14')} FAQ generieren</button>`;
        } catch(e) { el.innerHTML = ''; }
    }

    window._ciBuildFaq = async () => {
        Toast.info('KI analysiert Community-Posts...');
        const res = await API.post('/api/v1/admin/community-intel/faq/build');
        Toast.success(`${res.new_entries || 0} neue FAQ-Eintraege erstellt`);
        loadFaq();
    };

    async function loadPaths() {
        const el = document.getElementById('ci-paths');
        if (!el) return;
        try {
            const rows = await API.get('/api/v1/admin/community-intel/learning-paths');
            el.innerHTML = `<h3 style="margin:0 0 8px">${icon('git-branch','16')} Lernpfade (${rows.length})</h3>
                ${rows.slice(0,3).map(p => `<div style="padding:6px 0;font-size:13px;border-bottom:1px solid var(--border)">
                    ${H.esc(p.source_title)} &rarr; ${H.esc(p.next_title)} <span style="color:var(--text-secondary)">(${Math.round(p.confidence*100)}%)</span>
                </div>`).join('') || '<p style="font-size:13px;color:var(--text-secondary)">Noch keine Daten</p>'}
                <button class="btn btn-sm btn-outline" style="margin-top:8px" onclick="window._ciAnalyzePaths()">${icon('refresh-cw','14')} Analysieren</button>`;
        } catch(e) { el.innerHTML = ''; }
    }

    window._ciAnalyzePaths = async () => {
        Toast.info('KI analysiert Lernverhalten...');
        const res = await API.post('/api/v1/admin/community-intel/learning-paths/analyze');
        Toast.success(`${res.paths_analyzed || 0} Pfade analysiert`);
        loadPaths();
    };

    async function loadReviews() {
        const el = document.getElementById('ci-reviews');
        if (!el) return;
        try {
            const rows = await API.get('/api/v1/admin/community-intel/peer-reviews');
            el.innerHTML = `<h3 style="margin:0 0 8px">${icon('users','16')} Peer Reviews (${rows.length})</h3>
                ${rows.slice(0,3).map(r => `<div style="padding:6px 0;font-size:13px;border-bottom:1px solid var(--border)">
                    <strong>${H.esc(r.title)}</strong> von ${H.esc(r.author_name)} <span class="ci-badge">${r.status}</span>
                    <div style="color:var(--text-secondary)">${r.review_count} Feedbacks</div>
                </div>`).join('') || '<p style="font-size:13px;color:var(--text-secondary)">Noch keine Reviews</p>'}`;
        } catch(e) { el.innerHTML = ''; }
    }

    function addCiStyles() {
        if (document.getElementById('ci-styles')) return;
        const s = document.createElement('style');
        s.id = 'ci-styles';
        s.textContent = `
            .ci-card{background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:16px}
            .ci-badge{display:inline-block;font-size:11px;padding:2px 8px;border-radius:10px;background:var(--primary-bg,#ede9fe);color:var(--primary,#6366f1);font-weight:600}
            .ci-notif-item .btn-sm{padding:4px 10px;font-size:12px;border-radius:6px}
            @media(max-width:600px){.ci-grid{grid-template-columns:1fr!important}.ci-dash h2{font-size:18px}}
        `;
        document.head.appendChild(s);
    }
})();
