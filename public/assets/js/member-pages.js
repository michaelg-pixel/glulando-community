/**
 * glulando SPA — Member Extended Pages
 * 06.03.2026: Kurs + Webinar → Immersive Video UX (IMMERSIVE_VIDEO_UX.md)
 * 02.03.2026: + Quiz-Integration in Kurs-Detail
 */

// ═══════════════════════════════════════════════════
// #23 WEBINAR-RAUM (/webinars/:id) — Immersive UX
// ═══════════════════════════════════════════════════
async function PageWebinarRoom({ id }, el) {
    Layout.setTitle('Webinar');
    Layout.hideShell(); // Kein Standard-Layout — voller Fokus

    const data = await API.get(`/webinars/${id}`);
    if (!data?.webinar) {
        el.innerHTML = '<div class="empty-state"><div class="icon">🎥</div><h3>Webinar nicht gefunden</h3><a href="/webinars" data-link class="btn btn-secondary mt-4">Zurück zu Webinaren</a></div>';
        Layout.showShell();
        return;
    }

    const w = data.webinar;

    el.innerHTML = `
    <div class="gl-webinar-layout" id="gl-webinar-player" data-webinar-id="${w.id}">

      <header class="gl-webinar-header">
        <span class="gl-live-badge">● LIVE</span>
        <span class="gl-viewer-count">👁 <span id="glViewerNum">${(w.viewer_count || 0).toLocaleString('de-DE')}</span></span>
        <span style="margin-left:auto;font-size:13px;opacity:.65;">${H.esc(w.title)}</span>
      </header>

      <div class="gl-webinar-body">
        <div class="gl-webinar-video-col">

          <div class="gl-video-wrap">
            <video id="glWebinarVideo" playsinline ${w.video_url ? '' : ''}
              ${w.video_url ? `src="${H.esc(w.video_url)}"` : ''}
              style="width:100%;max-height:44vh;display:block;object-fit:cover;">
            </video>
            ${!w.video_url ? `<div style="width:100%;height:240px;background:#111;display:flex;align-items:center;justify-content:center;color:#888;font-size:14px;">🎬 Video wird geladen…</div>` : ''}
          </div>

          <div class="gl-subtitle-bar" id="glWebinarSubtitle"></div>

          <div class="gl-agent-box">
            <div class="gl-messages" id="glWebinarMessages">
              <div class="gl-msg gl-msg-agent">
                Ich begleite dich durch das Webinar. Den Preis erfährst du, wenn Lars ihn vorstellt — bis dahin steh ich für alle inhaltlichen Fragen bereit. 😊
              </div>
            </div>
            <div class="gl-input-row">
              <button class="gl-mic-btn" title="Spracheingabe">🎤</button>
              <input id="glWebinarInput" placeholder="Frag zum Webinar-Thema…" />
              <button class="gl-send-btn" id="glWebinarSend">Senden</button>
            </div>
          </div>
        </div>

        <aside class="gl-viewers-sidebar">
          <div class="viewers-title">👥 Live</div>
          <div class="viewers-list" id="glViewersList"></div>
        </aside>
      </div>

      <div class="gl-cta-zone" id="glCtaZone">
        <a class="gl-cta-btn" id="glCtaBtn" href="#" target="_blank">Jetzt sichern</a>
        <div class="gl-countdown-wrap">
          <span class="gl-countdown-label">⏱ Angebot läuft ab in</span>
          <span class="gl-countdown-timer" id="glCountdown">--:--:--</span>
        </div>
        <div class="gl-seats" id="glSeats" style="display:none">
          <div>
            <div style="font-size:11px;color:rgba(255,255,255,.55);margin-bottom:3px;">🔥 Verfügbare Plätze</div>
            <div style="display:flex;align-items:center;gap:6px;">
              <div class="seat-bar-wrap"><div class="seat-bar" id="glSeatBar" style="width:100%"></div></div>
              <span class="seat-number" id="glSeatNum">--</span>
            </div>
          </div>
        </div>
        <div class="gl-scarcity" id="glScarcity"></div>
      </div>

      <div class="gl-expired-overlay" id="glExpiredOverlay">
        <div style="font-size:48px">⏰</div>
        <h2>Dieses Angebot ist abgelaufen.</h2>
        <p>Du erhältst in Kürze eine Nachricht vom Admin.</p>
      </div>

    </div>`;
}

