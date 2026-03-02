/**
 * glulando SPA — Member Extended Pages
 * 02.03.2026: + Quiz-Integration in Kurs-Detail
 * 28.02.2026: Webinar-Raum, VSL-Viewer, Kurs-Detail, Onboarding, Affiliate, Support-Detail
 */

// ═══════════════════════════════════════════════════
// #23 WEBINAR-RAUM (/webinars/:id)
// ═══════════════════════════════════════════════════
async function PageWebinarRoom({ id }, el) {
    Layout.setTitle('Webinar');
    el.innerHTML = '<div id="webinar-room"><div class="skeleton" style="height:500px"></div></div>';

    const data = await API.get(`/webinars/${id}`);
    const area = document.getElementById('webinar-room');

    if (!data || !data.webinar) {
        area.innerHTML = '<div class="empty-state"><div class="icon">🎥</div><h3>Webinar nicht gefunden</h3><a href="/webinars" data-link class="btn btn-secondary mt-4">Zurueck zu Webinaren</a></div>';
        return;
    }

    const w = data.webinar;
    let fakeViewers = w.fake_viewers || Math.floor(Math.random() * 150) + 50;
    let ctaShown = false;
    let offerShown = false;

    area.innerHTML = `
    <div style="background:#000;border-radius:12px;overflow:hidden;margin-bottom:20px;">
        <div style="position:relative;">
            ${w.video_url ? `
            <video id="webinar-video" style="width:100%;max-height:560px;background:#000;" controls autoplay>
                <source src="${H.esc(w.video_url)}" type="video/mp4">
            </video>` : `
            <div style="width:100%;height:400px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:24px;">
                ${w.status === 'upcoming' ? '📅 Webinar startet bald...' : '🎥 Video wird geladen...'}
            </div>`}
            <div id="webinar-badge" style="position:absolute;top:16px;left:16px;">
                <span class="badge badge-danger" style="font-size:14px;padding:6px 12px;">🔴 LIVE</span>
            </div>
            <div id="viewer-count" style="position:absolute;top:16px;right:16px;background:rgba(0,0,0,0.7);color:#fff;padding:6px 12px;border-radius:8px;font-size:13px;">
                👥 ${fakeViewers} Zuschauer
            </div>
        </div>
    </div>

    <div class="grid-2" style="grid-template-columns:1fr 340px;">
        <div>
            <h1 style="font-size:24px;font-weight:700;margin-bottom:8px;">${H.esc(w.title)}</h1>
            <p class="text-muted mb-4">${H.esc(w.description || '')}</p>

            <div id="webinar-cta" class="hidden">
                <div class="card" style="border:2px solid var(--primary);animation:pulse 2s infinite;">
                    <div class="card-body" style="text-align:center;padding:24px;">
                        <h3 style="color:var(--primary);margin-bottom:8px;">${H.esc(w.cta_text || 'Jetzt Angebot sichern!')}</h3>
                        <a href="${H.esc(w.cta_url || '#')}" target="_blank" class="btn btn-primary btn-lg">${H.esc(w.cta_button_text || 'Hier klicken')}</a>
                    </div>
                </div>
            </div>

            <div id="webinar-offer" class="hidden mt-4">
                <div class="card" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;">
                    <div class="card-body" style="text-align:center;padding:32px;">
                        <h2 style="color:#fff;margin-bottom:8px;">${H.esc(w.offer_title || 'Exklusives Angebot')}</h2>
                        <div style="font-size:48px;font-weight:700;margin:16px 0;">${w.offer_price ? H.formatEur(w.offer_price) : ''}</div>
                        <a href="${H.esc(w.offer_url || w.cta_url || '#')}" target="_blank" class="btn btn-lg" style="background:#fff;color:#1E40AF;">Jetzt kaufen</a>
                        <div id="offer-countdown" class="mt-4" style="font-size:20px;"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="height:fit-content;max-height:500px;display:flex;flex-direction:column;">
            <div class="card-header" style="flex-shrink:0;"><h3>💬 Live-Chat</h3></div>
            <div class="card-body" id="webinar-chat" style="flex:1;overflow-y:auto;max-height:360px;">
                <div class="text-sm text-muted mb-2">Willkommen im Chat!</div>
            </div>
            <div style="padding:12px;border-top:1px solid var(--border);flex-shrink:0;">
                <div style="display:flex;gap:8px;">
                    <input class="form-input" id="webinar-chat-input" placeholder="Nachricht..." style="flex:1;">
                    <button class="btn btn-primary btn-sm" id="webinar-chat-send">${icon('send')}</button>
                </div>
            </div>
        </div>
    </div>`;

    // Fake viewer fluctuation
    setInterval(() => {
        fakeViewers += Math.floor(Math.random() * 5) - 2;
        fakeViewers = Math.max(fakeViewers, 10);
        const vc = document.getElementById('viewer-count');
        if (vc) vc.textContent = '👥 ' + fakeViewers + ' Zuschauer';
    }, 8000);

    // CTA nach Delay
    const ctaDelay = (w.cta_timestamp || w.cta_delay_seconds || 120) * 1000;
    setTimeout(() => {
        const ctaEl = document.getElementById('webinar-cta');
        if (ctaEl) { ctaEl.classList.remove('hidden'); ctaShown = true; }
    }, ctaDelay);

    // Offer nach Delay
    if (w.offer_timestamp || w.offer_delay_seconds) {
        const offerDelay = (w.offer_timestamp || w.offer_delay_seconds || 300) * 1000;
        setTimeout(() => {
            const offerEl = document.getElementById('webinar-offer');
            if (offerEl) { offerEl.classList.remove('hidden'); offerShown = true; }
        }, offerDelay);
    }

    // Chat
    const chatArea = document.getElementById('webinar-chat');
    const chatNames = ['Anna M.', 'Peter K.', 'Sarah T.', 'Max R.', 'Julia B.', 'Tom S.', 'Lisa W.', 'David H.'];
    const chatMsgs = ['Super Webinar! 🔥', 'Danke fuer den Tipp!', 'Sehr interessant', 'Wow, das wusste ich nicht!', 'Hammer Content! 💪', 'Kann ich das nochmal sehen?', 'Top! 👍', 'Mega hilfreich'];

    if (w.chat_enabled !== false) {
        setInterval(() => {
            if (chatArea && Math.random() > 0.5) {
                const name = chatNames[Math.floor(Math.random() * chatNames.length)];
                const msg = chatMsgs[Math.floor(Math.random() * chatMsgs.length)];
                chatArea.innerHTML += `<div class="mb-2"><span class="font-semibold text-sm" style="color:var(--primary);">${name}</span> <span class="text-sm">${msg}</span></div>`;
                chatArea.scrollTop = chatArea.scrollHeight;
            }
        }, 5000);
    }

    document.getElementById('webinar-chat-send')?.addEventListener('click', () => {
        const input = document.getElementById('webinar-chat-input');
        const msg = input?.value?.trim();
        if (!msg) return;
        chatArea.innerHTML += `<div class="mb-2"><span class="font-semibold text-sm" style="color:#10B981;">Du</span> <span class="text-sm">${H.esc(msg)}</span></div>`;
        chatArea.scrollTop = chatArea.scrollHeight;
        input.value = '';
    });

    document.getElementById('webinar-chat-input')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') document.getElementById('webinar-chat-send')?.click();
    });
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
    let ctaVisible = false;

    area.innerHTML = `
    <div id="vsl-container" style="background:${bg};min-height:80vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:40px 20px;border-radius:12px;">
        ${v.headline ? `<h1 style="color:${fg};font-size:32px;font-weight:800;text-align:center;max-width:800px;margin-bottom:8px;">${H.esc(v.headline)}</h1>` : ''}
        ${v.subheadline ? `<p style="color:${fg};opacity:0.8;font-size:18px;text-align:center;max-width:600px;margin-bottom:32px;">${H.esc(v.subheadline)}</p>` : ''}

        <div style="width:100%;max-width:800px;margin-bottom:24px;">
            ${v.video_url ? `
            <video id="vsl-video" style="width:100%;border-radius:8px;box-shadow:0 8px 32px rgba(0,0,0,0.3);" controls autoplay>
                <source src="${H.esc(v.video_url)}" type="video/mp4">
            </video>` : `
            <div style="width:100%;height:400px;background:#111;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#fff;">
                🎬 Video wird geladen...
            </div>`}
        </div>

        <div id="vsl-cta" class="hidden" style="text-align:center;margin-top:16px;">
            <a href="${H.esc(v.cta_url || '#')}" target="_blank" class="btn btn-lg" style="background:${fg};color:${bg};font-size:18px;padding:16px 48px;font-weight:700;box-shadow:0 4px 16px rgba(0,0,0,0.3);">
                ${H.esc(v.cta_text || 'Jetzt starten')}
            </a>
        </div>

        ${v.countdown_enabled ? `
        <div id="vsl-countdown" class="hidden" style="color:${fg};font-size:24px;font-weight:700;margin-top:16px;"></div>
        ` : ''}
    </div>`;

    // CTA nach Delay einblenden
    const ctaDelay = (v.cta_delay_seconds || v.cta_timestamp || 0) * 1000;
    if (ctaDelay > 0) {
        setTimeout(() => {
            const ctaEl = document.getElementById('vsl-cta');
            if (ctaEl) { ctaEl.classList.remove('hidden'); ctaVisible = true; }
        }, ctaDelay);
    } else {
        const ctaEl = document.getElementById('vsl-cta');
        if (ctaEl) ctaEl.classList.remove('hidden');
    }

    // Countdown
    if (v.countdown_enabled && v.countdown_minutes) {
        setTimeout(() => {
            const cdEl = document.getElementById('vsl-countdown');
            if (!cdEl) return;
            cdEl.classList.remove('hidden');
            let remaining = v.countdown_minutes * 60;
            const tick = () => {
                if (remaining <= 0) { cdEl.textContent = 'Angebot abgelaufen!'; return; }
                const m = Math.floor(remaining / 60);
                const s = remaining % 60;
                cdEl.textContent = `⏰ Angebot endet in: ${m}:${String(s).padStart(2, '0')}`;
                remaining--;
                setTimeout(tick, 1000);
            };
            tick();
        }, ctaDelay);
    }

    // Exit-Popup
    if (v.exit_popup_enabled) {
        let exitShown = false;
        document.addEventListener('mouseout', function exitHandler(e) {
            if (e.clientY < 10 && !exitShown) {
                exitShown = true;
                if (confirm(v.exit_popup_text || 'Warte! Bist du sicher, dass du gehen moechtest?')) {
                    // User stays
                } else {
                    document.removeEventListener('mouseout', exitHandler);
                }
            }
        });
    }
}

