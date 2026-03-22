/**
 * glulando.de — Admin Bubble Preview v1.0
 * Testmodus: Admin kann KI-Bubble aus Member-Perspektive testen.
 * Kein Credit-Verbrauch. 20 Nachrichten/Tag Limit. Auto-Cleanup nach 24h.
 */
(function() {
  'use strict';

  if (typeof Router === 'undefined') return;

  let previewSession = null;
  let messageCount = 0;
  const MAX_MESSAGES = 20;

  // Button in Bubble-Settings einfuegen
  function injectPreviewButton() {
    const settingsPage = document.querySelector('.gl-bubble-settings, [data-page="bubble-settings"]');
    if (!settingsPage || settingsPage.querySelector('.gl-preview-btn')) return;

    const btn = document.createElement('button');
    btn.className = 'gl-preview-btn gl-btn gl-btn-outline';
    btn.innerHTML = '🔍 Als Member testen';
    btn.style.cssText = 'margin:16px 0;padding:10px 20px;border-radius:10px;font-size:14px;width:100%;cursor:pointer';

    btn.addEventListener('click', startPreview);

    const target = settingsPage.querySelector('.gl-card:first-child, .gl-settings-section:first-child');
    if (target) target.after(btn);
    else settingsPage.prepend(btn);
  }

  /**
   * Preview-Modus starten.
   */
  async function startPreview() {
    try {
      const resp = await API.post('/api/v1/admin/bubble/preview-session');
      if (resp?.data?.session_id) {
        previewSession = resp.data.session_id;
        messageCount = 0;
        showPreviewUI();
      }
    } catch (e) {
      if (typeof Toast !== 'undefined') Toast.error('Preview konnte nicht gestartet werden.');
    }
  }

  /**
   * Preview-UI anzeigen.
   */
  function showPreviewUI() {
    // Banner oben
    const banner = document.createElement('div');
    banner.className = 'gl-preview-banner';
    banner.style.cssText = [
      'position:fixed', 'top:0', 'left:0', 'right:0', 'z-index:99999',
      'background:linear-gradient(90deg, #6366f1, #8b5cf6)', 'color:white',
      'text-align:center', 'padding:8px 16px', 'font-size:13px', 'font-weight:500',
      'display:flex', 'align-items:center', 'justify-content:center', 'gap:12px'
    ].join(';');
    banner.innerHTML = `
      <span>🔍 VORSCHAU-MODUS — Credits werden nicht berechnet</span>
      <span class="gl-preview-counter" style="background:rgba(255,255,255,0.2);padding:2px 8px;border-radius:8px;font-size:11px">${messageCount}/${MAX_MESSAGES}</span>
      <button class="gl-preview-close" style="background:rgba(255,255,255,0.15);border:none;color:white;padding:4px 12px;border-radius:6px;cursor:pointer;font-size:12px">Beenden</button>
    `;
    document.body.appendChild(banner);

    banner.querySelector('.gl-preview-close').addEventListener('click', endPreview);

    // Body Padding fuer Banner
    document.body.style.paddingTop = '40px';

    // Bubble in Test-Mode setzen
    if (window.GlBubble) {
      window.GlBubble._testMode = true;
      window.GlBubble._testSessionId = previewSession;
    }

    if (typeof Toast !== 'undefined') Toast.info('Preview gestartet. Teste deine Bubble!');
  }

  /**
   * Preview beenden.
   */
  async function endPreview() {
    previewSession = null;
    messageCount = 0;

    // Banner entfernen
    document.querySelector('.gl-preview-banner')?.remove();
    document.body.style.paddingTop = '';

    // Bubble zuruecksetzen
    if (window.GlBubble) {
      window.GlBubble._testMode = false;
      window.GlBubble._testSessionId = null;
    }

    // Test-Daten loeschen
    try {
      await API.delete('/api/v1/admin/bubble/preview-data');
    } catch (e) { /* ignore */ }

    if (typeof Toast !== 'undefined') Toast.info('Preview beendet.');
  }

  /**
   * Message-Counter updaten (wird von Bubble-Chat aufgerufen).
   */
  function incrementPreviewCount() {
    if (!previewSession) return true; // Kein Preview aktiv = alles ok

    messageCount++;
    const counter = document.querySelector('.gl-preview-counter');
    if (counter) counter.textContent = `${messageCount}/${MAX_MESSAGES}`;

    if (messageCount >= MAX_MESSAGES) {
      if (typeof Toast !== 'undefined') Toast.warning('Limit erreicht: 20 Test-Nachrichten pro Tag.');
      endPreview();
      return false; // Blockiert weitere Messages
    }
    return true;
  }

  // Observer fuer Settings-Seite
  const observer = new MutationObserver(() => injectPreviewButton());
  observer.observe(document.body, { childList: true, subtree: true });

  window.GlBubblePreview = {
    isActive: () => !!previewSession,
    incrementCount: incrementPreviewCount,
    start: startPreview,
    end: endPreview,
  };

  console.log('[Preview] Admin Bubble Preview geladen');
})();
