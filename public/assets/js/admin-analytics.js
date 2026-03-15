/**
 * glulando — Admin Analytics v1.0
 * Professionelles Dashboard mit Canvas-Charts
 * Dark Mode kompatibel, mobil optimiert
 */
Router.add('/admin/analytics', async function PageAnalytics(_, el) {
    Layout.setTitle('Analytics');
    el.innerHTML = '<h1 class="page-title">📊 Analytics</h1><div id="ana-root"><div class="skeleton" style="height:500px"></div></div>';

    const data = await API.get('/admin/analytics');
    if (!data) { document.getElementById('ana-root').innerHTML = '<div class="text-muted">Fehler beim Laden.</div>'; return; }

    const isDark = document.body.classList.contains('dark');
    const C = {
        primary: '#3b82f6', green: '#22c55e', purple: '#8b5cf6', amber: '#f59e0b', rose: '#f43f5e',
        text: isDark ? '#e2e8f0' : '#374151', muted: isDark ? '#64748b' : '#9ca3af',
        grid: isDark ? 'rgba(255,255,255,.06)' : 'rgba(0,0,0,.06)',
        bg: isDark ? '#1e293b' : '#ffffff', cardBg: isDark ? '#0f172a' : '#f9fafb'
    };

    // Hilfsfunktionen
    function fillDates(arr, days = 30) {
        const map = {}; (arr || []).forEach(r => map[r.date] = +r.count);
        const out = []; const d = new Date(); d.setDate(d.getDate() - days + 1);
        for (let i = 0; i < days; i++) { const k = d.toISOString().slice(0, 10); out.push({ date: k, count: map[k] || 0 }); d.setDate(d.getDate() + 1); }
        return out;
    }
    const mg = fillDates(data.member_growth);
    const pa = fillDates(data.post_activity);
    const ca = fillDates(data.chat_activity);
    const totalMembers = mg.reduce((s, r) => s + r.count, 0);
    const totalPosts = pa.reduce((s, r) => s + r.count, 0);
    const totalChats = ca.reduce((s, r) => s + r.count, 0);

    const root = document.getElementById('ana-root');
    root.innerHTML = `<style>
.ana-kpi{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-bottom:20px}
.ana-kpi-card{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;padding:16px}
.ana-kpi-label{font-size:11px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px}
.ana-kpi-val{font-size:24px;font-weight:700;color:var(--text)}
.ana-kpi-sub{font-size:11px;color:var(--text-secondary);margin-top:2px}
.ana-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px}
.ana-card{background:var(--bg-card);border:1px solid var(--border);border-radius:12px;overflow:hidden}
.ana-card-h{padding:14px 16px;font-size:14px;font-weight:600;color:var(--text);border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}
.ana-card-h small{font-size:11px;color:var(--text-muted);font-weight:400}
.ana-card-body{padding:16px}
.ana-canvas{width:100%;height:200px;display:block}
.ana-bar-row{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.ana-bar-label{font-size:12px;color:var(--text-secondary);width:120px;flex-shrink:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ana-bar-track{flex:1;height:24px;background:var(--bg-input);border-radius:6px;overflow:hidden;position:relative}
.ana-bar-fill{height:100%;border-radius:6px;transition:width .6s ease}
.ana-bar-val{font-size:12px;font-weight:600;color:var(--text);width:50px;text-align:right;flex-shrink:0}
.ana-course-row{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid var(--border)}
.ana-course-row:last-child{border:none}
.ana-progress-bar{width:80px;height:6px;background:var(--bg-input);border-radius:3px;overflow:hidden}
.ana-progress-fill{height:100%;border-radius:3px}
@media(max-width:768px){
  .ana-grid{grid-template-columns:1fr}
  .ana-kpi{grid-template-columns:repeat(2,1fr);gap:8px}
  .ana-kpi-card{padding:12px}
  .ana-kpi-val{font-size:20px}
  .ana-canvas{height:160px}
  .ana-bar-label{width:80px;font-size:11px}
}
@media(max-width:480px){.ana-kpi{grid-template-columns:1fr}}
</style>

<div class="ana-kpi">
    <div class="ana-kpi-card" style="border-left:3px solid ${C.primary}"><div class="ana-kpi-label">Neue Mitglieder</div><div class="ana-kpi-val">${totalMembers}</div><div class="ana-kpi-sub">letzte 30 Tage</div></div>
    <div class="ana-kpi-card" style="border-left:3px solid ${C.green}"><div class="ana-kpi-label">Posts</div><div class="ana-kpi-val">${totalPosts}</div><div class="ana-kpi-sub">letzte 30 Tage</div></div>
    <div class="ana-kpi-card" style="border-left:3px solid ${C.purple}"><div class="ana-kpi-label">Chat-Nachrichten</div><div class="ana-kpi-val">${totalChats}</div><div class="ana-kpi-sub">letzte 30 Tage</div></div>
    <div class="ana-kpi-card" style="border-left:3px solid ${C.amber}"><div class="ana-kpi-label">Credit-Features</div><div class="ana-kpi-val">${(data.credits_by_feature||[]).length}</div><div class="ana-kpi-sub">genutzt</div></div>
</div>

<div class="ana-grid">
    <div class="ana-card"><div class="ana-card-h">📈 Mitglieder-Wachstum <small>30 Tage</small></div><div class="ana-card-body"><canvas id="chart-members" class="ana-canvas"></canvas></div></div>
    <div class="ana-card"><div class="ana-card-h">💬 Chat-Aktivität <small>30 Tage</small></div><div class="ana-card-body"><canvas id="chart-chats" class="ana-canvas"></canvas></div></div>
</div>
<div class="ana-grid">
    <div class="ana-card"><div class="ana-card-h">📝 Post-Aktivität <small>30 Tage</small></div><div class="ana-card-body"><canvas id="chart-posts" class="ana-canvas"></canvas></div></div>
    <div class="ana-card"><div class="ana-card-h">💎 Credit-Verbrauch <small>Top Features</small></div><div class="ana-card-body" id="credit-bars"></div></div>
</div>
${(data.course_progress||[]).length ? `<div class="ana-card"><div class="ana-card-h">🎓 Kurs-Fortschritt</div><div class="ana-card-body" id="course-list"></div></div>` : ''}`;

    // ═══ CHART RENDERER ═══
    function drawLineChart(canvasId, dataArr, color) {
        const canvas = el.querySelector('#' + canvasId); if (!canvas) return;
        const ctx = canvas.getContext('2d');
        const dpr = window.devicePixelRatio || 1;
        const rect = canvas.getBoundingClientRect();
        canvas.width = rect.width * dpr; canvas.height = rect.height * dpr;
        ctx.scale(dpr, dpr);
        const W = rect.width, H = rect.height, pad = { t: 10, r: 10, b: 28, l: 40 };
        const cW = W - pad.l - pad.r, cH = H - pad.t - pad.b;
        const vals = dataArr.map(d => d.count);
        const maxV = Math.max(...vals, 1);
        const stepX = cW / (vals.length - 1 || 1);

        // Grid
        ctx.strokeStyle = C.grid; ctx.lineWidth = 1;
        for (let i = 0; i <= 4; i++) {
            const y = pad.t + (cH / 4) * i;
            ctx.beginPath(); ctx.moveTo(pad.l, y); ctx.lineTo(W - pad.r, y); ctx.stroke();
            ctx.fillStyle = C.muted; ctx.font = '10px Inter,sans-serif'; ctx.textAlign = 'right';
            ctx.fillText(Math.round(maxV - (maxV / 4) * i), pad.l - 6, y + 3);
        }

        // Area fill
        const grad = ctx.createLinearGradient(0, pad.t, 0, H - pad.b);
        grad.addColorStop(0, color + '30'); grad.addColorStop(1, color + '05');
        ctx.beginPath(); ctx.moveTo(pad.l, pad.t + cH);
        vals.forEach((v, i) => { const x = pad.l + i * stepX, y = pad.t + cH - (v / maxV) * cH; ctx.lineTo(x, y); });
        ctx.lineTo(pad.l + (vals.length - 1) * stepX, pad.t + cH); ctx.closePath();
        ctx.fillStyle = grad; ctx.fill();

        // Line
        ctx.beginPath(); ctx.strokeStyle = color; ctx.lineWidth = 2.5; ctx.lineJoin = 'round';
        vals.forEach((v, i) => { const x = pad.l + i * stepX, y = pad.t + cH - (v / maxV) * cH; i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y); });
        ctx.stroke();

        // Dots on last 3 points
        vals.slice(-3).forEach((v, idx) => {
            const i = vals.length - 3 + idx;
            const x = pad.l + i * stepX, y = pad.t + cH - (v / maxV) * cH;
            ctx.beginPath(); ctx.arc(x, y, 3, 0, Math.PI * 2); ctx.fillStyle = color; ctx.fill();
            ctx.strokeStyle = isDark ? '#0f172a' : '#fff'; ctx.lineWidth = 1.5; ctx.stroke();
        });

        // X-axis labels (every 7 days)
        ctx.fillStyle = C.muted; ctx.font = '10px Inter,sans-serif'; ctx.textAlign = 'center';
        dataArr.forEach((d, i) => {
            if (i % 7 === 0 || i === vals.length - 1) {
                const x = pad.l + i * stepX;
                ctx.fillText(d.date.slice(5).replace('-', '.'), x, H - 6);
            }
        });
    }

    // Render charts
    setTimeout(() => {
        drawLineChart('chart-members', mg, C.primary);
        drawLineChart('chart-chats', ca, C.purple);
        drawLineChart('chart-posts', pa, C.green);
    }, 50);

    // Credit bars
    const cf = data.credits_by_feature || [];
    const maxCf = cf.length ? Math.max(...cf.map(f => +f.total)) : 1;
    const barColors = [C.primary, C.purple, C.green, C.amber, C.rose, '#06b6d4', '#8b5cf6', '#ec4899', '#14b8a6', '#f97316'];
    const barsEl = el.querySelector('#credit-bars');
    if (barsEl) {
        if (cf.length) {
            barsEl.innerHTML = cf.map((f, i) => `<div class="ana-bar-row">
                <span class="ana-bar-label" title="${H.esc(f.description)}">${H.esc(f.description)}</span>
                <div class="ana-bar-track"><div class="ana-bar-fill" style="width:${(f.total/maxCf*100).toFixed(1)}%;background:${barColors[i%barColors.length]}"></div></div>
                <span class="ana-bar-val">${f.total}</span>
            </div>`).join('');
        } else { barsEl.innerHTML = '<div class="text-muted text-sm" style="text-align:center;padding:20px">Noch keine Daten</div>'; }
    }

    // Course progress
    const cp = data.course_progress || [];
    const cpEl = el.querySelector('#course-list');
    if (cpEl && cp.length) {
        cpEl.innerHTML = cp.map(c => {
            const pct = c.enrolled > 0 ? Math.round(c.completed / c.enrolled * 100) : 0;
            return `<div class="ana-course-row">
                <div style="flex:1;min-width:0"><div style="font-size:13px;font-weight:600;color:var(--text)">${H.esc(c.title||'Unbenannt')}</div>
                <div style="font-size:11px;color:var(--text-muted)">${c.enrolled} eingeschrieben · ${c.completed} abgeschlossen</div></div>
                <div style="display:flex;align-items:center;gap:8px;flex-shrink:0">
                    <div class="ana-progress-bar"><div class="ana-progress-fill" style="width:${pct}%;background:${pct>=70?C.green:pct>=30?C.amber:C.rose}"></div></div>
                    <span style="font-size:12px;font-weight:600;color:var(--text);min-width:32px;text-align:right">${pct}%</span>
                </div></div>`;
        }).join('');
    }

}, { auth: true, role: 'admin' });
