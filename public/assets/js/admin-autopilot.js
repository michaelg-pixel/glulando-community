/**
 * glulando — Admin Autopilot Settings v1.0
 * Route: /admin/autopilot
 * Toggle-basierte Konfiguration + Budget + Live-Status
 */

Router.add('/admin/autopilot', async () => {
    Layout.setTitle('Autopilot');
    const wrap = document.getElementById('content') || document.getElementById('app');
    wrap.innerHTML = '<div style="max-width:720px;margin:0 auto;padding:24px 16px;"><p style="text-align:center;color:var(--text-muted)">Lade...</p></div>';

    let config = {}, status = {};
    try {
        [config, status] = await Promise.all([
            API.get('/admin/autopilot/config'),
            API.get('/admin/autopilot/status'),
        ]);
    } catch(e) { wrap.querySelector('div').innerHTML = '<p style="color:#ef4444">Fehler.</p>'; return; }

    const c = wrap.querySelector('div');
    const b = status.budget || {};
    const pct = b.day_max > 0 ? Math.round((b.day_used / b.day_max) * 100) : 0;
    const barColor = pct > 80 ? '#ef4444' : pct > 50 ? '#f59e0b' : '#22c55e';

    c.innerHTML = `
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;flex-wrap:wrap;gap:12px;">
            <div>
                <h1 style="font-size:22px;font-weight:700;margin:0;">Autopilot</h1>
                <p style="color:var(--text-muted);font-size:13px;margin-top:2px;">Die Bubble managed deine Community autonom.</p>
            </div>
            <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
                <span style="font-size:14px;font-weight:600;color:${config.enabled ? '#22c55e' : 'var(--text-muted)'};" id="ap-status-label">${config.enabled ? 'AKTIV' : 'AUS'}</span>
                <div style="position:relative;width:52px;height:28px;">
                    <input type="checkbox" id="ap-master-toggle" ${config.enabled ? 'checked' : ''} style="opacity:0;position:absolute;width:100%;height:100%;cursor:pointer;z-index:2;margin:0;">
                    <div id="ap-toggle-bg" style="width:52px;height:28px;border-radius:14px;background:${config.enabled ? '#22c55e' : 'rgba(255,255,255,.15)'};transition:background .3s;position:absolute;top:0;left:0;"></div>
                    <div id="ap-toggle-dot" style="width:24px;height:24px;border-radius:50%;background:#fff;position:absolute;top:2px;left:${config.enabled ? '26px' : '2px'};transition:left .3s;box-shadow:0 1px 3px rgba(0,0,0,.3);"></div>
                </div>
            </label>
        </div>

        <!-- Budget -->
        <div style="background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:14px;padding:16px 20px;margin-bottom:20px;">
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="font-size:13px;font-weight:600;">Tages-Budget</span>
                <span style="font-size:13px;color:var(--text-muted);">${b.day_used || 0} / ${b.day_max || 25} Credits</span>
            </div>
            <div style="height:8px;background:rgba(255,255,255,.06);border-radius:4px;overflow:hidden;">
                <div style="height:100%;width:${pct}%;background:${barColor};border-radius:4px;transition:width .5s;"></div>
            </div>
            <div style="font-size:11px;color:var(--text-muted);margin-top:6px;">Woche: ${b.week_used || 0} / ${b.week_max || 120} Credits | Heute: ${status.today_actions || 0} Aktionen</div>
        </div>

        <!-- Settings Groups -->
        <div id="ap-settings-list"></div>

        <!-- Budget Config -->
        <div class="card" style="margin-top:16px;background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:14px;overflow:hidden;">
            <div style="padding:14px 20px;border-bottom:1px solid var(--border,rgba(255,255,255,.08));">
                <h3 style="margin:0;font-size:14px;font-weight:600;">Budget-Limits</h3>
            </div>
            <div style="padding:16px 20px;display:flex;gap:16px;flex-wrap:wrap;">
                <div style="flex:1;min-width:140px;">
                    <label style="font-size:12px;color:var(--text-muted);display:block;margin-bottom:4px;">Max Credits/Tag</label>
                    <input type="number" id="ap-max-day" value="${config.max_credits_day || 25}" min="5" max="200" style="width:100%;padding:8px 12px;background:var(--bg-secondary);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:8px;color:var(--text-primary);font-size:14px;">
                </div>
                <div style="flex:1;min-width:140px;">
                    <label style="font-size:12px;color:var(--text-muted);display:block;margin-bottom:4px;">Max Credits/Woche</label>
                    <input type="number" id="ap-max-week" value="${config.max_credits_week || 120}" min="20" max="1000" style="width:100%;padding:8px 12px;background:var(--bg-secondary);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:8px;color:var(--text-primary);font-size:14px;">
                </div>
            </div>
        </div>

        <button id="ap-save-btn" style="width:100%;padding:12px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;margin-top:20px;">Speichern</button>

        <!-- Recent Actions -->
        ${(status.recent_actions?.length > 0) ? '<div style="margin-top:24px;"><h3 style="font-size:14px;font-weight:600;margin-bottom:12px;">Letzte Aktionen</h3><div id="ap-recent"></div></div>' : ''}
    `;

    // Toggle-Groups rendern
    const groups = [
        { title: 'Content', items: [
            { key: 'feed_posts_enabled', label: 'Feed-Posts erstellen' },
            { key: 'daily_nuggets_enabled', label: 'Daily Nuggets' },
            { key: 'quiz_enabled', label: 'Quiz des Tages' },
        ]},
        { title: 'Community', items: [
            { key: 'answer_questions', label: 'Member-Fragen beantworten' },
            { key: 'feed_reactions_enabled', label: 'Feed-Reaktionen' },
            { key: 'welcome_new_members', label: 'Neue Members begrüssen' },
            { key: 'buddy_matching', label: 'Buddy-Matching' },
        ]},
        { title: 'Retention', items: [
            { key: 'inactivity_push', label: 'Inaktivitaets-Push' },
            { key: 'churn_intervention', label: 'Churn-Intervention' },
            { key: 'product_recommendations', label: 'Produkt-Empfehlungen' },
        ]},
        { title: 'Reporting', items: [
            { key: 'daily_report_enabled', label: 'Taeglicher Report' },
            { key: 'weekly_report_enabled', label: 'Woechentlicher Report' },
        ]},
    ];

    const list = document.getElementById('ap-settings-list');
    groups.forEach(g => {
        let html = `<div style="background:var(--bg-card,#1E293B);border:1px solid var(--border,rgba(255,255,255,.1));border-radius:14px;overflow:hidden;margin-bottom:12px;">`;
        html += `<div style="padding:12px 20px;border-bottom:1px solid var(--border,rgba(255,255,255,.08));font-size:13px;font-weight:600;color:var(--text-muted);">${g.title}</div>`;
        g.items.forEach(item => {
            const checked = config[item.key] ? 'checked' : '';
            html += `<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 20px;border-bottom:1px solid rgba(255,255,255,.04);">
                <span style="font-size:13px;">${item.label}</span>
                <input type="checkbox" class="ap-toggle" data-key="${item.key}" ${checked} style="width:18px;height:18px;accent-color:#6366f1;cursor:pointer;">
            </div>`;
        });
        html += '</div>';
        list.innerHTML += html;
    });

    // Recent actions
    const recentEl = document.getElementById('ap-recent');
    if (recentEl && status.recent_actions) {
        const typeIcons = { feed_post:'&#128195;', question_answered:'&#128172;', push_sent:'&#128276;', feed_reaction:'&#128077;', welcome:'&#128075;', buddy_match:'&#129309;', churn_intervention:'&#128680;', nudge:'&#128276;' };
        recentEl.innerHTML = status.recent_actions.map(a => {
            const icon = typeIcons[a.action_type] || '&#9889;';
            const time = new Date(a.created_at).toLocaleTimeString('de-DE', {hour:'2-digit',minute:'2-digit'});
            return `<div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid rgba(255,255,255,.04);font-size:12px;">
                <span>${icon}</span><span style="flex:1;color:var(--text-primary);">${H.esc(a.description)}</span>
                <span style="color:var(--text-muted);">${a.credits_used}Cr</span><span style="color:var(--text-muted);">${time}</span>
            </div>`;
        }).join('');
    }

    // Master Toggle
    document.getElementById('ap-master-toggle')?.addEventListener('change', (e) => {
        const on = e.target.checked;
        document.getElementById('ap-toggle-bg').style.background = on ? '#22c55e' : 'rgba(255,255,255,.15)';
        document.getElementById('ap-toggle-dot').style.left = on ? '26px' : '2px';
        document.getElementById('ap-status-label').textContent = on ? 'AKTIV' : 'AUS';
        document.getElementById('ap-status-label').style.color = on ? '#22c55e' : 'var(--text-muted)';
    });

    // Save
    document.getElementById('ap-save-btn')?.addEventListener('click', async () => {
        const btn = document.getElementById('ap-save-btn');
        btn.disabled = true; btn.textContent = 'Speichern...';

        const payload = {
            enabled: document.getElementById('ap-master-toggle')?.checked ? 1 : 0,
            max_credits_day: parseInt(document.getElementById('ap-max-day')?.value) || 25,
            max_credits_week: parseInt(document.getElementById('ap-max-week')?.value) || 120,
        };

        document.querySelectorAll('.ap-toggle').forEach(t => {
            payload[t.dataset.key] = t.checked ? 1 : 0;
        });

        try {
            await API.patch('/admin/autopilot/config', payload);
            Toast.success('Autopilot-Einstellungen gespeichert!');
        } catch(_) { Toast.error('Fehler'); }
        btn.disabled = false; btn.textContent = 'Speichern';
    });
});
