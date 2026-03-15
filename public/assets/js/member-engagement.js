/**
 * glulando — Member Engagement v1.0
 * 1) Achievement-Toasts  2) Wochen-Report  3) Ziel-Tracker
 * 4) Willkommen-Tour  5) Quick-Actions Header  6) Buddy-Matching
 * Alles KI-Agent-verbunden
 */

(function () {
    if (!State?.user || !['member'].includes(State.user.role)) return;

    // ═══ 1. ACHIEVEMENT TOASTS — prüft bei jedem Dashboard-Load ═══
    async function checkAchievements() {
        try {
            const data = await API.get('/engagement/achievements');
            if (!data?.new_achievements?.length) return;
            data.new_achievements.forEach((a, i) => {
                setTimeout(() => {
                    _showAchievementToast(a.icon, a.title);
                }, i * 2000);
            });
        } catch {}
    }

    function _showAchievementToast(icon, title) {
        const toast = document.createElement('div');
        toast.className = 'gl-achievement-toast';
        toast.innerHTML = `<div class="gl-ach-icon">${icon}</div><div><div class="gl-ach-label">Achievement freigeschaltet!</div><div class="gl-ach-title">${H.esc(title)}</div></div>`;
        document.body.appendChild(toast);
        requestAnimationFrame(() => toast.classList.add('gl-ach-show'));
        setTimeout(() => { toast.classList.remove('gl-ach-show'); setTimeout(() => toast.remove(), 500); }, 4000);
    }

    // ═══ 2. WOCHEN-REPORT — Dashboard-Card ═══
    async function injectWeeklyReport() {
        const target = document.getElementById('gl-weekly-report');
        if (!target || target.dataset.loaded) return;
        target.dataset.loaded = '1';
        try {
            const r = await API.get('/engagement/weekly-report');
            target.innerHTML = `<div class="card"><div class="card-header"><h3>📊 Deine Woche</h3></div>
                <div class="card-body"><div class="kpi-grid" style="grid-template-columns:repeat(auto-fit,minmax(100px,1fr));gap:12px;">
                    <div class="text-center"><div style="font-size:24px;font-weight:700;">${r.lessons_completed}</div><div class="text-sm text-muted">Lektionen</div></div>
                    <div class="text-center"><div style="font-size:24px;font-weight:700;">${r.posts_created}</div><div class="text-sm text-muted">Posts</div></div>
                    <div class="text-center"><div style="font-size:24px;font-weight:700;">${r.chat_messages}</div><div class="text-sm text-muted">Chats</div></div>
                    <div class="text-center"><div style="font-size:24px;font-weight:700;">${r.active_days}/7</div><div class="text-sm text-muted">Aktive Tage</div></div>
                </div></div></div>`;
        } catch { target.innerHTML = ''; }
    }

    // ═══ 3. ZIEL-TRACKER — Dashboard-Card ═══
    async function injectGoalTracker() {
        const weekly = document.getElementById('gl-weekly-report');
        if (!weekly || document.getElementById('gl-goal-tracker')) return;
        const wrap = document.createElement('div');
        wrap.id = 'gl-goal-tracker';
        wrap.style.cssText = 'margin-top:16px;';
        weekly.after(wrap);
        await loadGoals(wrap);
    }

    async function loadGoals(wrap) {
        try {
            const data = await API.get('/engagement/goals');
            const goals = data?.goals || [];
            wrap.innerHTML = `<div class="card"><div class="card-header flex justify-between items-center">
                <h3 style="margin:0;">🎯 Wochenziele</h3>
                <button class="btn btn-ghost btn-sm" id="gl-add-goal">+ Ziel</button>
            </div><div class="card-body" id="gl-goals-list">
                ${goals.length ? goals.map(g => {
                    const pct = Math.min(100, Math.round((g.current_value / g.target_value) * 100));
                    return `<div class="flex items-center gap-3 mb-3">
                        <div style="flex:1;min-width:0;">
                            <div class="text-sm flex justify-between"><span class="truncate">${g.completed ? '✅' : '⬜'} ${H.esc(g.goal_text)}</span><span class="text-muted">${g.current_value}/${g.target_value}</span></div>
                            <div style="height:4px;background:var(--border);border-radius:2px;margin-top:4px;"><div style="height:100%;width:${pct}%;background:${g.completed ? '#10B981' : '#3B82F6'};border-radius:2px;transition:width .3s;"></div></div>
                        </div>
                        <button class="btn btn-ghost btn-sm" onclick="_incrementGoal(${g.id},${g.current_value + 1})" title="+1" style="padding:2px 8px;">+1</button>
                    </div>`;
                }).join('') : '<p class="text-sm text-muted">Noch keine Ziele. Setz dir eins!</p>'}
            </div></div>`;

            document.getElementById('gl-add-goal')?.addEventListener('click', () => {
                const text = prompt('Was möchtest du diese Woche erreichen?');
                if (!text) return;
                const target = parseInt(prompt('Wie oft? (Zahl)', '3')) || 3;
                API.post('/engagement/goals', { goal_text: text, target_value: target, goal_type: 'custom' }).then(() => loadGoals(wrap));
            });
        } catch {}
    }

    window._incrementGoal = async (id, val) => {
        await API.patch(`/engagement/goals/${id}`, { current_value: val });
        const wrap = document.getElementById('gl-goal-tracker');
        if (wrap) loadGoals(wrap);
    };

    // ═══ 4. WILLKOMMEN-TOUR ═══
    async function checkTour() {
        try {
            const data = await API.get('/engagement/tour-status');
            if (data?.completed) return;
            setTimeout(() => _showTour(), 1500);
        } catch {}
    }

    function _showTour() {
        const steps = [
            { target: '[href="/dashboard"]', text: '👋 Willkommen! Hier ist dein Dashboard — dein Startpunkt.', pos: 'right' },
            { target: '[href="/chat"]', text: '🤖 Dein KI-Coach — stelle Fragen, lass dir bei allem helfen.', pos: 'right' },
            { target: '[href="/feed"]', text: '💬 Die Community — tausche dich mit anderen aus.', pos: 'right' },
            { target: '[href="/courses"]', text: '📚 Deine Kurse — lerne in deinem Tempo.', pos: 'right' },
        ];
        let step = 0;

        const overlay = document.createElement('div');
        overlay.id = 'gl-tour-overlay';
        overlay.innerHTML = `<div class="gl-tour-bubble" id="gl-tour-bubble"></div>`;
        document.body.appendChild(overlay);

        function showStep() {
            if (step >= steps.length) { endTour(); return; }
            const s = steps[step];
            const el = document.querySelector(s.target);
            const bubble = document.getElementById('gl-tour-bubble');
            if (!el || !bubble) { step++; showStep(); return; }

            const rect = el.getBoundingClientRect();
            bubble.style.top = rect.top + 'px';
            bubble.style.left = (rect.right + 16) + 'px';
            bubble.innerHTML = `<div class="gl-tour-text">${s.text}</div>
                <div class="flex gap-2 mt-3">
                    <button class="btn btn-ghost btn-sm" onclick="document.getElementById('gl-tour-overlay')?.remove();_endTour()">Überspringen</button>
                    <button class="btn btn-primary btn-sm" onclick="_nextTourStep()">Weiter →</button>
                </div>`;
            el.style.position = 'relative'; el.style.zIndex = '10001';
        }

        window._nextTourStep = () => { step++; showStep(); };
        window._endTour = async () => {
            document.getElementById('gl-tour-overlay')?.remove();
            await API.post('/engagement/tour-complete').catch(() => {});
        };

        function endTour() {
            overlay.remove();
            Toast.success('Tour abgeschlossen! Viel Spaß 🎉');
            API.post('/engagement/tour-complete').catch(() => {});
        }

        showStep();
    }

    // ═══ 5. QUICK-ACTIONS HEADER ═══
    function injectQuickActions() {
        const header = document.querySelector('.app-header, .top-bar, header');
        if (!header || document.getElementById('gl-quick-actions')) return;
        const logout = header.querySelector('[href*="logout"], .logout-btn, button:last-child');
        if (!logout) return;

        const qa = document.createElement('div');
        qa.id = 'gl-quick-actions';
        qa.style.cssText = 'display:flex;align-items:center;gap:8px;margin-right:12px;';
        qa.innerHTML = `
            <a href="/chat" data-link title="KI-Coach" style="font-size:20px;text-decoration:none;opacity:.7;transition:opacity .2s;">🤖</a>
            <a href="/notifications" data-link title="Benachrichtigungen" style="font-size:20px;text-decoration:none;opacity:.7;transition:opacity .2s;position:relative;">🔔<span id="gl-qa-badge" style="display:none;position:absolute;top:-4px;right:-6px;background:#EF4444;color:#fff;font-size:10px;border-radius:50%;width:16px;height:16px;text-align:center;line-height:16px;"></span></a>
            <a href="/credits" data-link title="Credits" style="font-size:20px;text-decoration:none;opacity:.7;transition:opacity .2s;">💎</a>`;
        logout.parentNode.insertBefore(qa, logout);

        // Badge updaten
        if (State.unreadCount > 0) {
            const badge = document.getElementById('gl-qa-badge');
            if (badge) { badge.textContent = State.unreadCount; badge.style.display = 'block'; }
        }
    }

    // ═══ 6. BUDDY-MATCHING — als Dashboard-Widget verfügbar ═══
    // Buddy-Daten werden über /engagement/buddies geladen und im Goal-Bereich angezeigt
    async function injectBuddyHint() {
        const goalTracker = document.getElementById('gl-goal-tracker');
        if (!goalTracker || document.getElementById('gl-buddy-hint')) return;
        try {
            const data = await API.get('/engagement/buddies');
            if (!data?.buddies?.length) return;
            const wrap = document.createElement('div');
            wrap.id = 'gl-buddy-hint';
            wrap.style.cssText = 'margin-top:16px;';
            wrap.innerHTML = `<div class="card"><div class="card-header"><h3 style="margin:0;">🤝 Lern-Buddies</h3></div>
                <div class="card-body">${data.buddies.slice(0, 3).map(b => `
                    <div class="flex items-center gap-3 mb-3">
                        <div class="avatar" style="width:36px;height:36px;font-size:14px;flex-shrink:0;">${b.avatar ? `<img src="${H.esc(b.avatar)}" style="width:100%;height:100%;object-fit:cover;border-radius:50%;">` : (b.name?.[0] || '?')}</div>
                        <div style="flex:1;min-width:0;"><div class="text-sm font-semibold truncate">${H.esc(b.name)}</div><div class="text-sm text-muted truncate">${H.esc(b.niche || '')}</div></div>
                        <span class="text-sm text-muted">${b.posts_count} Posts</span>
                    </div>
                `).join('')}<div class="text-sm text-muted" style="margin-top:8px;">💡 Tipp: Schreib im Community-Feed — dein Coach kann euch verbinden!</div></div></div>`;
            goalTracker.after(wrap);
        } catch {}
    }

    // ═══ CSS ═══
    const style = document.createElement('style');
    style.textContent = `
.gl-achievement-toast{position:fixed;top:20px;right:20px;z-index:99999;display:flex;align-items:center;gap:12px;padding:16px 24px;background:linear-gradient(135deg,#1E40AF,#7C3AED);color:#fff;border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,.3);transform:translateX(120%);transition:transform .5s cubic-bezier(.34,1.56,.64,1);max-width:340px;}
.gl-achievement-toast.gl-ach-show{transform:translateX(0);}
.gl-ach-icon{font-size:36px;flex-shrink:0;}
.gl-ach-label{font-size:11px;opacity:.8;text-transform:uppercase;letter-spacing:1px;}
.gl-ach-title{font-size:16px;font-weight:700;margin-top:2px;}
#gl-tour-overlay{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:10000;}
.gl-tour-bubble{position:fixed;background:var(--bg-primary);padding:20px;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,.2);max-width:300px;z-index:10002;transition:top .3s,left .3s;}
.gl-tour-text{font-size:15px;line-height:1.5;}
#gl-quick-actions a:hover{opacity:1!important;}
`;
    document.head.appendChild(style);

    // ═══ INIT — Dashboard-Load Listener ═══
    let lastPath = '';
    setInterval(() => {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            if (lastPath === '/dashboard') {
                setTimeout(checkAchievements, 500);
                setTimeout(injectWeeklyReport, 1200);
                setTimeout(injectGoalTracker, 1800);
                setTimeout(injectBuddyHint, 2500);
            }
        }
        // Quick-Actions immer versuchen
        injectQuickActions();
    }, 600);

    // Tour nur einmal beim allerersten Load
    setTimeout(checkTour, 3000);
})();
