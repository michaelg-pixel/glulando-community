/**
 * glulando — Member Dashboard v3.1
 * Coach-curated: Gradient Hero, echte Daten, schöner Default
 * 20260319-v002
 */

Router.add('/dashboard', async function PageDashboardV3(_, el) {
    Layout.setTitle('Dashboard');

    const role = State.user?.role;
    if (role !== 'admin' && role !== 'superadmin' && !State.user?.onboarding_completed) {
        Router.navigate('/onboarding', true);
        return;
    }

    el.innerHTML = `
    <div id="gl-dash-welcome"></div>
    <div id="gl-dash-hero" class="gl-dash-hero skeleton-box" style="min-height:100px"></div>
    <div class="kpi-grid" id="gl-kpis">${Array(4).fill('<div class="card kpi-card skeleton" style="height:100px"></div>').join('')}</div>
    <div id="gl-dash-content"></div>`;

    const [feed, stats, credits] = await Promise.all([
        API.get('/dashboard/feed').catch(() => null),
        API.get('/webapp/stats').catch(() => null),
        API.get('/credits/balance').catch(() => null)
    ]);

    _renderWelcome(feed?.welcome);
    _renderHero(feed?.next_step, feed?.featured);

    document.getElementById('gl-kpis').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">💎 Credits</div><div class="kpi-value">${credits?.balance ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">👥 Mitglieder</div><div class="kpi-value">${stats?.members_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">📝 Beiträge</div><div class="kpi-value">${stats?.posts_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">🔔 Ungelesen</div><div class="kpi-value">${State.unreadCount ?? 0}</div></div>`;

    _renderContent(feed?.posts, feed?.webinar);

}, { auth: true });

/* ── Welcome ─────────────────────────────────────────── */

function _renderWelcome(data) {
    const wrap = document.getElementById('gl-dash-welcome');
    if (!wrap || !data) return;
    wrap.innerHTML = `
    <div class="gl-dash-welcome-card">
        <button class="gl-welcome-close" onclick="_dismissWelcome()" title="Schließen">✕</button>
        <div class="gl-welcome-inner">
            ${data.video_url ? `<div class="gl-welcome-video">
                <video src="${H.esc(data.video_url)}" controls playsinline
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
    if (wrap) { wrap.style.opacity = '0'; setTimeout(() => wrap.innerHTML = '', 300); }
    await API.post('/dashboard/welcome-seen');
}

/* ── Hero ─────────────────────────────────────────────── */

function _renderHero(step, featured) {
    const el = document.getElementById('gl-dash-hero');
    if (!el) return;
    el.classList.remove('skeleton-box');
    el.style.minHeight = '';

    const g = _getGreeting();
    const n = H.esc(H.userName(State.user));

    if (featured && featured.type) {
        el.innerHTML = `<div class="gl-hero-gradient">
            <div class="gl-hero-top"><h2>${g}, ${n}!</h2></div>
            <div class="gl-hero-body">
                ${featured.image_url ? `<img src="${H.esc(featured.image_url)}" class="gl-hero-thumb">` : ''}
                <div class="gl-hero-info">
                    <span class="gl-hero-badge">📌 Empfohlen</span>
                    <h3>${H.esc(featured.title || '')}</h3>
                    <p>${H.esc(featured.description || '')}</p>
                    ${featured.link ? `<a href="${H.esc(featured.link)}" data-link class="gl-hero-btn">Ansehen →</a>` : ''}
                </div>
            </div>
        </div>`;
        return;
    }

    if (step && step.type === 'continue_course') {
        const pct = Math.round(step.progress_pct || 0);
        el.innerHTML = `<div class="gl-hero-gradient gl-hero-click" onclick="Router.navigate('/courses/${step.course_id}')">
            <div class="gl-hero-top"><h2>${g}, ${n}!</h2></div>
            <div class="gl-hero-body">
                ${step.thumbnail_url ? `<img src="${H.esc(step.thumbnail_url)}" class="gl-hero-thumb">` : ''}
                <div class="gl-hero-info">
                    <span class="gl-hero-badge">▶️ Weitermachen</span>
                    <h3>${H.esc(step.course_title)}</h3>
                    ${step.next_video ? `<p>Nächste Lektion: ${H.esc(step.next_video.title)}</p>` : ''}
                    <div class="gl-hero-prog"><div class="gl-hero-prog-bar"><div class="gl-hero-prog-fill" style="width:${pct}%"></div></div><span>${pct}%</span></div>
                </div>
            </div>
        </div>`;
    } else if (step && step.type === 'start_course') {
        el.innerHTML = `<div class="gl-hero-gradient gl-hero-click" onclick="Router.navigate('/courses/${step.course_id}')">
            <div class="gl-hero-top"><h2>${g}, ${n}! 🚀</h2></div>
            <div class="gl-hero-body">
                ${step.thumbnail_url ? `<img src="${H.esc(step.thumbnail_url)}" class="gl-hero-thumb">` : ''}
                <div class="gl-hero-info">
                    <span class="gl-hero-badge">🎓 Dein erster Kurs</span>
                    <h3>${H.esc(step.course_title)}</h3>
                    ${step.description ? `<p>${H.esc(step.description)}</p>` : ''}
                    <span class="gl-hero-btn">Jetzt starten →</span>
                </div>
            </div>
        </div>`;
    } else {
        el.innerHTML = `<div class="gl-hero-gradient">
            <div class="gl-hero-top"><h2>${g}, ${n}! 🚀</h2></div>
            <p style="opacity:.8;font-size:14px;margin:0;">Willkommen — entdecke Kurse, Spaces und vieles mehr.</p>
            <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap;">
                <a href="/courses" data-link class="gl-hero-btn">Kurse entdecken</a>
                <a href="/spaces" data-link class="gl-hero-btn" style="background:rgba(255,255,255,.15);">Spaces besuchen</a>
            </div>
        </div>`;
    }
}

/* ── Content ─────────────────────────────────────────── */

function _renderContent(posts, webinar) {
    const el = document.getElementById('gl-dash-content');
    if (!el) return;

    const hasPosts = posts && posts.length > 0;
    const hasWebinar = !!webinar;
    let html = '';

    if (hasPosts || hasWebinar) {
        html += '<div class="gl-dash-grid">';

        if (hasPosts) {
            html += `<div class="card gl-dash-section">
                <div class="card-header"><h3>💬 Neueste vom Coach</h3></div>
                <div class="card-body gl-dash-posts">
                    ${posts.slice(0, 3).map(p => `
                    <div class="gl-dash-post" onclick="Router.navigate('/posts/${p.id}')">
                        <div class="gl-dash-post-head">
                            ${p.author_avatar ? `<img src="${H.esc(p.author_avatar)}" class="gl-dash-avatar">` : '<div class="gl-dash-avatar-placeholder">👤</div>'}
                            <div><strong>${H.esc(p.author_name)}</strong>
                            ${p.space_name ? `<span class="gl-dash-space">${p.space_icon || '💬'} ${H.esc(p.space_name)}</span>` : ''}</div>
                            <span class="gl-dash-time">${H.timeAgo ? H.timeAgo(p.created_at) : ''}</span>
                        </div>
                        <p>${H.esc(p.content)}</p>
                        <div class="gl-dash-post-meta"><span>❤️ ${p.likes_count}</span><span>💬 ${p.comments_count}</span></div>
                    </div>`).join('')}
                </div>
                <a href="/spaces" data-link class="gl-dash-link">Alle Spaces ansehen →</a>
            </div>`;
        }

        if (hasWebinar) {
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

        html += '</div>';
    }

    // Quick Actions — immer sichtbar, volle Breite
    html += `<div class="gl-dash-actions" style="margin-top:20px;">
        <h3 style="font-size:15px;font-weight:600;margin:0 0 12px;color:var(--text,#1e293b);">⚡ Schnellaktionen</h3>
        <div class="gl-dash-action-grid">
            <a href="/chat" data-link class="gl-dash-action-card">
                <div class="gl-dash-action-icon" style="background:var(--primary-50,rgba(30,64,175,.08));">💬</div>
                <div><strong>KI-Coach</strong><span>Lass dir helfen</span></div>
            </a>
            <a href="/spaces" data-link class="gl-dash-action-card">
                <div class="gl-dash-action-icon" style="background:rgba(99,102,241,.08);">👥</div>
                <div><strong>Spaces</strong><span>Community besuchen</span></div>
            </a>
            <a href="/courses" data-link class="gl-dash-action-card">
                <div class="gl-dash-action-icon" style="background:rgba(16,185,129,.08);">📚</div>
                <div><strong>Kurse</strong><span>Weiterlernen</span></div>
            </a>
            <a href="/chat" data-link class="gl-dash-action-card">
                <div class="gl-dash-action-icon" style="background:rgba(245,158,11,.08);">🎯</div>
                <div><strong>Frag die KI</strong><span>Dein nächster Schritt</span></div>
            </a>
        </div>
    </div>`;

    el.innerHTML = html;
}

function _getGreeting() {
    const h = new Date().getHours();
    if (h < 12) return 'Guten Morgen';
    if (h < 18) return 'Guten Nachmittag';
    return 'Guten Abend';
}
