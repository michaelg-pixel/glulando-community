/**
 * glulando — Kurs Video Player
 * Smart Resume, Progress, Konfetti, Agent-Hook, Spracheingabe (Web Speech API)
 * v2.1 März 2026 — neue recog-Instanz pro Klick (fix "already started"), Auto-Send
 */

(function () {
  'use strict';

  const root = document.getElementById('gl-course-player');
  if (!root) return;

  const COURSE_ID = parseInt(root.dataset.courseId || 0);
  let   VIDEO_ID  = parseInt(root.dataset.videoId  || 0);
  let   TITLE     = root.dataset.title || '';

  let player = document.getElementById('glVideoPlayer');
  const isNativeVideo = player && player.tagName === 'VIDEO';

  const msgBox  = document.getElementById('glMessages');
  const input   = document.getElementById('glAgentInput');
  const sendBtn = document.getElementById('glSendBtn');
  const micBtn  = document.getElementById('glMicBtn');
  const titleEl = document.getElementById('glLessonTitle');

  if (titleEl) titleEl.textContent = TITLE;
  window.__GL_AGENT_CONTEXT__ = { mode: 'course', courseId: COURSE_ID, lessonId: VIDEO_ID, lessonTitle: TITLE };

  if (isNativeVideo) { initSmartResume(); initProgress(); }
  else { agentSay('Bereit? Stell mir gerne Fragen zum Video! 🚀'); }

  // ─── Smart Resume ────────────────────────────────────────
  async function initSmartResume() {
    if (!VIDEO_ID) { agentSay('Bereit? Stell mir gerne Fragen zum Video! 🚀'); return; }
    try {
      const res = await glFetch(`/api/v1/member/watch-progress/${VIDEO_ID}`);
      if (res?.data?.last_second > 10) {
        agentSay(`Willkommen zurück! Du warst bei <b>${fmtTime(res.data.last_second)}</b> — weitermachen?`, [
          { label: '▶ Weiter', fn: () => { player.currentTime = res.data.last_second; player.play(); } },
          { label: 'Von vorn', fn: () => player.play() },
        ]);
      } else { agentSay('Bereit? Ich bin hier wenn du Fragen hast! 🚀'); }
    } catch (_) { agentSay('Bereit? Stell mir gerne Fragen zum Video!'); }
  }

  // ─── Progress ────────────────────────────────────────────
  function initProgress() {
    let lastSaved = 0;
    player.addEventListener('timeupdate', () => {
      const t = Math.round(player.currentTime);
      if (t > 0 && t % 5 === 0 && t !== lastSaved) {
        lastSaved = t;
        glFetch('/api/v1/member/watch-progress', 'POST', { course_id: COURSE_ID, video_id: VIDEO_ID, last_second: t });
      }
    });
    player.addEventListener('ended', () => {
      triggerConfetti();
      glFetch('/api/v1/agent/video-complete', 'POST', { video_id: VIDEO_ID, course_id: COURSE_ID });
      agentSay('🎉 <b>Video abgeschlossen!</b> +10 XP. Bereit für das nächste?', [
        { label: '▶ Weiter', fn: () => Router.navigate(`/courses/${COURSE_ID}`) },
        { label: '📝 Zusammenfassung', fn: requestSummary },
      ]);
    });
  }

  // ─── Agent senden ─────────────────────────────────────────
  function sendMessage() {
    const msg = input?.value?.trim();
    if (!msg) return;
    input.value = '';
    appendMsg('user', msg);
    askAgent(msg);
  }
  sendBtn?.addEventListener('click', sendMessage);
  input?.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); } });

  async function askAgent(msg) {
    const currentTime = (isNativeVideo && player) ? Math.round(player.currentTime || 0) : 0;
    const typing = appendMsg('agent', '…', true);
    try {
      const ctx = `[Kurs-Video: "${TITLE}" (ID ${VIDEO_ID}), aktuell bei ${fmtTime(currentTime)}]`;
      const res = await glFetch('/api/v1/chat/message', 'POST', { message: `${ctx}\n${msg}` });
      const text = res?.data?.reply || res?.data?.message || 'Keine Antwort';
      typing.innerHTML = sanitize(text);
      if (isNativeVideo) {
        const seekMatch = text.match(/bei\s+(\d+):(\d+)/i);
        if (seekMatch) {
          const sec = parseInt(seekMatch[1]) * 60 + parseInt(seekMatch[2]);
          const btn = document.createElement('button');
          btn.className = 'gl-seek-btn'; btn.textContent = `⏩ Zu ${seekMatch[0]} springen`;
          btn.onclick = () => { player.currentTime = sec; player.play(); };
          typing.appendChild(btn);
        }
      }
    } catch (_) { typing.textContent = 'Verbindungsfehler. Bitte versuche es erneut.'; }
  }

  async function requestSummary() {
    appendMsg('user', 'Zusammenfassung');
    await askAgent(`Fasse das Video "${TITLE}" in 3 Sätzen zusammen und stelle 2 Lernfragen.`);
  }

  // ─── Spracheingabe ────────────────────────────────────────
  // WICHTIG: Neue Instanz pro Klick — verhindert "already started" Fehler
  const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

  if (!SpeechRecognition) {
    if (micBtn) {
      micBtn.style.opacity = '0.3';
      micBtn.title = 'Spracheingabe nicht unterstützt (Chrome/Edge empfohlen)';
      micBtn.addEventListener('click', () =>
        agentSay('ℹ️ Dein Browser unterstützt keine Spracheingabe. Bitte Chrome oder Edge verwenden.')
      );
    }
  } else if (micBtn) {
    let isRecording = false;
    let currentRecog = null;

    function stopRecording() {
      isRecording = false;
      micBtn.classList.remove('recording');
      micBtn.title = 'Spracheingabe';
      micBtn.textContent = '🎤';
      if (input) input.placeholder = 'Frag zum Video…';
      try { currentRecog?.stop(); } catch (_) {}
      currentRecog = null;
    }

    function startRecording() {
      // Neue Instanz jedes Mal — sauberster Fix für "already started"
      const recog = new SpeechRecognition();
      recog.lang = 'de-DE';
      recog.continuous = false;
      recog.interimResults = false;
      currentRecog = recog;

      recog.onstart = () => {
        isRecording = true;
        micBtn.classList.add('recording');
        micBtn.title = 'Aufnahme läuft — klicken zum Stoppen';
        micBtn.textContent = '⏹';
        if (input) input.placeholder = '🎤 Spreche jetzt…';
      };

      recog.onresult = (e) => {
        const transcript = e.results[0][0].transcript.trim();
        if (!transcript) return;
        if (input) {
          input.value = transcript;
          input.focus();
        }
        // Auto-Send nach kurzer Pause damit UI updated
        setTimeout(() => sendMessage(), 200);
      };

      recog.onerror = (e) => {
        stopRecording();
        const msgs = {
          'not-allowed': '⚠️ Mikrofon-Zugriff verweigert. Bitte in den Browser-Einstellungen erlauben.',
          'no-speech':   '🔇 Kein Ton erkannt. Bitte nochmal versuchen.',
          'network':     '🌐 Netzwerkfehler bei der Spracherkennung.',
          'aborted':     null, // absichtlich gestoppt — kein Fehler zeigen
        };
        const msg = msgs[e.error];
        if (msg) agentSay(msg);
      };

      recog.onend = () => { stopRecording(); };

      try {
        recog.start();
      } catch (err) {
        stopRecording();
        agentSay('⚠️ Spracheingabe konnte nicht gestartet werden. Bitte Seite neu laden.');
      }
    }

    micBtn.addEventListener('click', () => {
      if (isRecording) { stopRecording(); }
      else { startRecording(); }
    });
  }

  // ─── UI Helpers ───────────────────────────────────────────
  function appendMsg(role, html, isTyping = false) {
    const el = document.createElement('div');
    el.className = `gl-msg gl-msg-${role}${isTyping ? ' gl-typing' : ''}`;
    el.innerHTML = html;
    msgBox?.appendChild(el);
    msgBox?.scrollTo({ top: msgBox.scrollHeight, behavior: 'smooth' });
    return el;
  }

  function agentSay(html, actions = []) {
    const el = appendMsg('agent', html);
    if (actions.length) {
      const row = document.createElement('div');
      row.className = 'gl-action-row';
      actions.forEach(({ label, fn }) => {
        const btn = document.createElement('button');
        btn.className = 'gl-action-btn'; btn.textContent = label;
        btn.onclick = () => { fn(); row.remove(); };
        row.appendChild(btn);
      });
      el.appendChild(row);
    }
    return el;
  }

  function triggerConfetti() {
    const canvas = document.createElement('canvas');
    canvas.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;pointer-events:none;z-index:9999';
    document.body.appendChild(canvas);
    const ctx2 = canvas.getContext('2d');
    canvas.width = window.innerWidth; canvas.height = window.innerHeight;
    const particles = Array.from({ length: 80 }, () => ({
      x: Math.random() * canvas.width, y: -10,
      vx: (Math.random() - 0.5) * 4, vy: 2 + Math.random() * 3,
      color: `hsl(${Math.random() * 360},80%,60%)`, r: 4 + Math.random() * 6,
    }));
    let frame = 0;
    const anim = setInterval(() => {
      ctx2.clearRect(0, 0, canvas.width, canvas.height);
      particles.forEach(p => { p.x += p.vx; p.y += p.vy += 0.1; ctx2.fillStyle = p.color; ctx2.beginPath(); ctx2.arc(p.x, p.y, p.r, 0, Math.PI * 2); ctx2.fill(); });
      if (++frame > 120) { clearInterval(anim); canvas.remove(); }
    }, 16);
  }

  function fmtTime(sec) { const m = Math.floor(sec / 60); return `${m}:${String(sec % 60).padStart(2, '0')}`; }
  function sanitize(str) { return str.replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\*\*(.*?)\*\*/g, '<b>$1</b>').replace(/\n/g, '<br>'); }

  async function glFetch(url, method = 'GET', body = null) {
    const token = localStorage.getItem('gl_token');
    const opts = { method, headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token}` } };
    if (body) opts.body = JSON.stringify(body);
    return (await fetch(url, opts)).json();
  }

})();