// ═══════════════════════════════════════════════════
// #25 KURS-DETAIL (/courses/:id) — mit Quiz-Integration
// ═══════════════════════════════════════════════════
async function PageCourseDetail({ id }, el) {
    Layout.setTitle('Kurs');
    el.innerHTML = '<div id="course-detail"><div class="skeleton" style="height:500px"></div></div>';

    const data = await API.get(`/courses/${id}`);
    const area = document.getElementById('course-detail');

    if (!data || !data.course) {
        area.innerHTML = '<div class="empty-state"><div class="icon">📚</div><h3>Kurs nicht gefunden</h3><a href="/courses" data-link class="btn btn-secondary mt-4">Zurueck zu Kursen</a></div>';
        return;
    }

    const c = data.course;
    const videos = c.videos || [];
    const totalProgress = videos.length ? Math.round(videos.filter(v => v.completed).length / videos.length * 100) : 0;

    area.innerHTML = `
    <div class="flex items-center gap-3 mb-4">
        <a href="/courses" data-link class="btn btn-ghost btn-sm">← Zurueck</a>
        <h1 class="page-title" style="margin:0;">${H.esc(c.title)}</h1>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <p class="text-muted mb-3">${H.esc(c.description || '')}</p>
            <div class="flex items-center gap-4">
                <span class="badge badge-info">${videos.length} Videos</span>
                <span class="badge ${c.access_level === 'premium' ? 'badge-warning' : 'badge-success'}">${c.access_level || 'free'}</span>
                <div style="flex:1;margin-left:16px;">
                    <div class="text-sm text-muted mb-1">Fortschritt: ${totalProgress}%</div>
                    <div style="background:var(--border);height:8px;border-radius:4px;overflow:hidden;">
                        <div style="background:var(--success);height:100%;width:${totalProgress}%;border-radius:4px;transition:width 0.3s;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid-2" style="grid-template-columns:340px 1fr;">
        <div>
            <div class="card">
                <div class="card-header"><h3>📋 Lektionen</h3></div>
                <div class="card-body" style="padding:0;">
                    ${videos.map((v, i) => `
                        <div class="video-item flex items-center gap-3" data-idx="${i}" data-video="${H.esc(v.video_url || v.url || '')}" style="padding:12px 16px;cursor:pointer;border-bottom:1px solid var(--border);${i === 0 ? 'background:var(--bg-active);' : ''}">
                            <span style="width:24px;text-align:center;flex-shrink:0;">${v.completed ? '✅' : '<span class="text-muted">' + (i + 1) + '</span>'}</span>
                            <div style="flex:1;min-width:0;">
                                <div class="text-sm font-semibold" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${H.esc(v.title || 'Video ' + (i + 1))}</div>
                                ${v.duration ? `<div class="text-sm text-muted">${v.duration}</div>` : ''}
                            </div>
                        </div>
                    `).join('') || '<div style="padding:32px;text-align:center;" class="text-muted">Keine Videos</div>'}
                </div>
            </div>

            <!-- Quiz-Widget wird hier eingefuegt -->
            <div id="course-quiz-area"></div>
        </div>

        <div>
            <div class="card" id="video-player-card">
                <div class="card-body" style="padding:0;">
                    ${videos.length && videos[0].video_url ? `
                    <video id="course-video" style="width:100%;border-radius:12px 12px 0 0;" controls>
                        <source src="${H.esc(videos[0].video_url || videos[0].url || '')}" type="video/mp4">
                    </video>` : `
                    <div style="width:100%;height:300px;display:flex;align-items:center;justify-content:center;background:#111;color:#fff;border-radius:12px 12px 0 0;">
                        📺 Waehle ein Video aus der Liste
                    </div>`}
                </div>
                <div class="card-body" style="border-top:1px solid var(--border);">
                    <h3 id="video-title" class="mb-2">${H.esc(videos.length ? videos[0].title || 'Video 1' : '')}</h3>
                    <div class="flex gap-2">
                        <button class="btn btn-success btn-sm" id="mark-complete-btn" data-video-idx="0">✓ Abgeschlossen</button>
                    </div>
                </div>
            </div>
        </div>
    </div>`;

    // Video-Wechsel
    el.querySelectorAll('.video-item').forEach(item => {
        item.addEventListener('click', () => {
            el.querySelectorAll('.video-item').forEach(v => v.style.background = '');
            item.style.background = 'var(--bg-active)';
            const idx = parseInt(item.dataset.idx);
            const videoUrl = item.dataset.video;
            const videoEl = document.getElementById('course-video');
            const titleEl = document.getElementById('video-title');
            const completeBtn = document.getElementById('mark-complete-btn');

            if (videoEl && videoUrl) {
                videoEl.src = videoUrl;
                videoEl.load();
            }
            if (titleEl) titleEl.textContent = videos[idx]?.title || 'Video ' + (idx + 1);
            if (completeBtn) completeBtn.dataset.videoIdx = idx;
        });
    });

    // Mark complete
    document.getElementById('mark-complete-btn')?.addEventListener('click', async () => {
        const idx = parseInt(document.getElementById('mark-complete-btn').dataset.videoIdx);
        const videoId = videos[idx]?.id;
        if (!videoId) return;
        const res = await API.post(`/courses/${id}/complete`, { video_id: videoId });
        if (res) { Toast.success('Video abgeschlossen! 🎉'); Router.navigate(`/courses/${id}`); }
    });

    // ★ Quiz-Widget laden (aus member-quiz.js)
    const quizArea = document.getElementById('course-quiz-area');
    if (quizArea && typeof loadCourseQuizzes === 'function') {
        loadCourseQuizzes(id, quizArea);
    }
}

