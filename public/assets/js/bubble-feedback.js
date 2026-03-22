/**
 * glulando.de — Bubble Feedback v1.0
 * Thumbs Up/Down Buttons unter jeder Bubble-Antwort.
 * Sendet Rating an Backend, invalidiert Cache bei Thumbs-Down.
 */
(function() {
  'use strict';

  /**
   * Feedback-Buttons zu einer Bubble-Nachricht hinzufuegen.
   */
  function addFeedbackButtons(messageEl, meta) {
    if (!messageEl || messageEl.querySelector('.gl-feedback')) return;

    const wrap = document.createElement('div');
    wrap.className = 'gl-feedback';
    wrap.style.cssText = 'display:flex;gap:6px;margin-top:6px;opacity:0.5;transition:opacity 0.2s;';

    const btnUp = createBtn('👍', 'up', meta);
    const btnDown = createBtn('👎', 'down', meta);

    wrap.appendChild(btnUp);
    wrap.appendChild(btnDown);

    wrap.addEventListener('mouseenter', () => wrap.style.opacity = '1');
    wrap.addEventListener('mouseleave', () => wrap.style.opacity = '0.5');

    messageEl.appendChild(wrap);
  }

  function createBtn(emoji, rating, meta) {
    const btn = document.createElement('button');
    btn.className = 'gl-feedback-btn';
    btn.dataset.rating = rating;
    btn.textContent = emoji;
    btn.style.cssText = [
      'background:none', 'border:1px solid transparent', 'cursor:pointer',
      'font-size:14px', 'padding:2px 6px', 'border-radius:6px',
      'transition:all 0.2s', 'color:var(--text-muted, #888)'
    ].join(';');

    btn.addEventListener('mouseenter', () => {
      btn.style.borderColor = rating === 'up' ? 'var(--success, #22c55e)' : 'var(--error, #ef4444)';
      btn.style.background = rating === 'up' ? 'rgba(34,197,94,0.1)' : 'rgba(239,68,68,0.1)';
    });
    btn.addEventListener('mouseleave', () => {
      if (!btn.classList.contains('selected')) {
        btn.style.borderColor = 'transparent';
        btn.style.background = 'none';
      }
    });

    btn.addEventListener('click', async () => {
      const wrap = btn.parentElement;
      wrap.querySelectorAll('.gl-feedback-btn').forEach(b => {
        b.classList.remove('selected');
        b.style.borderColor = 'transparent';
        b.style.background = 'none';
      });
      btn.classList.add('selected');
      btn.style.borderColor = rating === 'up' ? 'var(--success)' : 'var(--error)';
      btn.style.background = rating === 'up' ? 'rgba(34,197,94,0.15)' : 'rgba(239,68,68,0.15)';

      await sendFeedback(rating, meta);

      if (rating === 'down') showReasonPicker(wrap, meta);
    });

    return btn;
  }

  function showReasonPicker(wrap, meta) {
    if (wrap.querySelector('.gl-reason-picker')) return;

    const reasons = ['Falsche Info', 'Nicht hilfreich', 'Zu vage', 'Falscher Ton'];
    const picker = document.createElement('div');
    picker.className = 'gl-reason-picker';
    picker.style.cssText = 'display:flex;flex-wrap:wrap;gap:4px;margin-top:6px;';

    reasons.forEach(r => {
      const chip = document.createElement('button');
      chip.textContent = r;
      chip.style.cssText = [
        'padding:3px 8px', 'border-radius:12px', 'font-size:11px',
        'border:1px solid var(--border, #333)', 'background:none',
        'color:var(--text-muted)', 'cursor:pointer', 'transition:all 0.15s'
      ].join(';');
      chip.addEventListener('click', async () => {
        chip.style.background = 'rgba(239,68,68,0.15)';
        chip.style.borderColor = 'var(--error)';
        await sendFeedback('down', { ...meta, reason: r });
        setTimeout(() => picker.remove(), 500);
      });
      picker.appendChild(chip);
    });

    wrap.appendChild(picker);
  }

  async function sendFeedback(rating, meta) {
    try {
      await fetch('/api/v1/bubble/feedback', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': 'Bearer ' + (localStorage.getItem('token') || '')
        },
        body: JSON.stringify({
          rating,
          message_id: meta.message_id || null,
          session_id: meta.session_id || null,
          reason: meta.reason || null,
          ai_excerpt: meta.ai_text?.substring(0, 200) || null,
          user_question: meta.user_text?.substring(0, 200) || null,
          cache_id: meta.cache_id || null,
        })
      });
    } catch (e) {
      console.warn('[Feedback] Send error:', e);
    }
  }

  // Auto-Inject: Beobachte neue AI-Nachrichten
  const observer = new MutationObserver((mutations) => {
    for (const m of mutations) {
      for (const node of m.addedNodes) {
        if (node.nodeType !== 1) continue;
        const aiMsgs = node.classList?.contains('gl-bubble-ai-msg')
          ? [node]
          : node.querySelectorAll?.('.gl-bubble-ai-msg') || [];
        aiMsgs.forEach(msg => {
          const meta = {
            message_id: msg.dataset?.messageId,
            session_id: msg.dataset?.sessionId,
            ai_text: msg.textContent,
            cache_id: msg.dataset?.cacheId,
          };
          // Vorherige User-Nachricht finden
          const prev = msg.previousElementSibling;
          if (prev) meta.user_text = prev.textContent;
          setTimeout(() => addFeedbackButtons(msg, meta), 100);
        });
      }
    }
  });
  observer.observe(document.body, { childList: true, subtree: true });

  window.GlBubbleFeedback = { addFeedbackButtons };
  console.log('[Feedback] Bubble Feedback geladen');
})();
