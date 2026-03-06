/**
 * glulando — Kurs Video Player
 * Smart Resume, Progress, Konfetti, Agent-Hook
 * v1.0 März 2026 — max 300 lines
 */

(function () {
  'use strict';

  if (!document.getElementById('gl-course-player')) return;

  // ─── Config aus DOM ──────────────────────────────────────
  const root      = document.getElementById('gl-course-player');
  const COURSE_ID = parseInt(root.dataset.courseId || 0);
  const VIDEO_ID  = parseInt(root.dataset.videoId  || 0);
  const VIDEO_URL = root.dataset.videoUrl || '';
  const TITLE     = root.dataset.title    || '';

  const player    = document.getElementById('glVideoPlayer');
  const msgBox    = document.getElementById('glMessages');
  const input     = document.getElementById('glAgentInput');
  const sendBtn   = document.getElementById('glSendBtn');
  const subtitle  = document.getElementById('glSubtitle');
  const titleEl   = document.getElementById('glLessonTitle');

  if (!player) return;

  // ─── Init ────────────────────────────────────────────────
  if (titleEl) titleEl.textContent = TITLE;
  if (VIDEO_URL) { player.src = VIDEO_URL; }

  // Agent-Kontext setzen
  window.__GL_AGENT_CONTEXT__ = { mode: 'course', courseId: COURSE_ID, lessonId: VIDEO_ID, lessonTitle: TITLE };

  initSmartResume();

  // ─── Smart Resume ────────────────────────────────────────
  async function initSmartResume() {
    if (!VIDEO_ID) return;
    try {
      const res = await glFetch(`/api/v1/member/watch-progress/${VIDEO_ID}`);
      if (res?.data?.last_second > 10) {
        agentSay(`Willkommen zurück! Du warst bei <b>${fmtTime(res.data.last_second)}</b> — weitermachen?`, [
          { label: '▶ Weiter', fn: () => { player.currentTime = res.data.last_second; player.play(); } },
          { label: 'Von vorn', fn: () => player.play() },
        ]);
      } else {
        agentSay('Bereit? Ich bin hier wenn du Fragen hast! 🚀');
      }
    } catch (_) {
      agentSay('Bereit? Stell mir gerne Fragen zum Video!');
    }
  }

  // ─── Progress speichern (alle 5 Sek.) ───────────────────
  let lastSaved = 0;
  player.addEventListener('timeupdate', () => {
    const t = Math.round(player.currentTime);
    if (t > 0 && t % 5 === 0 && t !== lastSaved) {
      lastSaved = t;
      glFetch('/api/v1/member/watch-progress', 'POST', { course_id: COURSE_ID, video_id: VIDEO_ID, last_second: t });
    }
  });

  // ─── Video-Ende ──────────────────────────────────────────
  player.addEventListener('ended', () => {
    triggerConfetti();
    glFetch('/api/v1/agent/video-complete', 'POST', { video_id: VIDEO_ID, course_id: COURSE_ID });
    agentSay('🎉 <b>Video abgeschlossen!</b> +10 XP. Bereit für das nächste?', [
      { label: '▶ Weiter', fn: () => { /* loadNextLesson via SPA */ Router.navigate(`/courses/${COURSE_ID}`) } },
      { label: '📝 Zusammenfassung', fn: requestSummary },
    ]);
  });

  // ─── Agent: Senden ──────────────────────────────────────
  function sendMessage() {
    const msg = input.value.trim();
    if (!msg) return;
    input.value = '';
    appendMsg('user', msg);
    askAgent(msg);
  }
  sendBtn?.addEventListener('click', sendMessage);
  input?.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); } });

  async function askAgent(msg) {
    const typing = appendMsg('agent', '…', true);
    try {
      const ctx = `[Kurs-Video: "${TITLE}" (ID ${VIDEO_ID}), aktuell bei ${fmtTime(Math.round(player.currentTime || 0))}]`;
      const res = await glFetch('/api/v1/chat/message', 'POST', { message: `${ctx}\n${msg}` });
      const text = res?.data?.reply || res?.data?.message || 'Keine Antwort';
      typing.innerHTML = sanitize(text);

      // Timestamp-Navigation
      const seekMatch = text.match(/bei\s+(\d+):(\d+)/i);
      if (seekMatch) {
        const sec = parseInt(seekMatch[1]) * 60 + parseInt(seekMatch[2]);
        const seekBtn = document.createElement('button');
        seekBtn.className = 'gl-seek-btn'; seekBtn.textContent = `⏩ Zu ${seekMatch[0]} springen`;
        seekBtn.onclick = () => { player.currentTime = sec; player.play(); };
        typing.appendChild(seekBtn);
      }
    } catch (_) {
      typing.textContent = 'Verbindungsfehler. Bitte versuche es erneut.';
    }
  }

  async function requestSummary() {
    appendMsg('user', 'Zeig mir eine Zusammenfassung dieses Videos');
    await askAgent(`Fasse das Video "${TITLE}" in 3 Sätzen zusammen und stelle 2 Lernfragen.`);
  }

  // ─── UI Helpers ──────────────────────────────────────────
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
      color: `hsl(${Math.random() * 360},80%,60%)`,
      r: 4 + Math.random() * 6,
    }));
    let frame = 0;
    const anim = setInterval(() => {
      ctx2.clearRect(0, 0, canvas.width, canvas.height);
      particles.forEach(p => {
        p.x += p.vx; p.y += p.vy; p.vy += 0.1;
        ctx2.fillStyle = p.color; ctx2.beginPath();
        ctx2.arc(p.x, p.y, p.r, 0, Math.PI * 2); ctx2.fill();
      });
      if (++frame > 120) { clearInterval(anim); canvas.remove(); }
    }, 16);
  }

  function fmtTime(sec) {
    const m = Math.floor(sec / 60), s = sec % 60;
    return `${m}:${String(s).padStart(2, '0')}`;
  }

  function sanitize(str) {
    return str.replace(/</g, '&lt;').replace(/>/g, '&gt;')
              .replace(/\*\*(.*?)\*\*/g, '<b>$1</b>')
              .replace(/\n/g, '<br>');
  }

  async function glFetch(url, method = 'GET', body = null) {
    const token = localStorage.getItem('gl_token');
    const opts = { method, headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token}` } };
    if (body) opts.body = JSON.stringify(body);
    const r = await fetch(url, opts);
    return r.json();
  }

})();
