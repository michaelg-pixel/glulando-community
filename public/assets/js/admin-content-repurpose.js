/**
 * glulando.de — Content Repurpose v1.2
 * v1.2: + Text-Eingabe Zwischenschritt (Headline, Caption, Hashtags)
 * v1.1: FIX upload response parsing, token fallback
 */

window.ContentRepurpose = {
    _file: null, _previewUrl: null, _analysis: null,

    open() {
        this._file = null; this._previewUrl = null; this._analysis = null;
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'crp-ov';
        ov.innerHTML = `
        <div class="modal" style="max-width:540px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <div class="flex items-center gap-2">
                    <div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#10B981,#3B82F6);display:flex;align-items:center;justify-content:center;font-size:16px;">\u2B06\uFE0F</div>
                    <div><div class="font-semibold" style="font-size:15px;">Content Repurpose</div>
                    <div class="text-xs text-muted" id="crp-step">Upload &amp; KI-Analyse</div></div>
                </div>
                <button class="btn btn-ghost" onclick="document.getElementById('crp-ov')?.remove()">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;" id="crp-body"></div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        this._showUpload();
    },

    _showUpload() {
        const b = document.getElementById('crp-body');
        b.innerHTML = `
        <div id="crp-drop" style="border:2px dashed var(--border);border-radius:12px;padding:32px 16px;text-align:center;cursor:pointer;transition:all .2s;">
            <div style="font-size:36px;margin-bottom:8px;">\uD83D\uDCC1</div>
            <div style="font-size:15px;font-weight:600;margin-bottom:4px;">Video oder Bilder hochladen</div>
            <div class="text-sm text-muted">Drag &amp; Drop oder klicken</div>
            <div class="text-xs text-muted mt-2">MP4, MOV, PNG, JPG \u2022 max 100MB</div>
            <input type="file" id="crp-file" accept="video/*,image/*" style="display:none;" multiple>
        </div>
        <div id="crp-preview" style="display:none;margin-top:16px;"></div>
        <div id="crp-analyze-wrap" style="display:none;margin-top:16px;">
            <button class="btn btn-primary w-full" id="crp-analyze">\uD83E\uDDE0 KI analysieren lassen (1 Cr)</button>
        </div>
        <div id="crp-progress" style="display:none;margin-top:16px;">
            <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:10px;padding:14px;">
                <div class="flex items-center gap-2"><span class="spinner-sm"></span>
                <span id="crp-prog-text" style="font-size:13px;">Lade hoch...</span></div>
            </div>
        </div>`;
        const drop = document.getElementById('crp-drop');
        const inp = document.getElementById('crp-file');
        drop.onclick = () => inp.click();
        drop.ondragover = e => { e.preventDefault(); drop.style.borderColor = 'var(--primary)'; drop.style.background = 'var(--primary-light)'; };
        drop.ondragleave = () => { drop.style.borderColor = 'var(--border)'; drop.style.background = ''; };
        drop.ondrop = e => { e.preventDefault(); drop.style.borderColor = 'var(--border)'; drop.style.background = ''; if (e.dataTransfer.files.length) this._handleFiles(e.dataTransfer.files); };
        inp.onchange = () => { if (inp.files.length) this._handleFiles(inp.files); };
        document.getElementById('crp-analyze').onclick = () => this._doAnalyze();
    },

    _handleFiles(files) {
        this._file = files[0];
        const isVideo = this._file.type.startsWith('video');
        const prev = document.getElementById('crp-preview');
        const sizeMB = (this._file.size / 1024 / 1024).toFixed(1);
        if (this._file.size > 100 * 1024 * 1024) { Toast.error('Max 100MB'); return; }
        this._previewUrl = URL.createObjectURL(this._file);
        prev.style.display = 'block';
        prev.innerHTML = `<div style="background:var(--bg-secondary);border-radius:10px;overflow:hidden;">
            ${isVideo ? `<video src="${this._previewUrl}" style="width:100%;max-height:220px;background:#000;" controls muted playsinline></video>` : `<img src="${this._previewUrl}" style="width:100%;max-height:220px;object-fit:contain;background:#000;">`}
            <div style="padding:10px;display:flex;justify-content:space-between;align-items:center;">
                <div><div class="font-semibold text-sm">${this._esc(this._file.name)}</div>
                <div class="text-xs text-muted">${isVideo ? '\uD83C\uDFAC Video' : '\uD83D\uDDBC\uFE0F Bild'} \u2022 ${sizeMB} MB</div></div>
                <button class="btn btn-ghost btn-sm" onclick="ContentRepurpose._clearFile()">\uD83D\uDDD1\uFE0F</button>
            </div></div>`;
        document.getElementById('crp-drop').style.display = 'none';
        document.getElementById('crp-analyze-wrap').style.display = 'block';
    },

    _clearFile() {
        this._file = null;
        if (this._previewUrl) URL.revokeObjectURL(this._previewUrl);
        document.getElementById('crp-preview').style.display = 'none';
        document.getElementById('crp-drop').style.display = '';
        document.getElementById('crp-analyze-wrap').style.display = 'none';
    },

    async _doAnalyze() {
        if (!this._file) { Toast.error('Keine Datei'); return; }
        const btn = document.getElementById('crp-analyze');
        const prog = document.getElementById('crp-progress');
        const progTxt = document.getElementById('crp-prog-text');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Hochladen...';
        prog.style.display = 'block';
        progTxt.textContent = '\u2B06\uFE0F Datei wird hochgeladen...';
        const fd = new FormData();
        fd.append('file', this._file);
        fd.append('purpose', 'repurpose');
        try {
            const token = State.token || localStorage.getItem('gl_token');
            const uploadRes = await fetch('/api/v1/admin/upload/media', { method: 'POST', body: fd, headers: { 'Authorization': 'Bearer ' + token } });
            if (!uploadRes.ok) { Toast.error('Upload fehlgeschlagen (' + uploadRes.status + ')'); btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI analysieren lassen (1 Cr)'; prog.style.display = 'none'; return; }
            const upload = await uploadRes.json();
            const uploadUrl = upload?.data?.url || upload?.url || null;
            if (!uploadUrl) { Toast.error('Upload: Keine URL erhalten'); btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI analysieren lassen (1 Cr)'; prog.style.display = 'none'; return; }
            progTxt.textContent = '\uD83E\uDDE0 KI analysiert Content...';
            btn.innerHTML = '<span class="spinner-sm"></span> Analysiere...';
            const analysis = await API.post('/admin/content/repurpose/analyze', { media_url: uploadUrl, media_type: this._file.type.startsWith('video') ? 'video' : 'image', filename: this._file.name });
            prog.style.display = 'none';
            if (!analysis?.suggestions) { Toast.error(analysis?.message || 'KI-Analyse fehlgeschlagen'); btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI analysieren lassen (1 Cr)'; return; }
            this._analysis = { ...analysis, media_url: uploadUrl, media_type: this._file.type.startsWith('video') ? 'video' : 'image' };
            this._showOptions();
        } catch (err) {
            console.error('ContentRepurpose error:', err);
            Toast.error('Fehler: ' + (err.message || 'Unbekannt'));
            btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI analysieren lassen (1 Cr)'; prog.style.display = 'none';
        }
    },

    _showOptions() {
        document.getElementById('crp-step').textContent = 'W\u00e4hle Ausgabe-Format';
        const a = this._analysis;
        const b = document.getElementById('crp-body');
        const descHtml = a.description ? `<div style="background:var(--bg-secondary);border-radius:10px;padding:12px;margin-bottom:12px;">
            <div class="text-xs text-muted mb-1">\uD83E\uDDE0 KI-Analyse</div>
            <div style="font-size:13px;">${this._esc(a.description)}</div>
            ${a.keywords?.length ? `<div class="flex gap-1 flex-wrap mt-2">${a.keywords.map(k => `<span class="badge badge-neutral" style="font-size:10px;">${this._esc(k)}</span>`).join('')}</div>` : ''}
        </div>` : '';
        const opts = (a.suggestions || []).map((s, i) => `
        <button class="btn w-full mb-2 crp-opt" data-idx="${i}" style="text-align:left;padding:12px;border:1px solid var(--border);border-radius:10px;background:var(--card-bg);display:flex;gap:10px;align-items:center;">
            <div style="font-size:24px;flex-shrink:0;">${s.icon || '\uD83C\uDFAC'}</div>
            <div style="flex:1;min-width:0;">
                <div class="font-semibold" style="font-size:13px;">${this._esc(s.title)}</div>
                <div class="text-xs text-muted">${this._esc(s.description)}</div>
                <div class="text-xs mt-1">\uD83D\uDC8E ${s.credits} Cr \u2022 ${this._esc(s.format)}</div>
            </div>
        </button>`).join('');
        b.innerHTML = descHtml + opts + `<button class="btn btn-ghost w-full mt-2" onclick="ContentRepurpose._showUpload();">\u2190 Zur\u00fcck</button>`;
        b.querySelectorAll('.crp-opt').forEach(btn => { btn.onclick = () => this._showTextForm(parseInt(btn.dataset.idx)); });
    },

    // ═══ NEU: Text-Eingabe Zwischenschritt ═══
    _showTextForm(idx) {
        const s = this._analysis.suggestions[idx];
        if (!s) return;
        this._selectedIdx = idx;
        document.getElementById('crp-step').textContent = 'Texte eingeben';
        const b = document.getElementById('crp-body');
        const a = this._analysis;
        const kiCaption = a.caption_suggestion || a.description || '';
        const kiHashtags = (a.keywords || []).map(k => '#' + k.replace(/\s/g, '')).join(' ');

        b.innerHTML = `
        <div style="background:var(--bg-secondary);border-radius:10px;padding:12px;margin-bottom:14px;">
            <div class="flex items-center gap-2 mb-1">
                <span style="font-size:20px;">${s.icon || '\uD83C\uDFAC'}</span>
                <span class="font-semibold" style="font-size:14px;">${this._esc(s.title)}</span>
                <span class="badge badge-neutral" style="font-size:10px;">${s.credits} Cr</span>
            </div>
            <div class="text-xs text-muted">${this._esc(s.format)}</div>
        </div>
        <div class="form-group">
            <label class="form-label">Headline *</label>
            <input class="form-input" id="crp-headline" placeholder="z.B. 5 Tipps f\u00fcr mehr Reichweite" maxlength="60">
            <div class="text-xs text-muted mt-1">Wird als Text-Overlay auf dem Bild angezeigt</div>
        </div>
        <div class="form-group">
            <label class="form-label">Untertitel (optional)</label>
            <input class="form-input" id="crp-subline" placeholder="z.B. So verdoppelst du deine Follower" maxlength="80">
        </div>
        <div class="form-group">
            <label class="form-label">Caption</label>
            <textarea class="form-textarea" id="crp-caption" rows="3" placeholder="Social-Media Caption...">${this._esc(kiCaption)}</textarea>
            <button class="btn btn-ghost btn-sm mt-1" id="crp-ai-caption">\uD83E\uDDE0 KI-Caption</button>
        </div>
        <div class="form-group">
            <label class="form-label">Hashtags</label>
            <input class="form-input" id="crp-hashtags" value="${this._escAttr(kiHashtags)}" placeholder="#marketing #business">
        </div>
        <div class="flex gap-2 mt-3">
            <button class="btn btn-ghost flex-1" id="crp-text-back">\u2190 Zur\u00fcck</button>
            <button class="btn btn-primary flex-1" id="crp-text-go">${s.icon} Erstellen (${s.credits} Cr)</button>
        </div>`;

        document.getElementById('crp-text-back').onclick = () => this._showOptions();
        document.getElementById('crp-text-go').onclick = () => this._executeWithText(idx);
        document.getElementById('crp-ai-caption')?.addEventListener('click', async () => {
            const btn = document.getElementById('crp-ai-caption');
            const hl = document.getElementById('crp-headline').value;
            if (!hl) { Toast.error('Headline eingeben'); return; }
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/content-calendar/ai-caption', { title: hl, platform: 'instagram' });
            btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI-Caption';
            if (res?.caption) document.getElementById('crp-caption').value = res.caption;
        });
        setTimeout(() => document.getElementById('crp-headline')?.focus(), 100);
    },

    async _executeWithText(idx) {
        const s = this._analysis.suggestions[idx];
        if (!s) return;
        const headline = document.getElementById('crp-headline')?.value?.trim() || '';
        const subline = document.getElementById('crp-subline')?.value?.trim() || '';
        const caption = document.getElementById('crp-caption')?.value?.trim() || '';
        const hashStr = document.getElementById('crp-hashtags')?.value?.trim() || '';
        const hashtags = hashStr ? hashStr.split(/\s+/).filter(h => h.length > 1) : [];

        if (!headline) { Toast.error('Headline eingeben'); return; }

        document.getElementById('crp-step').textContent = 'KI erstellt ' + s.title + '...';
        const b = document.getElementById('crp-body');
        b.innerHTML = `<div class="text-center" style="padding:24px 0;">
            <div style="font-size:36px;margin-bottom:12px;">${s.icon || '\u26A1'}</div>
            <div class="font-semibold mb-2">${this._esc(s.title)} wird erstellt...</div>
            <div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden;max-width:300px;margin:0 auto;">
                <div id="crp-bar" style="height:100%;background:linear-gradient(90deg,#10B981,#3B82F6);width:15%;transition:width 1s;"></div>
            </div></div>`;
        const bar = document.getElementById('crp-bar');
        let pct = 15;
        const timer = setInterval(() => { pct = Math.min(pct + 10, 90); bar.style.width = pct + '%'; }, 2000);

        const res = await API.post('/admin/content/repurpose/execute', {
            media_url: this._analysis.media_url,
            media_type: this._analysis.media_type,
            action: s.action,
            title: headline,
            headline, subline, caption, hashtags,
            format: s.format
        });

        clearInterval(timer); bar.style.width = '100%';
        if (!res?.outputs?.length) {
            b.innerHTML = `<div class="text-center"><div style="font-size:36px;">\u274C</div><div class="text-muted mt-2">${res?.message || 'Fehler'}</div></div>
            <button class="btn btn-ghost w-full mt-4" onclick="ContentRepurpose._showOptions();">\u2190 Zur\u00fcck</button>`;
            return;
        }
        if (caption) res.caption = caption;
        if (hashtags.length) res.hashtags = hashtags;
        Toast.success((res.credits_used || 0) + ' Credits \u2014 ' + s.title + ' fertig!');
        this._showResult(res, s);
        if (window._acfRefresh) window._acfRefresh();
    },

    // Legacy: direct execute (used by multi-upload patch)
    async _executeOption(idx) { return this._showTextForm(idx); },

    _showResult(res, s) {
        document.getElementById('crp-step').textContent = '\u2705 Fertig!';
        const b = document.getElementById('crp-body');
        const gallery = (res.outputs || []).map((o, i) => {
            const isVid = o.type === 'video';
            return `<div style="background:var(--bg-secondary);border-radius:10px;overflow:hidden;position:relative;">
                ${isVid ? `<video src="${o.url}" style="width:100%;aspect-ratio:${o.aspect || '9/16'};object-fit:cover;background:#000;" controls muted playsinline></video>` : `<img src="${o.url}" style="width:100%;aspect-ratio:${o.aspect || '1'};object-fit:cover;" loading="lazy">`}
                <div style="position:absolute;bottom:0;left:0;right:0;padding:8px;background:linear-gradient(transparent,rgba(0,0,0,.6));"><div style="font-size:11px;color:#fff;">${this._esc(o.label || ('Slide ' + (i+1)))}</div></div>
                <a href="${o.url}" download style="position:absolute;top:6px;right:6px;background:rgba(0,0,0,.6);color:#fff;border-radius:6px;padding:4px 8px;font-size:11px;text-decoration:none;">\u2B07\uFE0F</a>
            </div>`;
        }).join('');
        const caption = res.caption || '';
        const hashtags = (res.hashtags || []).join(' ');
        b.innerHTML = `
        <div style="background:linear-gradient(135deg,rgba(16,185,129,.08),rgba(59,130,246,.06));padding:12px;border-radius:10px;margin-bottom:12px;">
            <div style="font-size:16px;font-weight:700;">${s.icon} ${this._esc(s.title)}</div>
            <div class="text-sm text-muted mt-1">${res.outputs.length} Dateien \u2022 ${res.credits_used || 0} Credits</div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(${res.outputs.length > 2 ? '130px' : '200px'},1fr));gap:10px;margin-bottom:12px;">${gallery}</div>
        ${caption ? `<div style="font-size:13px;color:var(--text-secondary);margin-bottom:4px;">${this._esc(caption)}</div>` : ''}
        ${hashtags ? `<div style="font-size:12px;color:var(--text-muted);margin-bottom:12px;word-break:break-all;">${this._esc(hashtags)}</div>` : ''}
        <div class="flex gap-2 mb-3">
            <button class="btn btn-primary btn-sm flex-1" id="crp-dl-all">\u2B07\uFE0F Alle downloaden</button>
            ${caption ? `<button class="btn btn-secondary btn-sm flex-1" id="crp-copy-cap">\uD83D\uDCCB Caption</button>` : ''}
        </div>
        <button class="btn btn-ghost w-full" onclick="document.getElementById('crp-ov')?.remove();window._acfRefresh?.();">Schlie\u00dfen</button>`;
        document.getElementById('crp-dl-all')?.addEventListener('click', () => {
            const urls = res.outputs.map(o => o.url).filter(Boolean);
            urls.forEach((u, i) => { setTimeout(() => { const a = document.createElement('a'); a.href = u; a.download = u.split('/').pop(); document.body.appendChild(a); a.click(); a.remove(); }, i * 400); });
            Toast.success(urls.length + ' Dateien');
        });
        document.getElementById('crp-copy-cap')?.addEventListener('click', () => {
            navigator.clipboard.writeText(caption + '\n\n' + hashtags).then(() => Toast.success('Kopiert!'));
        });
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; },
    _escAttr(t) { return (t||'').replace(/"/g,'&quot;'); }
};
