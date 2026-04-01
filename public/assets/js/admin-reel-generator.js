/**
 * glulando.de — Admin Reel Generator v2.0
 * Dialog zum Erstellen von Reels/Stories/Shorts mit KI + TTS + fal.ai + FFmpeg
 * v2.0: fal.ai KI-Bilder als Slide-Hintergruende, dynamische Credits
 */

window.ReelGenerator = {

    open() {
        const ov = document.createElement('div');
        ov.className = 'modal-overlay';
        ov.innerHTML = `
        <div class="modal" style="max-width:520px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">\uD83C\uDFAC Reel / Story Generator</h2>
                <button class="btn btn-ghost rg-close">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;">
                <div style="background:linear-gradient(135deg,#EC489822,#8B5CF622);border-radius:12px;padding:14px;border:1px solid #EC489844;margin-bottom:16px;">
                    <div style="font-size:13px;color:#94a3b8;">KI erstellt Skript + Voice-Over + KI-Bilder + Video. Ergebnis: MP4 zum Download.</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Thema / Idee *</label>
                    <input class="form-input" id="rg-topic" placeholder="z.B. 5 Fehler die Anf\u00e4nger beim Investieren machen">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                    <div class="form-group">
                        <label class="form-label">Format</label>
                        <select class="form-select" id="rg-format">
                            <option value="reel">\uD83C\uDFAC Instagram Reel</option>
                            <option value="short">\uD83D\uDCF1 YouTube Short</option>
                            <option value="story">\uD83D\uDCF7 Story</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Dauer</label>
                        <select class="form-select" id="rg-duration">
                            <option value="15">15 Sek</option>
                            <option value="30" selected>30 Sek</option>
                            <option value="60">60 Sek</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Stil</label>
                    <select class="form-select" id="rg-style">
                        <option value="educational">\uD83D\uDCDA Lehrreich</option>
                        <option value="motivational">\uD83D\uDD25 Motivierend</option>
                        <option value="sales">\uD83D\uDCB0 Verkauf / CTA</option>
                        <option value="storytelling">\uD83D\uDCD6 Storytelling</option>
                    </select>
                </div>
                <div style="border-top:1px solid var(--border);padding-top:14px;margin-top:8px;">
                    <div style="font-size:12px;color:var(--text-muted);margin-bottom:10px;">
                        \uD83D\uDDBC\uFE0F <strong>KI-Bilder:</strong> Wenn fal.ai API-Key vorhanden, werden automatisch KI-generierte Hintergrundbilder erstellt (5 Cr). Ohne fal.ai: Text-Slides (3 Cr).
                    </div>
                    <div class="flex gap-2">
                        <button class="btn btn-secondary btn-sm flex-1" id="rg-script-only">\uD83D\uDCDD Nur Skript (1 Cr)</button>
                        <button class="btn btn-primary flex-1" id="rg-generate">\uD83C\uDFAC Video generieren (3-5 Cr)</button>
                    </div>
                </div>
                <div id="rg-progress" style="display:none;margin-top:16px;">
                    <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:10px;padding:14px;">
                        <div class="flex items-center gap-2 mb-2">
                            <span class="spinner-sm"></span>
                            <span id="rg-progress-text" style="font-size:13px;color:var(--text-secondary);">Generiere Skript...</span>
                        </div>
                        <div style="height:4px;background:var(--border);border-radius:2px;overflow:hidden;">
                            <div id="rg-progress-bar" style="height:100%;background:linear-gradient(90deg,#EC4899,#8B5CF6);width:10%;transition:width 1s;"></div>
                        </div>
                    </div>
                </div>
                <div id="rg-result" style="display:none;margin-top:16px;"></div>
            </div>
        </div>`;

        document.body.appendChild(ov);
        const close = () => ov.remove();
        ov.querySelectorAll('.rg-close').forEach(b => b.onclick = close);
        ov.addEventListener('click', e => { if (e.target === ov) close(); });

        document.getElementById('rg-script-only').onclick = () => this._generateScript(ov);
        document.getElementById('rg-generate').onclick = () => this._generateVideo(ov);

        setTimeout(() => document.getElementById('rg-topic')?.focus(), 100);
    },

    async _generateScript(ov) {
        const topic = document.getElementById('rg-topic').value.trim();
        if (!topic) { Toast.error('Bitte Thema eingeben'); return; }
        const btn = document.getElementById('rg-script-only');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const res = await API.post('/generate/reel-script', {
            topic, format: document.getElementById('rg-format').value,
            duration: parseInt(document.getElementById('rg-duration').value),
            style: document.getElementById('rg-style').value
        });
        btn.disabled = false; btn.innerHTML = '\uD83D\uDCDD Nur Skript (1 Cr)';
        if (!res?.script) { Toast.error('Fehler bei der Generierung'); return; }
        this._showScript(res.script);
    },

    async _generateVideo(ov) {
        const topic = document.getElementById('rg-topic').value.trim();
        if (!topic) { Toast.error('Bitte Thema eingeben'); return; }
        const btn = document.getElementById('rg-generate');
        const scriptBtn = document.getElementById('rg-script-only');
        btn.disabled = true; scriptBtn.disabled = true;
        btn.innerHTML = '<span class="spinner-sm"></span>';
        const prog = document.getElementById('rg-progress');
        const bar = document.getElementById('rg-progress-bar');
        const txt = document.getElementById('rg-progress-text');
        prog.style.display = 'block';

        const steps = [
            [8, '\uD83E\uDDE0 KI generiert Skript...'],
            [25, '\uD83D\uDDBC\uFE0F KI-Bilder werden erstellt...'],
            [50, '\uD83C\uDF99\uFE0F Voice-Over wird generiert...'],
            [70, '\uD83C\uDFAC Slides werden gerendert...'],
            [85, '\uD83D\uDD27 Video wird zusammengef\u00fcgt...'],
        ];
        let stepIdx = 0;
        const timer = setInterval(() => {
            if (stepIdx < steps.length) { bar.style.width = steps[stepIdx][0] + '%'; txt.textContent = steps[stepIdx][1]; stepIdx++; }
        }, 5000);

        const res = await API.post('/generate/reel', {
            topic, format: document.getElementById('rg-format').value,
            duration: parseInt(document.getElementById('rg-duration').value),
            style: document.getElementById('rg-style').value
        });

        clearInterval(timer);
        bar.style.width = '100%';
        txt.textContent = res?.video_url ? '\u2705 Fertig!' : '\u274C Fehler';
        btn.disabled = false; scriptBtn.disabled = false;
        btn.innerHTML = '\uD83C\uDFAC Video generieren (3-5 Cr)';

        if (!res?.video_url) { Toast.error(res?.message || 'Video-Generierung fehlgeschlagen'); return; }
        this._showResult(res);
        const imgInfo = res.has_ai_images ? ' (mit KI-Bildern)' : ' (Text-Slides)';
        Toast.success('Reel generiert! ' + res.credits_used + ' Credits' + imgInfo);
        if (window._acfRefresh) window._acfRefresh();
    },

    _showResult(res) {
        const el = document.getElementById('rg-result');
        const script = res.script || {};
        const caption = script.caption || '';
        const hashtags = (script.hashtags || []).join(' ');
        const imgBadge = res.has_ai_images
            ? '<span style="background:#8B5CF622;color:#8B5CF6;padding:2px 8px;border-radius:6px;font-size:11px;">\uD83D\uDDBC\uFE0F KI-Bilder</span>'
            : '<span style="background:#64748b22;color:#64748b;padding:2px 8px;border-radius:6px;font-size:11px;">Text-Slides</span>';

        el.style.display = 'block';
        el.innerHTML = `
        <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:12px;overflow:hidden;">
            <video src="${res.video_url}" controls style="width:100%;max-height:400px;background:#000;" playsinline></video>
            <div style="padding:14px;">
                <div class="flex gap-2 mb-3">
                    <a href="${res.video_url}" download="reel.mp4" class="btn btn-primary btn-sm flex-1">\u2B07\uFE0F Download MP4</a>
                    <button class="btn btn-secondary btn-sm flex-1" onclick="ReelGenerator._copyText('${this._escAttr(caption + '\\n\\n' + hashtags)}')">\uD83D\uDCCB Caption kopieren</button>
                </div>
                ${caption ? `<div style="font-size:13px;color:var(--text-secondary);margin-bottom:8px;">${this._esc(caption)}</div>` : ''}
                ${hashtags ? `<div style="font-size:12px;color:var(--text-muted);word-break:break-all;">${this._esc(hashtags)}</div>` : ''}
                <div style="font-size:11px;color:var(--text-muted);margin-top:8px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    ${imgBadge}
                    <span>${res.duration || '?'}s</span> \u00B7 <span>${res.format}</span> \u00B7 <span>TTS: ${res.tts_provider || '?'}</span> \u00B7 <span>${res.credits_used} Cr</span>
                </div>
            </div>
        </div>`;
    },

    _showScript(script) {
        const el = document.getElementById('rg-result');
        el.style.display = 'block';
        const slides = (script.slides || []).map((s, i) =>
            `<div style="padding:8px 12px;background:var(--bg-secondary);border-radius:8px;margin-bottom:6px;">
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:2px;">Slide ${i + 1}</div>
                <div style="font-size:14px;font-weight:600;">${this._esc(s.text)}</div>
                ${s.speaker_text ? `<div style="font-size:12px;color:var(--text-secondary);margin-top:2px;">\uD83C\uDF99\uFE0F ${this._esc(s.speaker_text)}</div>` : ''}
            </div>`
        ).join('');

        el.innerHTML = `
        <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:12px;padding:14px;">
            <div style="font-size:15px;font-weight:600;margin-bottom:10px;">\uD83D\uDCDD Skript</div>
            ${script.hook ? `<div style="font-size:14px;font-weight:700;color:#EC4899;margin-bottom:10px;">\uD83C\uDFA3 Hook: ${this._esc(script.hook)}</div>` : ''}
            ${slides}
            ${script.caption ? `<div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--border);font-size:13px;color:var(--text-secondary);">${this._esc(script.caption)}</div>` : ''}
            ${script.hashtags?.length ? `<div style="font-size:12px;color:var(--text-muted);margin-top:6px;">${this._esc(script.hashtags.join(' '))}</div>` : ''}
            <button class="btn btn-secondary btn-sm mt-3" onclick="ReelGenerator._copyText(\`${this._escAttr(this._buildCopyText(script))}\`)">\uD83D\uDCCB Alles kopieren</button>
        </div>`;
    },

    _buildCopyText(s) {
        let t = '';
        if (s.hook) t += 'Hook: ' + s.hook + '\n\n';
        (s.slides || []).forEach((sl, i) => { t += 'Slide ' + (i+1) + ': ' + sl.text + '\n' + (sl.speaker_text ? 'Sprechtext: ' + sl.speaker_text + '\n' : '') + '\n'; });
        if (s.caption) t += 'Caption:\n' + s.caption + '\n\n';
        if (s.hashtags?.length) t += s.hashtags.join(' ');
        return t;
    },

    _copyText(text) {
        navigator.clipboard.writeText(text.replace(/\\n/g, '\n')).then(() => Toast.success('Kopiert!')).catch(() => Toast.error('Kopieren fehlgeschlagen'));
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; },
    _escAttr(t) { return (t || '').replace(/'/g, "\\'").replace(/`/g, '\\`').replace(/\n/g, '\\n'); }
};
