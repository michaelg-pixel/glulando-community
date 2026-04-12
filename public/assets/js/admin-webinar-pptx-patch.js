/**
 * glulando.de — Webinar PPTX Patch v2.3
 * v2.3: Erweiterte Webinar-Laenge (bis 90 Min + freies Minutenfeld)
 * v2.2: FIX "nichts passiert" nach Upload 100%
 */
(function() {
    const origPage = window.PageAdminWebinars;
    if (!origPage) return;

    window.PageAdminWebinars = async function(p, el) {
        await origPage(p, el);
        const btnRow = el.querySelector('[style*="display:flex"][style*="gap:8px"]');
        if (!btnRow) return;
        const b = document.createElement('button');
        b.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
        b.innerHTML = '&#128202; PowerPoint';
        b.addEventListener('click', () => WPW.open());
        btnRow.insertBefore(b, btnRow.firstChild);
    };
    Router.add('/admin/webinars', window.PageAdminWebinars, { auth: true, admin: true });

    const WPW = {
        jobId: null, slides: [], title: '', webinarId: null, renderJobId: null, pollIv: null,

        open() {
            this.jobId = null; this.slides = []; this.title = ''; this.webinarId = null;
            document.getElementById('wpw-overlay')?.remove();
            const o = document.createElement('div'); o.id = 'wpw-overlay';
            o.style.cssText = 'position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .3s';
            o.innerHTML = `<div style="width:min(95vw,560px);max-height:90vh;display:flex;flex-direction:column;background:var(--bg-primary,#fff);border-radius:16px;box-shadow:0 24px 64px rgba(0,0,0,.3);overflow:hidden">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border-color,#e5e7eb)">
                    <div style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:15px"><span style="font-size:20px">&#127897;</span>Webinar aus PowerPoint</div>
                    <button onclick="WPW.close()" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-secondary,#666)">&times;</button>
                </div>
                <div id="wpw-body" style="flex:1;overflow-y:auto;padding:18px;-webkit-overflow-scrolling:touch"></div>
            </div>`;
            document.body.appendChild(o);
            requestAnimationFrame(() => o.style.opacity = '1');
            this._upload();
        },

        close() { if (this.pollIv) clearInterval(this.pollIv); this.pollIv = null; document.getElementById('wpw-overlay')?.remove(); },
        _h() { return { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') }; },
        _esc(s) { return (s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); },

        // v2.3: Ziel-Woerter aus Dropdown oder freiem Feld
        _getTargetWords() {
            const sel = document.getElementById('wpw-words')?.value || '3000';
            if (sel === 'custom') {
                const min = parseInt(document.getElementById('wpw-custom-min')?.value || '20');
                return Math.max(500, Math.round(min * 150));
            }
            return parseInt(sel);
        },

        _upload() {
            const body = document.getElementById('wpw-body');
            body.innerHTML = `<div id="wpw-dz" style="border:2px dashed var(--border-color,#d1d5db);border-radius:12px;padding:40px 24px;text-align:center">
                <div style="font-size:40px;margin-bottom:8px">&#128193;</div>
                <p><strong>PowerPoint f&uuml;r dein Webinar</strong></p>
                <p style="color:var(--text-tertiary,#9ca3af);font-size:13px">PPTX hierher ziehen oder klicken</p>
                <input type="file" id="wpw-file" accept=".pptx,.ppt" style="display:none">
                <button onclick="document.getElementById('wpw-file').click()" style="margin-top:12px;padding:8px 20px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">Datei w&auml;hlen</button>
            </div>
            <div id="wpw-prog" style="display:none;text-align:center;padding:20px 0">
                <div style="height:6px;background:var(--bg-tertiary,#e5e7eb);border-radius:3px;overflow:hidden;margin:12px 0"><div id="wpw-fill" style="height:100%;background:var(--primary,#6366f1);border-radius:3px;width:0;transition:width .4s"></div></div>
                <p id="wpw-text" style="color:var(--text-tertiary,#9ca3af);font-size:13px">Wird hochgeladen...</p>
            </div>`;
            const dz = document.getElementById('wpw-dz'), fi = document.getElementById('wpw-file');
            dz.addEventListener('dragover', e => { e.preventDefault(); dz.style.borderColor = 'var(--primary,#6366f1)'; });
            dz.addEventListener('dragleave', () => dz.style.borderColor = '');
            dz.addEventListener('drop', e => { e.preventDefault(); dz.style.borderColor = ''; if (e.dataTransfer.files[0]) this._doUpload(e.dataTransfer.files[0]); });
            fi.addEventListener('change', () => { if (fi.files[0]) this._doUpload(fi.files[0]); });
        },

        async _doUpload(file) {
            if (!file.name.toLowerCase().match(/\.pptx?$/)) { window.showToast?.('Nur PPTX','error'); return; }
            document.getElementById('wpw-dz').style.display = 'none';
            document.getElementById('wpw-prog').style.display = 'block';
            const fill = document.getElementById('wpw-fill'), text = document.getElementById('wpw-text');
            const fd = new FormData(); fd.append('file', file);
            let uploadDone = false, dotIv = null;
            const startProcessingAnim = () => {
                fill.style.width = '100%'; fill.style.transition = 'none';
                fill.style.background = 'linear-gradient(90deg, var(--primary,#6366f1) 30%, #a5b4fc 50%, var(--primary,#6366f1) 70%)';
                fill.style.backgroundSize = '200% 100%'; fill.style.animation = 'wpw-shimmer 1.5s ease-in-out infinite';
                if (!document.getElementById('wpw-shimmer-css')) {
                    const st = document.createElement('style'); st.id = 'wpw-shimmer-css';
                    st.textContent = '@keyframes wpw-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}';
                    document.head.appendChild(st);
                }
                let dots = 0; text.textContent = 'Folien werden analysiert';
                dotIv = setInterval(() => { dots = (dots + 1) % 4; text.textContent = 'Folien werden analysiert' + '.'.repeat(dots); }, 600);
            };
            try {
                const xhr = new XMLHttpRequest();
                xhr.timeout = 300000;
                xhr.upload.onprogress = e => { if (e.lengthComputable && !uploadDone) { const p = Math.round(e.loaded/e.total*100); fill.style.width=p+'%'; text.textContent='Upload: '+p+'%'; } };
                xhr.upload.onload = () => { uploadDone = true; startProcessingAnim(); };
                const resp = await new Promise((res, rej) => {
                    xhr.onload = () => { try { res(JSON.parse(xhr.responseText)); } catch(e) { rej(new Error('Ung\u00fcltige Server-Antwort')); } };
                    xhr.onerror = () => rej(new Error('Upload fehlgeschlagen'));
                    xhr.ontimeout = () => rej(new Error('Timeout (max. 5 Min)'));
                    xhr.open('POST', '/api/v1/admin/pptx-course/upload'); xhr.setRequestHeader('Authorization', 'Bearer ' + localStorage.getItem('gl_token')); xhr.send(fd);
                });
                if (dotIv) clearInterval(dotIv);
                if (!resp.success) throw new Error(resp.message);
                this.jobId = resp.data.job_id; this.slides = resp.data.slides || []; this.title = resp.data.course_title || 'Webinar';
                fill.style.animation = 'none'; fill.style.background = '#22c55e'; fill.style.width = '100%';
                text.textContent = '\u2705 ' + this.slides.length + ' Folien erkannt!';
                setTimeout(() => this._showSlides(), 800);
            } catch(e) { if (dotIv) clearInterval(dotIv); fill.style.animation='none'; fill.style.background='#ef4444'; text.textContent='\u274c '+e.message; document.getElementById('wpw-dz').style.display=''; }
        },

        _showSlides() {
            const body = document.getElementById('wpw-body'), n = this.slides.length;
            let html = `<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
                <input type="text" id="wpw-title" value="${this._esc(this.title)}" placeholder="Webinar-Titel" style="flex:1;font-size:16px;font-weight:600;border:1px solid var(--border-color,#d1d5db);border-radius:8px;padding:8px 12px;background:var(--bg-primary,#fff);color:var(--text-primary,#111)">
                <span style="background:var(--primary-bg,#eef2ff);color:var(--primary,#6366f1);padding:4px 10px;border-radius:20px;font-size:12px;font-weight:600;white-space:nowrap">${n} Folien</span>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:8px">
                <select id="wpw-words" onchange="document.getElementById('wpw-custom-wrap').style.display=this.value==='custom'?'flex':'none'" style="padding:6px 10px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px;background:var(--bg-primary,#fff)">
                    <option value="1500">~10 Min</option>
                    <option value="3000" selected>~20 Min</option>
                    <option value="5000">~35 Min</option>
                    <option value="8000">~55 Min</option>
                    <option value="10500">~70 Min</option>
                    <option value="13500">~90 Min</option>
                    <option value="custom">Eigene L&auml;nge...</option>
                </select>
                <div id="wpw-custom-wrap" style="display:none;align-items:center;gap:4px">
                    <input type="number" id="wpw-custom-min" min="5" max="180" value="45" style="width:60px;padding:6px 8px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px;text-align:center">
                    <span style="font-size:12px;color:var(--text-tertiary,#9ca3af)">Min</span>
                </div>
                <button id="wpw-gen" style="padding:6px 14px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px;font-weight:500;cursor:pointer;background:var(--bg-secondary,#f9fafb)">&#x1F916; Scripts generieren</button>
            </div>
            <div id="wpw-gen-prog" style="display:none;margin-bottom:10px">
                <div style="height:5px;background:var(--bg-tertiary,#e5e7eb);border-radius:3px;overflow:hidden"><div id="wpw-gen-fill" style="height:100%;background:#F59E0B;border-radius:3px;width:0;transition:width .3s"></div></div>
                <p id="wpw-gen-status" style="color:var(--text-tertiary,#9ca3af);font-size:12px;margin:4px 0 0"></p>
            </div>
            <p id="wpw-winfo" style="color:var(--text-tertiary,#9ca3af);font-size:12px;margin:0 0 12px"></p>
            <div id="wpw-slides" style="display:flex;flex-direction:column;gap:10px">`;
            this.slides.forEach((s,i) => {
                const notes = s.tts_script||s.speaker_notes||'', title = s.lesson_title||s.title||`Folie ${i+1}`;
                const wc = notes ? notes.split(/\s+/).filter(w=>w).length : 0;
                html += `<div class="wpw-card" style="border:1px solid var(--border-color,#e5e7eb);border-radius:10px;padding:12px;background:var(--bg-secondary,#f9fafb)">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
                        <span style="width:24px;height:24px;border-radius:50%;background:var(--primary,#6366f1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0">${i+1}</span>
                        <input type="text" class="wpw-stitle" value="${this._esc(title)}" data-id="${s.id}" style="flex:1;font-weight:500;border:1px solid transparent;border-radius:6px;padding:4px 8px;font-size:14px;background:transparent">
                        ${wc>0?`<span style="font-size:11px;color:var(--text-tertiary,#9ca3af)">${wc} W.</span>`:''}
                    </div>
                    ${s.slide_image_url?`<img src="${s.slide_image_url}" style="width:100%;border-radius:8px;margin-bottom:8px;border:1px solid var(--border-color,#e5e7eb)">`:''}
                    <textarea class="wpw-script" rows="${wc>100?5:2}" data-id="${s.id}" placeholder="Voiceover-Script..." style="width:100%;border:1px solid var(--border-color,#d1d5db);border-radius:6px;padding:8px 10px;font-size:13px;resize:vertical;min-height:44px;font-family:inherit;background:var(--bg-primary,#fff);color:var(--text-primary,#111)">${this._esc(notes)}</textarea>
                </div>`;
            });
            html += `</div>
            <div style="display:flex;gap:8px;justify-content:flex-end;padding-top:14px;border-top:1px solid var(--border-color,#e5e7eb);margin-top:14px">
                <button id="wpw-save" style="padding:8px 16px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;background:var(--bg-primary,#fff);font-size:13px;font-weight:500;cursor:pointer">&#128190; Speichern</button>
                <button id="wpw-create" style="padding:8px 20px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">&#127897; Webinar erstellen</button>
            </div>`;
            body.innerHTML = html;
            document.getElementById('wpw-gen').addEventListener('click', () => this._genSlideBySlide());
            document.getElementById('wpw-save').addEventListener('click', () => this._saveSlides());
            document.getElementById('wpw-create').addEventListener('click', () => this._createWebinar());
            this._updateWInfo();
        },

        _updateWInfo() {
            const el = document.getElementById('wpw-winfo'); if (!el) return;
            let t = 0; document.querySelectorAll('.wpw-script').forEach(ta => { t += (ta.value||'').split(/\s+/).filter(w=>w).length; });
            el.textContent = t>0 ? `Aktuell: ${t.toLocaleString('de')} W\u00f6rter (~${Math.round(t/150)} Min)` : '';
        },

        async _genSlideBySlide() {
            const btn = document.getElementById('wpw-gen'), pw = document.getElementById('wpw-gen-prog');
            const fill = document.getElementById('wpw-gen-fill'), status = document.getElementById('wpw-gen-status');
            if (btn) { btn.disabled=true; btn.textContent='\u23f3 Generiere...'; }
            if (pw) pw.style.display='block';
            const totalWords = this._getTargetWords();
            const n = this.slides.length, wps = Math.round(totalWords/n);
            let totalGen=0, done=0, failed=0;
            for (let i=0; i<n; i++) {
                const sn = this.slides[i].slide_number||(i+1);
                if (status) status.textContent = `Folie ${sn}/${n} (~${wps} W/Folie)...`;
                if (fill) fill.style.width = Math.round((i/n)*100)+'%';
                try {
                    const r = await fetch(`/api/v1/admin/pptx-course/generate-script-single/${this.jobId}/${sn}`, {
                        method:'POST', headers:this._h(),
                        body: JSON.stringify({ tone:'webinar-praesentierend', language:'de', words_per_slide: wps })
                    });
                    const j = await r.json();
                    if (j.success && j.data?.script) {
                        const ta = document.querySelector(`.wpw-script[data-id="${this.slides[i].id}"]`);
                        if (ta) { ta.value = j.data.script; ta.rows = Math.max(2, Math.ceil(j.data.script.length/200)); }
                        totalGen += j.data.word_count||0; this.slides[i].tts_script = j.data.script; done++;
                    } else failed++;
                } catch(e) { failed++; }
            }
            if (fill) fill.style.width='100%';
            if (status) status.textContent = `Fertig! ${totalGen.toLocaleString('de')} W\u00f6rter (~${Math.round(totalGen/150)} Min)` + (failed>0?` (${failed} fehlgeschlagen)`:'');
            if (btn) { btn.disabled=false; btn.textContent='\uD83E\uDD16 Scripts neu generieren'; }
            this._updateWInfo();
            window.showToast?.(`${done}/${n} Scripts (~${Math.round(totalGen/150)} Min)`, failed>0?'warning':'success');
        },

        async _saveSlides() {
            const updates = [];
            document.querySelectorAll('.wpw-stitle').forEach((el,i) => {
                const scriptEl = document.querySelectorAll('.wpw-script')[i];
                updates.push({ id:parseInt(el.dataset.id), slide_number:i+1, lesson_title:el.value, tts_script:scriptEl?.value||'', module_title:'Webinar' });
            });
            try {
                const r = await fetch(`/api/v1/admin/pptx-course/slides/${this.jobId}`, { method:'PUT', headers:this._h(), body:JSON.stringify({slides:updates}) });
                const j = await r.json(); if (!j.success) throw new Error(j.message);
                window.showToast?.('Gespeichert!','success');
            } catch(e) { window.showToast?.(e.message,'error'); }
        },

        async _createWebinar() {
            await this._saveSlides();
            const title = document.getElementById('wpw-title')?.value||this.title;
            this.title = title;
            const btn = document.getElementById('wpw-create');
            if (btn) { btn.disabled=true; btn.textContent='\u23f3 Erstelle...'; }
            try {
                const scripts = []; document.querySelectorAll('.wpw-script').forEach(el => { if (el.value.trim()) scripts.push(el.value.trim()); });
                const r = await fetch('/api/v1/admin/webinars', { method:'POST', headers:this._h(),
                    body: JSON.stringify({ title, description:scripts.join('\n\n').substring(0,2000)||`Aus PowerPoint (${this.slides.length} Folien)`,
                        type:'evergreen', chat_enabled:1, status:'upcoming', pptx_job_id:this.jobId })
                });
                const j = await r.json(); if (!j.success) throw new Error(j.message);
                this.webinarId = j.data?.id||j.id;
                this._showRenderStep(title);
            } catch(e) { window.showToast?.(e.message,'error'); if (btn) { btn.disabled=false; btn.textContent='\uD83C\uDF99 Webinar erstellen'; } }
        },

        _showRenderStep(title) {
            document.getElementById('wpw-body').innerHTML = `<div style="text-align:center;padding:20px 0">
                <div style="font-size:48px;margin-bottom:12px">&#127897;</div>
                <h3 style="margin:0 0 4px;font-size:18px">Webinar angelegt!</h3>
                <p style="color:var(--text-tertiary,#9ca3af);font-size:13px;margin-bottom:20px">${this._esc(title)}</p>
                <div style="padding:16px;border-radius:12px;background:var(--bg-secondary,#f9fafb);border:1px solid var(--border-color,#e5e7eb);text-align:left">
                    <p style="margin:0 0 12px;font-weight:600;font-size:14px">&#127908; Webinar-Video generieren</p>
                    <p style="color:var(--text-tertiary,#9ca3af);font-size:12px;margin:0 0 12px">KI spricht die Scripts ein und erstellt das Webinar-Video.</p>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
                        <select id="wpw-tts" style="flex:1;min-width:130px;padding:6px 10px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px" onchange="WPW._loadVoices()">
                            <option value="openai">OpenAI TTS</option>
                            <option value="google">Google TTS</option>
                            <option value="elevenlabs">ElevenLabs</option>
                        </select>
                        <select id="wpw-voice" style="flex:1;min-width:120px;padding:6px 10px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px">
                            <option value="">L&auml;dt...</option>
                        </select>
                    </div>
                    <button onclick="WPW._startRender()" style="width:100%;padding:10px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">&#9654; Rendering starten</button>
                </div>
                <div style="margin-top:14px">
                    <button onclick="WPW.close();Router.navigate('/admin/webinars')" style="padding:8px 16px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px;cursor:pointer;background:var(--bg-primary,#fff)">Sp&auml;ter &mdash; zu Webinaren</button>
                </div>
            </div>`;
            this._loadVoices();
        },

        async _loadVoices() {
            const sel = document.getElementById('wpw-voice'), prov = document.getElementById('wpw-tts')?.value||'openai';
            if (!sel) return; sel.innerHTML = '<option value="">L&auml;dt...</option>';
            try {
                const r = await fetch(`/api/v1/admin/pptx-course/voices/${prov}`, { headers:{'Authorization':'Bearer '+localStorage.getItem('gl_token')} });
                const j = await r.json();
                if (!j.success||!j.data?.voices?.length) { sel.innerHTML='<option value="">Keine Voices</option>'; return; }
                sel.innerHTML = j.data.voices.map(v => `<option value="${v.id}">${this._esc(v.name)}</option>`).join('');
            } catch(e) { sel.innerHTML='<option value="">Fehler</option>'; }
        },

        async _startRender() {
            const prov = document.getElementById('wpw-tts')?.value||'openai';
            const voice = document.getElementById('wpw-voice')?.value;
            if (!voice) { window.showToast?.('Bitte Voice w\u00e4hlen','error'); return; }
            try {
                const r = await fetch(`/api/v1/admin/pptx-course/start-render/${this.jobId}`, { method:'POST', headers:this._h(), body:JSON.stringify({ tts_provider:prov, voice_id:voice }) });
                const j = await r.json(); if (!j.success) throw new Error(j.message);
                this.renderJobId = j.data.render_job_id;
                this._showProgress(j.data.slides_to_render);
            } catch(e) { window.showToast?.(e.message,'error'); }
        },

        _showProgress(total) {
            document.getElementById('wpw-body').innerHTML = `<div style="text-align:center;padding:30px 0">
                <div id="wpw-spinner" style="font-size:48px;margin-bottom:12px;animation:wpw-spin 2s linear infinite">&#9881;</div>
                <h3 style="margin:0 0 8px">Webinar-Video wird erstellt...</h3>
                <p id="wpw-rstatus" style="color:var(--text-tertiary,#9ca3af);font-size:13px">Starte...</p>
                <div style="height:6px;background:var(--bg-tertiary,#e5e7eb);border-radius:3px;overflow:hidden;margin:16px 0"><div id="wpw-rfill" style="height:100%;background:var(--primary,#6366f1);border-radius:3px;width:0;transition:width .3s"></div></div>
                <p id="wpw-rdetail" style="color:var(--text-tertiary,#9ca3af);font-size:12px"></p>
            </div>`;
            if (!document.getElementById('wpw-spin-css')) { const s=document.createElement('style');s.id='wpw-spin-css';s.textContent='@keyframes wpw-spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}';document.head.appendChild(s); }
            this.pollIv = setInterval(() => this._poll(), 5000);
            setTimeout(() => this._poll(), 2000);
        },

        async _poll() {
            if (!this.renderJobId) return;
            try {
                const r = await fetch(`/api/v1/admin/pptx-course/render-progress/${this.renderJobId}`, { headers:{'Authorization':'Bearer '+localStorage.getItem('gl_token')} });
                const j = await r.json(); if (!j.success) return;
                const d = j.data, fill = document.getElementById('wpw-rfill'), st = document.getElementById('wpw-rstatus'), det = document.getElementById('wpw-rdetail');
                if (fill) fill.style.width=d.percent+'%';
                if (det) det.textContent=`${d.done}/${d.total} fertig`+(d.failed>0?` \u00b7 ${d.failed} fehlgeschlagen`:'');
                if (d.status==='completed') { clearInterval(this.pollIv); this.pollIv=null; if(fill)fill.style.width='100%'; if(st)st.textContent='Alle Videos fertig!'; const sp=document.getElementById('wpw-spinner');if(sp){sp.style.animation='none';sp.textContent='\u2705';} setTimeout(()=>this._showDone(),1500); }
                else if (d.status==='failed') { clearInterval(this.pollIv); this.pollIv=null; if(st)st.textContent='Rendering fehlgeschlagen'; const sp=document.getElementById('wpw-spinner');if(sp){sp.style.animation='none';sp.textContent='\u274c';} }
            } catch(e){}
        },

        _showDone() {
            document.getElementById('wpw-body').innerHTML = `<div style="text-align:center;padding:30px 0">
                <div style="font-size:48px;margin-bottom:12px">&#127881;</div>
                <h3 style="margin:0 0 4px">Webinar ist fertig!</h3>
                <p style="color:var(--text-tertiary,#9ca3af);font-size:13px">${this._esc(this.title)} &middot; Videos live auf Bunny.net</p>
                <div style="display:flex;gap:8px;justify-content:center;margin-top:20px;flex-wrap:wrap">
                    <button onclick="WPW.close();Router.navigate('/admin/webinars')" style="padding:10px 20px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">&#128218; Zu meinen Webinaren</button>
                </div>
            </div>`;
        }
    };
    window.WPW = WPW;
})();
