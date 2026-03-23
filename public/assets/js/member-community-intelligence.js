/**
 * member-community-intelligence.js v1.0
 * Member-Features: Challenges, FAQ-Suche, Peer Reviews, Digest, Kursempfehlung
 */
(function() {
    if (typeof Router === 'undefined') return;

    // ─── Challenges ────────────────────────────────────────────
    Router.add('/challenges', async () => {
        Layout.setTitle('Community Challenges');
        const ct = document.getElementById('content');
        ct.innerHTML = '<div id="ci-m-challenges" style="max-width:700px;margin:0 auto;padding:16px"><h2 style="margin:0 0 16px">' + icon('zap','20') + ' Community Challenges</h2><div id="ci-m-list"></div></div>';
        addMemberCiStyles();
        try {
            const rows = await API.get('/api/v1/community-intel/challenges');
            const list = document.getElementById('ci-m-list');
            if (!rows.length) { list.innerHTML = '<p style="color:var(--text-secondary)">Aktuell keine aktiven Challenges.</p>'; return; }
            list.innerHTML = rows.map(c => {
                const myDays = c.my_progress ? JSON.parse(c.my_progress) : [];
                const tasks = JSON.parse(c.daily_tasks || '[]');
                const joined = myDays.length > 0 || c.my_progress !== null;
                return `<div class="ci-m-card">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                        <h3 style="margin:0;font-size:16px">${H.esc(c.title)}</h3>
                        <span style="font-size:12px;color:var(--text-secondary)">${c.participants} Teilnehmer</span>
                    </div>
                    <p style="font-size:13px;color:var(--text-secondary);margin:6px 0">${H.esc(c.description || '')}</p>
                    <div class="ci-m-progress">
                        ${tasks.map((t,i) => `<div class="ci-m-day ${myDays.includes(i+1)?'done':''}" onclick="window._ciCompleteDay(${c.id},${i+1})" title="Tag ${i+1}: ${H.esc(t.task||'')}">
                            ${i+1}
                        </div>`).join('')}
                    </div>
                    ${!joined ? `<button class="btn btn-sm btn-primary" style="margin-top:10px" onclick="window._ciJoin(${c.id})">${icon('play','14')} Mitmachen</button>` : ''}
                </div>`;
            }).join('');
        } catch(e) { document.getElementById('ci-m-list').innerHTML = '<p>Fehler beim Laden</p>'; }
    });

    window._ciJoin = async (id) => {
        await API.post(`/api/v1/community-intel/challenges/${id}/join`);
        Toast.success('Du bist dabei!');
        Router.navigate('/challenges');
    };
    window._ciCompleteDay = async (id, day) => {
        await API.post(`/api/v1/community-intel/challenges/${id}/complete-day`, { day });
        Toast.success(`Tag ${day} abgehakt! +10 Punkte`);
        Router.navigate('/challenges');
    };

    // ─── FAQ Suche ─────────────────────────────────────────────
    Router.add('/community-faq', async () => {
        Layout.setTitle('Community FAQ');
        const ct = document.getElementById('content');
        ct.innerHTML = `<div style="max-width:700px;margin:0 auto;padding:16px">
            <h2 style="margin:0 0 12px">${icon('help-circle','20')} Community FAQ</h2>
            <div style="position:relative">
                <input type="text" id="ci-faq-input" placeholder="Suche in der Community-Wissensdatenbank..."
                    style="width:100%;padding:10px 14px;border:1px solid var(--border);border-radius:8px;font-size:14px;box-sizing:border-box">
            </div>
            <div id="ci-faq-results" style="margin-top:12px"></div>
        </div>`;
        addMemberCiStyles();
        let timer;
        document.getElementById('ci-faq-input')?.addEventListener('input', (e) => {
            clearTimeout(timer);
            timer = setTimeout(async () => {
                const q = e.target.value.trim();
                const out = document.getElementById('ci-faq-results');
                if (q.length < 3) { out.innerHTML = ''; return; }
                const rows = await API.get(`/api/v1/community-intel/faq/search?q=${encodeURIComponent(q)}`);
                if (!rows.length) { out.innerHTML = '<p style="color:var(--text-secondary);font-size:14px">Keine Treffer. Stell deine Frage in der Community!</p>'; return; }
                out.innerHTML = rows.map(f => `<div class="ci-m-card">
                    <div style="font-weight:600;font-size:14px">${icon('message-circle','14')} ${H.esc(f.question?.substring(0,120))}</div>
                    <div style="font-size:13px;color:var(--text-secondary);margin-top:6px">${H.esc(f.answer?.substring(0,200))}</div>
                </div>`).join('');
            }, 400);
        });
    });

    // ─── Peer Reviews ──────────────────────────────────────────
    Router.add('/peer-reviews', async () => {
        Layout.setTitle('Peer Reviews');
        const ct = document.getElementById('content');
        ct.innerHTML = `<div style="max-width:700px;margin:0 auto;padding:16px">
            <h2 style="margin:0 0 4px">${icon('users','20')} Peer Reviews</h2>
            <p style="font-size:13px;color:var(--text-secondary);margin:0 0 16px">Reiche deine Arbeit zur Community-Bewertung ein.</p>
            <button class="btn btn-primary" onclick="window._ciNewReview()">${icon('plus','14')} Review einreichen</button>
            <div id="ci-reviews-list" style="margin-top:16px"></div>
        </div>`;
        addMemberCiStyles();
        // Load open reviews to give feedback
        try {
            const rows = await API.get('/api/v1/community-intel/challenges'); // Reuse: reviews come from admin endpoint
        } catch(e) {}
    });

    window._ciNewReview = () => {
        const modal = document.createElement('div');
        modal.className = 'ci-modal-overlay';
        modal.innerHTML = `<div class="ci-modal">
            <h3 style="margin:0 0 12px">Review einreichen</h3>
            <input id="pr-title" placeholder="Titel (z.B. 'Meine Landing Page')" style="width:100%;padding:8px;border:1px solid var(--border);border-radius:6px;margin:6px 0;box-sizing:border-box">
            <select id="pr-type" style="width:100%;padding:8px;border:1px solid var(--border);border-radius:6px;margin:6px 0">
                <option value="landing_page">Landing Page</option>
                <option value="ad">Werbeanzeige</option>
                <option value="email">Email</option>
                <option value="funnel">Funnel</option>
                <option value="other">Sonstiges</option>
            </select>
            <input id="pr-url" placeholder="URL (optional)" style="width:100%;padding:8px;border:1px solid var(--border);border-radius:6px;margin:6px 0;box-sizing:border-box">
            <textarea id="pr-text" placeholder="Beschreibung / Text zum Review" rows="3" style="width:100%;padding:8px;border:1px solid var(--border);border-radius:6px;margin:6px 0;box-sizing:border-box"></textarea>
            <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:8px">
                <button class="btn btn-ghost" onclick="this.closest('.ci-modal-overlay').remove()">Abbrechen</button>
                <button class="btn btn-primary" onclick="window._ciSubmitReview()">Einreichen</button>
            </div>
        </div>`;
        document.body.appendChild(modal);
    };

    window._ciSubmitReview = async () => {
        const data = {
            title: document.getElementById('pr-title')?.value || '',
            type: document.getElementById('pr-type')?.value || 'other',
            url: document.getElementById('pr-url')?.value || '',
            text: document.getElementById('pr-text')?.value || ''
        };
        if (!data.title) { Toast.error('Titel fehlt'); return; }
        await API.post('/api/v1/community-intel/peer-reviews', data);
        Toast.success('Review eingereicht! Die Community kann jetzt Feedback geben.');
        document.querySelector('.ci-modal-overlay')?.remove();
    };

    // ─── Digest Widget (fuer Dashboard) ────────────────────────
    if (typeof window._ciDigestWidget === 'undefined') {
        window._ciDigestWidget = async (container) => {
            try {
                const d = await API.get('/api/v1/community-intel/digest');
                if (!d.top_posts?.length) return;
                container.innerHTML = `<div class="ci-m-card">
                    <h3 style="margin:0 0 8px;font-size:15px">${icon('book-open','16')} Dein Wochen-Digest</h3>
                    <div style="font-size:13px;color:var(--text-secondary);margin-bottom:8px">${d.completions_this_week} Kursabschluesse &bull; ${d.total_members} Members</div>
                    ${d.top_posts.slice(0,3).map(p => `<div style="padding:4px 0;font-size:13px;border-bottom:1px solid var(--border)">
                        ${icon('thumbs-up','12')} ${p.likes_count} &mdash; ${H.esc(p.content?.substring(0,80))}...
                    </div>`).join('')}
                </div>`;
            } catch(e) {}
        };
    }

    // ─── Kursempfehlung Widget ─────────────────────────────────
    if (typeof window._ciCourseRec === 'undefined') {
        window._ciCourseRec = async (container) => {
            try {
                const rec = await API.get('/api/v1/community-intel/recommended-course');
                if (rec.none) return;
                container.innerHTML = `<div class="ci-m-card" style="border-left:3px solid var(--primary)">
                    <div style="font-size:12px;color:var(--primary);font-weight:600;margin-bottom:4px">${icon('git-branch','14')} KI-Empfehlung</div>
                    <div style="font-size:14px;font-weight:600">${H.esc(rec.title)}</div>
                    <div style="font-size:12px;color:var(--text-secondary);margin-top:4px">${H.esc(rec.reason || '')} (${Math.round(rec.confidence*100)}% Konfidenz)</div>
                </div>`;
            } catch(e) {}
        };
    }

    function addMemberCiStyles() {
        if (document.getElementById('ci-m-styles')) return;
        const s = document.createElement('style');
        s.id = 'ci-m-styles';
        s.textContent = `
            .ci-m-card{background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:14px;margin-bottom:10px}
            .ci-m-progress{display:flex;gap:6px;flex-wrap:wrap;margin-top:8px}
            .ci-m-day{width:32px;height:32px;border-radius:50%;border:2px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;cursor:pointer;transition:.2s}
            .ci-m-day.done{background:var(--primary,#6366f1);color:#fff;border-color:var(--primary)}
            .ci-m-day:hover{transform:scale(1.1)}
            .ci-modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;z-index:9999;padding:16px}
            .ci-modal{background:var(--bg-card,#fff);border-radius:12px;padding:20px;max-width:420px;width:100%}
            @media(max-width:600px){.ci-m-day{width:28px;height:28px;font-size:11px}}
        `;
        document.head.appendChild(s);
    }
})();
