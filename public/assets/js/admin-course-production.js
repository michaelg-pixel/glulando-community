/**
 * glulando.de — Admin Course Production Dashboard v1.0
 * Zeigt Fortschritt der Massen-Kursproduktion, Voice-Auswahl, Start/Pause
 * Mobile-first, max 300 Zeilen
 */

(function() {
    const API = '/api/v1/admin/course-production';
    let pollTimer = null;
    let researchId = null;

    function token() { return localStorage.getItem('gl_token'); }
    function headers() { return { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token() }; }

    async function api(path, body) {
        const method = body ? 'POST' : 'GET';
        const opts = { method, headers: headers() };
        if (body) opts.body = JSON.stringify(body);
        const r = await fetch(API + path, opts);
        return (await r.json());
    }

    Router.add('/admin/course-production/{id}', async (params) => {
        researchId = params.id;
        const app = document.getElementById('app');
        app.innerHTML = `
        <div class="cp-page">
            <div class="cp-header">
                <button class="cp-back" onclick="Router.navigate('/admin/course-niche-finder')">&larr;</button>
                <h1>&#x1F3AC; Kurs-Produktion</h1>
            </div>
            <div id="cp-content"><div class="cp-loading"><div class="nf-spinner"></div></div></div>
        </div>`;
        await loadStatus();
    });

    async function loadStatus() {
        const j = await api('/' + researchId);
        if (!j.success) { document.getElementById('cp-content').innerHTML = '<p>\u274C ' + (j.message || 'Fehler') + '</p>'; return; }
        render(j.data);
    }

    function render(d) {
        const wrap = document.getElementById('cp-content');
        const r = d.research;
        const isProducing = r.status === 'producing';
        const isDone = r.status === 'done';
        const isReady = r.status === 'ready';

        let html = `<div class="cp-status-card">
            <div class="cp-niche">${r.niche}</div>
            <div class="cp-stats">
                <div class="cp-stat"><strong>${d.selected.length}</strong><span>Kurse</span></div>
                <div class="cp-stat"><strong>${d.queue_done}</strong><span>Fertig</span></div>
                <div class="cp-stat"><strong>${d.queue_failed}</strong><span>Fehler</span></div>
                <div class="cp-stat"><strong>${d.credits_balance}</strong><span>Credits</span></div>
            </div>`;

        if (isProducing || isDone) {
            const pct = d.queue_percent;
            html += `<div class="cp-progress">
                <div class="cp-prog-bar"><div class="cp-prog-fill" style="width:${pct}%"></div></div>
                <div class="cp-prog-label">${pct}% &mdash; ${d.queue_done}/${d.queue_total} Tasks</div>
            </div>`;
        }
        html += '</div>';

        // Noch nicht gestartet: Voice-Auswahl + Start-Button
        if (isReady) {
            html += `<div class="cp-voice-card">
                <h3>&#x1F3A4; Stimme w&auml;hlen</h3>
                <div class="cp-voice-options" id="cp-voices">
                    <button class="cp-voice-btn cp-voice-active" data-voice="google">&#x1F310; Google TTS<br><small>g&uuml;nstig</small></button>
                    <button class="cp-voice-btn" data-voice="openai">&#x1F50A; OpenAI<br><small>nat&uuml;rlich</small></button>
                    <button class="cp-voice-btn" data-voice="cartesia">&#x26A1; Cartesia<br><small>premium</small></button>
                    <button class="cp-voice-btn" data-voice="elevenlabs">&#x1F3A4; ElevenLabs<br><small>top</small></button>
                </div>
                <button class="cp-start-btn" id="cp-start" onclick="window._cpStart()">&#x1F680; ${d.selected.length} Kurse produzieren</button>
            </div>`;
        }

        // Produktion laeuft: Steuerungs-Buttons
        if (isProducing) {
            html += `<div class="cp-actions">
                <button class="cp-action-btn cp-btn-pause" onclick="window._cpPause()">&#x23F8; Pausieren</button>
                ${d.queue_failed > 0 ? '<button class="cp-action-btn cp-btn-retry" onclick="window._cpRetry()">&#x1F504; Fehler wiederholen</button>' : ''}
            </div>`;
        }

        // Kurs-Liste (fertige Kurse)
        if (d.courses && d.courses.length > 0) {
            html += '<h3 class="cp-section-title">Erstellte Kurse</h3><div class="cp-course-list">';
            d.courses.forEach(c => {
                const statusIcon = c.generation_status === 'ready' ? '&#x2705;' : c.generation_status === 'generating' ? '&#x23F3;' : '&#x1F4DD;';
                html += `<div class="cp-course-item" onclick="Router.navigate('/admin/courses')">
                    <span class="cp-course-icon">${statusIcon}</span>
                    <span class="cp-course-title">${c.title || 'Ohne Titel'}</span>
                    <span class="cp-course-status">${c.status || ''}</span>
                </div>`;
            });
            html += '</div>';
        }

        // Ausgewaehlte Kurse (vor Start)
        if (isReady && d.selected.length > 0) {
            html += '<h3 class="cp-section-title">Ausgew&auml;hlte Kurse</h3><div class="cp-course-list">';
            d.selected.forEach((s, i) => {
                html += `<div class="cp-course-item">
                    <span class="cp-course-icon">${i + 1}</span>
                    <div class="cp-course-info">
                        <span class="cp-course-title">${s.title || ''}</span>
                        <span class="cp-course-meta">${s.chapters || 5} Lekt. &middot; ${s.difficulty || ''}</span>
                    </div>
                </div>`;
            });
            html += '</div>';
        }

        if (isDone) {
            html += `<div class="cp-done-banner">&#x1F389; Alle ${r.total} Kurse fertig produziert!
                <button class="cp-btn-courses" onclick="Router.navigate('/admin/courses')">Zu meinen Kursen &rarr;</button>
            </div>`;
        }

        wrap.innerHTML = html;
        initVoiceToggle();
        if (isProducing) startPolling();
        else stopPolling();
    }

    function initVoiceToggle() {
        document.querySelectorAll('.cp-voice-btn').forEach(btn => {
            btn.onclick = () => {
                document.querySelectorAll('.cp-voice-btn').forEach(b => b.classList.remove('cp-voice-active'));
                btn.classList.add('cp-voice-active');
            };
        });
    }

    function getSelectedVoice() {
        return document.querySelector('.cp-voice-active')?.dataset?.voice || 'google';
    }

    window._cpStart = async function() {
        const btn = document.getElementById('cp-start');
        if (!btn) return;
        btn.disabled = true;
        btn.textContent = 'Starte...';
        const j = await api('/' + researchId + '/start', { voice_provider: getSelectedVoice() });
        if (j.success) { await loadStatus(); }
        else { alert(j.message || 'Fehler'); btn.disabled = false; btn.textContent = '\u{1F680} Produzieren'; }
    };

    window._cpPause = async function() {
        if (!confirm('Produktion pausieren? Laufende Tasks werden noch fertiggestellt.')) return;
        await api('/' + researchId + '/pause', {});
        await loadStatus();
    };

    window._cpRetry = async function() {
        await api('/' + researchId + '/retry-failed', {});
        await loadStatus();
    };

    function startPolling() {
        stopPolling();
        pollTimer = setInterval(loadStatus, 10000);
    }
    function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }
})();