// ═══════════════════════════════════════════════════
// #26 ONBOARDING-FLOW (/onboarding)
// ═══════════════════════════════════════════════════
async function PageOnboarding(_, el) {
    Layout.setTitle('Willkommen!');
    const status = await API.get('/onboarding/status');

    if (status?.completed) {
        Router.navigate('/dashboard', true);
        return;
    }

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
                    <div class="flex flex-col gap-3" id="ob-level-options">
                        <button class="btn btn-secondary btn-block ob-level" data-level="beginner" style="text-align:left;padding:16px;">🌱 Anfaenger — Ich starte gerade</button>
                        <button class="btn btn-secondary btn-block ob-level" data-level="intermediate" style="text-align:left;padding:16px;">📈 Fortgeschritten — Erste Umsaetze vorhanden</button>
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
                    <p class="text-muted mb-4">Waehle deinen ersten Erfolg — wir starten direkt!</p>
                    <div class="flex flex-col gap-3" id="ob-quickwin-options">
                        <button class="btn btn-secondary btn-block ob-qw" data-qw="content" style="text-align:left;padding:16px;">📝 Content-Plan erstellen</button>
                        <button class="btn btn-secondary btn-block ob-qw" data-qw="funnel" style="text-align:left;padding:16px;">🎯 Ersten Funnel planen</button>
                        <button class="btn btn-secondary btn-block ob-qw" data-qw="audience" style="text-align:left;padding:16px;">👥 Zielgruppe definieren</button>
                        <button class="btn btn-secondary btn-block ob-qw" data-qw="offer" style="text-align:left;padding:16px;">💰 Angebot strukturieren</button>
                    </div>
                </div>
            </div>
        </div>

        <div id="onboarding-progress" style="display:flex;justify-content:center;gap:8px;margin-top:24px;">
            <div class="ob-dot active" style="width:12px;height:12px;border-radius:50%;background:var(--primary);"></div>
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
        dots[0].style.background = '#10B981';
        dots[1].style.background = 'var(--primary)';
    });

    el.querySelectorAll('.ob-level').forEach(b => {
        b.addEventListener('click', async () => {
            obData.level = b.dataset.level;
            await API.post('/onboarding/message', { step: 2, answer: b.dataset.level });
            document.getElementById('step-2').classList.add('hidden');
            document.getElementById('step-3').classList.remove('hidden');
            dots[1].style.background = '#10B981';
            dots[2].style.background = 'var(--primary)';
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
            <p class="text-muted mb-4" style="max-width:400px;margin:0 auto 24px;">Verdiene Provisionen, indem du glulando weiterempfiehlst. Erhalte fuer jeden geworbenen Kunden attraktive Verguetung.</p>
            <button class="btn btn-primary btn-lg" id="register-affiliate">Jetzt als Affiliate registrieren</button>
        </div>`;
        document.getElementById('register-affiliate')?.addEventListener('click', async () => {
            const res = await API.post('/affiliate/register');
            if (res) { Toast.success('Affiliate-Registrierung erfolgreich!'); Router.navigate('/affiliate'); }
        });
        return;
    }

    const stats = data?.stats || data || {};
    const links = data?.links || [];

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Clicks</div><div class="kpi-value">${stats.total_clicks ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Conversions</div><div class="kpi-value">${stats.total_conversions ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Conversion-Rate</div><div class="kpi-value">${stats.total_clicks > 0 ? Math.round((stats.total_conversions / stats.total_clicks) * 100) : 0}%</div></div>
        <div class="card kpi-card"><div class="kpi-label">Verdienst</div><div class="kpi-value">${H.formatEur(stats.total_earnings ?? 0)}</div></div>
    </div>

    <div class="grid-2 mb-4">
        <div class="card">
            <div class="card-header"><h3>📎 Dein Affiliate-Link</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <input class="form-input" id="aff-link" value="${H.esc(stats.affiliate_link || stats.link || '')}" readonly style="font-family:monospace;font-size:13px;">
                </div>
                <button class="btn btn-primary btn-block" id="copy-aff-link">${icon('link')} Link kopieren</button>
                <p class="text-sm text-muted mt-2">Dein Code: <strong>${H.esc(stats.affiliate_code || stats.code || '')}</strong></p>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>📊 Letzten 30 Tage</h3></div>
            <div class="card-body">
                <div class="flex justify-between mb-2"><span class="text-sm">Clicks</span><span class="font-semibold">${stats.clicks_30d ?? 0}</span></div>
                <div class="flex justify-between mb-2"><span class="text-sm">Conversions</span><span class="font-semibold">${stats.conversions_30d ?? 0}</span></div>
                <div class="flex justify-between"><span class="text-sm">Verdienst</span><span class="font-semibold">${H.formatEur(stats.earnings_30d ?? 0)}</span></div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>📥 Werbematerial</h3></div>
        <div class="card-body" id="aff-assets">
            <p class="text-muted text-sm">Lade dir Werbematerial herunter, um dein Marketing zu unterstuetzen.</p>
            <button class="btn btn-secondary btn-sm mt-3" id="load-assets">Material laden</button>
        </div>
    </div>`;

    document.getElementById('copy-aff-link')?.addEventListener('click', () => {
        const link = document.getElementById('aff-link')?.value;
        if (link) { navigator.clipboard.writeText(link); Toast.success('Link kopiert!'); }
    });

    document.getElementById('load-assets')?.addEventListener('click', async () => {
        const assets = await API.get('/affiliate/assets');
        const assetsArea = document.getElementById('aff-assets');
        if (assets?.assets?.length) {
            assetsArea.innerHTML = assets.assets.map(a => `
                <div class="flex justify-between items-center mb-2" style="padding:8px 0;border-bottom:1px solid var(--border);">
                    <span class="text-sm">${H.esc(a.name || a.filename || '')}</span>
                    <a href="${H.esc(a.url || a.download_url || '#')}" target="_blank" class="btn btn-ghost btn-sm">📥</a>
                </div>
            `).join('');
        } else {
            assetsArea.innerHTML = '<p class="text-muted text-sm">Noch kein Werbematerial verfuegbar.</p>';
        }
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

    if (!data || !data.ticket) {
        area.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Ticket nicht gefunden</h3><a href="/support" data-link class="btn btn-secondary mt-4">Zurueck zu Tickets</a></div>';
        return;
    }

    const t = data.ticket;
    const messages = t.messages || data.messages || [];

    area.innerHTML = `
    <div class="flex items-center gap-3 mb-4">
        <a href="/support" data-link class="btn btn-ghost btn-sm">← Zurueck</a>
        <h1 class="page-title" style="margin:0;flex:1;">${H.esc(t.subject)}</h1>
        <span class="badge badge-${t.status === 'open' ? 'warning' : t.status === 'resolved' ? 'success' : t.status === 'in_progress' ? 'info' : 'neutral'}">${t.status}</span>
        <span class="badge badge-${t.priority === 'high' ? 'danger' : t.priority === 'medium' ? 'warning' : 'neutral'}">${t.priority || 'normal'}</span>
    </div>

    <div class="card mb-4">
        <div class="card-body" id="ticket-messages" style="max-height:500px;overflow-y:auto;">
            ${messages.map(m => `
                <div class="mb-4" style="padding:12px;border-radius:8px;${m.is_admin || m.sender === 'admin' ? 'background:var(--bg-active);border-left:3px solid var(--primary);' : 'background:var(--bg);'}">
                    <div class="flex justify-between items-center mb-2">
                        <span class="font-semibold text-sm">${m.is_admin || m.sender === 'admin' ? '🎧 Support' : '👤 ' + H.esc(m.sender_name || 'Du')}</span>
                        <span class="text-sm text-muted">${H.ago(m.created_at)}</span>
                    </div>
                    <div class="text-sm" style="white-space:pre-wrap;">${H.esc(m.content || m.message || '')}</div>
                </div>
            `).join('') || `
                <div style="padding:12px;background:var(--bg);">
                    <div class="text-sm" style="white-space:pre-wrap;">${H.esc(t.message || t.description || 'Keine Nachrichten')}</div>
                    <div class="text-sm text-muted mt-2">${H.ago(t.created_at)}</div>
                </div>
            `}
        </div>
    </div>

    ${t.status !== 'closed' && t.status !== 'resolved' ? `
    <div class="card">
        <div class="card-body">
            <textarea class="form-textarea" id="ticket-reply" rows="3" placeholder="Deine Antwort..."></textarea>
            <div class="flex justify-between items-center mt-3">
                <button class="btn btn-secondary btn-sm" id="close-ticket">Ticket schliessen</button>
                <button class="btn btn-primary" id="send-reply">${icon('send')} Antworten</button>
            </div>
        </div>
    </div>` : `
    <div class="card" style="text-align:center;padding:24px;">
        <p class="text-muted">Dieses Ticket ist ${t.status === 'resolved' ? 'geloest' : 'geschlossen'}.</p>
        ${t.status === 'resolved' ? `
        <div class="mt-4">
            <p class="text-sm text-muted mb-2">Wie zufrieden bist du mit der Loesung?</p>
            <div class="flex justify-center gap-2">
                <button class="btn btn-ghost btn-sm rate-ticket" data-rating="1">⭐</button>
                <button class="btn btn-ghost btn-sm rate-ticket" data-rating="2">⭐⭐</button>
                <button class="btn btn-ghost btn-sm rate-ticket" data-rating="3">⭐⭐⭐</button>
                <button class="btn btn-ghost btn-sm rate-ticket" data-rating="4">⭐⭐⭐⭐</button>
                <button class="btn btn-ghost btn-sm rate-ticket" data-rating="5">⭐⭐⭐⭐⭐</button>
            </div>
        </div>` : ''}
    </div>`}`;

    // Scroll to bottom
    const msgArea = document.getElementById('ticket-messages');
    if (msgArea) msgArea.scrollTop = msgArea.scrollHeight;

    document.getElementById('send-reply')?.addEventListener('click', async () => {
        const reply = document.getElementById('ticket-reply')?.value?.trim();
        if (!reply) { Toast.error('Bitte schreibe eine Nachricht.'); return; }
        const btn = document.getElementById('send-reply');
        btn.disabled = true;
        const res = await API.post(`/support/tickets/${id}/messages`, { message: reply });
        if (res) { Toast.success('Antwort gesendet!'); Router.navigate(`/support/${id}`); }
        else { btn.disabled = false; }
    });

    document.getElementById('close-ticket')?.addEventListener('click', async () => {
        if (!confirm('Ticket wirklich schliessen?')) return;
        await API.patch(`/support/tickets/${id}`, { status: 'closed' });
        Toast.success('Ticket geschlossen!');
        Router.navigate('/support');
    });

    el.querySelectorAll('.rate-ticket').forEach(b => {
        b.addEventListener('click', async () => {
            await API.post(`/support/tickets/${id}/rate`, { rating: parseInt(b.dataset.rating) });
            Toast.success('Danke fuer dein Feedback!');
            el.querySelectorAll('.rate-ticket').forEach(r => r.disabled = true);
        });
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
