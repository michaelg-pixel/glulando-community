/**
 * glulando — Webinar Player
 * CTA-Reveal, Countdown, Fake-Viewer, Fake-Chats, Seat-Counter
 * v1.0 März 2026 — max 300 lines
 */

(function () {
  'use strict';

  if (!document.getElementById('gl-webinar-player')) return;

  const root      = document.getElementById('gl-webinar-player');
  const WEBINAR_ID = parseInt(root.dataset.webinarId || 0);
  const player     = document.getElementById('glWebinarVideo');
  const msgBox     = document.getElementById('glWebinarMessages');
  const inputEl    = document.getElementById('glWebinarInput');
  const viewerNum  = document.getElementById('glViewerNum');
  const viewerList = document.getElementById('glViewersList');
  const ctaZone    = document.getElementById('glCtaZone');
  const ctaBtn     = document.getElementById('glCtaBtn');
  const ctaTitle   = document.getElementById('glCtaTitle');
  const countdown  = document.getElementById('glCountdown');
  const scarcityEl = document.getElementById('glScarcity');
  const seatBar    = document.getElementById('glSeatBar');
  const seatNum    = document.getElementById('glSeatNum');
  const expiredEl  = document.getElementById('glExpiredOverlay');

  let cfg = {}, ctaShown = false, scarcityShown = false;

  if (!WEBINAR_ID) return;

  // Agent-Kontext (KEIN Preis bis Pitch)
  window.__GL_AGENT_CONTEXT__ = { mode: 'webinar', webinarId: WEBINAR_ID, pitchReached: false };

  loadConfig();

  // ─── Config laden ────────────────────────────────────────
  async function loadConfig() {
    try {
      const res = await glFetch(`/api/v1/member/webinar/${WEBINAR_ID}/config`);
      cfg = res?.data || {};
      if (cfg.video_url && player) player.src = cfg.video_url;
      if (viewerNum) viewerNum.textContent = formatNum(cfg.fake_viewer_count || 0);
      animateViewers(cfg.fake_viewer_count || 0, cfg.fake_viewer_growth || 0.1);
      if (cfg.fake_chats?.length) scheduleFakeChats(cfg.fake_chats);
      if (cfg.countdown_expires_at) {
        startCountdown(new Date(cfg.countdown_expires_at).getTime());
      }
      if (cfg.seats_left != null && cfg.seats_total) {
        startSeatCounter(cfg.seats_left, cfg.seats_total);
      }
      // Smart Resume Webinar
      if (cfg.last_second > 10 && player) {
        agentSay(`Weiter bei <b>${fmtTime(cfg.last_second)}</b>?`, [
          { label: '▶ Weiter', fn: () => { player.currentTime = cfg.last_second; player.play(); } },
          { label: 'Von vorn', fn: () => player.play() },
        ]);
      }
    } catch (_) { /* silent */ }
  }

  // ─── Timeupdate: CTA + Scarcity ─────────────────────────
  player?.addEventListener('timeupdate', () => {
    const t = Math.round(player.currentTime);

    // CTA Reveal
    if (cfg.cta_reveal_at_second && t >= cfg.cta_reveal_at_second && !ctaShown) {
      ctaShown = true;
      window.__GL_AGENT_CONTEXT__.pitchReached = true;
      if (ctaZone) { ctaZone.style.display = 'flex'; ctaZone.classList.add('gl-slide-in'); }
      if (ctaTitle) ctaTitle.textContent = cfg.cta_text || '';
      if (ctaBtn) { ctaBtn.textContent = cfg.cta_button_text || 'Jetzt sichern'; ctaBtn.href = cfg.cta_url || '#'; }
      agentSay('👇 Das Angebot ist jetzt sichtbar. Hast du Fragen dazu?');
    }

    // Scarcity
    if (cfg.scarcity_at_second && t >= cfg.scarcity_at_second && !scarcityShown) {
      scarcityShown = true;
      if (scarcityEl) { scarcityEl.textContent = cfg.scarcity_text || ''; scarcityEl.style.display = 'block'; }
    }

    // Progress alle 15 Sek.
    if (t > 0 && t % 15 === 0) {
      glFetch(`/api/v1/member/webinar/${WEBINAR_ID}/progress`, 'POST', { last_second: t });
    }
  });

  // ─── Countdown ───────────────────────────────────────────
  function startCountdown(expiresTs) {
    const tick = setInterval(() => {
      const diff = Math.max(0, Math.floor((expiresTs - Date.now()) / 1000));
      if (countdown) countdown.textContent = fmtCountdown(diff);
      if (diff === 0) { clearInterval(tick); showExpired(); }
    }, 1000);
  }

  function showExpired() {
    if (expiredEl) expiredEl.style.display = 'flex';
    glFetch('/api/v1/member/webinar-expired', 'POST', { webinar_id: WEBINAR_ID });
  }

  // ─── Fake Viewer Counter ─────────────────────────────────
  function animateViewers(start, growth) {
    let count = start;
    setInterval(() => {
      count += Math.floor(Math.random() * growth * 60 * 2);
      if (viewerNum) viewerNum.textContent = formatNum(count);
    }, 8000);
  }

  // ─── Fake Chats ──────────────────────────────────────────
  function scheduleFakeChats(chats) {
    chats.forEach(({ name, message, show_at_second }) => {
      setTimeout(() => appendViewer(name, message), show_at_second * 1000);
    });
  }

  function appendViewer(name, msg) {
    if (!viewerList) return;
    const el = document.createElement('div');
    el.className = 'viewer-msg';
    el.innerHTML = `<b>${name}:</b> ${msg}`;
    viewerList.appendChild(el);
    viewerList.scrollTop = viewerList.scrollHeight;
  }

  // ─── Seat Counter ────────────────────────────────────────
  function startSeatCounter(left, total) {
    let seats = left, elapsed = 0;
    renderSeats(seats, total);

    function scheduleNext() {
      if (seats <= 0) return;
      let delay;
      if (elapsed < 180)      delay = 8000  + Math.random() * 7000;
      else if (elapsed < 480) delay = 25000 + Math.random() * 35000;
      else                    delay = 60000 + Math.random() * 90000;

      setTimeout(() => {
        seats = Math.max(0, seats - 1);
        elapsed += delay / 1000;
        renderSeats(seats, total);
        if (seats === 0) agentSay('😱 Alle Plätze vergeben! Schreib uns für Warteliste.');
        else if (seats <= 5) agentSay(`🚨 Nur noch ${seats} Plätze! Jetzt handeln.`);
        else if (seats === Math.floor(total / 2)) agentSay('⚡ Schon die Hälfte der Plätze vergeben!');
        scheduleNext();
      }, delay);
    }
    scheduleNext();
  }

  function renderSeats(left, total) {
    if (!seatNum || !seatBar) return;
    const pct = Math.round((left / total) * 100);
    seatNum.textContent = left;
    seatBar.style.width = pct + '%';
    const urgent = left <= 5;
    seatBar.closest('.gl-seats')?.classList.toggle('seat-urgent', urgent);
  }

  // ─── Agent ───────────────────────────────────────────────
  inputEl?.addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMsg(); }
  });
  document.getElementById('glWebinarSend')?.addEventListener('click', sendMsg);

  function sendMsg() {
    const msg = inputEl?.value?.trim();
    if (!msg) return;
    inputEl.value = '';
    appendMsg('user', msg);
    askAgent(msg);
  }

  async function askAgent(msg) {
    const typing = appendMsg('agent', '…', true);
    try {
      const pitchCtx = window.__GL_AGENT_CONTEXT__.pitchReached ? '' : '[Kein Preis nennen — noch kein Pitch]';
      const res = await glFetch('/api/v1/chat/message', 'POST', {
        message: `[Webinar-Kontext ID ${WEBINAR_ID}]${pitchCtx}\n${msg}`
      });
      typing.innerHTML = sanitize(res?.data?.reply || 'Keine Antwort');
    } catch (_) {
      typing.textContent = 'Verbindungsfehler.';
    }
  }

  // ─── Helpers ─────────────────────────────────────────────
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
  }

  function appendMsg(role, html, typing = false) {
    const el = document.createElement('div');
    el.className = `gl-msg gl-msg-${role}${typing ? ' gl-typing' : ''}`;
    el.innerHTML = html;
    msgBox?.appendChild(el);
    msgBox?.scrollTo({ top: msgBox.scrollHeight, behavior: 'smooth' });
    return el;
  }

  function fmtTime(sec) {
    const m = Math.floor(sec / 60), s = sec % 60;
    return `${m}:${String(s).padStart(2, '0')}`;
  }

  function fmtCountdown(sec) {
    const h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
    return `${pad(h)}:${pad(m)}:${pad(s)}`;
  }

  function pad(n) { return String(n).padStart(2, '0'); }

  function formatNum(n) { return parseInt(n).toLocaleString('de-DE'); }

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
