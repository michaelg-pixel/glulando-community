/**
 * glulando SPA — Admin Gamification v2.5
 * v2.5: + Reward-Typ "🛠 Tool". Admin kann ein generiertes Tool per Punkte
 *       einloesbar machen (statt/zusaetzlich zum DS24-Verkauf). Editor laedt
 *       die aktiven Tools (/admin/gamification/tools-list) und zeigt bei Typ
 *       "tool" ein Auswahl-Dropdown; die Tool-ID geht als reward_reference_id
 *       ans Backend, das beim Einloesen tool_purchases schreibt.
 * v2.3.1: FIX Fallback bei API-Ausfall. In v2.3 fiel nextAt auf null, wenn
 *       das Profil fehlte (API-Fehler) — dann griff der Zweig "!nextAt" und
 *       setzte progress=100. Ein neuer Nutzer mit 0 Punkten sah einen
 *       VOLLEN Balken. Jetzt wird nextAt aus GL_LEVEL_LADDER abgeleitet,
 *       wenn das Backend nichts liefert. Nur bei echtem Max-Level ist
 *       nextAt null.
 * v2.3: FIX Fortschrittsbalken + Max-Level-Anzeige (Member /rewards).
 *       1) Der Balken rechnete balance / next_level_at. Falsch: wer gerade
 *          Level 3 erreicht hatte (5.000 P, naechste Stufe 15.000) sah 33%
 *          statt 0% — er sprang beim Level-Up nie auf null zurueck. Jetzt
 *          kommt der fertig berechnete Wert aus dem Backend
 *          (profile.level_progress, GamificationService v1.7), das den
 *          Fortschritt INNERHALB der Stufe rechnet. Fallback im Frontend
 *          rechnet identisch, falls ein alter Backend-Stand laeuft.
 *       2) Max-Level (Lv8) wird sauber dargestellt: voller Balken +
 *          Hinweis statt 0%-Balken mit "noch 0 Punkte".
 *       3) Neu: Level-Leiter zeigt alle Stufen mit Schwellen — Mitglieder
 *          sehen, was noch kommt, statt nur die naechste Stufe.
 * v2.2: FIX Empty-State Rewards: icon('plus') -> Emoji + Buttons mit auto-width
 *       (icon-SVG ohne max-width hatte beide Buttons auf 50%-Spalten aufgeblaeht)
 * v2.1: + Rewards-Import-Button (Empty-State + Header) analog "Punkte pro Aktion"
 * v2.0: + Tab "🎯 Punkte pro Aktion", Member /rewards neu, Mobile-first
 */

