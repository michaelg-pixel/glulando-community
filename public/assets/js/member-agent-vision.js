/**
 * glulando.de — Agent Vision (Bild-Upload in Bubble) v1.1
 * FIX v1.1: Richtige Route + Base64-JSON statt FormData
 * Ermoeglicht Members, Bilder/Screenshots an die Bubble zu senden.
 * Kamera-Icon im Input, Drag & Drop, Preview + Upload.
 */
(function() {
  'use strict';

  const MAX_SIZE = 5 * 1024 * 1024; // 5MB
  const ALLOWED = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

  /**
   * Vision-Button in Bubble-Input einfuegen.
   */
  function injectButton(inputBar) {
    if (!inputBar || inputBar.querySelector('.gl-vision-btn')) return;

    const btn = document.createElement('button');
    btn.className = 'gl-vision-btn';
    btn.type = 'button';
    btn.innerHTML = typeof icon === 'function' ? icon('camera', 18) : '&#128247;';
    btn.title = 'Bild senden';
    btn.style.cssText = [
      'background:none', 'border:none', 'cursor:pointer', 'padding:4px',
      'color:var(--text-muted, #888)', 'font-size:18px', 'flex-shrink:0',
      'transition:color 0.2s'
    ].join(';');

    btn.addEventListener('click', () => openFilePicker());
    btn.addEventListener('mouseenter', () => btn.style.color = 'var(--accent, #6366f1)');
    btn.addEventListener('mouseleave', () => btn.style.color = 'var(--text-muted, #888)');

    // Vor dem Send-Button einfuegen
    const sendBtn = inputBar.querySelector('.gl-bubble-send, button[type="submit"]');
    if (sendBtn) inputBar.insertBefore(btn, sendBtn);
    else inputBar.appendChild(btn);
  }

  /**
   * File Picker oeffnen.
   */
  function openFilePicker() {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/jpeg,image/png,image/webp,image/gif';
    input.capture = 'environment';

    input.addEventListener('change', () => {
      if (input.files?.[0]) processFile(input.files[0]);
    });
    input.click();
  }

  /**
   * Datei validieren + Preview zeigen + Senden.
   */
  function processFile(file) {
    if (!ALLOWED.includes(file.type)) {
      if (typeof Toast !== 'undefined') Toast.error('Nur JPG, PNG, WebP oder GIF erlaubt.');
      return;
    }
    if (file.size > MAX_SIZE) {
      if (typeof Toast !== 'undefined') Toast.error('Datei zu gross (max 5MB).');
      return;
    }
    showPreviewAndUpload(file);
  }

  /**
   * Bild-Preview im Chat + als Base64 senden.
   */
  function showPreviewAndUpload(file) {
    const reader = new FileReader();
    reader.onload = () => {
      const dataUrl = reader.result; // data:image/jpeg;base64,xxxxx

      // Preview im Chat zeigen
      const chatArea = document.querySelector('.gl-bubble-messages, .gl-chat-messages');
      if (chatArea) {
        const preview = document.createElement('div');
        preview.className = 'gl-vision-preview';
        preview.style.cssText = 'display:flex;gap:10px;align-items:flex-end;justify-content:flex-end;padding:8px 16px;';
        const img = document.createElement('img');
        img.src = dataUrl;
        img.style.cssText = 'max-width:180px;max-height:140px;border-radius:12px;object-fit:cover;border:1px solid var(--border, #333);';
        preview.appendChild(img);
        chatArea.appendChild(preview);
        chatArea.scrollTop = chatArea.scrollHeight;
      }

      // Base64 extrahieren (ohne data:...;base64, Prefix)
      const base64 = dataUrl.split(',')[1];
      uploadAndAnalyze(base64, file.type);
    };
    reader.readAsDataURL(file);
  }

  /**
   * Bild als Base64-JSON an richtigen Endpoint senden.
   */
  async function uploadAndAnalyze(base64, mediaType) {
    const inputField = document.querySelector('.gl-bubble-input input, .gl-bubble-textarea');
    const userMsg = inputField?.value?.trim() || '';
    if (inputField) inputField.value = '';

    try {
      if (window.GlBubble?.setState) window.GlBubble.setState('thinking');

      const resp = await fetch('/api/v1/bubble/message-with-image', {
        method: 'POST',
        headers: {
          'Authorization': 'Bearer ' + (localStorage.getItem('token') || ''),
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          message: userMsg || 'Analysiere dieses Bild.',
          image_base64: base64,
          media_type: mediaType
        })
      });

      const data = await resp.json();

      if (data.success && data.data?.message) {
        if (window.GlBubble?.addMessage) {
          window.GlBubble.addMessage(data.data.message, 'ai');
        }
        // Chips extrahieren
        if (window.GlAgentChips) {
          const { actions } = window.GlAgentChips.extractActions(data.data.message);
          if (actions.length) {
            const lastMsg = document.querySelector('.gl-bubble-messages > :last-child');
            window.GlAgentChips.renderChips(lastMsg, actions);
          }
        }
      } else {
        if (typeof Toast !== 'undefined') Toast.error(data.message || 'Bildanalyse fehlgeschlagen.');
      }
    } catch (e) {
      console.error('[Vision] Upload error:', e);
      if (typeof Toast !== 'undefined') Toast.error('Verbindungsfehler bei Bildanalyse.');
    } finally {
      if (window.GlBubble?.setState) window.GlBubble.setState('idle');
    }
  }

  /**
   * Drag & Drop auf Bubble-Container.
   */
  function setupDragDrop(container) {
    if (!container) return;
    container.addEventListener('dragover', (e) => {
      e.preventDefault();
      container.style.outline = '2px dashed var(--accent, #6366f1)';
    });
    container.addEventListener('dragleave', () => {
      container.style.outline = 'none';
    });
    container.addEventListener('drop', (e) => {
      e.preventDefault();
      container.style.outline = 'none';
      const file = e.dataTransfer?.files?.[0];
      if (file && ALLOWED.includes(file.type)) processFile(file);
    });
  }

  // Init: Button und DnD einfuegen sobald Bubble sichtbar
  const observer = new MutationObserver(() => {
    const inputBar = document.querySelector('.gl-bubble-input-bar, .gl-bubble-input');
    if (inputBar) injectButton(inputBar);
    const bubbleChat = document.querySelector('.gl-bubble-chat, .gl-bubble-expanded');
    if (bubbleChat) setupDragDrop(bubbleChat);
  });
  observer.observe(document.body, { childList: true, subtree: true });

  window.GlAgentVision = { openFilePicker, processFile };
  console.log('[Vision] Agent Bild-Upload v1.1 geladen');
})();
