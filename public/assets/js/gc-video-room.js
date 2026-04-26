/**
 * glulando.de — GC Video Room v2.5
 *
 * v2.5: + 16:9 aspect-ratio im Player (kein Letterbox mehr) + Cover-Bild als Poster
 * v2.4: + Smart-URL-Detection — Vimeo/YouTube als iframe, MP4-URLs als <video>
 * v2.3: Container als 2. Param vom Router + null-checks
 * v2.2: Robustes Defer-Wrapping
 */

(function() {
    const style = document.createElement('style');
    style.textContent = `
    .gc-video-layout { display:flex;flex-direction:column;height:calc(100vh - 60px);overflow:hidden;background:#0a0a0a; }
    .gc-video-stage { position:relative;flex-shrink:0;background:#000;display:flex;align-items:center;justify-content:center;padding:0;width:100%;aspect-ratio:16/9;max-height:55vh; }
    .gc-video-stage iframe,.gc-video-stage video { width:100%;height:100%;border:0;display:block;background:#000; }
    .gc-video-controls { position:absolute;bottom:12px;right:12px;z-index:10;display:flex;gap:6px; }
    .gc-video-controls button { background:rgba(0,0,0,.65);color:#fff;border:0;padding:7px 11px;border-radius:8px;font-size:13px;cursor:pointer;backdrop-filter:blur(6px);transition:background .15s; }
    .gc-video-controls button:hover { background:rgba(0,0,0,.85); }
    .gc-chat-panel { flex:1;display:flex;flex-direction:column;overflow:hidden;min-height:200px;background:var(--bg,#fff); }
    @media (min-width:768px) {
        .gc-video-layout{flex-direction:row;}
        .gc-video-stage{width:65%;height:100%;max-height:none;aspect-ratio:auto;}
        .gc-video-stage iframe,.gc-video-stage video{width:100%;height:auto;aspect-ratio:16/9;max-height:100%;max-width:100%;object-fit:contain;}
        .gc-chat-panel{width:35%;border-left:1px solid var(--border);}
    }
    .gc-video-layout.gc-video-fullscreen .gc-video-stage { position:fixed;top:0;left:0;width:100%;height:100%;z-index:9999;max-height:none;aspect-ratio:auto; }
    .gc-video-layout.gc-video-fullscreen .gc-video-stage iframe,.gc-video-layout.gc-video-fullscreen .gc-video-stage video{height:100%;aspect-ratio:auto;}
    .gc-video-layout.gc-video-fullscreen .gc-chat-panel { display:none; }
    .gc-video-layout.gc-chat-focus .gc-video-stage { aspect-ratio:auto;height:140px;max-height:140px; }
    @media (min-width:768px) { .gc-video-layout.gc-chat-focus .gc-video-stage{width:30%;height:100%;} .gc-video-layout.gc-chat-focus .gc-chat-panel{width:70%;} }
    .gc-ki-note { background:linear-gradient(135deg,rgba(139,92,246,.08),rgba(236,72,153,.06));border-bottom:1px solid rgba(139,92,246,.15);padding:8px 14px;font-size:12px;color:var(--text-secondary);display:flex;align-items:center;gap:6px;flex-shrink:0; }
    .gc-room-loading { display:flex;align-items:center;justify-content:center;min-height:60vh;flex-direction:column;gap:14px;padding:20px;text-align:center; }
    .gc-room-loading p { color:var(--text-muted);font-size:14px;margin:0; }
    `;
    document.head.appendChild(style);

    let _origRoom = null;
    function captureOriginal() {
        if (_origRoom) return true;
        const cur = window.PageGroupCoachingRoom;
        if (cur && cur !== wrappedPage && cur._isGcVideoWrap !== true) {
            _origRoom = cur;
            return true;
        }
        return false;
    }

    function findContainer(el) {
        return el || document.getElementById('app-content') || document.getElementById('app')
            || document.querySelector('.page-content') || document.querySelector('main') || document.body;
    }

    function buildVideoEmbed(url, posterUrl) {
        if (!url) return '';
        const u = String(url).trim();

        // Vimeo
        const vimeoMatch = u.match(/vimeo\.com\/(?:video\/)?(\d+)/) || u.match(/player\.vimeo\.com\/video\/(\d+)/);
        if (vimeoMatch) {
            const id = vimeoMatch[1];
            return `<iframe src="https://player.vimeo.com/video/${id}?autoplay=1&playsinline=1"
                allow="autoplay;fullscreen;picture-in-picture" allowfullscreen
                style="width:100%;height:100%;border:0;background:#000"></iframe>`;
        }

        // YouTube
        const ytMatch = u.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([\w-]{11})/);
        if (ytMatch) {
            const id = ytMatch[1];
            return `<iframe src="https://www.youtube.com/embed/${id}?autoplay=1&playsinline=1&rel=0"
                allow="autoplay;encrypted-media;fullscreen;picture-in-picture" allowfullscreen
                style="width:100%;height:100%;border:0;background:#000"></iframe>`;
        }

        // Default: HTML5 <video> (MP4, MOV, WEBM, etc.)
        return `<video src="${esc(u)}" controls autoplay playsinline
            ${posterUrl ? 'poster="' + esc(posterUrl) + '"' : ''}
            style="width:100%;height:100%;background:#000;"></video>`;
    }

    const wrappedPage = async function(params, el) {
        const roomId = params.id;
        captureOriginal();

        const container = findContainer(el);
        if (!container) {
            if (_origRoom) return _origRoom(params, el);
            return;
        }

        container.innerHTML = '<div class="gc-room-loading"><div class="spinner"></div><p>Coaching-Raum wird geladen...</p></div>';

        let meetingData = null;
        try { meetingData = await API.get('/group-coaching/' + roomId + '/meeting'); } catch (e) {}

        const hasVideo = meetingData && meetingData.video_enabled;
        const isEvergreen = meetingData && meetingData.evergreen_enabled && meetingData.evergreen_video_url;

        if (!hasVideo && !isEvergreen) {
            if (_origRoom) return _origRoom(params, el);
            for (let i = 0; i < 30; i++) {
                await new Promise(r => setTimeout(r, 100));
                if (captureOriginal()) return _origRoom(params, el);
            }
            container.innerHTML = '<div class="gc-room-loading"><p>Raum-Modul nicht geladen. Bitte Seite neu laden (Strg+F5).</p></div>';
            return;
        }

        const displayName = encodeURIComponent(State.user?.first_name || State.user?.name || 'Teilnehmer');

        let videoHtml;
        if (isEvergreen) {
            videoHtml = buildVideoEmbed(meetingData.evergreen_video_url, meetingData.evergreen_video_thumbnail);
        } else {
            const jitsiRoom = meetingData.video_room_name || ('glulando-gc-' + roomId);
            videoHtml = `<iframe id="gc-jitsi-frame" allow="camera;microphone;display-capture;autoplay;fullscreen"
                src="https://meet.jit.si/${jitsiRoom}#userInfo.displayName=%22${displayName}%22&config.prejoinPageEnabled=false&config.startWithAudioMuted=true&config.toolbarButtons=%5B%22microphone%22%2C%22camera%22%2C%22desktop%22%2C%22fullscreen%22%2C%22hangup%22%5D&interfaceConfig.SHOW_JITSI_WATERMARK=false&interfaceConfig.TOOLBAR_ALWAYS_VISIBLE=true"
                style="width:100%;height:100%;border:0;"></iframe>`;
        }

        const noteText = isEvergreen
            ? '\uD83C\uDFA5 Video-Coaching \u2014 stelle Fragen im Chat, die KI antwortet!'
            : '\uD83E\uDDE0 KI-Coach h\u00f6rt mit \u2014 stelle Fragen im Chat';

        const renderTarget = findContainer(el);
        if (!renderTarget) return;

        renderTarget.innerHTML = `
        <div class="gc-video-layout" id="gc-video-layout">
            <div class="gc-video-stage" id="gc-video-panel">
                ${videoHtml}
                <div class="gc-video-controls">
                    <button onclick="toggleVideoSize('fullscreen')" title="Vollbild">\u26F6</button>
                    <button onclick="toggleVideoSize('chat')" title="Chat-Fokus">\uD83D\uDCAC</button>
                    <button onclick="toggleVideoSize('normal')" title="Normal">\u25A3</button>
                </div>
            </div>
            <div class="gc-chat-panel" id="gc-chat-panel">
                <div class="gc-ki-note">${noteText}</div>
                <div id="gc-chat-inner" style="flex:1;display:flex;flex-direction:column;overflow:hidden"></div>
            </div>
        </div>`;

        const chatInner = document.getElementById('gc-chat-inner');
        if (chatInner) await loadChat(roomId, chatInner);
    };
    wrappedPage._isGcVideoWrap = true;

    async function loadChat(roomId, container) {
        if (!container) return;
        container.innerHTML = '<div style="padding:12px"><div class="spinner"></div></div>';
        try {
            const res = await API.post('/group-coaching/' + roomId + '/join');
            if (!res?.room) throw new Error('Nicht verf\u00fcgbar');
            const room = res.room; let messages = res.messages || [];
            let lastId = messages.length ? messages[messages.length-1].id : 0;
            window._gcRoomData = room;

            container.innerHTML = `
            <div style="display:flex;flex-direction:column;height:100%;">
                <div style="padding:8px 12px;border-bottom:1px solid var(--border);font-size:13px;font-weight:600;">
                    \uD83D\uDCAC ${esc(room.title)} \u2014 ${res.participants?.length||0} Teilnehmer
                </div>
                <div id="gc-v-msgs" style="flex:1;overflow-y:auto;padding:8px 12px;"></div>
                <div style="padding:8px;border-top:1px solid var(--border);display:flex;gap:6px;">
                    <input id="gc-v-in" class="form-input" placeholder="Frage an den KI-Coach..." style="flex:1;font-size:13px;" autocomplete="off">
                    <button id="gc-v-btn" class="btn btn-primary btn-sm">\u2191</button>
                </div>
            </div>`;

            const msgEl = document.getElementById('gc-v-msgs');
            const inp = document.getElementById('gc-v-in');
            const btn = document.getElementById('gc-v-btn');
            if (!msgEl || !inp || !btn) return;

            function renderMsg(m) {
                const isAi = m.role === 'assistant';
                const bg = isAi ? '#F5F3FF' : '#F3F4F6';
                const txtColor = isAi ? '#1F2937' : '#111827';
                const icon = isAi ? '\uD83E\uDDE0' : '\uD83D\uDC64';
                const name = isAi ? 'KI-Coach' : (m.user_name || 'Teilnehmer');
                let h = `<div style="background:${bg};color:${txtColor};border-radius:10px;padding:8px 10px;margin-bottom:6px;font-size:13px;${isAi?'border-left:3px solid #8B5CF6;':''}">`;
                h += `<div style="font-size:11px;font-weight:700;margin-bottom:2px;color:${isAi?'#7C3AED':'#6B7280'};">${icon} ${esc(name)}</div>`;
                h += `<div style="color:${txtColor};">${esc(m.content).replace(/\*\*(.*?)\*\*/g,'<strong>$1</strong>').replace(/\n/g,'<br>')}</div>`;
                if (m.voice_url) h += `<audio src="${m.voice_url}" controls style="height:28px;margin-top:4px;width:100%;"></audio>`;
                return h + '</div>';
            }

            msgEl.innerHTML = messages.map(renderMsg).join('');
            msgEl.scrollTop = msgEl.scrollHeight;

            async function send() {
                const t = inp.value.trim(); if (!t) return;
                inp.value = ''; btn.disabled = true;
                try {
                    const r = await API.post('/group-coaching/' + roomId + '/messages', { content: t });
                    if (r?.message) msgEl.innerHTML += renderMsg(r.message);
                    if (r?.ai_response) { msgEl.innerHTML += renderMsg(r.ai_response); if (room.voice_auto_play && r.ai_response.voice_url) { const a = msgEl.querySelector('audio:last-of-type'); if (a) a.play().catch(()=>{}); } }
                    msgEl.scrollTop = msgEl.scrollHeight;
                } catch (e) { Toast.error('Fehler'); }
                btn.disabled = false; inp.focus();
            }

            btn.onclick = send;
            inp.onkeydown = (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } };

            const poll = setInterval(async () => {
                try {
                    const r = await API.get('/group-coaching/' + roomId + '/messages?after_id=' + lastId);
                    if (r?.messages?.length) { r.messages.forEach(m => { if (m.id > lastId) { lastId = m.id; msgEl.innerHTML += renderMsg(m); } }); msgEl.scrollTop = msgEl.scrollHeight; }
                } catch (e) {}
            }, 4000);

            window._gcVideoCleanup = () => clearInterval(poll);
        } catch (err) {
            container.innerHTML = `<div style="padding:20px;text-align:center;"><p>Nicht verf\u00fcgbar</p><p style="font-size:13px;color:var(--text-muted);">${esc(err.message||'')}</p></div>`;
        }
    }

    window.toggleVideoSize = function(mode) {
        const l = document.getElementById('gc-video-layout'); if (!l) return;
        l.classList.remove('gc-video-fullscreen','gc-chat-focus');
        if (mode === 'fullscreen') l.classList.add('gc-video-fullscreen');
        if (mode === 'chat') l.classList.add('gc-chat-focus');
    };

    function esc(s) { if (!s) return ''; const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function applyWrap() {
        captureOriginal();
        window.PageGroupCoachingRoom = wrappedPage;
        if (typeof Router !== 'undefined' && Router.add) {
            Router.add('/group-coaching/:id', wrappedPage, { auth: true });
        }
    }

    applyWrap();
    setTimeout(applyWrap, 0);
    setTimeout(applyWrap, 50);
    setTimeout(applyWrap, 250);
    setTimeout(applyWrap, 800);

    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => {
            if (window._gcVideoCleanup) { window._gcVideoCleanup(); window._gcVideoCleanup = null; }
        });
    }

    console.log('[gc-video-room] v2.5 ready');
})();
