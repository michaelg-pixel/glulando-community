/**
 * glulando.de — Admin Reel Generator v3.1
 * v3.1: FIX API-Pfade — /admin/ prefix fuer Admin-Routes
 * 2-Schritt-Flow: Vorschau (1 Cr) → Texte bearbeiten → Video rendern (3-4 Cr)
 */

window.ReelGenerator = {
    _script: null,

    open() {
        this._script = null;
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `
        <div class="modal" style="max-width:540px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">\uD83C\uDFAC Reel / Story Generator</h2>
                <button class="btn btn-ghost rg-close">\u2715</button>
            </div>
            <div class="modal-body" style="padding:16px;">
                <div id="rg-step1">
                    <div style="background:linear-gradient(135deg,#EC489822,#8B5CF622);border-radius:12px;padding:14px;border:1px solid #EC489844;margin-bottom:16px;">
                        <div style="font-size:13px;color:#94a3b8;"><strong>Schritt 1:</strong> KI erstellt Skript + Vorschau-Bild. Du pr\u00fcfst und bearbeitest. Erst dann wird das Video gerendert.</div>
                    </div>
                    <div class="form-group"><label class="form-label">Thema / Idee *</label><input class="form-input" id="rg-topic" placeholder="z.B. 5 Fehler beim Investieren"></div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div class="form-group"><label class="form-label">Format</label><select class="form-select" id="rg-format"><option value="reel">\uD83C\uDFAC Reel</option><option value="short">\uD83D\uDCF1 Short</option><option value="story">\uD83D\uDCF7 Story</option></select></div>
                        <div class="form-group"><label class="form-label">Dauer</label><select class="form-select" id="rg-duration"><option value="15">15s</option><option value="30" selected>30s</option><option value="60">60s</option></select></div>
                    </div>
                    <div class="form-group"><label class="form-label">Stil</label><select class="form-select" id="rg-style"><option value="educational">\uD83D\uDCDA Lehrreich</option><option value="motivational">\uD83D\uDD25 Motivierend</option><option value="sales">\uD83D\uDCB0 Verkauf</option><option value="storytelling">\uD83D\uDCD6 Storytelling</option></select></div>
                    <button class="btn btn-primary w-full" id="rg-preview-btn">\uD83D\uDC41\uFE0F Vorschau generieren (1 Cr)</button>
                </div>
                <div id="rg-step2" style="display:none;"></div>
                <div id="rg-progress" style="display:none;margin-top:16px;"><div style="background:var(--card-bg);border:1px solid var(--border);border-radius:10px;padding:14px;"><div class="flex items-center gap-2 mb-2"><span class="spinner-sm"></span><span id="rg-progress-text" style="font-size:13px;">Generiere...</span></div><div style="height:4px;background:var(--border);border-radius:2px;overflow:hidden;"><div id="rg-progress-bar" style="height:100%;background:linear-gradient(90deg,#EC4899,#8B5CF6);width:10%;transition:width 1s;"></div></div></div></div>
                <div id="rg-result" style="display:none;margin-top:16px;"></div>
            </div>
        </div>`;
        document.body.appendChild(ov);
        ov.querySelectorAll('.rg-close').forEach(b => b.onclick = () => ov.remove());
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        document.getElementById('rg-preview-btn').onclick = () => this._doPreview();
        setTimeout(() => document.getElementById('rg-topic')?.focus(), 100);
    },

    async _doPreview() {
        const topic = document.getElementById('rg-topic').value.trim();
        if (!topic) { Toast.error('Bitte Thema eingeben'); return; }
        const btn = document.getElementById('rg-preview-btn');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Generiere Vorschau...';

        const res = await API.post('/admin/generate/reel-preview', {
            topic, format: document.getElementById('rg-format').value,
            duration: parseInt(document.getElementById('rg-duration').value),
            style: document.getElementById('rg-style').value
        });

        btn.disabled = false; btn.innerHTML = '\uD83D\uDC41\uFE0F Vorschau generieren (1 Cr)';
        if (!res?.script) { Toast.error('Vorschau fehlgeschlagen'); return; }

        this._script = res.script;
        this._showPreview(res);
    },

    _showPreview(res) {
        document.getElementById('rg-step1').style.display = 'none';
        const el = document.getElementById('rg-step2');
        el.style.display = 'block';
        const s = res.script;
        const imgHtml = res.preview_image
            ? `<div style="margin-bottom:16px;border-radius:12px;overflow:hidden;position:relative;max-width:220px;margin:0 auto 16px;">
                <img src="${res.preview_image}" style="width:100%;aspect-ratio:9/16;object-fit:cover;">
                <div style="position:absolute;inset:0;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;padding:16px;">
                    <div style="color:#fff;font-size:16px;font-weight:700;text-align:center;text-shadow:1px 1px 3px rgba(0,0,0,.7);">${this._esc(s.slides?.[0]?.text || s.hook || '')}</div>
                </div>
                <div style="position:absolute;top:0;left:0;right:0;height:4px;background:#667EEA;"></div>
               </div>`
            : '';

        const slidesHtml = (s.slides || []).map((sl, i) =>
            `<div style="background:var(--bg-secondary);border-radius:8px;padding:10px 12px;margin-bottom:8px;">
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:4px;">Slide ${i+1}${i===0?' \uD83C\uDFA3 Hook':''}</div>
                <input class="form-input rg-slide-text" data-idx="${i}" value="${this._escAttr(sl.text)}" style="font-weight:600;margin-bottom:4px;">
                <input class="form-input rg-slide-speaker" data-idx="${i}" value="${this._escAttr(sl.speaker_text || '')}" placeholder="Sprechtext" style="font-size:13px;color:var(--text-secondary);">
            </div>`
        ).join('');

        const falBadge = res.has_fal
            ? '<span style="background:#10b98122;color:#10b981;padding:2px 8px;border-radius:6px;font-size:11px;">\u2705 fal.ai verf\u00fcgbar (mit KI-Bildern, 4 Cr)</span>'
            : '<span style="background:#f59e0b22;color:#f59e0b;padding:2px 8px;border-radius:6px;font-size:11px;">\u26A0 Kein fal.ai (Text-Slides, 3 Cr)</span>';

        el.innerHTML = `
            <div style="background:linear-gradient(135deg,#10b98122,#059e6922);border-radius:12px;padding:14px;border:1px solid #10b98144;margin-bottom:16px;">
                <div style="font-size:13px;color:#94a3b8;"><strong>Schritt 2:</strong> Pr\u00fcfe das Skript, bearbeite Texte, dann rendere das Video.</div>
            </div>
            ${imgHtml}
            <div style="font-size:15px;font-weight:600;margin-bottom:10px;">\uD83D\uDCDD Skript bearbeiten</div>
            ${slidesHtml}
            <div class="form-group"><label class="form-label">Caption</label><textarea class="form-textarea" id="rg-caption" rows="2">${this._esc(s.caption || '')}</textarea></div>
            <div class="form-group"><label class="form-label">Hashtags</label><input class="form-input" id="rg-hashtags" value="${this._escAttr((s.hashtags||[]).join(' '))}"></div>
            <div style="margin-bottom:12px;">${falBadge}</div>
            <div class="flex gap-2">
                <button class="btn btn-ghost flex-1" id="rg-back">\u2190 Zur\u00fcck</button>
                <button class="btn btn-primary flex-1" id="rg-render">\uD83C\uDFAC Video rendern (${res.has_fal ? '4' : '3'} Cr)</button>
            </div>`;

        document.getElementById('rg-back').onclick = () => {
            el.style.display = 'none';
            document.getElementById('rg-step1').style.display = 'block';
        };
        document.getElementById('rg-render').onclick = () => this._doRender();
    },

    async _doRender() {
        const slides = [...document.querySelectorAll('.rg-slide-text')].map((inp, i) => ({
            text: inp.value.trim(),
            speaker_text: document.querySelector(`.rg-slide-speaker[data-idx="${i}"]`)?.value?.trim() || ''
        }));
        const script = {
            ...this._script,
            slides,
            caption: document.getElementById('rg-caption')?.value || this._script.caption,
            hashtags: (document.getElementById('rg-hashtags')?.value || '').split(/\s+/).filter(h => h.length > 1),
        };

        const btn = document.getElementById('rg-render');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const prog = document.getElementById('rg-progress');
        const bar = document.getElementById('rg-progress-bar');
        const txt = document.getElementById('rg-progress-text');
        prog.style.display = 'block';

        const steps = [[10,'\uD83D\uDDBC\uFE0F KI-Bilder...'],[35,'\uD83C\uDF99\uFE0F Voice-Over...'],[60,'\uD83C\uDFAC Slides rendern...'],[85,'\uD83D\uDD27 Zusammenf\u00fcgen...']];
        let si = 0;
        const timer = setInterval(() => { if (si < steps.length) { bar.style.width = steps[si][0]+'%'; txt.textContent = steps[si][1]; si++; } }, 5000);

        const res = await API.post('/admin/generate/reel', {
            topic: document.getElementById('rg-topic').value.trim(),
            format: document.getElementById('rg-format').value,
            duration: parseInt(document.getElementById('rg-duration').value),
            style: document.getElementById('rg-style').value,
            script
        });

        clearInterval(timer);
        bar.style.width = '100%';
        txt.textContent = res?.video_url ? '\u2705 Fertig!' : '\u274C Fehler';
        btn.disabled = false; btn.innerHTML = '\uD83C\uDFAC Nochmal';

        if (!res?.video_url) { Toast.error(res?.message || 'Rendering fehlgeschlagen'); return; }
        this._showResult(res);
        Toast.success(res.credits_used + ' Credits \u2014 Reel fertig!');
        if (window._acfRefresh) window._acfRefresh();
    },

    _showResult(res) {
        document.getElementById('rg-step2').style.display = 'none';
        document.getElementById('rg-progress').style.display = 'none';
        const el = document.getElementById('rg-result');
        const s = res.script || {}; const cap = s.caption || ''; const tags = (s.hashtags || []).join(' ');
        el.style.display = 'block';
        el.innerHTML = `
        <div style="background:var(--card-bg);border:1px solid var(--border);border-radius:12px;overflow:hidden;">
            <video src="${res.video_url}" controls style="width:100%;max-height:400px;background:#000;" playsinline></video>
            <div style="padding:14px;">
                <div class="flex gap-2 mb-3">
                    <a href="${res.video_url}" download="reel.mp4" class="btn btn-primary btn-sm flex-1">\u2B07\uFE0F Download MP4</a>
                    <button class="btn btn-secondary btn-sm flex-1" onclick="ReelGenerator._copy('${this._escAttr(cap+'\\n\\n'+tags)}')">\uD83D\uDCCB Caption</button>
                </div>
                ${cap ? `<div style="font-size:13px;color:var(--text-secondary);margin-bottom:6px;">${this._esc(cap)}</div>` : ''}
                ${tags ? `<div style="font-size:12px;color:var(--text-muted);word-break:break-all;">${this._esc(tags)}</div>` : ''}
                <div style="font-size:11px;color:var(--text-muted);margin-top:8px;">
                    ${res.duration||'?'}s \u00B7 ${res.format} \u00B7 ${res.credits_used} Cr \u00B7 Gesamt: ${1 + res.credits_used} Cr (inkl. Vorschau)
                </div>
            </div>
        </div>`;
    },

    _copy(t) { navigator.clipboard.writeText(t.replace(/\\n/g,'\n')).then(()=>Toast.success('Kopiert!')).catch(()=>Toast.error('Fehler')); },
    _esc(t) { const d=document.createElement('div'); d.textContent=t||''; return d.innerHTML; },
    _escAttr(t) { return (t||'').replace(/"/g,'&quot;').replace(/'/g,"\\'").replace(/`/g,'\\`').replace(/\n/g,'\\n'); }
};