// ═══════════════════════════════════════════════════
// ADMIN: GAMIFICATION
// ═══════════════════════════════════════════════════
async function PageAdminGamification(_, el) {
    Layout.setTitle('Gamification');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
        <h1 class="page-title" style="margin:0">🏆 Gamification</h1>
    </div>
    <div id="gami-stats" class="kpi-grid mb-4">${'<div class="card kpi-card skeleton" style="height:80px"></div>'.repeat(4)}</div>
    <div class="tabs mb-4" id="gami-tabs" style="overflow-x:auto;">
        <button class="tab active" data-tab="earn">🎯 Punkte pro Aktion</button>
        <button class="tab" data-tab="rewards">🎁 Rewards</button>
        <button class="tab" data-tab="leaderboard">🏅 Leaderboard</button>
        <button class="tab" data-tab="award">➕ Manuell vergeben</button>
    </div>
    <div id="gami-content"><div class="skeleton" style="height:300px"></div></div>`;

    const stats = await API.get('/admin/gamification/stats').catch(()=>null);
    document.getElementById('gami-stats').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">Rewards</div><div class="kpi-value">${stats?.total_rewards ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Einlösungen</div><div class="kpi-value">${stats?.total_redemptions ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Punkte vergeben</div><div class="kpi-value">${stats?.total_points_given ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktive Mitglieder</div><div class="kpi-value">${stats?.active_members ?? 0}</div></div>`;

    async function renderTab(tab) {
        const area = document.getElementById('gami-content');
        area.innerHTML = '<div class="skeleton" style="height:200px"></div>';
        if (tab === 'earn') await renderEarnRules(area);
        else if (tab === 'rewards') await renderRewards(area);
        else if (tab === 'leaderboard') await renderLeaderboard(area);
        else if (tab === 'award') renderAwardForm(area);
    }

    // ─── Earn Rules Tab ──────────────────────────────
    async function renderEarnRules(area) {
        let data = await API.get('/admin/gamification/earn-rules').catch(()=>null);
        let rules = data?.rules || [];

        if (!rules.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">🎯</div>
                <h3>Noch keine eigenen Regeln</h3>
                <p class="text-muted">Standard-Regeln (Login, Posts, Kommentare, Kurse) sind aktiv. Klicke unten, um sie für deine Community zu kopieren – dann kannst du Punkte individuell anpassen.</p>
                <button class="btn btn-primary" id="seed-rules-btn">📥 Standard-Regeln übernehmen</button></div>`;
            document.getElementById('seed-rules-btn').addEventListener('click', async () => {
                const res = await API.post('/admin/gamification/seed-rules');
                if (res) { Toast.success(`${res.seeded || 0} Regeln übernommen!`); renderEarnRules(area); }
            });
            return;
        }

        area.innerHTML = `
        <div class="card mb-3"><div class="card-body">
            <p class="text-sm text-muted mb-0">💡 Lege fest, wie viele Punkte Mitglieder für jede Aktion bekommen. Änderungen wirken sofort.</p>
        </div></div>
        <div id="earn-rules-list">${rules.map(r => earnRuleCard(r)).join('')}</div>`;

        function earnRuleCard(r) {
            const active = r.status === 'active';
            return `<div class="card mb-2" data-id="${r.id}" style="border-left:3px solid ${active ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body" style="padding:12px 14px;">
                    <div class="flex items-center gap-3" style="flex-wrap:wrap;">
                        <div style="font-size:24px;flex-shrink:0;">${H.esc(r.icon || '⭐')}</div>
                        <div style="flex:1;min-width:160px;">
                            <div class="font-semibold">${H.esc(r.label)}</div>
                            <div class="text-xs text-muted">${H.esc(r.action_key)}${r.is_once ? ' · einmalig' : (r.max_per_day ? ` · max. ${r.max_per_day}/Tag` : '')}</div>
                        </div>
                        <div class="flex items-center gap-2" style="flex-wrap:wrap;">
                            <input type="number" class="form-input rule-points" min="0" value="${r.points}" style="width:80px;text-align:right;font-weight:700;">
                            <span class="text-sm">Punkte</span>
                            <button class="btn btn-ghost btn-sm rule-toggle" title="${active?'Deaktivieren':'Aktivieren'}">${active?'⏸':'▶️'}</button>
                            <button class="btn btn-primary btn-sm rule-save">💾</button>
                        </div>
                    </div>
                </div>
            </div>`;
        }

        area.querySelectorAll('.rule-save').forEach(btn => btn.addEventListener('click', async (e) => {
            const card = e.target.closest('[data-id]');
            const id = card.dataset.id;
            const pts = parseInt(card.querySelector('.rule-points').value) || 0;
            if (pts < 0) { Toast.error('Punkte dürfen nicht negativ sein.'); return; }
            const res = await API.patch(`/admin/gamification/earn-rules/${id}`, { points: pts });
            if (res) Toast.success('Gespeichert!');
        }));

        area.querySelectorAll('.rule-toggle').forEach(btn => btn.addEventListener('click', async (e) => {
            const card = e.target.closest('[data-id]');
            const id = card.dataset.id;
            const rule = rules.find(r => r.id == id);
            const newStatus = rule.status === 'active' ? 'inactive' : 'active';
            const res = await API.patch(`/admin/gamification/earn-rules/${id}`, { status: newStatus });
            if (res) { Toast.success(newStatus === 'active' ? 'Aktiviert' : 'Deaktiviert'); renderEarnRules(area); }
        }));
    }

    // ─── Rewards Tab ─────────────────────────────────
    async function renderRewards(area) {
        const data = await API.get('/admin/gamification/rewards').catch(()=>null);
        const rewards = data?.rewards || [];

        async function importRewards(silent) {
            if (!silent && !confirm('Standard-Rewards aus der Glulando-Vorlage importieren?\n\nVorhandene Rewards mit gleichem Titel werden übersprungen.')) return;
            const res = await API.post('/admin/gamification/seed-rewards');
            if (res) {
                const msg = res.seeded > 0
                    ? `${res.seeded} Rewards importiert!${res.skipped ? ` (${res.skipped} übersprungen)` : ''}`
                    : 'Keine neuen Rewards – alle bereits vorhanden.';
                Toast.success(msg);
                renderTab('rewards');
            }
        }

        if (!rewards.length) {
            // v2.2: Buttons mit inline width:auto + Emoji statt SVG-icon('plus')
            // (das SVG hatte ohne max-width die Buttons aufgebläht)
            area.innerHTML = `<div class="empty-state"><div class="icon">🎁</div>
                <h3>Noch keine Rewards</h3>
                <p class="text-muted" style="max-width:520px;margin:0 auto 16px;">Importiere die Standard-Vorlage mit 16 fertigen Rewards (Badges, Avatar-Rahmen, Post-Boost, Coach-DM uvm.) oder lege eigene an.</p>
                <div style="display:inline-flex;gap:8px;flex-wrap:wrap;justify-content:center;">
                    <button class="btn btn-primary" id="seed-rewards-btn" style="width:auto;flex:0 0 auto;">📥 Standard-Rewards übernehmen</button>
                    <button class="btn btn-secondary" id="add-reward-btn" style="width:auto;flex:0 0 auto;">➕ Eigener Reward</button>
                </div></div>`;
            document.getElementById('seed-rewards-btn').addEventListener('click', () => importRewards(true));
            document.getElementById('add-reward-btn').addEventListener('click', () => openRewardEditor(null, () => renderTab('rewards')));
            return;
        }

        const typeLabels = { course:'📚 Kurs', webinar:'🎥 Webinar', vsl:'🎬 VSL', asset:'📦 Asset', custom:'✨ Custom',
            badge:'🏅 Badge', avatar_frame:'🖼️ Rahmen', post_boost:'🚀 Post-Boost', coach_dm:'💬 Coach-DM',
            ai_premium:'⚡ AI-Premium', pdf_unlock:'📄 PDF', event_vip:'🎟️ Event-VIP',
            coaching_discount:'💰 Rabatt', multiplier:'✖️ Multiplier', referral_boost:'🔗 Referral',
            super_like:'⭐ Super-Like', space_premium:'🔒 Premium-Space', tool:'🛠️ Tool' };

        area.innerHTML = `
            <div class="flex justify-end gap-2 mb-3" style="flex-wrap:wrap;">
                <button class="btn btn-secondary btn-sm" id="seed-rewards-btn" title="Standard-Rewards aus Glulando-Vorlage importieren">
                    📥 Vorlage importieren
                </button>
                <button class="btn btn-primary btn-sm" id="add-reward-btn">➕ Neuer Reward</button>
            </div>
            ${rewards.map(r => `
            <div class="card mb-2" style="border-left:3px solid ${r.status==='active'?'var(--success)':'var(--border)'};">
                <div class="card-body" style="padding:12px 14px;">
                    <div class="flex justify-between items-center" style="gap:8px;flex-wrap:wrap;">
                        <div style="flex:1;min-width:180px;">
                            <div class="font-semibold">${H.esc(r.title)}</div>
                            <div class="flex gap-2 flex-wrap" style="margin-top:4px;">
                                <span class="badge badge-warning">🪙 ${r.points_cost}</span>
                                <span class="badge badge-info">${typeLabels[r.reward_type]||r.reward_type}</span>
                                <span class="badge badge-${r.status==='active'?'success':'neutral'}">${r.status==='active'?'Aktiv':'Inaktiv'}</span>
                            </div>
                        </div>
                        <div class="flex gap-1">
                            <button class="btn btn-secondary btn-sm edit-rw" data-id="${r.id}">✏️</button>
                            <button class="btn btn-danger btn-sm del-rw" data-id="${r.id}">✕</button>
                        </div>
                    </div>
                </div>
            </div>`).join('')}`;

        document.getElementById('seed-rewards-btn').addEventListener('click', () => importRewards(false));
        document.getElementById('add-reward-btn').addEventListener('click', () => openRewardEditor(null, () => renderTab('rewards')));
        area.querySelectorAll('.edit-rw').forEach(b => b.addEventListener('click', () => openRewardEditor(rewards.find(r=>r.id==b.dataset.id), () => renderTab('rewards'))));
        area.querySelectorAll('.del-rw').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Reward wirklich löschen?')) return;
            await API.del(`/admin/gamification/rewards/${b.dataset.id}`);
            Toast.success('Gelöscht!'); renderTab('rewards');
        }));
    }

    async function renderLeaderboard(area) {
        const data = await API.get('/admin/gamification/leaderboard').catch(()=>null);
        const rows = data?.leaderboard || [];
        if (!rows.length) { area.innerHTML = '<div class="empty-state"><div class="icon">🏅</div><h3>Noch keine Punktedaten</h3></div>'; return; }
        area.innerHTML = `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>#</th><th>Mitglied</th><th style="text-align:right;">Punkte</th></tr></thead>
            <tbody>${rows.map((r,i) => `<tr>
                <td style="font-weight:700;color:${i<3?'#F59E0B':'inherit'};">${i<3?['🥇','🥈','🥉'][i]:i+1}</td>
                <td class="font-semibold">${H.esc(r.name||'-')}</td>
                <td style="text-align:right;font-weight:700;">${r.total_points}</td>
            </tr>`).join('')}</tbody></table></div></div>`;
    }

    function renderAwardForm(area) {
        area.innerHTML = `<div class="card"><div class="card-body" style="max-width:500px;">
            <h3 class="mb-4">➕ Punkte manuell vergeben</h3>
            <div class="form-group"><label class="form-label">Mitglied-ID</label>
                <input class="form-input" id="aw-user" type="number" placeholder="User-ID"></div>
            <div class="form-group"><label class="form-label">Punkte</label>
                <input class="form-input" id="aw-points" type="number" value="100" min="1"></div>
            <div class="form-group"><label class="form-label">Grund</label>
                <input class="form-input" id="aw-reason" placeholder="z.B. Bonus für Engagement"></div>
            <button class="btn btn-primary" id="aw-submit">Punkte vergeben</button>
        </div></div>`;
        document.getElementById('aw-submit').addEventListener('click', async () => {
            const userId = parseInt(document.getElementById('aw-user').value);
            const points = parseInt(document.getElementById('aw-points').value);
            const reason = document.getElementById('aw-reason').value.trim();
            if (!userId || !points) { Toast.error('User-ID und Punkte sind Pflicht.'); return; }
            const res = await API.post('/admin/gamification/award-points', { user_id: userId, points, reason });
            if (res) Toast.success(`${points} Punkte vergeben!`);
        });
    }

    document.getElementById('gami-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#gami-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    // v2.5: async — laedt bei Bedarf die Tool-Liste fuer das "tool"-Dropdown.
    async function openRewardEditor(existing, onSave) {
        const isEdit = !!existing;

        // Tools nur laden, wenn wir sie brauchen koennten (immer, damit der
        // Wechsel auf "Tool" sofort reagiert). Fail-silent -> leeres Array.
        const toolData = await API.get('/admin/gamification/tools-list').catch(()=>null);
        const tools = toolData?.tools || [];

        const curType = existing?.reward_type || 'custom';
        const curRef  = existing?.reward_reference_id != null ? String(existing.reward_reference_id) : '';

        const toolOptions = tools.map(t =>
            `<option value="${t.id}" ${curRef==String(t.id)?'selected':''}>${H.esc(t.title)}${t.is_paid==1?` (${t.price_eur}€)`:''}</option>`
        ).join('');

        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal" style="max-width:560px;">
            <div class="modal-header"><h2>${isEdit?'✏️ Reward bearbeiten':'🎁 Neuer Reward'}</h2>
                <button class="btn btn-ghost btn-sm modal-close">${icon('close')}</button></div>
            <div class="modal-body">
                <div class="form-group"><label class="form-label">Titel *</label><input class="form-input" id="rw-title" value="${H.esc(existing?.title||'')}"></div>
                <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-textarea" id="rw-desc" rows="2">${H.esc(existing?.description||'')}</textarea></div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Punkte-Kosten *</label><input class="form-input" id="rw-cost" type="number" min="1" value="${existing?.points_cost||100}"></div>
                    <div class="form-group"><label class="form-label">Typ</label><select class="form-select" id="rw-type">
                        <option value="tool" ${curType==='tool'?'selected':''}>🛠️ Tool</option>
                        <option value="course" ${curType==='course'?'selected':''}>📚 Kurs</option>
                        <option value="custom" ${curType==='custom'?'selected':''}>✨ Custom</option>
                    </select></div>
                </div>
                <div class="form-group" id="rw-tool-wrap" style="display:${curType==='tool'?'block':'none'};">
                    <label class="form-label">Welches Tool freischalten? *</label>
                    <select class="form-select" id="rw-tool">
                        ${tools.length ? toolOptions : '<option value="">Keine aktiven Tools vorhanden</option>'}
                    </select>
                    <p class="text-xs text-muted" style="margin:6px 0 0;">Das Mitglied schaltet dieses Tool mit Punkten frei – zusätzlich zum Digistore24-Verkauf.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-close">Abbrechen</button>
                <button class="btn btn-primary" id="rw-save">${isEdit?'Speichern':'Erstellen'}</button>
            </div></div>`;
        document.body.appendChild(modal);
        modal.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => modal.remove()));
        modal.addEventListener('click', (e) => { if (e.target === modal) modal.remove(); });

        // Tool-Dropdown nur bei Typ "tool" zeigen
        const typeSel = modal.querySelector('#rw-type');
        const toolWrap = modal.querySelector('#rw-tool-wrap');
        typeSel.addEventListener('change', () => {
            toolWrap.style.display = typeSel.value === 'tool' ? 'block' : 'none';
        });

        modal.querySelector('#rw-save').addEventListener('click', async () => {
            const type = typeSel.value;
            const payload = {
                title: modal.querySelector('#rw-title').value.trim(),
                description: modal.querySelector('#rw-desc').value.trim(),
                points_cost: parseInt(modal.querySelector('#rw-cost').value) || 100,
                reward_type: type,
            };
            if (!payload.title) { Toast.error('Titel ist Pflicht.'); return; }

            if (type === 'tool') {
                const toolId = modal.querySelector('#rw-tool').value;
                if (!toolId) { Toast.error('Bitte ein Tool auswählen.'); return; }
                payload.reward_reference_id = parseInt(toolId);
            } else {
                // Referenz loeschen, wenn kein tool-Typ (verhindert Alt-Referenz)
                payload.reward_reference_id = null;
            }

            const res = isEdit
                ? await API.patch(`/admin/gamification/rewards/${existing.id}`, payload)
                : await API.post('/admin/gamification/rewards', payload);
            if (res) { Toast.success(isEdit?'Gespeichert!':'Erstellt!'); modal.remove(); onSave(); }
        });
    }

    renderTab('earn');
}