// ═══════════════════════════════════════════════════
// #24 VSL-VIEWER (/vsl/:id)
// ═══════════════════════════════════════════════════
async function PageVslViewer({ id }, el) {
    Layout.setTitle('');
    el.innerHTML = '<div id="vsl-area"><div class="skeleton" style="height:500px"></div></div>';

    const data = await API.get(`/vsls/${id}`);
    const area = document.getElementById('vsl-area');

    if (!data || !data.vsl) {
        area.innerHTML = '<div class="empty-state"><div class="icon">🎬</div><h3>VSL nicht gefunden</h3></div>';
        return;
    }

    const v = data.vsl;
    const bg = v.background_color || '#000000';
    const fg = v.text_color || '#FFFFFF';

    area.innerHTML = `
    <div id="vsl-container" style="background:${bg};min-height:80vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:40px 20px;border-radius:12px;">
        ${v.headline ? `<h1 style="color:${fg};font-size:32px;font-weight:800;text-align:center;max-width:800px;margin-bottom:8px;">${H.esc(v.headline)}</h1>` : ''}
        ${v.subheadline ? `<p style="color:${fg};opacity:0.8;font-size:18px;text-align:center;max-width:600px;margin-bottom:32px;">${H.esc(v.subheadline)}</p>` : ''}
        <div style="width:100%;max-width:800px;margin-bottom:24px;">
            ${v.video_url ? `<video id="vsl-video" style="width:100%;border-radius:8px;" controls autoplay><source src="${H.esc(v.video_url)}" type="video/mp4"></video>` : `<div style="width:100%;height:400px;background:#111;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;">🎬 Video wird geladen...</div>`}
        </div>
        <div id="vsl-cta" class="hidden" style="text-align:center;margin-top:16px;">
            <a href="${H.esc(v.cta_url || '#')}" target="_blank" class="btn btn-lg" style="background:${fg};color:${bg};font-size:18px;padding:16px 48px;font-weight:700;">${H.esc(v.cta_text || 'Jetzt starten')}</a>
        </div>
        ${v.countdown_enabled ? `<div id="vsl-countdown" class="hidden" style="color:${fg};font-size:24px;font-weight:700;margin-top:16px;"></div>` : ''}
    </div>`;

    const ctaDelay = (v.cta_delay_seconds || v.cta_timestamp || 0) * 1000;
    if (ctaDelay > 0) {
        setTimeout(() => document.getElementById('vsl-cta')?.classList.remove('hidden'), ctaDelay);
    } else {
        document.getElementById('vsl-cta')?.classList.remove('hidden');
    }
}

