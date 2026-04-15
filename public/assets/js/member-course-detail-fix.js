/**
 * member-course-detail-fix.js v1.2
 * v1.2: Loading-Skeleton, Retry bei null-Response, bessere Fehlerbehandlung
 * v1.1: CourseController gibt Daten unter "course" key zurueck
 * v1.0: Fix fuer Faelle wo API Daten flach oder unter "course" zurueckgibt
 */

async function PageCourseDetailFixed({ id }, el) {
    Layout.setTitle('Kurs');
    if (typeof Layout.hideShell === 'function') Layout.hideShell();
    document.body.classList.add('gl-immersive');

    // Loading-Skeleton waehrend API-Call
    el.innerHTML = '<div style="position:fixed;inset:0;background:#1a1a2e;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:16px;z-index:100;">' +
        '<div style="width:48px;height:48px;border:3px solid rgba(255,255,255,.15);border-top-color:#25d366;border-radius:50%;animation:glSpin .8s linear infinite"></div>' +
        '<div style="color:rgba(255,255,255,.4);font-size:14px;">Kurs wird geladen...</div>' +
        '<style>@keyframes glSpin{to{transform:rotate(360deg)}}</style></div>';

    var data = await API.get('/courses/' + id);

    // Retry einmal falls null (Mobile-Netzwerk, kurzer Timeout)
    if (!data) {
        await new Promise(function(r){ setTimeout(r, 1200); });
        data = await API.get('/courses/' + id);
    }

    // Unterscheide: API-Fehler (null) vs. Kurs nicht gefunden
    if (data === null || data === undefined) {
        document.body.classList.remove('gl-immersive');
        if (typeof Layout.showShell === 'function') Layout.showShell();
        el.innerHTML = '<div class="empty-state">' +
            '<div class="icon">\u26a0\ufe0f</div>' +
            '<h3>Laden fehlgeschlagen</h3>' +
            '<p style="color:var(--text-muted);font-size:14px;margin:8px 0 20px;max-width:280px;">Verbindungsproblem. Bitte pr\u00fcfe deine Verbindung oder melde dich neu an.</p>' +
            '<div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">' +
            '<button class="btn btn-primary" onclick="Router.navigate(\'/courses/' + id + '\')">\ud83d\udd04 Erneut versuchen</button>' +
            '<a href="/courses" data-link class="btn btn-secondary">\u2190 Zur\u00fcck</a>' +
            '</div></div>';
        return;
    }

    var c = data.course || (data.id ? data : null);
    if (!c || !c.id) {
        document.body.classList.remove('gl-immersive');
        if (typeof Layout.showShell === 'function') Layout.showShell();
        el.innerHTML = '<div class="empty-state"><div class="icon">\ud83d\udcda</div><h3>Kurs nicht gefunden</h3>' +
            '<a href="/courses" data-link class="btn btn-secondary mt-4">Zur\u00fcck zu Kursen</a></div>';
        return;
    }

    // Videos aus course_videos ODER video_ids JSON Fallback
    var videos = data.videos || c.videos || [];
    if (!videos.length) {
        var raw = c.video_ids || data.video_ids || [];
        if (typeof raw === 'string') { try { raw = JSON.parse(raw); } catch(e) { raw = []; } }
        if (Array.isArray(raw) && raw.length) {
            videos = raw.filter(function(v) { return v && typeof v === 'object' && v.video_url; }).map(function(v, i) {
                return {
                    id: v.id || ('vid_' + (i + 1)),
                    title: v.title || ('Lektion ' + (i + 1)),
                    video_url: v.video_url || '',
                    url: v.video_url || '',
                    description: v.description || '',
                    transcript: v.transcript || '',
                    is_free_preview: !!v.is_free_preview,
                    sort_order: i,
                    progress: null
                };
            });
        }
    }

    var firstVideo = videos[0] || null;
    var completedCount = videos.filter(function(v) { return v.progress && v.progress.completed; }).length;
    var progressPct = videos.length ? Math.round(completedCount / videos.length * 100) : 0;

    var sidebarItems = videos.map(function(v, i) {
        return '<div class="gl-sidebar-item ' + (i === 0 ? 'active' : '') + '" data-idx="' + i + '" data-url="' + H.esc(v.video_url || v.url || '') + '" data-id="' + (v.id || '') + '" data-title="' + H.esc(v.title || 'Video ' + (i + 1)) + '">' +
            (i === 0 ? '<span class="dot"></span>' : '') +
            '<span style="flex:1">' + H.esc(v.title || 'Video ' + (i + 1)) + '</span>' +
            (v.progress && v.progress.completed ? '<span style="font-size:10px;color:#22c55e">\u2713</span>' : '') +
        '</div>';
    }).join('');
    if (!sidebarItems) sidebarItems = '<div style="padding:12px 16px;font-size:12px;opacity:.4">Keine Videos</div>';

    var videoHtml = typeof glVideoEmbed === 'function'
        ? glVideoEmbed(firstVideo ? (firstVideo.video_url || firstVideo.url || '') : '', 'glVideoPlayer')
        : '<div style="width:100%;height:46vh;background:#111;display:flex;align-items:center;justify-content:center;color:#555;">Kein Video</div>';

    el.innerHTML =
    '<div class="gl-player-layout" id="gl-course-player" data-course-id="' + c.id + '" data-video-id="' + (firstVideo ? firstVideo.id : '') + '" data-video-url="' + H.esc(firstVideo ? (firstVideo.video_url || firstVideo.url || '') : '') + '" data-title="' + H.esc(firstVideo ? firstVideo.title : '') + '">' +
      '<aside class="gl-player-sidebar">' +
        '<div class="sidebar-logo">' +
          '<a href="/courses" data-link style="font-size:11px;opacity:.4;display:block;margin-bottom:5px;font-weight:400;">\u2190 Kurse</a>' +
          H.esc(c.title) +
        '</div>' +
        '<div style="padding:8px 16px 4px;font-size:10px;color:rgba(255,255,255,.28);text-transform:uppercase;letter-spacing:.9px;">Lektionen</div>' +
        sidebarItems +
        '<div class="gl-sidebar-footer">' +
          '<div>Fortschritt</div>' +
          '<div class="gl-progress-bar"><div class="gl-progress-fill" style="width:' + progressPct + '%"></div></div>' +
          '<div>' + completedCount + ' / ' + videos.length + ' abgeschlossen</div>' +
        '</div>' +
      '</aside>' +
      '<main class="gl-player-main">' +
        '<div class="gl-video-wrap">' +
          videoHtml +
          '<div class="gl-video-topbar">' +
            '<span id="glLessonTitle">' + H.esc(firstVideo ? firstVideo.title : '') + '</span>' +
            '<button class="gl-next-btn" id="glNextBtn">Weiter \u203a</button>' +
          '</div>' +
        '</div>' +
        '<div class="gl-subtitle-bar" id="glSubtitle"></div>' +
        '<div class="gl-agent-box">' +
          '<div class="gl-messages" id="glMessages">' +
            '<div class="gl-msg gl-msg-agent">Starte das Video \u2014 ich kenne den gesamten Kursinhalt und beantworte deine Fragen! \ud83c\udfaf</div>' +
          '</div>' +
          '<div class="gl-input-row">' +
            '<button class="gl-mic-btn" id="glMicBtn" title="Spracheingabe">\ud83c\udfa4</button>' +
            '<input id="glAgentInput" placeholder="Frag zum Video\u2026" />' +
            '<button class="gl-send-btn" id="glSendBtn">Senden</button>' +
          '</div>' +
        '</div>' +
      '</main>' +
    '</div>';

    // Cleanup bei Navigation
    document.addEventListener('click', function navH(e) {
        if (e.target.closest('a[data-link]')) {
            document.body.classList.remove('gl-immersive');
            if (typeof Layout.showShell === 'function') Layout.showShell();
            document.removeEventListener('click', navH);
        }
    });

    // Sidebar-Klick: Video wechseln
    el.querySelectorAll('.gl-sidebar-item').forEach(function(item) {
        item.addEventListener('click', function() {
            el.querySelectorAll('.gl-sidebar-item').forEach(function(s) { s.classList.remove('active'); var dot = s.querySelector('.dot'); if (dot) dot.remove(); });
            item.classList.add('active');
            item.insertAdjacentHTML('afterbegin', '<span class="dot"></span>');
            var url = item.dataset.url;
            var vId = item.dataset.id;
            var title = item.dataset.title;
            var wrap = el.querySelector('.gl-video-wrap');
            var current = wrap ? wrap.querySelector('video, iframe') : null;
            if (current && typeof glVideoEmbed === 'function') {
                var tmp = document.createElement('div');
                tmp.innerHTML = glVideoEmbed(url);
                current.replaceWith(tmp.firstElementChild);
            }
            var tEl = document.getElementById('glLessonTitle');
            var root = document.getElementById('gl-course-player');
            if (tEl) tEl.textContent = title;
            if (root) { root.dataset.videoId = vId; root.dataset.videoUrl = url; root.dataset.title = title; }
        });
    });

    document.getElementById('glNextBtn')?.addEventListener('click', function() {
        var active = el.querySelector('.gl-sidebar-item.active');
        var next = active ? active.nextElementSibling : null;
        if (next && next.classList.contains('gl-sidebar-item')) next.click();
    });

    // Agent Chat
    var glMsgs = document.getElementById('glMessages');
    var glInput = document.getElementById('glAgentInput');
    var glSend = document.getElementById('glSendBtn');

    var sendCourseMsg = async function() {
        var msg = glInput.value.trim();
        if (!msg) return;
        glInput.value = '';
        glInput.disabled = true;
        glSend.disabled = true;
        glMsgs.innerHTML += '<div class="gl-msg gl-msg-user">' + H.esc(msg) + '</div>';
        glMsgs.scrollTop = glMsgs.scrollHeight;
        var typingEl = document.createElement('div');
        typingEl.className = 'gl-msg gl-msg-agent';
        typingEl.id = 'gl-typing';
        typingEl.textContent = '\u25CF\u25CF\u25CF schreibt...';
        typingEl.style.opacity = '0.5';
        glMsgs.appendChild(typingEl);
        glMsgs.scrollTop = glMsgs.scrollHeight;

        var root = document.getElementById('gl-course-player');
        var body = {
            message: msg, agent: 'coach',
            context: { type: 'course', course_id: parseInt(root?.dataset.courseId) || parseInt(id), lesson_id: parseInt(root?.dataset.videoId) || 0, lesson_title: root?.dataset.title || '' }
        };
        var res = await API.post('/chat/message', body);
        var typ = document.getElementById('gl-typing');
        if (typ) typ.remove();
        if (res?.message) {
            var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
            glMsgs.innerHTML += '<div class="gl-msg gl-msg-agent">' + html + '</div>';
        } else {
            glMsgs.innerHTML += '<div class="gl-msg gl-msg-agent" style="opacity:.6">Keine Antwort erhalten.</div>';
        }
        glMsgs.scrollTop = glMsgs.scrollHeight;
        glInput.disabled = false;
        glSend.disabled = false;
        glInput.focus();
    };

    if (glSend) glSend.addEventListener('click', sendCourseMsg);
    if (glInput) glInput.addEventListener('keydown', function(e) { if (e.key === 'Enter') sendCourseMsg(); });

    // Spracheingabe
    var micBtn = document.getElementById('glMicBtn');
    if (micBtn && ('webkitSpeechRecognition' in window || 'SpeechRecognition' in window)) {
        var recognition = null, isRecording = false;
        micBtn.addEventListener('click', function() {
            if (isRecording) { try{ if(recognition) recognition.stop(); }catch(e){} return; }
            var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
            recognition = new SR();
            recognition.lang = 'de-DE'; recognition.interimResults = false; recognition.maxAlternatives = 1;
            recognition.onstart = function() { isRecording = true; micBtn.style.background = '#ef4444'; micBtn.style.color = '#fff'; micBtn.textContent = '\u23F9'; };
            recognition.onresult = function(e) { var t = e.results[0][0].transcript; glInput.value = t; sendCourseMsg(); };
            recognition.onerror = function(e) { if (e.error === 'not-allowed' && typeof Toast !== 'undefined') Toast.error('Mikrofon-Zugriff verweigert'); };
            recognition.onend = function() { isRecording = false; micBtn.style.background = ''; micBtn.style.color = ''; micBtn.textContent = '\ud83c\udfa4'; };
            try{ recognition.start(); }catch(e){}
        });
    } else if (micBtn) {
        micBtn.style.opacity = '0.3';
        micBtn.title = 'Spracheingabe nicht unterstuetzt';
    }
}

// Route ueberschreiben (spaetere Router.add gewinnt)
Router.add('/courses/:id', PageCourseDetailFixed, { auth: true });
