/**
 * glulando SPA — ContentFlow Auto-Pilot v1.0
 * KI erstellt komplette Content-Strategie + generiert alle Medien
 * 3-Step Wizard: Konfiguration → Plan prüfen → Ausführung mit Live-Fortschritt
 */

window.ContentFlowAutoPilot = {
    plan: [],
    summary: {},
    createdIds: [],

    open() {
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'acf-ap-overlay';
        ov.innerHTML = `
        <div class="modal" style="max-width:600px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center"><h2 style="margin:0;font-size:18px;">🚀 Auto-Pilot</h2><button class="btn btn-ghost" onclick="document.getElementById('acf-ap-overlay').remove()">✕</button></div>
            <div class="modal-body" style="padding:16px;" id="acf-ap-body"></div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        this.showStep1();
    },

    showStep1() {
        const b = document.getElementById('acf-ap-body');
        b.innerHTML = `
        <p class="text-muted mb-3">Die KI erstellt eine komplette Content-Strategie mit Bildern, Videos, Captions und Hashtags — fix und fertig zum Posten.</p>
        <div class="form-group"><label class="form-label">Nische / Thema</label><input class="form-input" id="ap-niche" value="${H.esc(State.webapp?.niche||'')}" placeholder="z.B. Fitness-Coaching, Online-Marketing"></div>
        <div class="form-group"><label class="form-label">Plattformen</label>
            <div class="flex gap-2 flex-wrap" id="ap-platforms">
                ${['instagram','facebook','tiktok','youtube','linkedin','twitter','pinterest'].map(p => `<label class="flex items-center gap-1" style="cursor:pointer;"><input type="checkbox" value="${p}" ${p==='instagram'?'checked':''}> ${p.charAt(0).toUpperCase()+p.slice(1)}</label>`).join('')}
            </div>
        </div>
        <div class="grid-2" style="gap:8px;">
            <div class="form-group"><label class="form-label">Zeitraum</label><select class="form-select" id="ap-days"><option value="7">1 Woche</option><option value="14" selected>2 Wochen</option><option value="21">3 Wochen</option><option value="30">1 Monat</option></select></div>
            <div class="form-group"><label class="form-label">Posts/Woche</label><select class="form-select" id="ap-ppw"><option value="3">3 Posts</option><option value="5" selected>5 Posts</option><option value="7">7 Posts (täglich)</option><option value="10">10 Posts</option><option value="14">14 Posts (2x täglich)</option></select></div>
        </div>
        <div class="form-group"><label class="form-label">Tonalität</label><select class="form-select" id="ap-tone"><option>Professionell und motivierend</option><option>Locker und unterhaltsam</option><option>Seriös und vertrauenswürdig</option><option>Persönlich und authentisch</option><option>Energetisch und inspirierend</option></select></div>
        <div class="form-group"><label class="form-label">Ziel</label><select class="form-select" id="ap-goals"><option>Reichweite und Engagement steigern</option><option>Leads und E-Mail-Adressen generieren</option><option>Produkt/Kurs verkaufen</option><option>Community aufbauen</option><option>Expertise und Vertrauen zeigen</option></select></div>
        <button class="btn btn-primary w-full mt-3" id="ap-plan-btn">🤖 Strategie erstellen lassen</button>`;

        document.getElementById('ap-plan-btn').addEventListener('click', () => this.createPlan());
    },

    async createPlan() {
        const btn = document.getElementById('ap-plan-btn');
        const platforms = [...document.querySelectorAll('#ap-platforms input:checked')].map(c => c.value);
        if (!platforms.length) { Toast.error('Mindestens 1 Plattform wählen'); return; }
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> KI plant Strategie... (15-30 Sek.)';

        const res = await API.post('/content-calendar/autopilot/plan', {
            niche: document.getElementById('ap-niche').value || 'Online-Business',
            platforms, days: parseInt(document.getElementById('ap-days').value),
            posts_per_week: parseInt(document.getElementById('ap-ppw').value),
            tone: document.getElementById('ap-tone').value,
            goals: document.getElementById('ap-goals').value,
        });

        if (!res?.plan?.length) { btn.disabled = false; btn.innerHTML = '🤖 Strategie erstellen lassen'; Toast.error('Fehler bei der Planung'); return; }
        this.plan = res.plan; this.summary = res.summary;
        this.showStep2();
    },

    showStep2() {
        const b = document.getElementById('acf-ap-body');
        const s = this.summary;
        const platformColors = { instagram:'#E1306C', facebook:'#1877F2', linkedin:'#0A66C2', tiktok:'#000', youtube:'#FF0000', twitter:'#1DA1F2', pinterest:'#E60023' };

        b.innerHTML = `
        <div class="card mb-3" style="background:var(--primary-light,rgba(37,99,235,0.06));padding:12px;border-radius:8px;">
            <div class="font-semibold mb-2">📊 Strategie-Übersicht</div>
            <div class="grid-2" style="gap:4px;font-size:13px;">
                <div>📅 ${s.total_posts} Posts geplant</div><div>🖼️ ${s.images} Bilder + 🎬 ${s.videos} Videos</div>
                <div>📆 ${s.date_range}</div><div>💎 ~${s.estimated_credits} Credits geschätzt</div>
            </div>
            <div class="flex gap-1 flex-wrap mt-2">${s.platforms.map(p => `<span class="badge" style="background:${platformColors[p]||'#666'};color:#fff;font-size:11px;">${p}</span>`).join('')}</div>
        </div>
        <div style="max-height:340px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:8px;" id="ap-plan-list">
            ${this.plan.map((item, idx) => `
            <div class="flex gap-2 items-start mb-2 pb-2" style="border-bottom:1px solid var(--border);font-size:13px;">
                <input type="checkbox" checked data-idx="${idx}" class="ap-check" style="margin-top:3px;">
                <div style="flex:1;min-width:0;">
                    <div class="font-semibold">${H.esc(item.title)}</div>
                    <div class="flex gap-1 flex-wrap mt-1">
                        <span class="badge" style="background:${platformColors[item.platform]||'#666'};color:#fff;font-size:10px;">${item.platform}</span>
                        <span class="text-xs text-muted">${item.date} ${item.time||''}</span>
                        <span class="text-xs">${item.media_type==='video'?'🎬':'🖼️'} ${item.format}</span>
                    </div>
                    ${item.headline ? `<div class="text-xs mt-1" style="color:var(--primary);">„${H.esc(item.headline)}"</div>` : ''}
                </div>
            </div>`).join('')}
        </div>
        <div class="flex gap-2 mt-3">
            <button class="btn btn-ghost flex-1" id="ap-back">← Zurück</button>
            <button class="btn btn-primary flex-1" id="ap-exec-btn">🚀 Alles generieren (${s.estimated_credits} Credits)</button>
        </div>`;

        document.getElementById('ap-back').addEventListener('click', () => this.showStep1());
        document.getElementById('ap-exec-btn').addEventListener('click', () => this.executePlan());
    },

    async executePlan() {
        const checked = [...document.querySelectorAll('.ap-check:checked')].map(c => parseInt(c.dataset.idx));
        const selected = checked.map(i => this.plan[i]).filter(Boolean);
        if (!selected.length) { Toast.error('Keine Posts ausgewählt'); return; }

        const b = document.getElementById('acf-ap-body');
        this.createdIds = [];
        const total = selected.length;

        b.innerHTML = `
        <div class="text-center mb-4"><h3 style="margin:0;">⚡ Auto-Pilot läuft</h3><p class="text-muted">KI generiert ${total} Posts mit Medien...</p></div>
        <div style="background:var(--bg-secondary);border-radius:8px;padding:12px;" id="ap-progress">
            <div style="height:8px;background:var(--border);border-radius:4px;overflow:hidden;margin-bottom:12px;">
                <div id="ap-bar" style="height:100%;background:var(--primary);width:0%;transition:width .3s;border-radius:4px;"></div>
            </div>
            <div id="ap-status" class="text-sm text-center">0 / ${total} — Starte...</div>
        </div>
        <div id="ap-log" style="max-height:260px;overflow-y:auto;margin-top:12px;font-size:12px;"></div>`;

        for (let i = 0; i < selected.length; i++) {
            const item = selected[i];
            const pct = Math.round(((i) / total) * 100);
            document.getElementById('ap-bar').style.width = pct + '%';
            document.getElementById('ap-status').innerHTML = `${i + 1} / ${total} — ${item.media_type === 'video' ? '🎬' : '🖼️'} ${H.esc(item.title)}`;

            const res = await API.post('/content-calendar/autopilot/execute-item', { item });

            const log = document.getElementById('ap-log');
            if (res?.id) {
                this.createdIds.push(res.id);
                const preview = res.media_urls?.length ? `<img src="${H.esc(res.media_urls[0])}" style="width:32px;height:32px;border-radius:4px;object-fit:cover;">` : '✅';
                log.insertAdjacentHTML('afterbegin', `<div class="flex gap-2 items-center mb-1">${preview} <span>${H.esc(item.title)}</span> <span class="text-muted">(${res.credits_used} Cr)</span></div>`);
            } else {
                log.insertAdjacentHTML('afterbegin', `<div class="flex gap-2 items-center mb-1">❌ <span>${H.esc(item.title)} — Fehler</span></div>`);
            }
        }

        // Fertig
        document.getElementById('ap-bar').style.width = '100%';
        const totalCredits = this.createdIds.length; // approx
        document.getElementById('ap-status').innerHTML = `✅ Fertig! ${this.createdIds.length}/${total} Posts erstellt`;
        document.getElementById('ap-log').insertAdjacentHTML('afterbegin', `
            <div style="background:var(--success-light,rgba(16,185,129,0.08));padding:8px;border-radius:6px;margin-bottom:8px;">
                <strong>🎉 Auto-Pilot abgeschlossen!</strong><br>
                <span class="text-sm">${this.createdIds.length} Posts mit Medien im Kalender eingeplant.</span>
            </div>`);

        // Buttons
        const btnArea = document.createElement('div');
        btnArea.className = 'flex gap-2 mt-3';
        btnArea.innerHTML = `<button class="btn btn-secondary flex-1" id="ap-to-calendar">📅 Zum Kalender</button><button class="btn btn-ghost flex-1" id="ap-close-done">Schließen</button>`;
        b.appendChild(btnArea);

        document.getElementById('ap-to-calendar').addEventListener('click', () => {
            document.getElementById('acf-ap-overlay')?.remove();
            // Kalender-View aktivieren
            document.querySelector('.acf-view[data-view="calendar"]')?.click();
        });
        document.getElementById('ap-close-done').addEventListener('click', () => {
            document.getElementById('acf-ap-overlay')?.remove();
            // Content-Liste neu laden
            if (typeof loadContent === 'function') loadContent();
        });
    },
};