// ═══════════════════════════════════════════════════
// #25 KURS-DETAIL (/courses/:id) — Immersive Video UX
// ═══════════════════════════════════════════════════
async function PageCourseDetail({ id }, el) {
    Layout.setTitle('Kurs');
    Layout.hideShell(); // Voller Fokus — kein Standard-Padding

    const data = await API.get(`/courses/${id}`);
    if (!data?.course) {
        el.innerHTML = '<div class="empty-state"><div class="icon">📚</div><h3>Kurs nicht gefunden</h3><a href="/courses" data-link class="btn btn-secondary mt-4">Zurück zu Kursen</a></div>';
        Layout.showShell();
        return;
    }

    const c = data.course;
    const videos = c.videos || [];
    const firstVideo = videos[0] || null;
    const completedCount = videos.filter(v => v.completed).length;
    const progressPct = videos.length ? Math.round(completedCount / videos.length * 100) : 0;

    // Sidebar-Einträge: Nur Kursname + aktives Video — kein Modul-Tree
    const sidebarItems = videos.map((v, i) => `
        <div class="gl-sidebar-item ${i === 0 ? 'active' : ''}" data-idx="${i}"
             data-url="${H.esc(v.video_url || v.url || '')}"
             data-id="${v.id || ''}"
             data-title="${H.esc(v.title || 'Video ' + (i + 1))}">
            ${i === 0 ? '<span class="dot"></span>' : ''}
            <span>${H.esc(v.title || 'Video ' + (i + 1))}</span>
            ${v.completed ? '<span style="margin-left:auto;font-size:10px;color:var(--green,#22c55e)">✓</span>' : ''}
        </div>
    `).join('') || '<div style="padding:12px 16px;font-size:12px;opacity:.5">Keine Videos</div>';

    el.innerHTML = `
    <div class="gl-player-layout" id="gl-course-player"
         data-course-id="${c.id}"
         data-video-id="${firstVideo?.id || ''}"
         data-video-url="${H.esc(firstVideo?.video_url || firstVideo?.url || '')}"
         data-title="${H.esc(firstVideo?.title || '')}">

      <aside class="gl-player-sidebar">
        <div class="sidebar-logo">
          <a href="/courses" data-link style="font-size:11px;opacity:.5;display:block;margin-bottom:4px;">← Kurse</a>
          ${H.esc(c.title)}
        </div>
        <div style="padding:8px 16px 4px;font-size:10px;opacity:.4;text-transform:uppercase;letter-spacing:.8px;">Lektionen</div>
        ${sidebarItems}
        <div style="padding:12px 16px;margin-top:auto;border-top:1px solid var(--border,rgba(255,255,255,.08));">
          <div style="font-size:11px;opacity:.5;margin-bottom:4px;">Fortschritt</div>
          <div style="background:rgba(255,255,255,.08);height:4px;border-radius:2px;overflow:hidden;">
            <div style="background:var(--accent,#e85d44);height:100%;width:${progressPct}%;border-radius:2px;transition:width .3s;"></div>
          </div>
          <div style="font-size:11px;opacity:.4;margin-top:4px;">${completedCount} / ${videos.length} abgeschlossen</div>
        </div>
      </aside>

      <main class="gl-player-main">
        <div class="gl-video-wrap">
          ${firstVideo?.video_url ? `<video id="glVideoPlayer" playsinline src="${H.esc(firstVideo.video_url)}"></video>` : `<div style="width:100%;min-height:200px;background:#111;display:flex;align-items:center;justify-content:center;color:#666;font-size:14px;">📺 Kein Video verfügbar</div>`}
          <div class="gl-video-topbar">
            <span id="glLessonTitle">${H.esc(firstVideo?.title || '')}</span>
            <button class="gl-next-btn" id="glNextBtn">Weiter ›</button>
          </div>
        </div>

        <div class="gl-subtitle-bar" id="glSubtitle"></div>

        <div class="gl-agent-box">
          <div class="gl-messages" id="glMessages">
            <div class="gl-msg gl-msg-agent">
              Starte das Video — ich kenne den gesamten Kursinhalt und beantworte deine Fragen! 🎯
            </div>
          </div>
          <div class="gl-input-row">
            <button class="gl-mic-btn" id="glMicBtn" title="Spracheingabe">🎤</button>
            <input id="glAgentInput" placeholder="Frag zum Video…" />
            <button class="gl-send-btn" id="glSendBtn">Senden</button>
          </div>
        </div>
      </main>
    </div>`;

    // Sidebar-Klick: Video wechseln + Player-Kontext updaten
    el.querySelectorAll('.gl-sidebar-item').forEach(item => {
        item.addEventListener('click', () => {
            el.querySelectorAll('.gl-sidebar-item').forEach(s => {
                s.classList.remove('active');
                s.innerHTML = s.innerHTML.replace('<span class="dot"></span>', '');
            });
            item.classList.add('active');
            if (!item.querySelector('.dot')) {
                item.insertAdjacentHTML('afterbegin', '<span class="dot"></span>');
            }

            const url   = item.dataset.url;
            const vId   = item.dataset.id;
            const title = item.dataset.title;
            const videoEl = document.getElementById('glVideoPlayer');
            const titleEl = document.getElementById('glLessonTitle');
            const root    = document.getElementById('gl-course-player');

            if (videoEl && url) { videoEl.src = url; videoEl.load(); }
            if (titleEl) titleEl.textContent = title;
            if (root) {
                root.dataset.videoId  = vId;
                root.dataset.videoUrl = url;
                root.dataset.title    = title;
            }
            // Player-Kontext für Agent aktualisieren
            if (window.__GL_AGENT_CONTEXT__) {
                window.__GL_AGENT_CONTEXT__.lessonId    = parseInt(vId) || 0;
                window.__GL_AGENT_CONTEXT__.lessonTitle = title;
            }
        });
    });

    // Weiter-Button
    document.getElementById('glNextBtn')?.addEventListener('click', () => {
        const active = el.querySelector('.gl-sidebar-item.active');
        const next   = active?.nextElementSibling;
        if (next?.classList.contains('gl-sidebar-item')) next.click();
    });
}

