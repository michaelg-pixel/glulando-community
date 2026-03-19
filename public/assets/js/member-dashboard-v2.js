/**
 * glulando — Member Dashboard v3.2
 * Coach-curated: Nur member-relevante Infos
 * - Keine Admin-Metriken (Mitglieder, Beiträge)
 * - Kurs nur wenn Member bereits angefangen hat
 * - Hero = reine Begrüßung oder Featured Content vom Coach
 * 20260319-v003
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
    <div id="gl-dash-content"></div>`;

    const [feed, credits] = await Promise.all([
        API.get('/dashboard/feed').catch(() => null),
        API.get('/credits/balance').catch(() => null)
    ]);

    _renderWelcome(feed?.welcome);
    _renderHero(feed?.next_step, feed?.featured);
    _renderContent(feed?.posts, feed?.webinar, credits?.balance ?? 0);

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

    // 1. Featured Content vom Coach — höchste Prio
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

    // 2. Nur Kurs zeigen wenn Member BEREITS angefangen hat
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
        return;
    }

    // 3. Default: Saubere Begrüßung — kein Kurs erzwingen
    el.innerHTML = `<div class="gl-hero-gradient">
        <div class="gl-hero-top"><h2>${g}, ${n}! 👋</h2></div>
        <p style="opacity:.8;font-size:15px;margin:0;">Schön, dass du da bist. Was möchtest du heute machen?</p>
    </div>`;
}

/* ── Content ─────────────────────────────────────────── */

function _renderContent(posts, webinar, creditBalance) {
    const el = document.getElementById('gl-dash-content');
    if (!el) return;

    const hasPosts = posts && posts.length > 0;
    const hasWebinar = !!webinar;
    let html = '';

    // Action Cards — immer oben, prominent
    html += `<div class="gl-dash-action-grid" style="margin-top:20px;">
        <a href="/chat" data-link class="gl-dash-action-card">
            <div class="gl-dash-action-icon" style="background:var(--primary-50,rgba(30,64,175,.08));">💬</div>
            <div><strong>KI-Coach</strong><span>Lass dir helfen</span></div>
        </a>
        <a href="/spaces" data-link class="gl-dash-action-card">
            <div class="gl-dash-action-icon" style="background:rgba(99,102,241,.08);">👥</div>
            <div><strong>Spaces</strong><span>Community</span></div>
        </a>
        <a href="/courses" data-link class="gl-dash-action-card">
            <div class="gl-dash-action-icon" style="background:rgba(16,185,129,.08);">📚</div>
            <div><strong>Kurse</strong><span>Weiterlernen</span></div>
        </a>
        <a href="/credits" data-link class="gl-dash-action-card">
            <div class="gl-dash-action-icon" style="background:rgba(245,158,11,.08);">💎</div>
            <div><strong>${creditBalance} Credits</strong><span>Guthaben</span></div>
        </a>
    </div>`;

    // Content Grid (Posts + Webinar) — nur wenn vorhanden
    if (hasPosts || hasWebinar) {
        html += '<div class="gl-dash-grid" style="margin-top:20px;">';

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
                <a href="/spaces" data-link class="gl-dash-link">Alle Spaces →</a>
            </div>`;
        }

        if (hasWebinar) {
            const dt = new Date(webinar.scheduled_at);
            const dateStr = dt.toLocaleDateString('de-DE', { day:'2-digit', month:'long', hour:'2-digit', minute:'2-digit' });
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

    el.innerHTML = html;
}

function _getGreeting() {
    const h = new Date().getHours();
    if (h < 12) return 'Guten Morgen';
    if (h < 18) return 'Guten Nachmittag';
    return 'Guten Abend';
}
