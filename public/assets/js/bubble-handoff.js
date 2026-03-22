/**
 * glulando.de — Bubble Handoff v1.0
 * Laedt letzten Chat-Verlauf beim Oeffnen der Bubble.
 * Nahtloser Wechsel Desktop <-> Mobile.
 * Zeigt "Willkommen zurueck" mit letzter Konversation.
 */
(function() {
  'use strict';

  let handoffLoaded = false;

  /**
   * Letzten Chat-Verlauf laden und in Bubble anzeigen.
   */
  async function loadPreviousChat() {
    if (handoffLoaded) return;
    handoffLoaded = true;

    try {
      const resp = await fetch('/api/v1/agent/chat/history', {
        headers: { 'Authorization': 'Bearer ' + (localStorage.getItem('token') || '') }
      });
      const data = await resp.json();

      if (!data.success || !data.data?.messages) return;
      const messages = data.data.messages;
      if (!messages || typeof messages !== 'string' || messages.length < 10) return;

      // Messages parsen (Format: "[Coach]: text\n[User]: text")
      const lines = messages.split('\n').filter(l => l.trim());
      if (lines.length === 0) return;

      // Chat-Container finden
      const chatArea = document.querySelector('.gl-bubble-messages, .gl-chat-messages');
      if (!chatArea) return;

      // Schon Nachrichten drin? Dann kein Handoff
      if (chatArea.children.length > 1) return;

      // Separator
      const sep = document.createElement('div');
      sep.style.cssText = 'text-align:center;padding:8px;font-size:11px;color:var(--text-muted, #666);opacity:0.6;';
      sep.textContent = '— Vorheriges Gespraech —';
      chatArea.appendChild(sep);

      // Letzte 6 Messages anzeigen (nicht alle — sonst zu viel)
      const recent = lines.slice(-6);
      recent.forEach(line => {
        const isCoach = line.startsWith('[Coach]');
        const text = line.replace(/^\[(Coach|User)\]:\s*/, '');

        const msgEl = document.createElement('div');
        msgEl.className = isCoach ? 'gl-bubble-ai-msg gl-handoff-msg' : 'gl-bubble-user-msg gl-handoff-msg';
        msgEl.style.cssText = `
          padding:8px 12px; border-radius:12px; font-size:13px; max-width:85%;
          margin:4px 0; opacity:0.7; line-height:1.5;
          ${isCoach
            ? 'background:var(--surface, #1a1a2e);color:var(--text);align-self:flex-start;'
            : 'background:var(--accent, #6366f1);color:white;align-self:flex-end;margin-left:auto;'}
        `;
        msgEl.textContent = text.length > 200 ? text.substring(0, 200) + '...' : text;
        chatArea.appendChild(msgEl);
      });

      // Scroll nach unten
      chatArea.scrollTop = chatArea.scrollHeight;

    } catch (e) {
      // Silent — Handoff ist optional
      console.warn('[Handoff] Load error:', e);
    }
  }

  /**
   * Beim Oeffnen der Bubble triggern.
   */
  function init() {
    // Beobachte Bubble-Oeffnung
    const observer = new MutationObserver(() => {
      const expanded = document.querySelector('.gl-bubble-expanded, .gl-bubble-chat');
      if (expanded && !handoffLoaded) {
        setTimeout(loadPreviousChat, 300);
      }
    });
    observer.observe(document.body, { childList: true, subtree: true });

    // Auch bei direktem Bubble-State-Change
    document.addEventListener('gl-bubble-opened', () => {
      if (!handoffLoaded) setTimeout(loadPreviousChat, 300);
    });
  }

  /**
   * Reset (wenn User Chat loescht).
   */
  function reset() {
    handoffLoaded = false;
    document.querySelectorAll('.gl-handoff-msg').forEach(el => el.remove());
    const sep = document.querySelector('.gl-bubble-messages div[style*="Vorheriges"]');
    if (sep) sep.remove();
  }

  init();

  window.GlBubbleHandoff = { loadPreviousChat, reset };
  console.log('[Handoff] Conversation Handoff geladen');
})();
