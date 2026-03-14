/**
 * glulando SPA — ContentFlow Auto-Pilot v2.1
 * FIX: Plattform-Chips statt hässlicher Checkboxen
 * REGEL: < 300 Zeilen!
 */

window.ContentFlowAutoPilot = {
    plan: [], summary: {}, results: [], totalCreditsUsed: 0,

    platformMeta: {
        instagram: { icon: '📸', color: '#E1306C', label: 'Instagram' },
        facebook:  { icon: '📘', color: '#1877F2', label: 'Facebook' },
        tiktok:    { icon: '🎵', color: '#000000', label: 'TikTok' },
        youtube:   { icon: '▶️', color: '#FF0000', label: 'YouTube' },
        linkedin:  { icon: '💼', color: '#0A66C2', label: 'LinkedIn' },
        twitter:   { icon: '𝕏', color: '#1DA1F2', label: 'Twitter/X' },
        pinterest: { icon: '📌', color: '#E60023', label: 'Pinterest' },
    },

    open() {
        this.plan = []; this.summary = {}; this.results = []; this.totalCreditsUsed = 0;
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'acf-ap-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:620px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center"><h2 style="margin:0;font-size:18px;">🚀 Auto-Pilot</h2><button class="btn btn-ghost" onclick="document.getElementById('acf-ap-overlay').remove()">✕</button></div>
            <div class="modal-body" style="padding:16px;" id="acf-ap-body"></div></div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        this.showStep1();
    },

    showStep1() {
        const b = document.getElementById('acf-ap-body');
        const chips = Object.entries(this.platformMeta).map(([k, v]) =>
            `<button type="button" class="ap-chip" data-platform="${k}" data-active="${k==='instagram'?'true':'false'}"
                style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:20px;border:2px solid ${k==='instagram'?v.color:'var(--border)'};
                background:${k==='instagram'?v.color+'14':'transparent'};cursor:pointer;font-size:13px;font-weight:500;transition:all .2s;color:${k==='instagram'?v.color:'var(--text-secondary)'};">
                <span style="font-size:16px;">${v.icon}</span>${v.label}</button>`
        ).join('');

        b.innerHTML = `
        <p class="text-muted mb-3" style="font-size:14px;">Die KI erstellt eine komplette Content-Strategie mit Bildern, Videos, Captions und Hashtags — fix und fertig zum Posten.</p>
        <div class="form-group"><label class="form-label">Nische / Thema</label><input class="form-input" id="ap-niche" value="${H.esc(State.webapp?.niche||'')}" placeholder="z.B. Fitness-Coaching"></div>
        <div class="form-group"><label class="form-label">Plattformen wählen</label>
            <div class="flex gap-2 flex-wrap" id="ap-platforms" style="margin-top:4px;">${chips}</div></div>
        <div class="grid-2" style="gap:8px;">
            <div class="form-group"><label class="form-label">Zeitraum</label><select class="form-select" id="ap-days"><option value="7">1 Woche</option><option value="14" selected>2 Wochen</option><option value="21">3 Wochen</option><option value="30">1 Monat</option></select></div>
            <div class="form-group"><label class="form-label">Posts/Woche</label><select class="form-select" id="ap-ppw"><option value="3">3</option><option value="5" selected>5</option><option value="7">7 (täglich)</option><option value="10">10</option><option value="14">14</option></select></div></div>
        <div class="form-group"><label class="form-label">Tonalität</label><select class="form-select" id="ap-tone"><option>Professionell und motivierend</option><option>Locker und unterhaltsam</option><option>Seriös und vertrauenswürdig</option><option>Persönlich und authentisch</option><option>Energetisch und inspirierend</option></select></div>
        <div class="form-group"><label class="form-label">Ziel</label><select class="form-select" id="ap-goals"><option>Reichweite und Engagement steigern</option><option>Leads generieren</option><option>Produkt/Kurs verkaufen</option><option>Community aufbauen</option><option>Expertise zeigen</option></select></div>
        <button class="btn btn-primary w-full mt-3" id="ap-plan-btn">🤖 Strategie erstellen lassen</button>`;

        // Chip Toggle Logic
        document.querySelectorAll('.ap-chip').forEach(chip => {
            chip.addEventListener('click', () => {
                const p = chip.dataset.platform;
                const meta = this.platformMeta[p];
                const active = chip.dataset.active !== 'true';
                chip.dataset.active = active;
                chip.style.borderColor = active ? meta.color : 'var(--border)';
                chip.style.background = active ? meta.color + '14' : 'transparent';
                chip.style.color = active ? meta.color : 'var(--text-secondary)';
            });
        });

        document.getElementById('ap-plan-btn').addEventListener('click', () => this.createPlan());
    },

    getSelectedPlatforms() {
        return [...document.querySelectorAll('.ap-chip[data-active="true"]')].map(c => c.dataset.platform);
    },

    async createPlan() {
        const btn = document.getElementById('ap-plan-btn');
        const platforms = this.getSelectedPlatforms();
        if (!platforms.length) { Toast.error('Mindestens 1 Plattform wählen'); return; }
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> KI plant... (15-30s)';
        const res = await API.post('/content-calendar/autopilot/plan', { niche: document.getElementById('ap-niche').value||'Online-Business', platforms, days: parseInt(document.getElementById('ap-days').value), posts_per_week: parseInt(document.getElementById('ap-ppw').value), tone: document.getElementById('ap-tone').value, goals: document.getElementById('ap-goals').value });
        if (!res?.plan?.length) { btn.disabled = false; btn.innerHTML = '🤖 Strategie erstellen lassen'; Toast.error('Fehler'); return; }
        this.plan = res.plan; this.summary = res.summary;
        this.showStep2();
    },

    async showStep2() {
        const b = document.getElementById('acf-ap-body');
        const s = this.summary;
        const pc = Object.fromEntries(Object.entries(this.platformMeta).map(([k,v]) => [k, v.color]));

        const balRes = await API.get('/credits/balance');
        const balance = balRes?.balance ?? balRes?.credits ?? 0;
        const enough = balance >= s.estimated_credits;
        const creditWarn = !enough ? `<div style="background:rgba(239,68,68,0.08);border:1px solid rgba(239,68,68,0.3);padding:8px;border-radius:6px;margin-top:8px;font-size:13px;">⚠️ <strong>Nicht genug Credits!</strong> Du hast ${balance}, brauchst ~${s.estimated_credits}. <a href="#" onclick="Router.navigate('/admin/credits');document.getElementById('acf-ap-overlay')?.remove();" style="color:var(--primary);">Credits kaufen →</a></div>` : '';

        b.innerHTML = `
        <div class="card mb-3" style="background:var(--primary-light,rgba(37,99,235,0.06));padding:12px;border-radius:8px;">
            <div class="font-semibold mb-2">📊 Strategie-Übersicht</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;font-size:13px;">
                <div>📅 ${s.total_posts} Posts</div><div>🖼️ ${s.images} Bilder + 🎬 ${s.videos} Videos</div>
                <div>📆 ${s.date_range}</div><div>💎 ~${s.estimated_credits} Credits benötigt</div>
            </div>
            <div class="flex gap-1 flex-wrap mt-2">${s.platforms.map(p=>`<span class="badge" style="background:${pc[p]||'#666'};color:#fff;font-size:10px;">${p}</span>`).join('')}</div>
            <div style="margin-top:8px;padding:6px 10px;border-radius:6px;font-size:13px;background:${enough?'rgba(16,185,129,0.08)':'rgba(239,68,68,0.08)'};">
                💰 Guthaben: <strong>${balance} Credits</strong> ${enough?'✅':'❌ Nicht genug'}
            </div>${creditWarn}
        </div>
        <div style="max-height:300px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:8px;" id="ap-plan-list">
            ${this.plan.map((item, idx) => `
            <div class="flex gap-2 items-start mb-2 pb-2" style="border-bottom:1px solid var(--border);font-size:13px;">
                <input type="checkbox" checked data-idx="${idx}" class="ap-check" style="margin-top:3px;">
                <div style="flex:1;min-width:0;">
                    <div class="font-semibold">${H.esc(item.title)}</div>
                    <div class="flex gap-1 flex-wrap mt-1">
                        <span class="badge" style="background:${pc[item.platform]||'#666'};color:#fff;font-size:10px;">${item.platform}</span>
                        <span class="text-xs text-muted">${item.date} ${item.time||''}</span>
                        <span class="text-xs">${item.media_type==='video'?'🎬 Video (3Cr)':'🖼️ Bild (1Cr)'}</span>
                    </div>
                    ${item.headline?`<div class="text-xs mt-1" style="color:var(--primary);">„${H.esc(item.headline)}"</div>`:''}
                </div></div>`).join('')}
        </div>
        <div class="flex gap-2 mt-3">
            <button class="btn btn-ghost flex-1" id="ap-back">← Zurück</button>
            <button class="btn btn-primary flex-1" id="ap-exec-btn" ${!enough?'disabled':''}> 🚀 Generieren (~${s.estimated_credits} Cr)</button>
        </div>`;
        document.getElementById('ap-back').addEventListener('click', () => this.showStep1());
        document.getElementById('ap-exec-btn').addEventListener('click', () => this.executePlan());
    },

    async executePlan() {
        const checked = [...document.querySelectorAll('.ap-check:checked')].map(c => parseInt(c.dataset.idx));
        const selected = checked.map(i => this.plan[i]).filter(Boolean);
        if (!selected.length) { Toast.error('Keine Posts'); return; }
        const b = document.getElementById('acf-ap-body');
        this.results = []; this.totalCreditsUsed = 0;
        const total = selected.length;
        b.innerHTML = `
        <div class="text-center mb-3"><h3 style="margin:0;">⚡ Auto-Pilot läuft</h3><p class="text-muted mb-0">KI generiert ${total} Posts mit Medien...</p></div>
        <div style="background:var(--bg-secondary);border-radius:8px;padding:10px;">
            <div style="height:8px;background:var(--border);border-radius:4px;overflow:hidden;">
                <div id="ap-bar" style="height:100%;background:var(--primary);width:0%;transition:width .3s;border-radius:4px;"></div></div>
            <div class="flex justify-between mt-2" style="font-size:12px;">
                <span id="ap-status">0/${total}</span>
                <span id="ap-credits-live">💎 0 Credits verbraucht</span>
            </div></div>
        <div id="ap-log" style="max-height:220px;overflow-y:auto;margin-top:8px;font-size:12px;"></div>`;

        for (let i = 0; i < selected.length; i++) {
            const item = selected[i];
            document.getElementById('ap-bar').style.width = Math.round((i/total)*100)+'%';
            document.getElementById('ap-status').innerHTML = `${i+1}/${total} — ${item.media_type==='video'?'🎬':'🖼️'} ${H.esc(H.truncate(item.title,30))}`;
            const res = await API.post('/content-calendar/autopilot/execute-item', { item });
            const log = document.getElementById('ap-log');
            if (res?.id) {
                this.totalCreditsUsed += (res.credits_used||0);
                this.results.push({ ...item, id: res.id, media_urls: res.media_urls||[], credits: res.credits_used||0, scheduled_at: res.scheduled_at });
                const thumb = res.media_urls?.length ? `<img src="${H.esc(res.media_urls[0])}" style="width:36px;height:36px;border-radius:4px;object-fit:cover;">` : '✅';
                log.insertAdjacentHTML('afterbegin', `<div class="flex gap-2 items-center mb-1">${thumb} <span style="flex:1;">${H.esc(H.truncate(item.title,28))}</span><span class="text-muted">${res.credits_used}Cr</span></div>`);
            } else {
                log.insertAdjacentHTML('afterbegin', `<div class="flex gap-2 items-center mb-1">❌ ${H.esc(H.truncate(item.title,30))}</div>`);
            }
            document.getElementById('ap-credits-live').innerHTML = `💎 ${this.totalCreditsUsed} Credits verbraucht`;
        }
        document.getElementById('ap-bar').style.width = '100%';
        document.getElementById('ap-status').innerHTML = `✅ ${this.results.length}/${total} fertig`;
        this.showStep4();
    },

    showStep4() {
        const b = document.getElementById('acf-ap-body');
        const pc = Object.fromEntries(Object.entries(this.platformMeta).map(([k,v]) => [k, v.color]));
        let galleryHtml = this.results.map(r => {
            const url = r.media_urls?.[0] || '';
            const isVideo = r.media_type === 'video';
            const isVertical = r.format?.includes('reel')||r.format?.includes('story')||r.format?.includes('tiktok')||r.format?.includes('short');
            const mediaEl = url ? (isVideo
                ? `<video src="${H.esc(url)}" style="width:100%;aspect-ratio:${isVertical?'9/16':'16/9'};border-radius:8px;object-fit:cover;" controls muted playsinline></video>`
                : `<img src="${H.esc(url)}" style="width:100%;border-radius:8px;object-fit:cover;">`)
                : '<div style="height:80px;background:var(--bg-secondary);border-radius:8px;display:flex;align-items:center;justify-content:center;">—</div>';
            return `<div style="break-inside:avoid;margin-bottom:12px;">${mediaEl}
                <div style="padding:4px 2px;"><div class="font-semibold" style="font-size:12px;">${H.esc(H.truncate(r.title,35))}</div>
                <div class="flex gap-1 items-center mt-1 flex-wrap">
                    <span class="badge" style="background:${pc[r.platform]||'#666'};color:#fff;font-size:9px;">${r.platform}</span>
                    <span class="text-xs text-muted">${r.scheduled_at?.slice(0,10)||''}</span><span class="text-xs">${r.credits}Cr</span>
                </div>${url?`<a href="${H.esc(url)}" download class="btn btn-ghost btn-sm mt-1" style="font-size:11px;padding:2px 8px;">⬇️</a>`:''}</div></div>`;
        }).join('');
        b.innerHTML = `
        <div style="background:linear-gradient(135deg,rgba(16,185,129,0.08),rgba(37,99,235,0.06));padding:12px;border-radius:8px;margin-bottom:12px;">
            <div class="font-semibold" style="font-size:16px;">🎉 Fertig!</div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;font-size:13px;margin-top:6px;">
                <div>✅ ${this.results.length} Posts</div><div>💎 ${this.totalCreditsUsed} Credits</div>
                <div>🖼️ ${this.results.filter(r=>r.media_type!=='video').length} Bilder</div><div>🎬 ${this.results.filter(r=>r.media_type==='video').length} Videos</div>
            </div></div>
        <div class="flex gap-2 mb-3"><button class="btn btn-secondary btn-sm flex-1" id="ap-download-all">⬇️ Alle herunterladen</button><button class="btn btn-sm flex-1" id="ap-to-cal" style="background:var(--primary);color:#fff;">📅 Kalender</button></div>
        <div style="font-size:13px;font-weight:600;margin-bottom:6px;">Vorschau</div>
        <div style="column-count:2;column-gap:10px;max-height:380px;overflow-y:auto;">${galleryHtml}</div>
        <button class="btn btn-ghost w-full mt-3" id="ap-close-f">Schließen</button>`;
        document.getElementById('ap-to-cal').addEventListener('click', () => { document.getElementById('acf-ap-overlay')?.remove(); document.querySelector('.acf-view[data-view="calendar"]')?.click(); window._acfRefresh?.(); });
        document.getElementById('ap-close-f').addEventListener('click', () => { document.getElementById('acf-ap-overlay')?.remove(); window._acfRefresh?.(); });
        document.getElementById('ap-download-all').addEventListener('click', () => this.downloadAll());
    },

    async downloadAll() {
        const btn = document.getElementById('ap-download-all');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const urls = this.results.flatMap(r => r.media_urls||[]).filter(Boolean);
        if (!urls.length) { Toast.info('Keine Medien'); btn.disabled=false; btn.innerHTML='⬇️ Alle herunterladen'; return; }
        for (const url of urls) { const a=document.createElement('a');a.href=url;a.download=url.split('/').pop();a.style.display='none';document.body.appendChild(a);a.click();a.remove();await new Promise(r=>setTimeout(r,300)); }
        btn.disabled = false; btn.innerHTML = `✅ ${urls.length} Dateien`;
        Toast.success(`${urls.length} Dateien werden heruntergeladen`);
    },
};
