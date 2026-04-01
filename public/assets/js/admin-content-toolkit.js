/**
 * glulando.de — Admin Content Toolkit v1.0
 * Carousel, QuoteCards, Thumbnails, Batch-Woche, Repurposing, Trending Hooks
 */

window.ContentToolkit = {

    open(tab) {
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `
        <div class="modal" style="max-width:560px;width:calc(100% - 24px);margin:12px auto;max-height:92vh;overflow-y:auto;">
            <div class="modal-header flex justify-between items-center">
                <h2 style="margin:0;font-size:18px;">\uD83D\uDEE0\uFE0F Content Toolkit</h2>
                <button class="btn btn-ghost ct-close">\u2715</button>
            </div>
            <div style="padding:0 16px;overflow-x:auto;border-bottom:1px solid var(--border);">
                <div class="tabs" id="ct-tabs" style="flex-wrap:nowrap;">
                    <button class="tab ${tab==='carousel'?'active':''}" data-t="carousel">\uD83D\uDCDA Carousel</button>
                    <button class="tab ${tab==='quote'?'active':''}" data-t="quote">\u2728 Zitat</button>
                    <button class="tab ${tab==='thumb'?'active':''}" data-t="thumb">\uD83D\uDDBC\uFE0F Thumbnail</button>
                    <button class="tab ${tab==='batch'?'active':''}" data-t="batch">\uD83D\uDCC5 7-Tage</button>
                    <button class="tab ${tab==='repurpose'?'active':''}" data-t="repurpose">\u267B\uFE0F Repurpose</button>
                    <button class="tab ${tab==='hooks'?'active':''}" data-t="hooks">\uD83C\uDFA3 Hooks</button>
                </div>
            </div>
            <div class="modal-body" style="padding:16px;" id="ct-body"></div>
        </div>`;
        document.body.appendChild(ov);
        ov.querySelectorAll('.ct-close').forEach(b => b.onclick = () => ov.remove());
        ov.addEventListener('click', e => { if (e.target === ov) ov.remove(); });
        document.getElementById('ct-tabs').onclick = e => { const t = e.target.closest('.tab'); if (!t) return; document.querySelectorAll('#ct-tabs .tab').forEach(b => b.classList.remove('active')); t.classList.add('active'); this._showTab(t.dataset.t); };
        this._showTab(tab || 'carousel');
    },

    _showTab(t) {
        const b = document.getElementById('ct-body');
        const forms = {
            carousel: `<div class="form-group"><label class="form-label">Thema *</label><input class="form-input" id="ct-topic" placeholder="z.B. 5 Tipps f\u00fcr besseren Schlaf"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;"><div class="form-group"><label class="form-label">Slides</label><select class="form-select" id="ct-count"><option value="5" selected>5</option><option value="7">7</option><option value="10">10</option></select></div><div class="form-group"><label class="form-label">Stil</label><select class="form-select" id="ct-style"><option value="educational">Lehrreich</option><option value="motivational">Motivierend</option><option value="sales">Verkauf</option></select></div></div>
                <button class="btn btn-primary w-full" id="ct-go">\uD83D\uDCDA Carousel generieren (2-3 Cr)</button>`,
            quote: `<div class="form-group"><label class="form-label">Zitat *</label><textarea class="form-textarea" id="ct-quote" rows="3" placeholder="Das Leben ist zu kurz f\u00fcr sp\u00e4ter."></textarea></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;"><div class="form-group"><label class="form-label">Autor</label><input class="form-input" id="ct-author" placeholder="optional"></div><div class="form-group"><label class="form-label">Format</label><select class="form-select" id="ct-qfmt"><option value="square">Quadrat</option><option value="portrait">Story (9:16)</option></select></div></div>
                <button class="btn btn-primary w-full" id="ct-go">\u2728 Quote Card (1 Cr)</button>`,
            thumb: `<div class="form-group"><label class="form-label">Titel *</label><input class="form-input" id="ct-title" placeholder="z.B. Wie du 10K/Monat verdienst"></div>
                <div class="form-group"><label class="form-label">Format</label><select class="form-select" id="ct-tfmt"><option value="youtube">YouTube (1280\u00d7720)</option><option value="course">Kurs (1080\u00d7)</option></select></div>
                <button class="btn btn-primary w-full" id="ct-go">\uD83D\uDDBC\uFE0F Thumbnail (1 Cr)</button>`,
            batch: `<div class="form-group"><label class="form-label">Nische / Thema *</label><input class="form-input" id="ct-niche" placeholder="z.B. Fitness f\u00fcr Berufst\u00e4tige"></div>
                <div class="form-group"><label class="form-label">Stil</label><select class="form-select" id="ct-bstyle"><option value="educational">Lehrreich</option><option value="motivational">Motivierend</option><option value="sales">Verkauf</option><option value="storytelling">Storytelling</option></select></div>
                <button class="btn btn-primary w-full" id="ct-go">\uD83D\uDCC5 7-Tage Plan (2 Cr)</button>`,
            repurpose: `<div class="form-group"><label class="form-label">Quelltext *</label><textarea class="form-textarea" id="ct-source" rows="5" placeholder="F\u00fcge hier einen Blog-Post, Kurs-Lektion oder l\u00e4ngeren Text ein..."></textarea></div>
                <button class="btn btn-primary w-full" id="ct-go">\u267B\uFE0F Repurpose → 3 Formate (2 Cr)</button>`,
            hooks: `<div class="form-group"><label class="form-label">Nische *</label><input class="form-input" id="ct-hniche" placeholder="z.B. Online-Business"></div>
                <div class="flex gap-2"><button class="btn btn-primary flex-1" id="ct-go">\uD83C\uDFA3 10 Trending Hooks (1 Cr)</button><button class="btn btn-secondary flex-1" id="ct-go2">\uD83C\uDFAF A/B Varianten</button></div>`
        };
        b.innerHTML = (forms[t] || '') + '<div id="ct-result" style="margin-top:16px;"></div>';
        const go = document.getElementById('ct-go');
        if (go) go.onclick = () => this._execute(t);
        const go2 = document.getElementById('ct-go2');
        if (go2) go2.onclick = () => this._executeAB();
    },

    async _execute(t) {
        const btn = document.getElementById('ct-go');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        let endpoint, body;
        switch (t) {
            case 'carousel': endpoint = '/generate/carousel'; body = { topic: document.getElementById('ct-topic')?.value, slide_count: parseInt(document.getElementById('ct-count')?.value||5), style: document.getElementById('ct-style')?.value }; break;
            case 'quote': endpoint = '/generate/quote-card'; body = { quote: document.getElementById('ct-quote')?.value, author: document.getElementById('ct-author')?.value, format: document.getElementById('ct-qfmt')?.value }; break;
            case 'thumb': endpoint = '/generate/thumbnail'; body = { title: document.getElementById('ct-title')?.value, format: document.getElementById('ct-tfmt')?.value }; break;
            case 'batch': endpoint = '/generate/batch-week'; body = { niche: document.getElementById('ct-niche')?.value, style: document.getElementById('ct-bstyle')?.value }; break;
            case 'repurpose': endpoint = '/generate/repurpose'; body = { source_text: document.getElementById('ct-source')?.value }; break;
            case 'hooks': endpoint = '/generate/trending-hooks'; body = { niche: document.getElementById('ct-hniche')?.value }; break;
        }
        const res = await API.post(endpoint, body);
        btn.disabled = false; btn.textContent = '\u2705 Fertig';
        setTimeout(() => this._showTab(t), 100); // Reset button
        if (!res || res.error) { Toast.error(res?.message || 'Fehler'); this._showTab(t); return; }
        this._renderResult(t, res);
        Toast.success((res.credits_used||0) + ' Credits');
    },

    async _executeAB() {
        const topic = document.getElementById('ct-hniche')?.value;
        if (!topic) { Toast.error('Nische eingeben'); return; }
        const btn = document.getElementById('ct-go2');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const res = await API.post('/generate/hook-variants', { topic });
        btn.disabled = false; btn.textContent = '\uD83C\uDFAF A/B Varianten';
        if (!res?.variants) { Toast.error('Fehler'); return; }
        const el = document.getElementById('ct-result');
        el.innerHTML = res.variants.map((v, i) => `<div style="background:var(--bg-secondary);border-radius:10px;padding:12px;margin-bottom:8px;">
            <div style="font-size:11px;color:var(--text-muted);">${v.approach} \u00B7 Retention: ${v.estimated_retention}</div>
            <div style="font-size:15px;font-weight:700;margin:4px 0;">${this._esc(v.hook)}</div>
            <div style="font-size:13px;color:var(--text-secondary);">${this._esc(v.first_slide_text)}</div>
        </div>`).join('');
    },

    _renderResult(t, res) {
        const el = document.getElementById('ct-result');
        if (t === 'carousel' && res.slides) {
            el.innerHTML = `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px;">` +
                res.slides.map((s, i) => `<div style="position:relative;"><img src="${s.url}" style="width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px;"><a href="${s.url}" download="carousel_${i+1}.png" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:4px;padding:2px 6px;font-size:10px;text-decoration:none;">\u2B07</a></div>`).join('') + `</div>`;
        } else if ((t === 'quote' || t === 'thumb') && res.url) {
            el.innerHTML = `<div style="text-align:center;"><img src="${res.url}" style="max-width:100%;max-height:400px;border-radius:12px;"><br><a href="${res.url}" download class="btn btn-primary btn-sm mt-3">\u2B07\uFE0F Download</a></div>`;
        } else if (t === 'batch' && res.week_plan) {
            el.innerHTML = res.week_plan.map(d => `<div style="background:var(--bg-secondary);border-radius:10px;padding:12px;margin-bottom:8px;border-left:3px solid var(--primary);">
                <div style="font-size:11px;color:var(--text-muted);">Tag ${d.day}</div>
                <div style="font-size:15px;font-weight:600;">${this._esc(d.topic)}</div>
                <div style="font-size:13px;color:#EC4899;margin:4px 0;">\uD83C\uDFA3 ${this._esc(d.hook)}</div>
                <div style="font-size:12px;color:var(--text-muted);">${(d.slides||[]).map(s=>s.text).join(' \u2192 ')}</div>
            </div>`).join('');
        } else if (t === 'repurpose' && res.content) {
            const c = res.content;
            el.innerHTML = ['reel','story','carousel'].map(k => {
                const d = c[k]; if(!d) return '';
                return `<div style="background:var(--bg-secondary);border-radius:10px;padding:12px;margin-bottom:8px;">
                    <div style="font-size:14px;font-weight:600;margin-bottom:6px;">${k==='reel'?'\uD83C\uDFAC Reel':k==='story'?'\uD83D\uDCF7 Story':'\uD83D\uDCDA Carousel'}</div>
                    ${d.hook?`<div style="font-size:13px;color:#EC4899;">\uD83C\uDFA3 ${this._esc(d.hook)}</div>`:''}
                    <div style="font-size:12px;color:var(--text-secondary);margin:4px 0;">${(d.slides||[]).map(s=>s.text||s).join(' \u2192 ')}</div>
                    ${d.caption?`<div style="font-size:11px;color:var(--text-muted);margin-top:4px;">${this._esc(d.caption)}</div>`:''}
                </div>`;
            }).join('');
        } else if (t === 'hooks' && res.hooks) {
            el.innerHTML = res.hooks.map((h, i) => `<div style="background:var(--bg-secondary);border-radius:10px;padding:10px 12px;margin-bottom:6px;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <span style="font-size:14px;font-weight:600;">${this._esc(h.hook)}</span>
                    <span style="font-size:10px;background:var(--primary-light);color:var(--primary);padding:2px 6px;border-radius:4px;">${h.format}</span>
                </div>
                <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">${this._esc(h.why_viral)}</div>
            </div>`).join('');
        }
    },

    _esc(t) { const d = document.createElement('div'); d.textContent = t||''; return d.innerHTML; }
};