// ═══════════════════════════════════════════════════
// MEMBER: /rewards — Punktestand + Earn-Rules-Übersicht
// ═══════════════════════════════════════════════════

// v2.3: Level-Leiter fuer die Uebersicht. Muss zu GamificationService::LEVELS
// passen. Wird nur zur ANZEIGE genutzt — die Einstufung selbst macht immer
// das Backend, damit es keine zwei Wahrheiten gibt.
const GL_LEVEL_LADDER = [
    { lv:1, name:'Einsteiger',            min:0 },
    { lv:2, name:'Content Creator',       min:1000 },
    { lv:3, name:'Digitaler Unternehmer', min:5000 },
    { lv:4, name:'Online-Profi',          min:15000 },
    { lv:5, name:'Business-Veteran',      min:40000 },
    { lv:6, name:'Mentor',                min:80000 },
    { lv:7, name:'Legende',               min:150000 },
    { lv:8, name:'Hall of Fame',          min:300000 },
];

function glFmtPoints(n) {
    return (parseInt(n,10)||0).toLocaleString('de-DE');
}

async function PageMemberGamification(_, el) {
    Layout.setTitle('Punkte');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const [profile, earn] = await Promise.all([
        API.get('/gamification/profile').catch(()=>null),
        API.get('/gamification/earn-rules').catch(()=>null),
    ]);

    const balance   = profile?.balance ?? 0;
    const level     = profile?.level ?? 1;
    const levelName = profile?.level_name || 'Einsteiger';
    const streak    = profile?.streak_days || 0;
    const rules     = earn?.rules || [];

    const maxLevel = profile?.max_level ?? GL_LEVEL_LADDER[GL_LEVEL_LADDER.length-1].lv;
    // is_max_level kann false sein -> nicht mit ?? pruefen, sondern explizit
    const isMax = (profile && typeof profile.is_max_level === 'boolean')
        ? profile.is_max_level
        : (level >= maxLevel);

    // v2.3.1: Faellt das Backend aus, MUSS nextAt aus der Leiter kommen.
    // Sonst greift unten der Zweig "!nextAt" und setzt progress=100 —
    // ein neuer Nutzer saehe bei 0 Punkten einen vollen Balken.
    const ladderNext = GL_LEVEL_LADDER.find(l => l.lv === level + 1)?.min ?? null;
    const nextAt   = profile?.next_level_at ?? (isMax ? null : ladderNext);
    const nextName = profile?.next_level_name
        || GL_LEVEL_LADDER.find(l => l.lv === level + 1)?.name
        || null;

    // v2.3: Fortschritt kommt fertig aus dem Backend (v1.7). Fallback rechnet
    // identisch — INNERHALB der Stufe, nicht balance/nextAt (alter Fehler).
    let progress, toNext;
    if (typeof profile?.level_progress === 'number') {
        progress = Math.min(100, Math.max(0, profile.level_progress));
        toNext   = profile?.points_to_next ?? 0;
    } else if (isMax || !nextAt) {
        progress = 100; toNext = 0;
    } else {
        const levelMin = profile?.level_min_at
            ?? (GL_LEVEL_LADDER.find(l => l.lv === level)?.min ?? 0);
        const span = Math.max(1, nextAt - levelMin);
        const done = Math.max(0, balance - levelMin);
        progress = Math.min(100, Math.max(0, Math.round(done / span * 100)));
        toNext   = Math.max(0, nextAt - balance);
    }

    const ladderRows = GL_LEVEL_LADDER.map(l => {
        const done    = level > l.lv;
        const current = level === l.lv;
        const bg   = current ? 'rgba(0,168,132,.08)' : 'transparent';
        const mark = done ? '✅' : (current ? '📍' : '🔒');
        const col  = current ? 'var(--success)' : (done ? 'var(--text)' : 'var(--text-muted)');
        return `<div class="flex items-center" style="padding:10px 14px;gap:10px;background:${bg};${l.lv<GL_LEVEL_LADDER.length?'border-bottom:1px solid var(--border);':''}">
            <div style="font-size:15px;flex-shrink:0;width:22px;text-align:center;">${mark}</div>
            <div style="flex:1;min-width:0;">
                <div style="font-size:13px;font-weight:${current?'800':'600'};color:${col};">
                    Lv ${l.lv} · ${H.esc(l.name)}${current?' <span style="font-size:11px;font-weight:700;">(du)</span>':''}
                </div>
            </div>
            <div class="text-xs" style="flex-shrink:0;color:${col};font-weight:700;">
                ${l.min === 0 ? 'Start' : 'ab ' + glFmtPoints(l.min)}
            </div>
        </div>`;
    }).join('');

    el.innerHTML = `
    <div style="max-width:680px;margin:0 auto;padding:0 12px;">
        <h1 class="page-title" style="text-align:center;margin-bottom:8px;">🪙 Deine Punkte</h1>

        <div class="card mb-4" style="text-align:center;padding:32px 20px;background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;border:none;">
            <div style="font-size:13px;opacity:.9;letter-spacing:.5px;text-transform:uppercase;">Punktestand</div>
            <div style="font-size:56px;font-weight:800;line-height:1;margin:8px 0;">${glFmtPoints(balance)}</div>
            <div style="font-size:14px;opacity:.95;margin-bottom:14px;">
                Level ${level} · ${H.esc(levelName)}${streak>0?` · 🔥 ${streak} Tage`:''}
            </div>

            <div style="background:rgba(255,255,255,.25);border-radius:8px;height:8px;overflow:hidden;margin:0 auto;max-width:280px;">
                <div style="background:#fff;height:100%;width:${progress}%;transition:width .4s;"></div>
            </div>

            ${isMax ? `
                <div style="font-size:12px;opacity:.95;margin-top:8px;">
                    👑 Höchstes Level erreicht — Hall of Fame
                </div>
            ` : `
                <div style="font-size:12px;opacity:.9;margin-top:8px;">
                    Noch ${glFmtPoints(toNext)} Punkte bis Level ${level+1}${nextName?' · '+H.esc(nextName):''}
                </div>
                <div style="font-size:11px;opacity:.75;margin-top:3px;">${progress}% geschafft</div>
            `}
        </div>

        <div class="card mb-4"><div class="card-body" style="padding:0;">
            <div style="padding:14px 16px;border-bottom:1px solid var(--border);">
                <h3 style="margin:0 0 4px 0;font-size:16px;">🏆 Deine Stufen</h3>
                <p class="text-sm text-muted" style="margin:0;">Jede Stufe braucht mehr Einsatz als die vorherige.</p>
            </div>
            ${ladderRows}
        </div></div>

        <div class="card mb-3"><div class="card-body" style="padding:14px 16px;">
            <h3 style="margin:0 0 4px 0;font-size:16px;">🎯 So bekommst du Punkte</h3>
            <p class="text-sm text-muted" style="margin:0;">Sei aktiv in der Community – jede Aktion zählt.</p>
        </div></div>

        ${rules.length ? `<div class="card"><div class="card-body" style="padding:0;">
            ${rules.map((r,i) => `
                <div class="flex items-center" style="padding:12px 14px;${i<rules.length-1?'border-bottom:1px solid var(--border);':''}gap:12px;">
                    <div style="font-size:22px;flex-shrink:0;">${H.esc(r.icon||'⭐')}</div>
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold" style="font-size:14px;">${H.esc(r.label)}</div>
                        ${r.is_once ? '<div class="text-xs text-muted">einmalig</div>' : (r.max_per_day ? `<div class="text-xs text-muted">max. ${r.max_per_day}/Tag</div>` : '')}
                    </div>
                    <div class="badge badge-warning" style="font-weight:700;flex-shrink:0;">+${r.points}</div>
                </div>
            `).join('')}
        </div></div>` : '<div class="empty-state"><h3>Noch keine Regeln aktiv</h3></div>'}

        <div class="card mt-4" style="background:var(--bg-secondary);border:1px dashed var(--border);">
            <div class="card-body" style="text-align:center;padding:18px;">
                <div style="font-size:28px;margin-bottom:6px;">🎁</div>
                <div class="font-semibold" style="margin-bottom:4px;">Punkte einlösen – bald verfügbar</div>
                <div class="text-sm text-muted">Demnächst kannst du deine Punkte für Videokurse und exklusive Inhalte einlösen.</div>
            </div>
        </div>
    </div>`;
}

// ═══════════════════════════════════════════════════
// ROUTES REGISTRIEREN
// ═══════════════════════════════════════════════════
Router.add('/admin/gamification', PageAdminGamification, { auth: true, admin: true });
Router.add('/rewards', PageMemberGamification, { auth: true });
