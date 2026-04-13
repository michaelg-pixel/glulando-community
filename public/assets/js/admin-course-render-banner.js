/**
 * glulando.de — Course Render Banner v1.1
 * v1.1: FIX Polling stoppt wenn Modal geschlossen (kein Memory Leak)
 *       FIX Voice-Escape in Select-Options
 * v1.0: Initial
 * Laedt NACH admin-course-editor-v2.js + admin-pptx-course-render.js
 */
(function() {
    const _origOpen = window.openCourseEditor;
    if (!_origOpen) return;

    const _tok = () => localStorage.getItem('gl_token') || '';
    let _pollTimer = null;

    function clearPoll() { if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; } }

    window.openCourseEditor = function(courseId, courseData, onSave) {
        clearPoll();
        _origOpen(courseId, courseData, onSave);
        if (courseId) setTimeout(() => checkRenderStatus(courseId), 400);
    };

    async function checkRenderStatus(courseId) {
        try {
            const r = await fetch(`/api/v1/admin/courses/${courseId}/render-status`, {
                headers: { 'Authorization': 'Bearer ' + _tok() }
            });
            const j = await r.json();
            if (!j.success) return;
            const d = j.data;
            if (d.can_render && !d.active_job) showRenderBanner(courseId, d);
            else if (d.active_job) showProgressBanner(courseId, d.active_job.id, d.scripted_slides);
        } catch (e) { /* silent */ }
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function showRenderBanner(courseId, data) {
        const tc = document.getElementById('ce2-tab-content');
        if (!tc) return;
        document.getElementById('ce2-render-banner')?.remove();

        const banner = document.createElement('div');
        banner.id = 'ce2-render-banner';
        banner.style.cssText = 'margin-bottom:16px;';
        banner.innerHTML = `
        <div style="background:linear-gradient(135deg,#f59e0b11,#ef444411);border:1px solid #f59e0b44;border-radius:12px;padding:16px;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                <span style="font-size:20px;">&#9888;&#65039;</span>
                <span style="font-weight:700;font-size:14px;color:#f59e0b;">${data.empty_videos} von ${data.total_videos} Videos fehlen</span>
            </div>
            <p style="font-size:13px;color:var(--text-secondary);margin:0 0 12px;">
                Scripts vorhanden (${data.scripted_slides} Slides). KI kann jetzt Videos generieren.
            </p>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
                <select id="crb-tts" style="flex:1;min-width:130px;padding:8px 10px;border-radius:8px;border:1px solid var(--border);background:var(--bg-input);color:var(--text);font-size:13px;">
                    <option value="google">Google TTS</option>
                    <option value="openai">OpenAI TTS</option>
                    <option value="elevenlabs">ElevenLabs</option>
                </select>
                <select id="crb-voice" style="flex:1;min-width:110px;padding:8px 10px;border-radius:8px;border:1px solid var(--border);background:var(--bg-input);color:var(--text);font-size:13px;">
                    <option value="">L&auml;dt...</option>
                </select>
            </div>
            <button id="crb-start" style="width:100%;padding:10px;border:none;border-radius:10px;background:linear-gradient(135deg,#f59e0b,#ef4444);color:#fff;font-weight:700;font-size:14px;cursor:pointer;">
                &#9654; Videos jetzt rendern
            </button>
        </div>`;

        tc.parentNode.insertBefore(banner, tc);
        loadVoices();
        document.getElementById('crb-tts')?.addEventListener('change', loadVoices);
        document.getElementById('crb-start')?.addEventListener('click', () => startRender(courseId));
    }

    async function loadVoices() {
        const sel = document.getElementById('crb-voice');
        const provider = document.getElementById('crb-tts')?.value || 'google';
        if (!sel) return;
        sel.innerHTML = '<option value="">L&auml;dt...</option>';
        try {
            const r = await fetch(`/api/v1/admin/pptx-course/voices/${provider}`, {
                headers: { 'Authorization': 'Bearer ' + _tok() }
            });
            const j = await r.json();
            const voices = j.data?.voices || [];
            sel.innerHTML = voices.length
                ? voices.map(v => `<option value="${esc(v.id)}">${esc(v.name)}</option>`).join('')
                : '<option value="">Keine Voices</option>';
        } catch (e) { sel.innerHTML = '<option value="">Fehler</option>'; }
    }

    async function startRender(courseId) {
        const provider = document.getElementById('crb-tts')?.value || 'google';
        const voiceId = document.getElementById('crb-voice')?.value;
        if (!voiceId) { window.showToast?.('Bitte Voice ausw\u00e4hlen', 'error'); return; }

        const btn = document.getElementById('crb-start');
        if (btn) { btn.disabled = true; btn.textContent = 'Starte...'; }

        try {
            const r = await fetch(`/api/v1/admin/courses/${courseId}/render-videos`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + _tok() },
                body: JSON.stringify({ tts_provider: provider, voice_id: voiceId })
            });
            const j = await r.json();
            if (!j.success) throw new Error(j.message || 'Fehler');
            window.showToast?.(`Rendering gestartet (${j.data.slides_to_render} Slides)`, 'success');
            showProgressBanner(courseId, j.data.render_job_id, j.data.slides_to_render);
        } catch (e) {
            window.showToast?.(e.message, 'error');
            if (btn) { btn.disabled = false; btn.textContent = '\u25b6 Videos jetzt rendern'; }
        }
    }

    function showProgressBanner(courseId, jobId, total) {
        clearPoll();
        document.getElementById('ce2-render-banner')?.remove();

        const tc = document.getElementById('ce2-tab-content');
        if (!tc) return;

        const banner = document.createElement('div');
        banner.id = 'ce2-render-banner';
        banner.style.cssText = 'margin-bottom:16px;';
        banner.innerHTML = `
        <div style="background:linear-gradient(135deg,#3b82f611,#10b98111);border:1px solid #3b82f644;border-radius:12px;padding:16px;text-align:center;">
            <div id="crb-spinner" style="font-size:28px;margin-bottom:8px;animation:crb-spin 2s linear infinite;">&#9881;</div>
            <div style="font-weight:700;font-size:14px;color:var(--text);margin-bottom:4px;">Videos werden erstellt...</div>
            <div id="crb-status" style="font-size:12px;color:var(--text-secondary);margin-bottom:10px;">Starte...</div>
            <div style="background:var(--bg-input);border-radius:8px;height:8px;overflow:hidden;">
                <div id="crb-fill" style="height:100%;background:linear-gradient(90deg,#3b82f6,#10b981);width:0%;transition:width .5s;border-radius:8px;"></div>
            </div>
            <div id="crb-detail" style="font-size:11px;color:var(--text-secondary);margin-top:6px;"></div>
        </div>`;
        tc.parentNode.insertBefore(banner, tc);

        if (!document.getElementById('crb-spin-css')) {
            const s = document.createElement('style'); s.id = 'crb-spin-css';
            s.textContent = '@keyframes crb-spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}';
            document.head.appendChild(s);
        }

        _pollTimer = setInterval(async () => {
            // v1.1: Stop polling wenn Banner nicht mehr im DOM (Modal geschlossen)
            if (!document.getElementById('ce2-render-banner')) { clearPoll(); return; }
            try {
                const r = await fetch(`/api/v1/admin/pptx-course/render-progress/${jobId}`, {
                    headers: { 'Authorization': 'Bearer ' + _tok() }
                });
                const j = await r.json();
                if (!j.success) return;
                const d = j.data;
                const fill = document.getElementById('crb-fill');
                const status = document.getElementById('crb-status');
                const detail = document.getElementById('crb-detail');
                if (fill) fill.style.width = d.percent + '%';
                if (detail) detail.textContent = `${d.done}/${d.total} fertig` + (d.failed > 0 ? ` \u00b7 ${d.failed} fehlgeschlagen` : '');

                if (d.status === 'completed') {
                    clearPoll();
                    if (fill) fill.style.width = '100%';
                    if (status) status.textContent = 'Alle Videos fertig!';
                    const sp = document.getElementById('crb-spinner');
                    if (sp) { sp.style.animation = 'none'; sp.textContent = '\u2705'; }
                    window.showToast?.('Videos fertig gerendert!', 'success');
                } else if (d.status === 'failed') {
                    clearPoll();
                    if (status) status.textContent = 'Rendering fehlgeschlagen';
                    const sp = document.getElementById('crb-spinner');
                    if (sp) { sp.style.animation = 'none'; sp.textContent = '\u274c'; }
                }
            } catch (e) { /* silent */ }
        }, 6000);

        setTimeout(() => {
            const el = document.getElementById('crb-status');
            if (el && el.textContent === 'Starte...') el.textContent = 'Worker verarbeitet...';
        }, 3000);
    }
})();
