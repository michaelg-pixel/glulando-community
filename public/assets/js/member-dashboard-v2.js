/**
 * glulando — Member Dashboard v2.1
 * v2.1: + Onboarding-Redirect für neue Members (prüft State.user.onboarding_completed)
 * v2.0: KI-generierter Tagesplan + Action Cards + Wochenbericht
 * Überschreibt PageDashboard aus app.js
 */

// Override PageDashboard
Router.add('/dashboard', async function PageDashboardV2(_, el) {
    Layout.setTitle('Dashboard');

    // Onboarding-Check: neue Members zum Willkommens-Agent leiten
    const role = State.user?.role;
    if (role !== 'admin' && role !== 'superadmin' && !State.user?.onboarding_completed) {
        Router.navigate('/onboarding', true);
        return;
    }

    // Skeleton laden
    el.innerHTML = `
    <div class="gl-daily-plan" id="gl-daily-plan">
        <h2>👋 Guten ${_getGreeting()}, ${H.esc(H.userName(State.user))}!</h2>
        <div class="gl-plan-sub">Dein persönlicher Tagesplan wird erstellt...</div>
        <div class="gl-plan-items">
            <div class="gl-plan-item" style="opacity:.4"><div class="gl-plan-num">⏳</div><div class="gl-plan-text">Wird geladen...</div></div>
        </div>
    </div>
    <div class="kpi-grid" id="gl-kpis">${Array(4).fill('<div class="card kpi-card skeleton" style="height:100px"></div>').join('')}</div>
    <div id="gl-weekly-report" style="margin-top:24px"></div>
    <div class="grid-2" style="margin-top:24px" id="gl-quick-section">
        <div class="card"><div class="card-header"><h3>⚡ Schnellaktionen</h3></div><div class="card-body flex flex-col gap-3">
            <a href="/chat" data-link class="btn btn-primary btn-block">${icon('chat')} KI-Coach starten</a>
            <a href="/feed" data-link class="btn btn-secondary btn-block">${icon('users')} Community Feed</a>
            <a href="/courses" data-link class="btn btn-secondary btn-block">${icon('book')} Kurse entdecken</a>
            <a href="/content" data-link class="btn btn-secondary btn-block">${icon('calendar')} Content planen</a>
        </div></div>
        <div class="card"><div class="card-header"><h3>🏆 Dein Fortschritt</h3></div><div class="card-body" id="gl-progress-area">
            <div class="skeleton" style="height:120px"></div>
        </div></div>
    </div>`;

    // KPIs laden
    const [stats, credits] = await Promise.all([
        API.get('/webapp/stats'),
        API.get('/credits/balance')
    ]);

    document.getElementById('gl-kpis').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">💎 Credits</div><div class="kpi-value">${credits?.balance ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">👥 Mitglieder</div><div class="kpi-value">${stats?.members_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">📝 Beiträge</div><div class="kpi-value">${stats?.posts_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">🔔 Ungelesen</div><div class="kpi-value">${State.unreadCount}</div></div>`;

    // Kurs-Fortschritt laden
    _loadProgress();

    // KI-Tagesplan generieren (async, non-blocking)
    _loadDailyPlan();

}, { auth: true });

async function _loadDailyPlan() {
    const planEl = document.getElementById('gl-daily-plan');
    if (!planEl) return;

    // Cached plan prüfen (gültig für 4h)
    const cacheKey = 'gl_daily_plan_' + (new Date().toISOString().slice(0, 10));
    const cached = sessionStorage.getItem(cacheKey);
    if (cached) {
        try {
            _renderDailyPlan(JSON.parse(cached));
            return;
        } catch(e) {}
    }

    try {
        const res = await API.post('/chat/message', {
            message: '[SYSTEM] Erstelle einen kurzen Tagesplan mit 3-4 konkreten Schritten für heute. Berücksichtige meinen Fortschritt und meine Nische. Antworte NUR als JSON-Array: [{"step":"Schritt","detail":"Kurzer Tipp","link":"/pfad"}]. Keine Erklärung, nur JSON.',
            agent: 'coach',
            context: { type: 'daily_plan', page: '/dashboard' }
        });

        if (res?.message) {
            const jsonMatch = res.message.match(/\[[\s\S]*\]/);
            if (jsonMatch) {
                const steps = JSON.parse(jsonMatch[0]);
                sessionStorage.setItem(cacheKey, JSON.stringify(steps));
                _renderDailyPlan(steps);
                return;
            }
        }
    } catch(e) {
        console.warn('Daily plan error:', e);
    }

    // Fallback
    _renderDailyPlan([
        { step: 'KI-Coach starten', detail: 'Lass uns deinen Tag planen', link: '/chat' },
        { step: 'Kurs weitermachen', detail: 'Bleib am Ball mit deinem Fortschritt', link: '/courses' },
        { step: 'Content erstellen', detail: 'Erstelle einen Social Media Post', link: '/content' },
    ]);
}

function _renderDailyPlan(steps) {
    const planEl = document.getElementById('gl-daily-plan');
    if (!planEl || !steps?.length) return;
    planEl.innerHTML = `
        <h2>🚀 Dein Tag, ${H.esc(H.userName(State.user))}</h2>
        <div class="gl-plan-sub">${_getGreeting()} — hier ist dein persönlicher Plan:</div>
        <div class="gl-plan-items">
            ${steps.slice(0, 4).map((s, i) => `
                <div class="gl-plan-item" ${s.link ? `onclick="Router.navigate('${s.link}')"` : ''}>
                    <div class="gl-plan-num">${i + 1}</div>
                    <div class="gl-plan-text">
                        ${H.esc(s.step)}
                        <small>${H.esc(s.detail || '')}</small>
                    </div>
                </div>
            `).join('')}
        </div>
        <button class="gl-daily-refresh" onclick="_refreshDailyPlan()">🔄 Neuen Plan generieren (1 Credit)</button>`;
}

async function _refreshDailyPlan() {
    const cacheKey = 'gl_daily_plan_' + (new Date().toISOString().slice(0, 10));
    sessionStorage.removeItem(cacheKey);
    const planEl = document.getElementById('gl-daily-plan');
    if (planEl) {
        planEl.querySelector('.gl-plan-items').innerHTML = '<div class="gl-plan-item" style="opacity:.4"><div class="gl-plan-num">⏳</div><div class="gl-plan-text">Wird neu generiert...</div></div>';
    }
    await _loadDailyPlan();
}

async function _loadProgress() {
    const area = document.getElementById('gl-progress-area');
    if (!area) return;
    try {
        const data = await API.get('/courses');
        const courses = data?.courses || [];
        if (!courses.length) {
            area.innerHTML = '<p class="text-muted text-sm">Starte deinen ersten Kurs um deinen Fortschritt zu sehen.</p>';
            return;
        }
        area.innerHTML = courses.slice(0, 3).map(c => {
            const pct = c.progress_percent || 0;
            return `<div style="margin-bottom:12px;">
                <div class="flex justify-between items-center mb-1">
                    <span class="text-sm font-semibold truncate" style="flex:1">${H.esc(c.title)}</span>
                    <span class="text-sm text-muted">${pct}%</span>
                </div>
                <div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden">
                    <div style="height:100%;width:${pct}%;background:linear-gradient(90deg,#1E40AF,#3B82F6);border-radius:3px;transition:width .5s"></div>
                </div>
            </div>`;
        }).join('');
    } catch(e) {
        area.innerHTML = '<p class="text-muted text-sm">Fortschritt konnte nicht geladen werden.</p>';
    }
}

function _getGreeting() {
    const h = new Date().getHours();
    if (h < 12) return 'Guten Morgen';
    if (h < 18) return 'Guten Nachmittag';
    return 'Guten Abend';
}
