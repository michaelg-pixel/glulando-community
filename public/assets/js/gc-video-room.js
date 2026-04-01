/**
 * glulando.de — GC Video Room v1.0
 * Video + KI-Chat parallel: Jitsi Meet (kostenlos) eingebettet
 * neben dem bestehenden Coaching-Chat.
 *
 * Mobile: Video oben (16:9), Chat unten (scrollbar)
 * Desktop: Video links (65%), Chat rechts (35%)
 *
 * Wird aktiviert wenn room.video_enabled = true
 */

(function() {

    // CSS injizieren
    const style = document.createElement('style');
    style.textContent = `
    .gc-video-layout {
        display: flex; flex-direction: column; height: calc(100vh - 60px);
        overflow: hidden;
    }
    .gc-video-panel {
        position: relative; background: #000; flex-shrink: 0;
        height: 40vh; min-height: 200px;
    }
    .gc-video-panel iframe {
        width: 100%; height: 100%; border: 0; border-radius: 0;
    }
    .gc-video-panel .gc-video-controls {
        position: absolute; bottom: 8px; right: 8px; z-index: 10;
        display: flex; gap: 6px;
    }
    .gc-video-panel .gc-video-controls button {
        background: rgba(0,0,0,.6); color: #fff; border: 0;
        padding: 6px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;
    }
    .gc-chat-panel {
        flex: 1; display: flex; flex-direction: column;
        overflow: hidden; min-height: 200px;
    }
    /* Desktop: side-by-side */
    @media (min-width: 768px) {
        .gc-video-layout { flex-direction: row; }
        .gc-video-panel { width: 65%; height: 100%; }
        .gc-chat-panel { width: 35%; border-left: 1px solid var(--border); }
    }
    /* Fullscreen toggle */
    .gc-video-layout.gc-video-fullscreen .gc-video-panel {
        position: fixed; top: 0; left: 0; width: 100%; height: 100%; z-index: 9999;
    }
    .gc-video-layout.gc-video-fullscreen .gc-chat-panel { display: none; }
    .gc-video-layout.gc-chat-focus .gc-video-panel {
        height: 120px; min-height: 120px;
    }
    @media (min-width: 768px) {
        .gc-video-layout.gc-chat-focus .gc-video-panel { width: 30%; }
        .gc-video-layout.gc-chat-focus .gc-chat-panel { width: 70%; }
    }
    /* KI-Notiz-Banner */
    .gc-ki-note {
        background: linear-gradient(135deg, rgba(139,92,246,.08), rgba(236,72,153,.06));
        border-bottom: 1px solid rgba(139,92,246,.15);
        padding: 6px 12px; font-size: 12px; color: var(--text-secondary);
        display: flex; align-items: center; gap: 6px; flex-shrink: 0;
    }
    `;
    document.head.appendChild(style);

    // ★ PageGroupCoachingRoom wrappen
    const origRoom = window.PageGroupCoachingRoom;
    if (!origRoom) return;

    window.PageGroupCoachingRoom = async function(params) {
        const roomId = params.id;

        // Meeting-Daten laden um zu pruefen ob Video aktiv ist
        let meetingData = null;
        try {
            meetingData = await API.get('/group-coaching/' + roomId + '/meeting');
        } catch (e) {}

        const hasVideo = meetingData && meetingData.video_enabled;

        if (!hasVideo) {
            // Kein Video → Original-Raum
            return origRoom(params);
        }

        // ★ Video + Chat Layout aufbauen
        const container = document.getElementById('app-content');
        const videoRoomName = meetingData.video_room_name || ('glulando-gc-' + roomId);
        const displayName = (State.user?.first_name || State.user?.name || 'Teilnehmer');
        const jitsiDomain = 'meet.jit.si';

        container.innerHTML = `
        <div class="gc-video-layout" id="gc-video-layout">
            <div class="gc-video-panel" id="gc-video-panel">
                <iframe id="gc-jitsi-frame" allow="camera;microphone;display-capture;autoplay;fullscreen"
                    src="https://${jitsiDomain}/${videoRoomName}#userInfo.displayName=%22${encodeURIComponent(displayName)}%22&config.prejoinPageEnabled=false&config.startWithAudioMuted=true&config.startWithVideoMuted=false&config.toolbarButtons=%5B%22microphone%22%2C%22camera%22%2C%22desktop%22%2C%22chat%22%2C%22fullscreen%22%2C%22hangup%22%5D&interfaceConfig.SHOW_JITSI_WATERMARK=false&interfaceConfig.SHOW_BRAND_WATERMARK=false&interfaceConfig.TOOLBAR_ALWAYS_VISIBLE=true">
                </iframe>
                <div class="gc-video-controls">
                    <button onclick="toggleVideoSize('fullscreen')" title="Vollbild">&#x26F6;</button>
                    <button onclick="toggleVideoSize('chat')" title="Chat vergr\u00f6\u00dfern">\uD83D\uDCAC</button>
                    <button onclick="toggleVideoSize('normal')" title="Normal">\u25A3</button>
                </div>
            </div>
            <div class="gc-chat-panel" id="gc-chat-panel">
                <div class="gc-ki-note">
                    \uD83E\uDDE0 KI-Coach h\u00f6rt mit \u2014 stelle Fragen im Chat w\u00e4hrend des Videos
                </div>
                <div id="app-content-chat"></div>
            </div>
        </div>`;

        // Chat in die rechte Spalte rendern
        const chatContainer = document.getElementById('app-content-chat');

        // Original-Room-Funktion aufrufen, aber in den Chat-Container
        const origAppContent = document.getElementById('app-content');
        // Temporaer app-content umleiten
        const tempDiv = document.createElement('div');
        tempDiv.id = 'app-content';
        chatContainer.appendChild(tempDiv);

        // Original PageGroupCoachingRoom ausfuehren
        // Wir muessen den Container austauschen
        const realAppContent = document.getElementById('gc-chat-panel');

        // Einfacher Ansatz: Chat direkt laden
        await loadChatInPanel(roomId, chatContainer);
    };

    /** Chat-Panel separat laden (vereinfachte Version des Original-Rooms) */
    async function loadChatInPanel(roomId, container) {
        container.innerHTML = '<div style="padding:12px;"><div class="spinner"></div></div>';

        try {
            const res = await API.post('/group-coaching/' + roomId + '/join');
            if (!res || !res.room) throw new Error('Raum nicht verf\u00fcgbar');

            const room = res.room;
            let messages = res.messages || [];
            let lastMsgId = messages.length > 0 ? messages[messages.length - 1].id : 0;
            window._gcRoomData = room; // Fuer Meeting-Patch

            // Chat rendern
            container.innerHTML = `
            <div style="display:flex;flex-direction:column;height:100%;">
                <div style="padding:8px 12px;border-bottom:1px solid var(--border);font-size:13px;font-weight:600;">
                    \uD83D\uDCAC ${esc(room.title)} \u2014 ${res.participants?.length || 0} Teilnehmer
                </div>
                <div id="gc-v-messages" style="flex:1;overflow-y:auto;padding:8px 12px;"></div>
                <div style="padding:8px;border-top:1px solid var(--border);display:flex;gap:6px;">
                    <input id="gc-v-input" class="form-input" placeholder="Frage an den KI-Coach..." style="flex:1;font-size:13px;" autocomplete="off">
                    <button id="gc-v-send" class="btn btn-primary btn-sm" style="padding:8px 14px;">\u2191</button>
                </div>
            </div>`;

            const msgEl = document.getElementById('gc-v-messages');
            const inputEl = document.getElementById('gc-v-input');
            const sendBtn = document.getElementById('gc-v-send');

            // Nachrichten rendern
            function renderMsg(msg) {
                const isAi = msg.role === 'assistant';
                const name = isAi ? 'KI-Coach' : (msg.user_name || 'Teilnehmer');
                const bg = isAi ? 'var(--primary-light, rgba(37,99,235,.06))' : 'var(--bg-secondary)';
                const icon = isAi ? '\uD83E\uDDE0' : '\uD83D\uDC64';
                let html = `<div style="background:${bg};border-radius:10px;padding:8px 10px;margin-bottom:6px;font-size:13px;">`;
                html += `<div style="font-size:11px;font-weight:600;margin-bottom:2px;">${icon} ${esc(name)}</div>`;
                html += `<div>${esc(msg.content).replace(/\*\*(.*?)\*\*/g,'<strong>$1</strong>').replace(/\n/g,'<br>')}</div>`;
                if (msg.voice_url) html += `<audio src="${msg.voice_url}" controls style="height:28px;margin-top:4px;width:100%;"></audio>`;
                html += '</div>';
                return html;
            }

            msgEl.innerHTML = messages.map(renderMsg).join('');
            msgEl.scrollTop = msgEl.scrollHeight;

            // Senden
            async function send() {
                const text = inputEl.value.trim();
                if (!text) return;
                inputEl.value = ''; sendBtn.disabled = true;
                try {
                    const r = await API.post('/group-coaching/' + roomId + '/messages', { content: text });
                    if (r?.message) { msgEl.innerHTML += renderMsg(r.message); }
                    if (r?.ai_response) {
                        msgEl.innerHTML += renderMsg(r.ai_response);
                        if (room.voice_auto_play && r.ai_response.voice_url) {
                            const a = msgEl.querySelector('audio:last-of-type');
                            if (a) a.play().catch(() => {});
                        }
                    }
                    msgEl.scrollTop = msgEl.scrollHeight;
                } catch (e) { Toast.error('Fehler'); }
                sendBtn.disabled = false;
                inputEl.focus();
            }

            sendBtn.onclick = send;
            inputEl.onkeydown = (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } };

            // Polling
            const poll = setInterval(async () => {
                try {
                    const r = await API.get('/group-coaching/' + roomId + '/messages?after_id=' + lastMsgId);
                    if (r?.messages?.length) {
                        r.messages.forEach(m => {
                            if (m.id > lastMsgId) { lastMsgId = m.id; msgEl.innerHTML += renderMsg(m); }
                        });
                        msgEl.scrollTop = msgEl.scrollHeight;
                    }
                } catch (e) {}
            }, 4000);

            // Cleanup bei Navigation
            window._gcVideoCleanup = () => { clearInterval(poll); };

        } catch (err) {
            container.innerHTML = `<div style="padding:20px;text-align:center;"><p>Raum nicht verf\u00fcgbar</p><p style="font-size:13px;color:var(--text-muted);">${esc(err.message||'')}</p></div>`;
        }
    }

    // Video-Groesse umschalten
    window.toggleVideoSize = function(mode) {
        const layout = document.getElementById('gc-video-layout');
        if (!layout) return;
        layout.classList.remove('gc-video-fullscreen', 'gc-chat-focus');
        if (mode === 'fullscreen') layout.classList.add('gc-video-fullscreen');
        if (mode === 'chat') layout.classList.add('gc-chat-focus');
    };

    function esc(s) { if (!s) return ''; const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    // Cleanup bei Route-Wechsel
    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => { if (window._gcVideoCleanup) { window._gcVideoCleanup(); window._gcVideoCleanup = null; } });
    }

    if (typeof Router !== 'undefined') Router.add('/group-coaching/:id', window.PageGroupCoachingRoom, { auth: true });

})();