// ═══════════════════════════════════════════════════
// #26 ONBOARDING-FLOW (/onboarding)
// ═══════════════════════════════════════════════════
async function PageOnboarding(_, el) {
    Layout.setTitle('Willkommen!');
    const status = await API.get('/onboarding/status');
    if (status?.completed) { Router.navigate('/dashboard', true); return; }

    el.innerHTML = `
    <div style="max-width:600px;margin:0 auto;padding:40px 20px;">
        <div style="text-align:center;margin-bottom:32px;">
            <div style="font-size:48px;margin-bottom:16px;">🚀</div>
            <h1 style="font-size:28px;font-weight:800;">Willkommen bei glulando!</h1>
            <p class="text-muted">Lass uns in 3 kurzen Schritten dein Business einrichten.</p>
        </div>
        <div id="onboarding-steps">
            <div class="card" id="step-1">
                <div class="card-body" style="padding:24px;">
                    <div class="flex items-center gap-3 mb-4">
                        <span style="background:var(--primary);color:#fff;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;">1</span>
                        <h3 style="margin:0;">Was ist dein Business?</h3>
                    </div>
                    <textarea class="form-textarea" id="ob-business" rows="3" placeholder="Beschreibe kurz dein Online-Business oder deine Idee..."></textarea>
                    <button class="btn btn-primary btn-block mt-4" id="ob-next-1">Weiter →</button>
                </div>
            </div>
            <div class="card hidden" id="step-2">
                <div class="card-body" style="padding:24px;">
                    <div class="flex items-center gap-3 mb-4">
                        <span style="background:var(--primary);color:#fff;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;">2</span>
                        <h3 style="margin:0;">Wo stehst du gerade?</h3>
                    </div>
                    <div class="flex flex-col gap-3">
                        <button class="btn btn-secondary btn-block ob-level" data-level="beginner" style="text-align:left;padding:16px;">🌱 Anfänger — Ich starte gerade</button>
                        <button class="btn btn-secondary btn-block ob-level" data-level="intermediate" style="text-align:left;padding:16px;">📈 Fortgeschritten — Erste Umsätze vorhanden</button>
                        <button class="btn btn-secondary btn-block ob-level" data-level="advanced" style="text-align:left;padding:16px;">🚀 Profi — Skalierung ist das Ziel</button>
                    </div>
                </div>
            </div>
            <div class="card hidden" id="step-3">
                <div class="card-body" style="padding:24px;">
                    <div class="flex items-center gap-3 mb-4">
                        <span style="background:var(--primary);color:#fff;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;">3</span>
                        <h3 style="margin:0;">Dein Quick-Win</h3>
                    </div>
                    <p class="text-muted mb-4">Wähle deinen ersten Erfolg — wir starten direkt!</p>
                    <div class="flex flex-col gap-3">
                        <button class="btn btn-secondary btn-block ob-qw" data-qw="content" style="text-align:left;padding:16px;">📝 Content-Plan erstellen</button>
                        <button class="btn btn-secondary btn-block ob-qw" data-qw="funnel" style="text-align:left;padding:16px;">🎯 Ersten Funnel planen</button>
                        <button class="btn btn-secondary btn-block ob-qw" data-qw="audience" style="text-align:left;padding:16px;">👥 Zielgruppe definieren</button>
                        <button class="btn btn-secondary btn-block ob-qw" data-qw="offer" style="text-align:left;padding:16px;">💰 Angebot strukturieren</button>
                    </div>
                </div>
            </div>
        </div>
        <div id="onboarding-progress" style="display:flex;justify-content:center;gap:8px;margin-top:24px;">
            <div class="ob-dot" style="width:12px;height:12px;border-radius:50%;background:var(--primary);"></div>
            <div class="ob-dot" style="width:12px;height:12px;border-radius:50%;background:var(--border);"></div>
            <div class="ob-dot" style="width:12px;height:12px;border-radius:50%;background:var(--border);"></div>
        </div>
    </div>`;

    let obData = {};
    const dots = el.querySelectorAll('.ob-dot');
    await API.post('/onboarding/start');

    document.getElementById('ob-next-1')?.addEventListener('click', async () => {
        const business = document.getElementById('ob-business')?.value?.trim();
        if (!business) { Toast.error('Bitte beschreibe dein Business.'); return; }
        obData.business = business;
        await API.post('/onboarding/message', { step: 1, answer: business });
        document.getElementById('step-1').classList.add('hidden');
        document.getElementById('step-2').classList.remove('hidden');
        dots[0].style.background = '#10B981'; dots[1].style.background = 'var(--primary)';
    });

    el.querySelectorAll('.ob-level').forEach(b => {
        b.addEventListener('click', async () => {
            obData.level = b.dataset.level;
            await API.post('/onboarding/message', { step: 2, answer: b.dataset.level });
            document.getElementById('step-2').classList.add('hidden');
            document.getElementById('step-3').classList.remove('hidden');
            dots[1].style.background = '#10B981'; dots[2].style.background = 'var(--primary)';
        });
    });

    el.querySelectorAll('.ob-qw').forEach(b => {
        b.addEventListener('click', async () => {
            obData.quickWin = b.dataset.qw;
            b.disabled = true;
            b.innerHTML = '<span class="spinner-sm"></span> Wird eingerichtet...';
            await API.post('/onboarding/quick-win', { type: b.dataset.qw });
            await API.post('/onboarding/complete', obData);
            Toast.success('Onboarding abgeschlossen! 🎉');
            Router.navigate('/dashboard');
        });
    });
}

