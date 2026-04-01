/**
 * glulando.de — Admin Story Generator v1.0
 * Story-Slides als PNGs mit KI-Hintergruenden + Story→Reel Konvertierung
 */

window.StoryGenerator = {
    _slides: null,
    _script: null,

    open() {
        this._slides = null; this._script = null;
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `
        <div class="modal" style="max-width:540px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">\uD83D\uDCF7 Story Generator</h2>
                <button class="btn btn-ghost sg-close">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;">
                <div id="sg-input">
                    <div style="background:linear-gradient(135deg,#F59E0B22,#EC489822);border-radius:12px;padding:14px;border:1px solid #F59E0B44;margin-bottom:16px;">
                        <div style="font-size:13px;color:#94a3b8;">KI erstellt Story-Slides mit generierten Hintergrundbildern. Jeder Slide als PNG zum Download. Danach optional als Reel exportieren.</div>
                    </div>
                    <div class="form-group"><label class="form-label">Thema *</label><input class="form-input" id="sg-topic" placeholder="z.B. 3 Morgenroutinen f\u00fcr mehr Energie"></div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div class="form-group"><label class="form-label">Slides</label><select class="form-select" id="sg-count"><option value="3">3 Slides</option><option value="5" selected>5 Slides</option><option value="7">7 Slides</option><option value="10">10 Slides</option></select></div>
                        <div class="form-group"><label class="form-label">Stil</label><select class="form-select" id="sg-style"><option value="educational">\uD83D\uDCDA Lehrreich</option><option value="motivational">\uD83D\uDD25 Motivierend</option><option value="sales">\uD83D\uDCB0 Verkauf</option><option value="storytelling">\uD83D\uDCD6 Storytelling</option></select></div>
                    </div>
                    <button class="btn btn-primary w-full" id="sg-gen-btn">\uD83D\uDCF7 Story-Slides generieren (2-3 Cr)</button>
                    <div id="sg-progress" style="display:none;margin-top:12px;"><div style="background:var(--card-bg);border:1px solid var(--border);border-radius:10px;padding:12px;"><div class="flex items-center gap-2"><span class="spinner-sm"></span><span id="sg-progress-text" style="font-size:13px;">Generiere...</span></div></div></div>
                </div>
                <div id="sg-result" style="display:none;"></div>
            </div>
        </div>`;
        document.body.appendChild(ov);
        ov.querySelectorAll('.sg-close').forEach(b => b.onclick = () => ov.remove());
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        document.getElementById('sg-gen-btn').onclick = () => this._generate();
        setTimeout(() => document.getElementById('sg-topic')?.focus(), 100);
    },

    async _generate() {
        const topic = document.getElementById('sg-topic').value.trim();
        if (!topic) { Toast.error('Bitte Thema eingeben'); return; }
        const btn = document.getElementById('sg-gen-btn');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const prog = document.getElementById('sg-progress');
        const txt = document.getElementById('sg-progress-text');
        prog.style.display = 'block';

        const steps = ['\uD83E\uDDE0 Skript wird erstellt...','\uD83D\uDDBC\uFE0F KI-Bilder werden generiert...','\uD83C\uDFA8 Slides werden gerendert...'];
        let si = 0;
        const timer = setInterval(() => { if (si < steps.length) txt.textContent = steps[si++]; }, 4000);

        const res = await API.post('/generate/story-slides', {
            topic, slide_count: parseInt(document.getElementById('sg-count').value),
            style: document.getElementById('sg-style').value
        });

        clearInterval(timer);
        btn.disabled = false; btn.innerHTML = '\uD83D\uDCF7 Story-Slides generieren (2-3 Cr)';
        prog.style.display = 'none';

        if (!res?.slides?.length) { Toast.error(res?.message || 'Generierung fehlgeschlagen'); return; }

        this._slides = res.slides;
        this._script = res.script;
        this._showResult(res);
        Toast.success(res.credits_used + ' Credits — ' + res.slide_count + ' Story-Slides!');
    },

    _showResult(res) {
        document.getElementById('sg-input').style.display = 'none';
        const el = document.getElementById('sg-result');
        el.style.display = 'block';

        const slidesHtml = (res.slides || []).map((s, i) => `
            <div style="background:var(--bg-secondary);border-radius:10px;overflow:hidden;position:relative;">
                <img src="${s.url}" style="width:100%;aspect-ratio:9/16;object-fit:cover;" loading="lazy">
                <div style="position:absolute;bottom:0;left:0;right:0;padding:8px;background:linear-gradient(transparent,rgba(0,0,0,.7));">
                    <div style="font-size:11px;color:#fff;opacity:.8;">Slide ${i+1}</div>
                    <div style="font-size:12px;color:#fff;font-weight:600;">${this._esc(s.text)}</div>
                </div>
                <a href="${s.url}" download="story_slide_${i+1}.png" style="position:absolute;top:6px;right:6px;background:rgba(0,0,0,.6);color:#fff;border-radius:6px;padding:4px 8px;font-size:11px;text-decoration:none;">\u2B07\uFE0F</a>
            </div>`).join('');

        const caption = res.script?.caption || '';
        const hashtags = (res.script?.hashtags || []).join(' ');

        el.innerHTML = `
            <div style="font-size:15px;font-weight:600;margin-bottom:12px;">\uD83D\uDCF7 ${res.slide_count} Story-Slides</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:10px;margin-bottom:16px;">${slidesHtml}</div>
            ${caption ? `<div style="font-size:13px;color:var(--text-secondary);margin-bottom:6px;">${this._esc(caption)}</div>` : ''}
            ${hashtags ? `<div style="font-size:12px;color:var(--text-muted);margin-bottom:12px;word-break:break-all;">${this._esc(hashtags)}</div>` : ''}
            <div class="flex gap-2 flex-wrap">
                <button class="btn btn-secondary btn-sm" id="sg-copy-caption">\uD83D\uDCCB Caption</button>
                <button class="btn btn-primary btn-sm flex-1" id="sg-to-reel">\uD83C\uDFAC Als Reel exportieren (3 Cr)</button>
            </div>
            <div id="sg-reel-progress" style="display:none;margin-top:12px;"><div style="background:var(--card-bg);border:1px solid var(--border);border-radius:10px;padding:12px;"><div class="flex items-center gap-2"><span class="spinner-sm"></span><span id="sg-reel-text" style="font-size:13px;">Erstelle Reel...</span></div></div></div>
            <div id="sg-reel-result" style="display:none;margin-top:12px;"></div>`;

        document.getElementById('sg-copy-caption').onclick = () => {
            navigator.clipboard.writeText(caption + '\n\n' + hashtags).then(() => Toast.success('Kopiert!'));
        };
        document.getElementById('sg-to-reel').onclick = () => this._convertToReel();
    },

    async _convertToReel() {
        if (!this._slides?.length) return;
        const btn = document.getElementById('sg-to-reel');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const prog = document.getElementById('sg-reel-progress');
        prog.style.display = 'block';

        const steps = ['\uD83C\uDF99\uFE0F Voice-Over...','\uD83C\uDFAC Zusammenf\u00fcgen...','\uD83D\uDD27 Exportieren...'];
        let si = 0;
        const timer = setInterval(() => { const t = document.getElementById('sg-reel-text'); if (t && si < steps.length) t.textContent = steps[si++]; }, 4000);

        const res = await API.post('/generate/story-to-reel', {
            slide_urls: this._slides.map(s => s.url),
            script: this._script,
            topic: document.getElementById('sg-topic').value.trim(),
            duration: this._slides.length * 5
        });

        clearInterval(timer);
        prog.style.display = 'none';
        btn.disabled = false; btn.innerHTML = '\uD83C\uDFAC Als Reel exportieren (3 Cr)';

        if (!res?.video_url) { Toast.error(res?.message || 'Konvertierung fehlgeschlagen'); return; }

        const rr = document.getElementById('sg-reel-result');
        rr.style.display = 'block';
        rr.innerHTML = `
            <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:12px;overflow:hidden;">
                <video src="${res.video_url}" controls style="width:100%;max-height:360px;background:#000;" playsinline></video>
                <div style="padding:12px;">
                    <a href="${res.video_url}" download="story_reel.mp4" class="btn btn-primary btn-sm w-full">\u2B07\uFE0F Reel herunterladen (${res.duration}s)</a>
                    <div style="font-size:11px;color:var(--text-muted);margin-top:6px;">TTS: ${res.tts_provider} \u00B7 ${res.credits_used} Cr</div>
                </div>
            </div>`;
        Toast.success('Story → Reel! ' + res.credits_used + ' Credits');
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t || ''; return d.innerHTML; }
};
