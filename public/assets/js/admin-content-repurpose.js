/**
 * glulando.de — Content Repurpose v2.0
 * v2.0: Text-Editor als Haupt-Flow nach Upload
 * Upload → Text-Editor (CapCut-Style) ODER KI-Analyse
 */

window.ContentRepurpose = {
    _file: null, _previewUrl: null, _analysis: null, _uploadUrl: null,

    open() {
        this._file = null; this._previewUrl = null; this._analysis = null; this._uploadUrl = null;
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'crp-ov';
        ov.innerHTML = `
        <div class="modal" style="max-width:540px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <div class="flex items-center gap-2">
                    <div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#10B981,#3B82F6);display:flex;align-items:center;justify-content:center;font-size:16px;">\u2B06\uFE0F</div>
                    <div><div class="font-semibold" style="font-size:15px;">Content erstellen</div>
                    <div class="text-xs text-muted" id="crp-step">Bild oder Video hochladen</div></div>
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
            <div style="font-size:15px;font-weight:600;margin-bottom:4px;">Bild oder Video hochladen</div>
            <div class="text-sm text-muted">Drag &amp; Drop oder klicken</div>
            <div class="text-xs text-muted mt-2">PNG, JPG, MP4, MOV \u2022 max 100MB</div>
            <input type="file" id="crp-file" accept="video/*,image/*" style="display:none;" multiple>
        </div>
        <div id="crp-preview" style="display:none;margin-top:16px;"></div>
        <div id="crp-actions" style="display:none;margin-top:16px;"></div>
        <div id="crp-progress" style="display:none;margin-top:16px;">
            <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:10px;padding:14px;">
                <div class="flex items-center gap-2"><span class="spinner-sm"></span>
                <span id="crp-prog-text" style="font-size:13px;">Lade hoch...</span></div>
            </div>
        </div>`;
        const drop = document.getElementById('crp-drop');
        const inp = document.getElementById('crp-file');
        drop.onclick = () => inp.click();
        drop.ondragover = e => { e.preventDefault(); drop.style.borderColor = 'var(--primary)'; };
        drop.ondragleave = () => { drop.style.borderColor = 'var(--border)'; };
        drop.ondrop = e => { e.preventDefault(); drop.style.borderColor = 'var(--border)'; if (e.dataTransfer.files.length) this._handleFiles(e.dataTransfer.files); };
        inp.onchange = () => { if (inp.files.length) this._handleFiles(inp.files); };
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
            ${isVideo ? `<video src="${this._previewUrl}" style="width:100%;max-height:200px;background:#000;" controls muted playsinline></video>` : `<img src="${this._previewUrl}" style="width:100%;max-height:200px;object-fit:contain;background:#000;">`}
            <div style="padding:8px 10px;display:flex;justify-content:space-between;align-items:center;">
                <div><div class="font-semibold text-sm">${this._esc(this._file.name)}</div>
                <div class="text-xs text-muted">${isVideo ? '\uD83C\uDFAC Video' : '\uD83D\uDDBC\uFE0F Bild'} \u2022 ${sizeMB} MB</div></div>
                <button class="btn btn-ghost btn-sm" onclick="ContentRepurpose._clearFile()">\uD83D\uDDD1\uFE0F</button>
            </div></div>`;
        document.getElementById('crp-drop').style.display = 'none';

        // Show action buttons
        const actions = document.getElementById('crp-actions');
        actions.style.display = 'block';
        actions.innerHTML = `
            <button class="btn btn-primary w-full mb-2" id="crp-text-editor" style="padding:14px;font-size:15px;">
                \u270F\uFE0F Text + Style bearbeiten
            </button>
            <button class="btn btn-ghost w-full" id="crp-ki-analyze" style="font-size:13px;">
                \uD83E\uDDE0 KI-Analyse &amp; Repurpose (1 Cr)
            </button>`;

        document.getElementById('crp-text-editor').onclick = () => this._openTextEditor();
        document.getElementById('crp-ki-analyze').onclick = () => this._doAnalyze();
    },

    _clearFile() {
        this._file = null;
        if (this._previewUrl) URL.revokeObjectURL(this._previewUrl);
        document.getElementById('crp-preview').style.display = 'none';
        document.getElementById('crp-actions').style.display = 'none';
        document.getElementById('crp-drop').style.display = '';
    },

    _openTextEditor() {
        document.getElementById('crp-ov')?.remove();
        if (window.ContentTextEditor) {
            ContentTextEditor.open(this._previewUrl, this._file);
        } else {
            Toast.error('Text-Editor nicht geladen');
        }
    },

    async _doAnalyze() {
        if (!this._file) { Toast.error('Keine Datei'); return; }
        const btn = document.getElementById('crp-ki-analyze');
        const prog = document.getElementById('crp-progress');
        const progTxt = document.getElementById('crp-prog-text');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Hochladen...';
        prog.style.display = 'block';
        progTxt.textContent = '\u2B06\uFE0F Hochladen...';
        const fd = new FormData(); fd.append('file', this._file); fd.append('purpose', 'repurpose');
        try {
            const token = State.token || localStorage.getItem('gl_token');
            const uploadRes = await fetch('/api/v1/admin/upload/media', { method: 'POST', body: fd, headers: { 'Authorization': 'Bearer ' + token } });
            if (!uploadRes.ok) { Toast.error('Upload fehlgeschlagen'); btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI-Analyse (1 Cr)'; prog.style.display = 'none'; return; }
            const upload = await uploadRes.json();
            this._uploadUrl = upload?.data?.url || upload?.url || null;
            if (!this._uploadUrl) { Toast.error('Keine URL'); btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI-Analyse (1 Cr)'; prog.style.display = 'none'; return; }
            progTxt.textContent = '\uD83E\uDDE0 KI analysiert...';
            const analysis = await API.post('/admin/content/repurpose/analyze', { media_url: this._uploadUrl, media_type: this._file.type.startsWith('video') ? 'video' : 'image', filename: this._file.name });
            prog.style.display = 'none';
            if (!analysis?.suggestions) { Toast.error(analysis?.message || 'Analyse fehlgeschlagen'); btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI-Analyse (1 Cr)'; return; }
            this._analysis = { ...analysis, media_url: this._uploadUrl, media_type: this._file.type.startsWith('video') ? 'video' : 'image' };
            this._showOptions();
        } catch (err) { Toast.error('Fehler: ' + err.message); btn.disabled = false; btn.innerHTML = '\uD83E\uDDE0 KI-Analyse (1 Cr)'; prog.style.display = 'none'; }
    },

    _showOptions() {
        document.getElementById('crp-step').textContent = 'Format w\u00e4hlen';
        const a = this._analysis, b = document.getElementById('crp-body');
        const descHtml = a.description ? `<div style="background:var(--bg-secondary);border-radius:10px;padding:12px;margin-bottom:12px;"><div class="text-xs text-muted mb-1">\uD83E\uDDE0 KI-Analyse</div><div style="font-size:13px;">${this._esc(a.description)}</div></div>` : '';
        const opts = (a.suggestions || []).map((s, i) => `
        <button class="btn w-full mb-2 crp-opt" data-idx="${i}" style="text-align:left;padding:12px;border:1px solid var(--border);border-radius:10px;background:var(--card-bg);display:flex;gap:10px;align-items:center;">
            <div style="font-size:24px;">${s.icon || '\uD83C\uDFAC'}</div>
            <div style="flex:1;"><div class="font-semibold" style="font-size:13px;">${this._esc(s.title)}</div>
            <div class="text-xs text-muted">\uD83D\uDC8E ${s.credits} Cr \u2022 ${this._esc(s.format)}</div></div>
        </button>`).join('');
        b.innerHTML = descHtml + opts + `<button class="btn btn-ghost w-full mt-2" onclick="ContentRepurpose._showUpload();">\u2190</button>`;
        b.querySelectorAll('.crp-opt').forEach(btn => { btn.onclick = () => this._executeOption(parseInt(btn.dataset.idx)); });
    },

    async _executeOption(idx) {
        const s = this._analysis.suggestions[idx]; if (!s) return;
        document.getElementById('crp-step').textContent = s.title + '...';
        const b = document.getElementById('crp-body');
        b.innerHTML = `<div class="text-center" style="padding:24px;"><div style="font-size:36px;">${s.icon}</div><div class="font-semibold mt-2">${this._esc(s.title)}...</div>
        <div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden;max-width:300px;margin:12px auto;"><div id="crp-bar" style="height:100%;background:linear-gradient(90deg,#10B981,#3B82F6);width:20%;transition:width 1s;"></div></div></div>`;
        let pct = 20; const timer = setInterval(() => { pct = Math.min(pct + 10, 90); document.getElementById('crp-bar').style.width = pct + '%'; }, 2000);
        const res = await API.post('/admin/content/repurpose/execute', { media_url: this._analysis.media_url, media_type: this._analysis.media_type, action: s.action, title: s.title, format: s.format });
        clearInterval(timer);
        if (!res?.outputs?.length) { b.innerHTML = `<div class="text-center">\u274C ${res?.message || 'Fehler'}</div><button class="btn btn-ghost w-full mt-4" onclick="ContentRepurpose._showOptions();">\u2190</button>`; return; }
        Toast.success(res.credits_used + ' Cr \u2014 Fertig!');
        this._showResult(res, s);
    },

    _showResult(res, s) {
        document.getElementById('crp-step').textContent = '\u2705 Fertig!';
        const b = document.getElementById('crp-body');
        const gallery = (res.outputs || []).map(o => `<div style="position:relative;"><img src="${o.url}" style="width:100%;border-radius:8px;" loading="lazy"><a href="${o.url}" download style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:6px;padding:4px 8px;font-size:11px;">\u2B07\uFE0F</a></div>`).join('');
        b.innerHTML = `<div style="display:grid;gap:8px;margin-bottom:12px;">${gallery}</div>
        ${res.caption ? `<div style="font-size:13px;margin-bottom:8px;">${this._esc(res.caption)}</div>` : ''}
        <button class="btn btn-primary w-full mb-2" onclick="ContentRepurpose._dlAll([${(res.outputs||[]).map(o=>`'${o.url}'`).join(',')}])">\u2B07\uFE0F Alle downloaden</button>
        <button class="btn btn-ghost w-full" onclick="document.getElementById('crp-ov')?.remove();window._acfRefresh?.();">Schlie\u00dfen</button>`;
    },

    _dlAll(urls) { urls.forEach((u, i) => { setTimeout(() => { const a = document.createElement('a'); a.href = u; a.download = u.split('/').pop(); document.body.appendChild(a); a.click(); a.remove(); }, i * 300); }); Toast.success(urls.length + ' Dateien'); },
    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; }
};
