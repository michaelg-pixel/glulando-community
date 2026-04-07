/**
 * glulando — Kurs Video Player v3.1
 * v3.1: loadSubtitle prüft subtitles_enabled Flag vom Admin
 * v3.0: + Subtitle-Sync via VTT, + KI-Kontext korrigiert
 * v2.1: Spracheingabe fix
 */
(function () {
  'use strict';

  const root = document.getElementById('gl-course-player');
  if (!root) return;

  const COURSE_ID = parseInt(root.dataset.courseId || 0);
  let   VIDEO_ID  = parseInt(root.dataset.videoId  || 0);
  let   TITLE     = root.dataset.title || '';

  const player     = document.getElementById('glVideoPlayer');
  const msgBox     = document.getElementById('glMessages');
  const input      = document.getElementById('glAgentInput');
  const sendBtn    = document.getElementById('glSendBtn');
  const micBtn     = document.getElementById('glMicBtn');
  const titleEl    = document.getElementById('glLessonTitle');
  const subtitleEl = document.getElementById('glSubtitle');
  const isNative   = player && player.tagName === 'VIDEO';

  if (titleEl) titleEl.textContent = TITLE;
  window.__GL_AGENT_CONTEXT__ = { mode: 'course', courseId: COURSE_ID, lessonId: VIDEO_ID, lessonTitle: TITLE };

  let _transcript = '';

  if (isNative) { initSmartResume(); initProgress(); loadSubtitle(); }
  else { agentSay('Bereit? Stell mir gerne Fragen zum Video! 🚀'); }

  // ─── Subtitle Laden ─────────────────────────────────────
  async function loadSubtitle() {
    if (!VIDEO_ID) return;
    try {
      const res = await glFetch(`/api/v1/member/video/${VIDEO_ID}/subtitle`);
      if (!res?.data) return;

      _transcript = res.data.transcript || '';

      // v3.1: Admin kann Untertitel deaktivieren — Flag prüfen
      const enabled = res.data.subtitles_enabled !== false; // default: true
      if (!enabled) {
        // Kein VTT laden, aber Transkript für KI-Kontext behalten
        if (subtitleEl) subtitleEl.style.display = 'none';
        return;
      }

      if (res.data.has_vtt && res.data.vtt_url) {
        const existing = player.querySelector('track[kind="subtitles"]');
        if (existing) existing.remove();
        const track = document.createElement('track');
        track.kind    = 'subtitles';
        track.label   = 'Untertitel';
        track.srclang = 'de';
        track.src     = res.data.vtt_url + '?v=' + Date.now();
        track.default = true;
        player.appendChild(track);

        player.textTracks[0]?.addEventListener('cuechange', function () {
          const active = [...(this.activeCues || [])];
          if (subtitleEl) {
            subtitleEl.textContent = active.map(c => c.text).join(' ');
            subtitleEl.style.display = active.length ? 'block' : 'none';
          }
        });
      }
    } catch (_) {}
  }

  // ─── Smart Resume ────────────────────────────────────────
  async function initSmartResume() {
    if (!VIDEO_ID) { agentSay('Bereit? Stell mir gerne Fragen! 🚀'); return; }
    try {
      const res = await glFetch(`/api/v1/member/watch-progress/${VIDEO_ID}`);
      if (res?.data?.last_second > 10) {
        agentSay(`Willkommen zurück! Du warst bei <b>${fmtTime(res.data.last_second)}</b> — weitermachen?`, [
          { label: '▶ Weiter', fn: () => { player.currentTime = res.data.last_second; player.play(); } },
          { label: 'Von vorn', fn: () => player.play() },
        ]);
      } else { agentSay('Bereit? Ich bin hier wenn du Fragen hast! 🚀'); }
    } catch (_) { agentSay('Bereit? Stell mir gerne Fragen!'); }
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

  // ─── Agent ───────────────────────────────────────────────
  function sendMessage() {
    const msg = input?.value?.trim(); if (!msg) return;
    input.value = ''; appendMsg('user', msg); askAgent(msg);
  }
  sendBtn?.addEventListener('click', sendMessage);
  input?.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); } });

  async function askAgent(msg) {
    const currentTime = isNative ? Math.round(player?.currentTime || 0) : 0;
    const typing = appendMsg('agent', '…', true);
    try {
      const ctx = { type: 'course', course_id: COURSE_ID, lesson_id: 'cv' + VIDEO_ID, lesson_title: TITLE, current_second: currentTime };
      if (_transcript) ctx.lesson_transcript_snippet = _transcript.slice(0, 3000);
      const res = await glFetch('/api/v1/chat/message', 'POST', { message: msg, context: ctx });
      const text = res?.data?.reply || res?.data?.message || 'Keine Antwort';
      typing.innerHTML = sanitize(text);
      if (isNative) {
        const seekMatch = text.match(/bei\s+(\d+):(\d+)/i);
        if (seekMatch) {
          const sec = parseInt(seekMatch[1]) * 60 + parseInt(seekMatch[2]);
          const btn = document.createElement('button');
          btn.className = 'gl-seek-btn'; btn.textContent = `⏩ Zu ${seekMatch[0]} springen`;
          btn.onclick = () => { player.currentTime = sec; player.play(); };
          typing.appendChild(btn);
        }
      }
    } catch (_) { typing.textContent = 'Verbindungsfehler.'; }
  }

  async function requestSummary() {
    appendMsg('user', 'Zusammenfassung');
    await askAgent(`Fasse das Video "${TITLE}" in 3 Sätzen zusammen und stelle 2 Lernfragen.`);
  }

  // ─── Spracheingabe ────────────────────────────────────────
  const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (!SR) { if (micBtn) micBtn.style.opacity = '0.3'; }
  else if (micBtn) {
    let isRec = false, recog = null;
    function stopRec() { isRec = false; micBtn.classList.remove('recording'); micBtn.textContent = '🎤'; if (input) input.placeholder = 'Frag zum Video…'; try { recog?.stop(); } catch (_) {} recog = null; }
    micBtn.addEventListener('click', () => {
      if (isRec) { stopRec(); return; }
      recog = new SR(); recog.lang = 'de-DE'; recog.continuous = false; recog.interimResults = false;
      recog.onstart = () => { isRec = true; micBtn.classList.add('recording'); micBtn.textContent = '⏹'; if (input) input.placeholder = '🎤 Spreche jetzt…'; };
      recog.onresult = e => { const t = e.results[0][0].transcript.trim(); if (!t) return; if (input) { input.value = t; input.focus(); } setTimeout(sendMessage, 200); };
      recog.onerror = e => { stopRec(); if (e.error !== 'aborted') agentSay({'not-allowed':'⚠️ Mikrofon verweigert.','no-speech':'🔇 Kein Ton.','network':'🌐 Netzwerkfehler.'}[e.error] || '⚠️ Fehler.'); };
      recog.onend = stopRec;
      try { recog.start(); } catch (_) { stopRec(); }
    });
  }

  // ─── UI Helpers ───────────────────────────────────────────
  function appendMsg(role, html, typing = false) {
    const el = document.createElement('div');
    el.className = `gl-msg gl-msg-${role}${typing ? ' gl-typing' : ''}`;
    el.innerHTML = html;
    msgBox?.appendChild(el);
    msgBox?.scrollTo({ top: msgBox.scrollHeight, behavior: 'smooth' });
    return el;
  }
  function agentSay(html, actions = []) {
    const el = appendMsg('agent', html);
    if (actions.length) {
      const row = document.createElement('div'); row.className = 'gl-action-row';
      actions.forEach(({ label, fn }) => { const btn = document.createElement('button'); btn.className = 'gl-action-btn'; btn.textContent = label; btn.onclick = () => { fn(); row.remove(); }; row.appendChild(btn); });
      el.appendChild(row);
    }
    return el;
  }
  function triggerConfetti() {
    const c = document.createElement('canvas');
    c.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;pointer-events:none;z-index:9999';
    document.body.appendChild(c);
    const ctx = c.getContext('2d'); c.width = innerWidth; c.height = innerHeight;
    const pts = Array.from({length:80},()=>({x:Math.random()*c.width,y:-10,vx:(Math.random()-.5)*4,vy:2+Math.random()*3,col:`hsl(${Math.random()*360},80%,60%)`,r:4+Math.random()*6}));
    let f=0; const a=setInterval(()=>{ctx.clearRect(0,0,c.width,c.height);pts.forEach(p=>{p.x+=p.vx;p.y+=(p.vy+=.1);ctx.fillStyle=p.col;ctx.beginPath();ctx.arc(p.x,p.y,p.r,0,Math.PI*2);ctx.fill();});if(++f>120){clearInterval(a);c.remove();}},16);
  }
  function fmtTime(s) { return `${Math.floor(s/60)}:${String(s%60).padStart(2,'0')}`; }
  function sanitize(s) { return s.replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\*\*(.*?)\*\*/g,'<b>$1</b>').replace(/\n/g,'<br>'); }
  async function glFetch(url, method='GET', body=null) {
    const opts={method,headers:{'Content-Type':'application/json',Authorization:`Bearer ${localStorage.getItem('gl_token')}`}};
    if(body)opts.body=JSON.stringify(body);
    return (await fetch(url,opts)).json();
  }
})();
