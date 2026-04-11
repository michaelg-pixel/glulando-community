/**
 * glulando.de — PPTX Course Render Patch v1.2
 * v1.2: FIX _token() statt localStorage direkt, Skip-Button bei hängendem Render
 * v1.1: Dynamische Voice-Listen pro TTS-Provider (inkl. ElevenLabs API)
 */
(function() {
    if (!window.PptxCourseWizard) return;
    const W = window.PptxCourseWizard;

    // Helper: immer aktuellen Token lesen
    const _tok = () => (typeof window.getValidToken === 'function')
        ? window.getValidToken()
        : (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token') || '';

    // Override _showDoneStep to add render option
    W._showDoneStep = function(data) {
        document.getElementById('pcw-body').innerHTML = `
        <div class="pcw-done">
            <div style="font-size:48px;margin-bottom:12px">&#127891;</div>
            <h3>Kurs angelegt!</h3>
            <p><strong>${this._esc(data.title||this.courseTitle)}</strong></p>
            <p class="pcw-hint">${data.modules} Module &middot; ${data.lessons} Lektionen</p>
            <div style="margin:20px 0;padding:16px;border-radius:12px;background:var(--card-bg,#1e293b)">
                <p style="margin:0 0 12px;font-weight:600">&#127908; Videos generieren</p>
                <p class="pcw-hint" style="margin:0 0 12px">KI spricht die Scripts ein und erstellt Videos f&uuml;r jede Lektion.</p>
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
                    <select id="pcw-tts-provider" class="pcw-input-sm" style="flex:1;min-width:140px" onchange="PptxCourseWizard._loadVoices()">
                        <option value="openai">OpenAI TTS</option>
                        <option value="google">Google TTS</option>
                        <option value="elevenlabs">ElevenLabs</option>
                    </select>
                    <select id="pcw-voice-id" class="pcw-input-sm" style="flex:1;min-width:120px">
                        <option value="">L&auml;dt...</option>
                    </select>
                </div>
                <button class="pcw-btn pcw-btn-primary" style="width:100%" onclick="PptxCourseWizard._startRender()">&#9654; Rendering starten</button>
            </div>
            <div class="pcw-done-actions">
                <button class="pcw-btn" onclick="PptxCourseWizard.close();Router.navigate('/admin/courses')">Sp&auml;ter &mdash; zu meinen Kursen</button>
            </div>
        </div>`;
        this._courseData = data;
        this._loadVoices();
    };

    // Load voices dynamically from API
    W._loadVoices = async function() {
        const sel = document.getElementById('pcw-voice-id');
        const provider = document.getElementById('pcw-tts-provider')?.value || 'openai';
        if (!sel) return;
        sel.innerHTML = '<option value="">L&auml;dt...</option>';
        try {
            const r = await fetch(`/api/v1/admin/pptx-course/voices/${provider}`, {
                headers: { 'Authorization': 'Bearer ' + _tok() }
            });
            const j = await r.json();
            if (!j.success || !j.data?.voices?.length) {
                sel.innerHTML = '<option value="">Keine Voices verf&uuml;gbar</option>'; return;
            }
            sel.innerHTML = j.data.voices.map(v =>
                `<option value="${v.id}">${W._esc(v.name)}</option>`
            ).join('');
        } catch (e) {
            sel.innerHTML = '<option value="">Fehler beim Laden</option>';
        }
    };

    // Start Render
    W._startRender = async function() {
        const provider = document.getElementById('pcw-tts-provider')?.value || 'openai';
        const voiceId = document.getElementById('pcw-voice-id')?.value;
        if (!voiceId) { window.showToast?.('Bitte Voice ausw\u00e4hlen','error'); return; }
        try {
            const r = await fetch(`/api/v1/admin/pptx-course/start-render/${this.jobId}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + _tok() },
                body: JSON.stringify({ tts_provider: provider, voice_id: voiceId })
            });
            const j = await r.json();
            if (!j.success) throw new Error(j.message || 'Fehler');
            this._renderJobId = j.data.render_job_id;
            this._renderTotal = j.data.slides_to_render;
            this._showRenderProgress();
        } catch (e) { window.showToast?.(e.message, 'error'); }
    };

    // Progress UI — v1.2: Skip-Button, damit Nutzer nicht hängt
    W._showRenderProgress = function() {
        document.getElementById('pcw-body').innerHTML = `
        <div class="pcw-done" style="text-align:center">
            <div id="pcw-render-spinner" style="font-size:48px;margin-bottom:12px;animation:pcw-spin 2s linear infinite">&#9881;</div>
            <h3>Videos werden erstellt...</h3>
            <p class="pcw-hint" id="pcw-render-status">Starte Rendering...</p>
            <div class="pcw-progress-wrap" style="margin:20px 0">
                <div class="pcw-progress-bar"><div id="pcw-render-fill" class="pcw-progress-fill" style="width:0%"></div></div>
            </div>
            <p id="pcw-render-detail" class="pcw-hint"></p>
            <div style="margin-top:20px">
                <button class="pcw-btn" onclick="PptxCourseWizard._skipRender()" style="font-size:13px;opacity:0.75">
                    &#128218; Kurs ohne Videos &ouml;ffnen
                </button>
            </div>
        </div>`;
        if (!document.getElementById('pcw-spin-style')) {
            const s = document.createElement('style'); s.id = 'pcw-spin-style';
            s.textContent = '@keyframes pcw-spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}';
            document.head.appendChild(s);
        }
        this._pollInterval = setInterval(() => this._pollProgress(), 5000);
        setTimeout(() => this._pollProgress(), 2000);
    };

    // v1.2: Skip-Button — direkt zu den Kursen ohne auf Worker zu warten
    W._skipRender = function() {
        if (this._pollInterval) clearInterval(this._pollInterval);
        const cd = this._courseData || {};
        const dest = cd.course_id ? `/admin/courses/${cd.course_id}` : '/admin/courses';
        this.close();
        if (typeof Router !== 'undefined') Router.navigate(dest);
    };

    W._pollProgress = async function() {
        if (!this._renderJobId) return;
        try {
            // v1.2: Token immer frisch lesen
            const r = await fetch(`/api/v1/admin/pptx-course/render-progress/${this._renderJobId}`, {
                headers: { 'Authorization': 'Bearer ' + _tok() }
            });
            if (r.status === 401) {
                // Token refresh versuchen, nicht logout
                if (typeof API !== 'undefined') await API.refreshToken().catch(() => {});
                return;
            }
            const j = await r.json(); if (!j.success) return;
            const d = j.data;
            const fill = document.getElementById('pcw-render-fill');
            const status = document.getElementById('pcw-render-status');
            const detail = document.getElementById('pcw-render-detail');
            if (fill) fill.style.width = d.percent + '%';
            if (detail) detail.textContent = `${d.done}/${d.total} fertig` + (d.failed>0 ? ` \u00b7 ${d.failed} fehlgeschlagen` : '');
            if (d.status === 'completed') {
                clearInterval(this._pollInterval);
                if (fill) fill.style.width = '100%';
                if (status) status.textContent = 'Alle Videos fertig!';
                const sp = document.getElementById('pcw-render-spinner');
                if (sp) { sp.style.animation='none'; sp.textContent='\u2705'; }
                setTimeout(() => this._showFinalDone(), 1500);
            } else if (d.status === 'failed') {
                clearInterval(this._pollInterval);
                if (status) status.textContent = 'Rendering fehlgeschlagen';
                const sp = document.getElementById('pcw-render-spinner');
                if (sp) { sp.style.animation='none'; sp.textContent='\u274c'; }
            }
        } catch (e) {}
    };

    W._showFinalDone = function() {
        const cd = this._courseData || {};
        document.getElementById('pcw-body').innerHTML = `<div class="pcw-done">
            <div style="font-size:48px;margin-bottom:12px">&#127881;</div>
            <h3>Kurs ist fertig!</h3>
            <p><strong>${this._esc(cd.title||this.courseTitle)}</strong></p>
            <p class="pcw-hint">${cd.modules||'?'} Module &middot; ${cd.lessons||'?'} Lektionen &middot; Videos live auf Bunny.net</p>
            <div class="pcw-done-actions" style="margin-top:20px">
                <button class="pcw-btn pcw-btn-primary" onclick="PptxCourseWizard.close();Router.navigate('/admin/courses/${cd.course_id||''}')">&#128218; Kurs &ouml;ffnen</button>
                <button class="pcw-btn" onclick="PptxCourseWizard.close();Router.navigate('/admin/courses')">Zur &Uuml;bersicht</button>
            </div>
        </div>`;
    };

    const _origClose = W.close.bind(W);
    W.close = function() { if (this._pollInterval) clearInterval(this._pollInterval); _origClose(); };
})();
