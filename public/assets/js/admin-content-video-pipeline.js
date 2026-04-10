/**
 * glulando.de — Video-zu-Text Pipeline v1.0
 * Langes Video/Podcast hochladen → Whisper transkribiert → KI extrahiert
 * Kernaussagen → generiert: 3 Reels, 5 Carousels, 10 Quote Cards
 * REGEL: < 300 Zeilen
 */

window.VideoPipeline = {
    _file: null, _transcript: null,

    open() {
        this._file = null; this._transcript = null;
        const ov = document.createElement('div'); ov.className = 'modal-overlay'; ov.id = 'vp-ov';
        ov.innerHTML = `
        <div class="modal" style="max-width:560px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <div class="flex items-center gap-2">
                    <div style="width:34px;height:34px;border-radius:50%;background:linear-gradient(135deg,#EF4444,#F59E0B);display:flex;align-items:center;justify-content:center;font-size:16px;">\uD83C\uDFAC</div>
                    <div><div class="font-semibold" style="font-size:15px;">Video \u2192 Content Pipeline</div>
                    <div class="text-xs text-muted" id="vp-step">1 Video = 1 Monat Content</div></div>
                </div>
                <button class="btn btn-ghost" onclick="document.getElementById('vp-ov')?.remove()">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;" id="vp-body"></div>
        </div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        this._showUpload();
    },

    _showUpload() {
        document.getElementById('vp-body').innerHTML = `
        <div style="background:linear-gradient(135deg,#EF444422,#F59E0B22);border-radius:12px;padding:14px;border:1px solid #EF444444;margin-bottom:16px;">
            <div style="font-size:13px;">Lade ein l\u00e4ngeres Video hoch (Podcast, Coaching, Webinar). Die KI transkribiert es, extrahiert die besten Zitate und erstellt daraus <strong>Reels, Carousels &amp; Quote Cards</strong>.</div>
        </div>
        <div id="vp-drop" style="border:2px dashed var(--border);border-radius:12px;padding:28px 16px;text-align:center;cursor:pointer;">
            <div style="font-size:36px;">\uD83C\uDFA5</div>
            <div class="font-semibold mt-2">Video oder Audio hochladen</div>
            <div class="text-xs text-muted mt-1">MP4, MOV, MP3, WAV \u2022 max 500MB</div>
            <input type="file" id="vp-file" accept="video/*,audio/*" style="display:none;">
        </div>
        <div id="vp-preview" style="display:none;margin-top:12px;"></div>
        <div id="vp-start-wrap" style="display:none;margin-top:12px;">
            <div class="form-group"><label class="form-label">Thema / Kontext (optional)</label>
                <input class="form-input" id="vp-context" placeholder="z.B. Interview \u00fcber Mindset"></div>
            <button class="btn btn-primary w-full" id="vp-start">\uD83E\uDDE0 Pipeline starten (5-8 Cr)</button>
        </div>`;

        const drop = document.getElementById('vp-drop');
        const inp = document.getElementById('vp-file');
        drop.onclick = () => inp.click();
        drop.ondragover = e => { e.preventDefault(); drop.style.borderColor = 'var(--primary)'; };
        drop.ondragleave = () => { drop.style.borderColor = 'var(--border)'; };
        drop.ondrop = e => { e.preventDefault(); drop.style.borderColor = 'var(--border)'; if (e.dataTransfer.files[0]) this._setFile(e.dataTransfer.files[0]); };
        inp.onchange = () => { if (inp.files[0]) this._setFile(inp.files[0]); };
        document.getElementById('vp-start').onclick = () => this._startPipeline();
    },

    _setFile(file) {
        if (file.size > 500 * 1024 * 1024) { Toast.error('Max 500MB'); return; }
        this._file = file;
        const isVid = file.type.startsWith('video');
        const mb = (file.size / 1024 / 1024).toFixed(1);
        const url = URL.createObjectURL(file);

        document.getElementById('vp-drop').style.display = 'none';
        const prev = document.getElementById('vp-preview');
        prev.style.display = 'block';
        prev.innerHTML = `
        <div style="background:var(--bg-secondary);border-radius:10px;overflow:hidden;">
            ${isVid ? `<video src="${url}" style="width:100%;max-height:180px;background:#000;" controls muted></video>` :
              `<div style="padding:20px;text-align:center;"><div style="font-size:32px;">\uD83C\uDFA7</div><div class="text-sm mt-1">${this._esc(file.name)}</div></div>`}
            <div style="padding:8px 12px;" class="flex justify-between items-center">
                <span class="text-sm">${isVid ? '\uD83C\uDFAC' : '\uD83C\uDFA7'} ${mb} MB</span>
                <button class="btn btn-ghost btn-sm" onclick="VideoPipeline._clearFile()">\u2715</button>
            </div>
        </div>`;
        document.getElementById('vp-start-wrap').style.display = 'block';
    },

    _clearFile() {
        this._file = null;
        document.getElementById('vp-preview').style.display = 'none';
        document.getElementById('vp-drop').style.display = '';
        document.getElementById('vp-start-wrap').style.display = 'none';
    },

    async _startPipeline() {
        if (!this._file) return;
        const btn = document.getElementById('vp-start');
        btn.disabled = true;
        const b = document.getElementById('vp-body');
        const context = document.getElementById('vp-context')?.value || '';

        const steps = [
            ['\u2B06\uFE0F Datei hochladen...', 10],
            ['\uD83C\uDF99\uFE0F Transkription l\u00e4uft (Whisper)...', 25],
            ['\uD83E\uDDE0 KI extrahiert Kernaussagen...', 50],
            ['\uD83C\uDFAC Reel-Scripts erstellen...', 65],
            ['\uD83D\uDCDA Carousel-Texte generieren...', 80],
            ['\u2728 Quote Cards vorbereiten...', 90],
        ];

        b.innerHTML = `
        <div class="text-center mb-3"><div style="font-size:36px;">\u26A1</div>
            <div class="font-semibold">Pipeline l\u00e4uft...</div></div>
        <div style="background:var(--bg-secondary);border-radius:8px;padding:12px;">
            <div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden;">
                <div id="vp-bar" style="height:100%;background:linear-gradient(90deg,#EF4444,#F59E0B);width:5%;transition:width 1s;"></div></div>
            <div class="text-sm text-muted mt-2" id="vp-status">Starte...</div>
        </div>
        <div id="vp-log" style="max-height:180px;overflow-y:auto;margin-top:12px;font-size:12px;"></div>`;

        let stepIdx = 0;
        const timer = setInterval(() => {
            if (stepIdx < steps.length) {
                document.getElementById('vp-bar').style.width = steps[stepIdx][1] + '%';
                document.getElementById('vp-status').textContent = steps[stepIdx][0];
                stepIdx++;
            }
        }, 5000);

        // Step 1: Upload
        const fd = new FormData();
        fd.append('file', this._file);
        fd.append('purpose', 'pipeline');

        let uploadUrl;
        try {
            const uploadRes = await fetch('/api/v1/admin/upload/media', {
                method: 'POST', body: fd,
                headers: { 'Authorization': 'Bearer ' + (State.token || localStorage.getItem('token')) }
            });
            const upload = await uploadRes.json();
            if (!upload?.url) throw new Error('Upload fehlgeschlagen');
            uploadUrl = upload.url;
        } catch (err) {
            clearInterval(timer);
            Toast.error(err.message); this._showUpload(); return;
        }

        // Step 2-6: Pipeline
        const res = await API.post('/admin/content/video-pipeline', {
            media_url: uploadUrl,
            context: context,
            filename: this._file.name
        });

        clearInterval(timer);
        document.getElementById('vp-bar').style.width = '100%';

        if (!res?.results) {
            document.getElementById('vp-status').textContent = '\u274C Fehler: ' + (res?.message || 'Pipeline fehlgeschlagen');
            return;
        }

        Toast.success(res.credits_used + ' Credits \u2014 Pipeline fertig!');
        this._showResults(res);
    },

    _showResults(res) {
        document.getElementById('vp-step').textContent = '\u2705 Pipeline abgeschlossen';
        const b = document.getElementById('vp-body');
        const r = res.results;

        const sections = [
            { icon: '\uD83C\uDFA3', title: 'Kernaussagen', items: r.key_quotes || [], type: 'quote' },
            { icon: '\uD83C\uDFAC', title: 'Reel-Scripts', items: r.reel_scripts || [], type: 'reel' },
            { icon: '\uD83D\uDCDA', title: 'Carousel-Posts', items: r.carousel_posts || [], type: 'carousel' },
            { icon: '\u2728', title: 'Quote Cards', items: r.quote_cards || [], type: 'quote_card' },
        ];

        const totalPieces = sections.reduce((s, sec) => s + sec.items.length, 0);

        b.innerHTML = `
        <div style="background:linear-gradient(135deg,rgba(239,68,68,.08),rgba(245,158,11,.06));padding:14px;border-radius:10px;margin-bottom:16px;">
            <div style="font-size:18px;font-weight:700;">\uD83C\uDF89 ${totalPieces} Content-Pieces erstellt!</div>
            <div class="text-sm text-muted mt-1">${res.credits_used} Credits \u2022 ${r.transcript_length || '?'} W\u00f6rter transkribiert</div>
        </div>
        ${sections.map(sec => sec.items.length ? `
        <div style="margin-bottom:16px;">
            <div style="font-size:14px;font-weight:600;margin-bottom:8px;">${sec.icon} ${sec.title} (${sec.items.length})</div>
            ${sec.items.map((item, i) => `
            <div style="background:var(--bg-secondary);border-radius:8px;padding:10px 12px;margin-bottom:6px;font-size:13px;">
                <div class="font-semibold mb-1">${this._esc(item.title || item.hook || ('Nr. ' + (i+1)))}</div>
                <div class="text-muted" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">${this._esc(item.text || item.caption || '')}</div>
                <button class="btn btn-ghost btn-sm mt-1" onclick="navigator.clipboard.writeText(${JSON.stringify(item.text || item.caption || '')}).then(()=>Toast.success('Kopiert!'))">\uD83D\uDCCB</button>
            </div>`).join('')}
        </div>` : '').join('')}
        <button class="btn btn-primary w-full" onclick="document.getElementById('vp-ov')?.remove();window._acfRefresh?.();">Schlie\u00dfen</button>`;
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; }
};