// ═══════════════════════════════════════════════════
// #27 AFFILIATE-DASHBOARD (/affiliate)
// ═══════════════════════════════════════════════════
async function PageAffiliate(_, el) {
    Layout.setTitle('Affiliate-Programm');
    el.innerHTML = '<h1 class="page-title">🤝 Affiliate-Programm</h1><div id="affiliate-area"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/affiliate/dashboard');
    const area = document.getElementById('affiliate-area');

    if (!data || data?.registered === false) {
        area.innerHTML = `
        <div class="card" style="text-align:center;padding:48px;">
            <div style="font-size:64px;margin-bottom:16px;">🤝</div>
            <h2 style="margin-bottom:8px;">Werde Affiliate-Partner!</h2>
            <p class="text-muted mb-4" style="max-width:400px;margin:0 auto 24px;">Verdiene Provisionen, indem du glulando weiterempfiehlst.</p>
            <button class="btn btn-primary btn-lg" id="register-affiliate">Jetzt als Affiliate registrieren</button>
        </div>`;
        document.getElementById('register-affiliate')?.addEventListener('click', async () => {
            const res = await API.post('/affiliate/register');
            if (res) { Toast.success('Affiliate-Registrierung erfolgreich!'); Router.navigate('/affiliate'); }
        });
        return;
    }

    const stats = data?.stats || data || {};
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Clicks</div><div class="kpi-value">${stats.total_clicks ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Conversions</div><div class="kpi-value">${stats.total_conversions ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Verdienst</div><div class="kpi-value">${H.formatEur(stats.total_earnings ?? 0)}</div></div>
    </div>
    <div class="card">
        <div class="card-header"><h3>📎 Dein Affiliate-Link</h3></div>
        <div class="card-body">
            <input class="form-input mb-3" id="aff-link" value="${H.esc(stats.affiliate_link || stats.link || '')}" readonly style="font-family:monospace;font-size:13px;">
            <button class="btn btn-primary btn-block" id="copy-aff-link">Link kopieren</button>
        </div>
    </div>`;

    document.getElementById('copy-aff-link')?.addEventListener('click', () => {
        const link = document.getElementById('aff-link')?.value;
        if (link) { navigator.clipboard.writeText(link); Toast.success('Link kopiert!'); }
    });
}

// ═══════════════════════════════════════════════════
// #28 SUPPORT-TICKET DETAIL (/support/:id)
// ═══════════════════════════════════════════════════
async function PageSupportDetail({ id }, el) {
    Layout.setTitle('Ticket');
    el.innerHTML = '<div id="ticket-detail"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get(`/support/tickets/${id}`);
    const area = document.getElementById('ticket-detail');

    if (!data?.ticket) {
        area.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Ticket nicht gefunden</h3><a href="/support" data-link class="btn btn-secondary mt-4">Zurück</a></div>';
        return;
    }

    const t = data.ticket;
    const messages = t.messages || data.messages || [];

    area.innerHTML = `
    <div class="flex items-center gap-3 mb-4">
        <a href="/support" data-link class="btn btn-ghost btn-sm">← Zurück</a>
        <h1 class="page-title" style="margin:0;flex:1;">${H.esc(t.subject)}</h1>
        <span class="badge badge-${t.status === 'open' ? 'warning' : t.status === 'resolved' ? 'success' : 'neutral'}">${t.status}</span>
    </div>
    <div class="card mb-4">
        <div class="card-body" id="ticket-messages" style="max-height:500px;overflow-y:auto;">
            ${messages.map(m => `
                <div class="mb-4" style="padding:12px;border-radius:8px;${m.is_admin || m.sender === 'admin' ? 'background:var(--bg-active);border-left:3px solid var(--primary);' : 'background:var(--bg);'}">
                    <div class="flex justify-between items-center mb-2">
                        <span class="font-semibold text-sm">${m.is_admin || m.sender === 'admin' ? '🎧 Support' : '👤 Du'}</span>
                        <span class="text-sm text-muted">${H.ago(m.created_at)}</span>
                    </div>
                    <div class="text-sm" style="white-space:pre-wrap;">${H.esc(m.content || m.message || '')}</div>
                </div>
            `).join('') || `<div style="padding:12px;"><div class="text-sm">${H.esc(t.message || 'Keine Nachrichten')}</div></div>`}
        </div>
    </div>
    ${t.status !== 'closed' && t.status !== 'resolved' ? `
    <div class="card">
        <div class="card-body">
            <textarea class="form-textarea" id="ticket-reply" rows="3" placeholder="Deine Antwort..."></textarea>
            <div class="flex justify-end mt-3">
                <button class="btn btn-primary" id="send-reply">Antworten</button>
            </div>
        </div>
    </div>` : `<div class="card" style="text-align:center;padding:24px;"><p class="text-muted">Ticket ist ${t.status}.</p></div>`}`;

    document.getElementById('ticket-messages')?.scrollTo(0, 99999);

    document.getElementById('send-reply')?.addEventListener('click', async () => {
        const reply = document.getElementById('ticket-reply')?.value?.trim();
        if (!reply) { Toast.error('Bitte schreibe eine Nachricht.'); return; }
        const res = await API.post(`/support/tickets/${id}/messages`, { message: reply });
        if (res) { Toast.success('Antwort gesendet!'); Router.navigate(`/support/${id}`); }
    });
}

// ═══════════════════════════════════════════════════
// REGISTER MEMBER ROUTES
// ═══════════════════════════════════════════════════
Router.add('/webinars/:id', PageWebinarRoom, { auth: true });
Router.add('/vsl/:id', PageVslViewer, { auth: true });
Router.add('/courses/:id', PageCourseDetail, { auth: true });
Router.add('/onboarding', PageOnboarding, { auth: true });
Router.add('/affiliate', PageAffiliate, { auth: true });
Router.add('/support/:id', PageSupportDetail, { auth: true });
