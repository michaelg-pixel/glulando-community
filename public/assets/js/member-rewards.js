/**
 * glulando SPA — Member Rewards Page v1.3
 * v1.3: Fix Emoji-Icons (H.esc doppeltes Escaping entfernt bei icon-Feldern)
 */

async function PageMemberRewards(_, el) {
    Layout.setTitle('Rewards');
    el.innerHTML = '<div class="skeleton" style="height:400px;border-radius:12px;margin:16px;"></div>';

    let profileRes = null, rewardsRes = null;
    try {
        [profileRes, rewardsRes] = await Promise.all([
            API.get('/gamification/profile').catch(() => null),
            API.get('/gamification/rewards').catch(() => null)
        ]);
    } catch(e) { console.warn('Rewards load error:', e); }

    const p = profileRes || { balance: 0, level: 1, level_name: 'Einsteiger', streak_days: 0, next_level_at: 500 };
    const rewards = rewardsRes?.rewards || [];
    const balance = rewardsRes?.balance ?? p.balance ?? 0;
    const nextAt = p.next_level_at || 500;
    const progress = nextAt > 0 ? Math.min(100, Math.round((balance / nextAt) * 100)) : 0;
    const streakDays = p.streak_days || 0;
    const lvl = p.level || 1;
    const lvlName = p.level_name || 'Einsteiger';

    el.innerHTML = `
    <div id="rw-root" style="max-width:600px;margin:0 auto;padding:12px 8px 80px;">
        <div class="rw-hero">
            <div class="rw-hero-glow"></div>
            <div class="rw-hero-top">
                <div>
                    <div class="rw-level-label">Level ${lvl} &mdash; ${H.esc(lvlName)}</div>
                    <div class="rw-balance">${balance.toLocaleString('de-DE')}</div>
                    <div class="rw-bal-label">Punkte</div>
                </div>
                <div class="rw-streak-box">
                    <div style="font-size:28px;">\uD83D\uDD25</div>
                    <div class="rw-streak-num">${streakDays}</div>
                    <div class="rw-streak-label">Tage</div>
                </div>
            </div>
            <div class="rw-progress-track"><div class="rw-progress-bar" style="width:${progress}%"></div></div>
            <div class="rw-progress-labels">
                <span>Level ${lvl}</span>
                <span>${Math.max(0, nextAt - balance)} bis Level ${lvl + 1}</span>
            </div>
        </div>
        <div class="rw-tabs" id="rw-tabs">
            <button class="rw-tab active" data-tab="shop">\uD83C\uDF81 Rewards</button>
            <button class="rw-tab" data-tab="earn">\u26A1 Verdienen</button>
            <button class="rw-tab" data-tab="history">\uD83D\uDCCA Verlauf</button>
            <button class="rw-tab" data-tab="board">\uD83C\uDFC5 Ranking</button>
            <button class="rw-tab" data-tab="badges">\uD83C\uDFC6 Badges</button>
        </div>
        <div id="rw-content"></div>
    </div>`;

    async function renderTab(tab) {
        const area = document.getElementById('rw-content');
        if (!area) return;
        area.innerHTML = '<div class="skeleton" style="height:200px;border-radius:12px;"></div>';
        try {
            if (tab === 'shop') await renderShop(area);
            else if (tab === 'earn') await renderEarn(area);
            else if (tab === 'history') await renderHistory(area);
            else if (tab === 'board') await renderBoard(area);
            else if (tab === 'badges') await renderBadges(area);
        } catch(e) {
            console.error('Tab render error:', e);
            area.innerHTML = '<div class="empty-state"><div class="icon">\u26A0\uFE0F</div><h3>Fehler beim Laden</h3></div>';
        }
    }

    async function renderShop(area) {
        if (!rewards.length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">\uD83C\uDF81</div><h3>Noch keine Rewards</h3><p class="text-muted">Dein Coach richtet bald Rewards ein.</p></div>';
            return;
        }
        area.innerHTML = '<div class="rw-hint">L\u00f6se deine Punkte gegen exklusive Rewards ein</div>' +
            rewards.map(r => {
                const cost = parseInt(r.points_cost) || 0;
                const can = balance >= cost && !parseInt(r.already_redeemed);
                const done = parseInt(r.already_redeemed) > 0;
                const deficit = cost - balance;
                return `<div class="rw-card ${done ? 'rw-done' : ''} ${can ? 'rw-affordable' : ''}">
                    <div class="rw-card-inner">
                        <div class="rw-card-icon">${r.image_url ? `<img src="${H.esc(r.image_url)}" alt="">` : '\uD83C\uDF81'}</div>
                        <div class="rw-card-info">
                            <div class="rw-card-title">${H.esc(r.title)}</div>
                            <div class="rw-card-meta">
                                <span class="rw-coin">\uD83E\uDE99 ${cost}</span>
                                ${done ? '<span class="rw-unlocked">\u2705 Freigeschaltet</span>' : ''}
                            </div>
                        </div>
                        ${!done ? (can
                            ? `<button class="rw-redeem-btn" data-id="${r.id}">Einl\u00f6sen</button>`
                            : `<div class="rw-deficit-info">Noch ${deficit}</div>`
                        ) : ''}
                    </div>
                    ${!done && !can ? `<div class="rw-progress-mini">
                        <div class="rw-progress-mini-bar" style="width:${Math.round((balance / cost) * 100)}%"></div>
                    </div>` : ''}
                </div>`;
            }).join('');

        area.querySelectorAll('.rw-redeem-btn').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Wirklich einl\u00f6sen? Die Punkte werden abgezogen.')) return;
            b.disabled = true; b.textContent = '...';
            const res = await API.post(`/gamification/redeem/${b.dataset.id}`);
            if (res) { Toast.success(res.message || '\uD83C\uDF89 Eingel\u00f6st!'); PageMemberRewards(_, el); }
            else { b.disabled = false; b.textContent = 'Fehler'; }
        }));
    }

    async function renderEarn(area) {
        const data = await API.get('/gamification/earn-rules').catch(() => null);
        const rules = data?.rules || [];
        const streaks = data?.streak_bonuses || [];
        const cats = { daily: '\uD83D\uDD04 T\u00e4glich', engage: '\uD83D\uDCAC Community', learn: '\uD83D\uDCDA Lernen', once: '\u2B50 Einmalig', special: '\uD83C\uDFC6 Besonders' };

        if (!rules.length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">\u26A1</div><h3>Punkte-Regeln werden eingerichtet</h3></div>';
            return;
        }

        let html = '<div class="rw-hint">So sammelst du Punkte</div>';
        for (const [key, label] of Object.entries(cats)) {
            const items = rules.filter(r => r.category === key);
            if (!items.length) continue;
            html += `<div class="rw-cat-label">${label}</div>`;
            // icon: kein H.esc() – Emojis aus DB wuerden sonst doppelt escaped
            html += items.map(r => `<div class="rw-earn-row">
                <span class="rw-earn-icon">${r.icon || ''}</span>
                <span class="rw-earn-label">${H.esc(r.label)}</span>
                <span class="rw-earn-pts">+${r.points}</span>
            </div>`).join('');
        }
        if (streaks.length) {
            html += '<div class="rw-cat-label">\uD83D\uDD25 Streak-Boni</div>';
            html += streaks.map(s => `<div class="rw-earn-row ${streakDays >= s.days ? 'rw-streak-done' : ''}">
                <span class="rw-earn-icon">${s.badge || ''}</span>
                <div style="flex:1"><div class="rw-earn-label">${H.esc(s.label)}</div>
                    <div class="text-xs text-muted">${s.days} Tage am St\u00fcck</div></div>
                <span class="rw-earn-pts" style="color:var(--warning)">+${s.bonus}</span>
                ${streakDays >= s.days ? '<span>\u2705</span>' : ''}
            </div>`).join('');
        }
        area.innerHTML = html;
    }

    async function renderHistory(area) {
        const data = await API.get('/gamification/history').catch(() => null);
        const rows = data?.history || [];
        if (!rows.length) { area.innerHTML = '<div class="empty-state"><div class="icon">\uD83D\uDCCA</div><h3>Noch keine Aktivit\u00e4ten</h3></div>'; return; }
        area.innerHTML = '<div class="rw-hint">Deine letzten Aktivit\u00e4ten</div>' +
            rows.map(r => {
                const isEarn = r.type !== 'spend';
                return `<div class="rw-hist-row">
                    <div class="rw-hist-icon ${isEarn ? 'earn' : 'spend'}">${isEarn ? '\u2B06\uFE0F' : '\u2B07\uFE0F'}</div>
                    <div class="rw-hist-info">
                        <div class="rw-hist-reason">${H.esc(r.reason || '-')}</div>
                        <div class="text-xs text-muted">${H.formatDate ? H.formatDate(r.created_at) : r.created_at}</div>
                    </div>
                    <span class="rw-hist-pts ${isEarn ? 'earn' : 'spend'}">${isEarn ? '+' : '-'}${r.points}</span>
                </div>`;
            }).join('');
    }

    async function renderBoard(area) {
        const data = await API.get('/gamification/leaderboard').catch(() => null);
        const rows = data?.leaderboard || [];
        if (!rows.length) { area.innerHTML = '<div class="empty-state"><div class="icon">\uD83C\uDFC5</div><h3>Noch kein Ranking</h3></div>'; return; }
        const medals = ['\uD83E\uDD47', '\uD83E\uDD48', '\uD83E\uDD49'];
        area.innerHTML = '<div class="rw-hint">W\u00f6chentliches Community-Ranking</div>' +
            rows.map((r, i) => `<div class="rw-board-row ${r.is_you ? 'rw-you' : ''}">
                <div class="rw-board-rank">${medals[i] || (i + 1)}</div>
                <div style="flex:1">
                    <div class="rw-board-name">${H.esc(r.name || 'Anonym')} ${r.is_you ? '\u2190 Du' : ''}</div>
                    <div class="text-xs text-muted">\uD83D\uDD25 ${r.streak_days || 0} Tage</div>
                </div>
                <span class="rw-board-pts">${(r.xp_total || 0).toLocaleString('de-DE')}</span>
            </div>`).join('');
    }

    async function renderBadges(area) {
        const data = await API.get('/gamification/achievements').catch(() => null);
        const badges = data?.achievements || [];
        if (!badges.length) { area.innerHTML = '<div class="empty-state"><div class="icon">\uD83C\uDFC6</div><h3>Noch keine Badges</h3><p class="text-muted">Sammle Punkte, um Badges freizuschalten!</p></div>'; return; }
        const done = badges.length;
        // icon: kein H.esc() – Emojis aus DB wuerden sonst doppelt escaped (&#128278; -> &amp;#128278;)
        area.innerHTML = `<div class="rw-hint">${done} Badge${done !== 1 ? 's' : ''} freigeschaltet</div>
            <div class="rw-badge-grid">${badges.map(b => `<div class="rw-badge">
                <div class="rw-badge-icon">${b.icon || '\uD83C\uDFC6'}</div>
                <div class="rw-badge-title">${H.esc(b.title)}</div>
                <div class="rw-badge-date">\u2705 Erreicht</div>
            </div>`).join('')}</div>`;
    }

    document.getElementById('rw-tabs')?.addEventListener('click', (e) => {
        const tab = e.target.closest('.rw-tab');
        if (!tab) return;
        document.querySelectorAll('.rw-tab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        renderTab(tab.dataset.tab);
    });

    renderTab('shop');
}

Router.add('/rewards', PageMemberRewards, { auth: true });
