/**
 * glulando — Member Dashboard v3.0
 * Coach-curated: Echte Daten statt KI-Tagesplan
 * Welcome Video/Text, Nächster Schritt, Coach Posts, Webinar
 * 20260319-v001
 */

Router.add('/dashboard', async function PageDashboardV3(_, el) {
    Layout.setTitle('Dashboard');

    const role = State.user?.role;
    if (role !== 'admin' && role !== 'superadmin' && !State.user?.onboarding_completed) {
        Router.navigate('/onboarding', true);
        return;
    }

    // Skeleton
    el.innerHTML = `
    <div id="gl-dash-welcome"></div>
    <div id="gl-dash-hero" class="gl-dash-hero skeleton-box"></div>
    <div class="kpi-grid" id="gl-kpis">${Array(4).fill('<div class="card kpi-card skeleton" style="height:100px"></div>').join('')}</div>
    <div class="gl-dash-grid" id="gl-dash-content">
        <div class="skeleton-box" style="height:200px;border-radius:12px"></div>
        <div class="skeleton-box" style="height:200px;border-radius:12px"></div>
    </div>`;

    // Parallel laden
    const [feed, stats, credits] = await Promise.all([
        API.get('/dashboard/feed'),
        API.get('/webapp/stats'),
        API.get('/credits/balance')
    ]);

    // 1. Welcome (einmalig)
    _renderWelcome(feed?.welcome);

    // 2. Hero: Nächster Schritt
    _renderHero(feed?.next_step, feed?.featured);

    // 3. KPIs
    document.getElementById('gl-kpis').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">💎 Credits</div><div class="kpi-value">${credits?.balance ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">👥 Mitglieder</div><div class="kpi-value">${stats?.members_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">📝 Beiträge</div><div class="kpi-value">${stats?.posts_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">🔔 Ungelesen</div><div class="kpi-value">${State.unreadCount}</div></div>`;

    // 4. Content Grid: Posts + Webinar + Quick Actions
    _renderContent(feed?.posts, feed?.webinar);

}, { auth: true });

/* ── Welcome (Video/Text, einmalig) ─────────────────── */

function _renderWelcome(data) {
    const wrap = document.getElementById('gl-dash-welcome');
    if (!wrap || !data) return;

    const hasVideo = !!data.video_url;
    wrap.innerHTML = `
    <div class="gl-dash-welcome-card">
        <button class="gl-welcome-close" onclick="_dismissWelcome()" title="Schließen">✕</button>
        <div class="gl-welcome-inner">
            ${hasVideo ? `
                <div class="gl-welcome-video">
                    <video src="${H.esc(data.video_url)}" controls playsinline
                           poster="${data.logo_url ? H.esc(data.logo_url) : ''}"
                           style="width:100%;border-radius:10px;max-height:280px"></video>
                </div>` : ''}
            <div class="gl-welcome-text">
                <h2>Willkommen${data.coach_name ? ' bei ' + H.esc(data.coach_name) : ''}! 👋</h2>
                ${data.text ? `<p>${H.esc(data.text)}</p>` : ''}
            </div>
        </div>
    </div>`;
}

async function _dismissWelcome() {
    const wrap = document.getElementById('gl-dash-welcome');
    if (wrap) {
        wrap.querySelector('.gl-dash-welcome-card').style.opacity = '0';
        setTimeout(() => wrap.innerHTML = '', 300);
    }
    await API.post('/dashboard/welcome-seen');
}

/* ── Hero: Nächster Schritt ──────────────────────────── */

function _renderHero(step, featured) {
    const el = document.getElementById('gl-dash-hero');
    if (!el) return;
    el.classList.remove('skeleton-box');

    const greeting = _getGreeting();
    const name = H.esc(H.userName(State.user));

    // Featured Content vom Coach hat Priorität
    if (featured && featured.type) {
        el.innerHTML = `
        <div class="gl-dash-hero-card">
            <div class="gl-hero-greeting">${greeting}, ${name}!</div>
            <div class="gl-hero-featured">
                ${featured.image_url ? `<img src="${H.esc(featured.image_url)}" class="gl-hero-img">` : ''}
                <div>
                    <div class="gl-hero-label">📌 Empfohlen</div>
                    <h3>${H.esc(featured.title || '')}</h3>
                    <p>${H.esc(featured.description || '')}</p>
                    ${featured.link ? `<a href="${H.esc(featured.link)}" data-link class="btn btn-sm btn-primary" style="margin-top:8px">Ansehen →</a>` : ''}
                </div>
            </div>
        </div>`;
        return;
    }

    if (!step) {
        el.innerHTML = `
        <div class="gl-dash-hero-card">
            <div class="gl-hero-greeting">${greeting}, ${name}! 🚀</div>
            <p class="gl-hero-sub">Schau dich um — entdecke Kurse, Spaces und mehr.</p>
            <div class="gl-hero-actions">
                <a href="/courses" data-link class="btn btn-sm btn-primary">Kurse entdecken</a>
                <a href="/spaces" data-link class="btn btn-sm btn-secondary">Spaces</a>
            </div>
        </div>`;
        return;
    }

    if (step.type === 'continue_course') {
        const pct = Math.round(step.progress_pct || 0);
        el.innerHTML = `
        <div class="gl-dash-hero-card gl-hero-clickable" onclick="Router.navigate('/courses/${step.course_id}')">
            <div class="gl-hero-greeting">${greeting}, ${name}!</div>
            <div class="gl-hero-course">
                ${step.thumbnail_url ? `<img src="${H.esc(step.thumbnail_url)}" class="gl-hero-img">` : ''}
                <div>
                    <div class="gl-hero-label">▶️ Weitermachen</div>
                    <h3>${H.esc(step.course_title)}</h3>
                    ${step.next_video ? `<p class="gl-hero-sub">Nächste Lektion: ${H.esc(step.next_video.title)}</p>` : ''}
                    <div class="gl-hero-progress">
                        <div class="gl-hero-progress-bar"><div class="gl-hero-progress-fill" style="width:${pct}%"></div></div>
                        <span>${pct}%</span>
                    </div>
                </div>
            </div>
        </div>`;
    } else {
        el.innerHTML = `
        <div class="gl-dash-hero-card gl-hero-clickable" onclick="Router.navigate('/courses/${step.course_id}')">
            <div class="gl-hero-greeting">${greeting}, ${name}! 🚀</div>
            <div class="gl-hero-course">
                ${step.thumbnail_url ? `<img src="${H.esc(step.thumbnail_url)}" class="gl-hero-img">` : ''}
                <div>
                    <div class="gl-hero-label">🎓 Starte deinen ersten Kurs</div>
                    <h3>${H.esc(step.course_title)}</h3>
                    ${step.description ? `<p class="gl-hero-sub">${H.esc(step.description)}</p>` : ''}
                </div>
            </div>
        </div>`;
    }
}

/* ── Content Grid: Posts + Webinar ───────────────────── */

function _renderContent(posts, webinar) {
    const el = document.getElementById('gl-dash-content');
    if (!el) return;

    let html = '';

    // Coach Posts
    if (posts && posts.length) {
        html += `<div class="card gl-dash-section">
            <div class="card-header"><h3>💬 Neueste vom Coach</h3></div>
            <div class="card-body gl-dash-posts">
                ${posts.map(p => `
                <div class="gl-dash-post" onclick="Router.navigate('/posts/${p.id}')">
                    <div class="gl-dash-post-head">
                        ${p.author_avatar ? `<img src="${H.esc(p.author_avatar)}" class="gl-dash-avatar">` : '<div class="gl-dash-avatar-placeholder">👤</div>'}
                        <div>
                            <strong>${H.esc(p.author_name)}</strong>
                            ${p.space_name ? `<span class="gl-dash-space">${p.space_icon || '💬'} ${H.esc(p.space_name)}</span>` : ''}
                        </div>
                        <span class="gl-dash-time">${H.timeAgo(p.created_at)}</span>
                    </div>
                    <p>${H.esc(p.content)}</p>
                    <div class="gl-dash-post-meta">
                        <span>❤️ ${p.likes_count}</span>
                        <span>💬 ${p.comments_count}</span>
                    </div>
                </div>`).join('')}
            </div>
            <a href="/spaces" data-link class="gl-dash-link">Alle Spaces ansehen →</a>
        </div>`;
    }

    // Webinar
    if (webinar) {
        const dt = new Date(webinar.scheduled_at);
        const dateStr = dt.toLocaleDateString('de-DE', { day: '2-digit', month: 'long', hour: '2-digit', minute: '2-digit' });
        html += `<div class="card gl-dash-section gl-dash-webinar" onclick="Router.navigate('/webinars/${webinar.id}')">
            <div class="card-header"><h3>📅 Nächstes Event</h3></div>
            <div class="card-body">
                ${webinar.thumbnail_url ? `<img src="${H.esc(webinar.thumbnail_url)}" class="gl-dash-webinar-img">` : ''}
                <h4>${H.esc(webinar.title)}</h4>
                <p class="gl-dash-webinar-date">${dateStr}</p>
                ${webinar.description ? `<p class="text-sm text-muted">${H.esc(webinar.description)}</p>` : ''}
            </div>
        </div>`;
    }

    // Quick Actions (immer)
    html += `<div class="card gl-dash-section">
        <div class="card-header"><h3>⚡ Schnellaktionen</h3></div>
        <div class="card-body gl-dash-quick">
            <a href="/chat" data-link class="gl-dash-quick-btn">${icon('chat')} KI-Coach</a>
            <a href="/spaces" data-link class="gl-dash-quick-btn">${icon('users')} Spaces</a>
            <a href="/courses" data-link class="gl-dash-quick-btn">${icon('book')} Kurse</a>
            <a href="/content" data-link class="gl-dash-quick-btn">${icon('calendar')} Content</a>
        </div>
    </div>`;

    // Fallback wenn keine Posts & kein Webinar
    if (!posts?.length && !webinar) {
        html = `<div class="card gl-dash-section" style="grid-column:1/-1;text-align:center;padding:40px">
            <p class="text-muted">Dein Coach bereitet gerade Inhalte vor. Schau bald wieder vorbei!</p>
            <div style="margin-top:16px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
                <a href="/chat" data-link class="btn btn-primary">${icon('chat')} KI-Coach starten</a>
                <a href="/courses" data-link class="btn btn-secondary">${icon('book')} Kurse entdecken</a>
            </div>
        </div>` + html;
    }

    el.innerHTML = html;
}

/* ── Helpers ──────────────────────────────────────────── */

function _getGreeting() {
    const h = new Date().getHours();
    if (h < 12) return 'Guten Morgen';
    if (h < 18) return 'Guten Nachmittag';
    return 'Guten Abend';
}
