/**
 * glulando.de — Agent Quick-Action Chips v1.0
 * Rendert kontextbasierte Follow-Up Buttons nach jeder Bubble-Antwort.
 * Chip-Typen: navigate, followup, habit, external
 */
(function() {
  'use strict';

  const CHIP_CONTAINER_CLASS = 'gl-agent-chips';

  /**
   * Chips aus KI-Antwort extrahieren.
   * Format: ##ACTIONS##[{...}]##ACTIONS##
   */
  function extractActions(text) {
    const match = text.match(/##ACTIONS##(\[.*?\])##ACTIONS##/s);
    if (!match) return { clean: text, actions: [] };
    try {
      const actions = JSON.parse(match[1]);
      const clean = text.replace(/##ACTIONS##.*?##ACTIONS##/s, '').trim();
      return { clean, actions: actions.slice(0, 3) };
    } catch (e) {
      return { clean: text, actions: [] };
    }
  }

  /**
   * Chips rendern unter einer Bubble-Nachricht.
   */
  function renderChips(container, actions) {
    if (!actions.length || !container) return;

    // Bestehende Chips entfernen
    const old = container.querySelector('.' + CHIP_CONTAINER_CLASS);
    if (old) old.remove();

    const wrap = document.createElement('div');
    wrap.className = CHIP_CONTAINER_CLASS;
    wrap.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;';

    actions.forEach((a, i) => {
      const chip = document.createElement('button');
      chip.className = 'gl-chip';
      chip.textContent = (a.label || '').substring(0, 25);
      chip.style.cssText = [
        'padding:6px 14px', 'border-radius:20px', 'border:1px solid var(--accent, #6366f1)',
        'background:rgba(99,102,241,0.08)', 'color:var(--accent, #6366f1)',
        'font-size:13px', 'font-weight:500', 'cursor:pointer',
        'opacity:0', 'transform:translateY(6px)',
        'transition:all 0.2s ease', 'white-space:nowrap'
      ].join(';');

      // Fade-in Delay
      setTimeout(() => {
        chip.style.opacity = '1';
        chip.style.transform = 'translateY(0)';
      }, 100 + i * 80);

      chip.addEventListener('click', () => handleChipClick(a));
      chip.addEventListener('mouseenter', () => {
        chip.style.background = 'rgba(99,102,241,0.18)';
      });
      chip.addEventListener('mouseleave', () => {
        chip.style.background = 'rgba(99,102,241,0.08)';
      });

      wrap.appendChild(chip);
    });

    container.appendChild(wrap);
  }

  /**
   * Chip-Klick Handler.
   */
  function handleChipClick(action) {
    switch (action.action) {
      case 'navigate':
        if (action.target && typeof Router !== 'undefined') {
          Router.navigate(action.target);
        }
        break;

      case 'followup':
        if (action.prompt) {
          // Nachricht an Bubble senden
          const input = document.querySelector('.gl-bubble-input input, .gl-bubble-textarea');
          if (input) {
            input.value = action.prompt;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            // Submit triggern
            const form = input.closest('form');
            const btn = input.parentElement?.querySelector('button[type="submit"], .gl-bubble-send');
            if (btn) btn.click();
            else if (form) form.dispatchEvent(new Event('submit', { bubbles: true }));
          }
        }
        break;

      case 'habit':
        if (typeof Router !== 'undefined') {
          Router.navigate('/member/habits');
        }
        break;

      case 'external':
        if (action.target) {
          window.open(action.target, '_blank', 'noopener');
        }
        break;
    }
  }

  // Global verfuegbar machen
  window.GlAgentChips = { extractActions, renderChips };

  console.log('[Chips] Agent Quick-Action Chips geladen');
})();
