/**
 * member-video-feedback.js v1.0
 * Invisible Form: Agent fragt nach Video-Ende nach Feedback
 * Deep Dive on Demand: Agent bietet Vertiefungen an
 */
(function () {
  'use strict';

  const root = document.getElementById('gl-course-player');
  if (!root) return;

  const VIDEO_ID  = parseInt(root.dataset.videoId || 0);
  const COURSE_ID = parseInt(root.dataset.courseId || 0);
  const player    = document.getElementById('glVideoPlayer');
  const msgBox    = document.getElementById('glMessages');

  if (!VIDEO_ID || !player) return;

  let _feedbackShown = false;
  let _deepDives = [];

  // ─── Init: Deep Dives laden ──────────────────────────
  loadDeepDives();

  // ─── Hook: Nach Video-Ende Feedback fragen ────────────
  player.addEventListener('ended', () => {
    setTimeout(showFeedbackPrompt, 3000); // 3s nach Konfetti
  });

  // ─── Invisible Form: Feedback-Dialog ──────────────────
  async function showFeedbackPrompt() {
    if (_feedbackShown) return;
    _feedbackShown = true;

    try {
      const res = await gf('/api/v1/member/video-feedback/prompt/' + VIDEO_ID);
      if (!res?.data || res.data.already_given) return;

      const question = res.data.question;
      agentMsg(question, [
        { label: '\u2705 Alles klar', fn: () => sendFeedback(question, 'Ja, alles verstanden!') },
        { label: '\u2753 Frage dazu', fn: () => showFeedbackInput(question) },
        { label: '\u274c Unklar', fn: () => sendFeedback(question, 'Das war mir leider unklar.') },
      ]);
    } catch (_) {}
  }

  function showFeedbackInput(question) {
    const wrap = document.createElement('div');
    wrap.className = 'gl-feedback-input-wrap';
    wrap.innerHTML = `
      <textarea class="gl-feedback-ta" rows="2"
        placeholder="Was war unklar oder was hat dir gefallen?"></textarea>
      <button class="gl-action-btn gl-feedback-send">\u{1f4e8} Absenden</button>
    `;
    msgBox?.appendChild(wrap);
    msgBox?.scrollTo({ top: msgBox.scrollHeight, behavior: 'smooth' });

    const ta = wrap.querySelector('.gl-feedback-ta');
    const btn = wrap.querySelector('.gl-feedback-send');
    ta?.focus();

    btn?.addEventListener('click', () => {
      const text = ta?.value?.trim();
      if (!text) return;
      sendFeedback(question, text);
      wrap.remove();
    });

    ta?.addEventListener('keydown', e => {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        btn?.click();
      }
    });
  }

  async function sendFeedback(question, text) {
    try {
      await gf('/api/v1/member/video-feedback', 'POST', {
        video_id: VIDEO_ID, course_id: COURSE_ID,
        feedback_text: text, agent_question: question
      });
      agentMsg('Danke f\u00fcr dein Feedback! Das hilft uns, den Kurs zu verbessern. \u{1f64f}');
    } catch (_) {}

    // Nach Feedback: Deep Dives anbieten
    setTimeout(offerDeepDives, 1500);
  }

  // ─── Deep Dive on Demand ──────────────────────────────
  async function loadDeepDives() {
    try {
      const res = await gf('/api/v1/member/deep-dives/' + VIDEO_ID);
      _deepDives = res?.data?.deep_dives || [];
    } catch (_) { _deepDives = []; }
  }

  function offerDeepDives() {
    if (!_deepDives.length) return;

    const items = _deepDives.slice(0, 3);
    let html = '\u{1f4da} <b>Vertiefungen verf\u00fcgbar:</b><br>';
    html += 'Zu diesem Video gibt es Bonus-Inhalte:';

    const actions = items.map(dd => ({
      label: '\u{1f50e} ' + dd.title,
      fn: () => showDeepDive(dd.id, dd.title)
    }));

    agentMsg(html, actions);
  }

  async function showDeepDive(id, title) {
    agentMsg('\u23f3 Lade "' + title + '"...');
    try {
      const res = await gf('/api/v1/member/deep-dives/detail/' + id);
      const dd = res?.data;
      if (!dd) { agentMsg('Konnte nicht geladen werden.'); return; }

      let html = '<b>\u{1f4d6} ' + esc(dd.title) + '</b><br><br>';

      if (dd.content_type === 'video_url' && dd.media_url) {
        html += '<video src="' + esc(dd.media_url) + '" controls playsinline '
              + 'style="width:100%;max-height:200px;border-radius:8px;margin:8px 0"></video><br>';
      }
      if (dd.content_type === 'audio_url' && dd.media_url) {
        html += '<audio src="' + esc(dd.media_url) + '" controls '
              + 'style="width:100%;margin:8px 0"></audio><br>';
      }

      html += esc(dd.content).replace(/\n/g, '<br>');

      if (dd.timestamp_seconds > 0) {
        const actions = [{
          label: '\u23e9 Zur Stelle im Video (' + fmtT(dd.timestamp_seconds) + ')',
          fn: () => { player.currentTime = dd.timestamp_seconds; player.play(); }
        }];
        agentMsg(html, actions);
      } else {
        agentMsg(html);
      }
    } catch (_) { agentMsg('Fehler beim Laden.'); }
  }

  // ─── Proaktives Deep-Dive-Angebot im Chat ─────────────
  // Wenn User eine Frage stellt und ein Deep Dive passt
  const origSend = window.__glOriginalSendMessage;
  if (typeof window.addEventListener === 'function') {
    document.addEventListener('gl:agent-reply', (e) => {
      if (!_deepDives.length) return;
      const reply = e.detail?.reply || '';
      // Checke ob Agent eine Stelle referenziert
      const match = reply.match(/bei\s+(\d+):(\d+)/i);
      if (match) {
        const sec = parseInt(match[1]) * 60 + parseInt(match[2]);
        const nearby = _deepDives.find(dd =>
          Math.abs(dd.timestamp_seconds - sec) < 60
        );
        if (nearby) {
          setTimeout(() => {
            agentMsg('\u{1f4a1} Dazu gibt es eine Vertiefung:', [{
              label: '\u{1f50e} ' + nearby.title,
              fn: () => showDeepDive(nearby.id, nearby.title)
            }]);
          }, 1000);
        }
      }
    });
  }

  // ─── UI Helpers ───────────────────────────────────────
  function agentMsg(html, actions = []) {
    const el = document.createElement('div');
    el.className = 'gl-msg gl-msg-agent';
    el.innerHTML = html;
    if (actions.length) {
      const row = document.createElement('div');
      row.className = 'gl-action-row';
      actions.forEach(({ label, fn }) => {
        const btn = document.createElement('button');
        btn.className = 'gl-action-btn';
        btn.textContent = label;
        btn.onclick = () => { fn(); row.remove(); };
        row.appendChild(btn);
      });
      el.appendChild(row);
    }
    msgBox?.appendChild(el);
    msgBox?.scrollTo({ top: msgBox.scrollHeight, behavior: 'smooth' });
    return el;
  }

  function fmtT(s) { return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); }
  function esc(s) { return (s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

  async function gf(url, method = 'GET', body = null) {
    const opts = { method, headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + localStorage.getItem('gl_token') } };
    if (body) opts.body = JSON.stringify(body);
    return (await fetch(url, opts)).json();
  }
})();
