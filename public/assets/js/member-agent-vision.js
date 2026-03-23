/**
 * glulando.de — Agent Vision (Bild-Upload in Bubble) v1.2
 * FIX v1.2: Client-Side Resize (max 1200px, JPEG 0.75) gegen 502 Payload-Limit
 * FIX v1.1: Richtige Route + Base64-JSON statt FormData
 */
(function() {
  'use strict';

  const MAX_SIZE = 5 * 1024 * 1024;
  const ALLOWED = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
  const RESIZE_MAX = 1200; // Max Breite/Hoehe
  const JPEG_QUALITY = 0.75;

  function injectButton(inputBar) {
    if (!inputBar || inputBar.querySelector('.gl-vision-btn')) return;
    var btn = document.createElement('button');
    btn.className = 'gl-vision-btn';
    btn.type = 'button';
    btn.innerHTML = typeof icon === 'function' ? icon('camera', 18) : '&#128247;';
    btn.title = 'Bild senden';
    btn.style.cssText = 'background:none;border:none;cursor:pointer;padding:4px;' +
      'color:var(--text-muted, #888);font-size:18px;flex-shrink:0;transition:color 0.2s;';
    btn.addEventListener('click', function() { openFilePicker(); });
    btn.addEventListener('mouseenter', function() { btn.style.color = 'var(--accent, #6366f1)'; });
    btn.addEventListener('mouseleave', function() { btn.style.color = 'var(--text-muted, #888)'; });
    var sendBtn = inputBar.querySelector('.gl-bubble-send, button[type="submit"]');
    if (sendBtn) inputBar.insertBefore(btn, sendBtn);
    else inputBar.appendChild(btn);
  }

  function openFilePicker() {
    var input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/jpeg,image/png,image/webp,image/gif';
    input.capture = 'environment';
    input.addEventListener('change', function() {
      if (input.files && input.files[0]) processFile(input.files[0]);
    });
    input.click();
  }

  function processFile(file) {
    if (!ALLOWED.includes(file.type)) {
      if (typeof Toast !== 'undefined') Toast.error('Nur JPG, PNG, WebP oder GIF erlaubt.');
      return;
    }
    if (file.size > MAX_SIZE) {
      if (typeof Toast !== 'undefined') Toast.error('Datei zu gross (max 5MB).');
      return;
    }
    resizeAndUpload(file);
  }

  /**
   * Bild auf max 1200px resizen + als JPEG komprimieren.
   * Verhindert 502 durch zu grosse Payloads.
   */
  function resizeAndUpload(file) {
    var reader = new FileReader();
    reader.onload = function() {
      var img = new Image();
      img.onload = function() {
        var w = img.width, h = img.height;
        if (w > RESIZE_MAX || h > RESIZE_MAX) {
          if (w > h) { h = Math.round(h * RESIZE_MAX / w); w = RESIZE_MAX; }
          else { w = Math.round(w * RESIZE_MAX / h); h = RESIZE_MAX; }
        }
        var canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        var ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0, w, h);

        var dataUrl = canvas.toDataURL('image/jpeg', JPEG_QUALITY);
        var base64 = dataUrl.split(',')[1];

        // Preview im Chat
        showPreview(dataUrl);
        // Upload
        uploadAndAnalyze(base64, 'image/jpeg');
      };
      img.onerror = function() {
        if (typeof Toast !== 'undefined') Toast.error('Bild konnte nicht geladen werden.');
      };
      img.src = reader.result;
    };
    reader.readAsDataURL(file);
  }

  function showPreview(dataUrl) {
    var chatArea = document.querySelector('.gl-bubble-messages, .gl-chat-messages');
    if (!chatArea) return;
    var preview = document.createElement('div');
    preview.className = 'gl-vision-preview';
    preview.style.cssText = 'display:flex;gap:10px;align-items:flex-end;justify-content:flex-end;padding:8px 16px;';
    var img = document.createElement('img');
    img.src = dataUrl;
    img.style.cssText = 'max-width:180px;max-height:140px;border-radius:12px;object-fit:cover;border:1px solid var(--border, #333);';
    preview.appendChild(img);
    chatArea.appendChild(preview);
    chatArea.scrollTop = chatArea.scrollHeight;
  }

  async function uploadAndAnalyze(base64, mediaType) {
    var inputField = document.querySelector('.gl-bubble-input input, .gl-bubble-textarea');
    var userMsg = inputField ? inputField.value.trim() : '';
    if (inputField) inputField.value = '';

    try {
      if (window.GlBubble && window.GlBubble.setState) window.GlBubble.setState('thinking');

      var resp = await fetch('/api/v1/bubble/message-with-image', {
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

      var data = await resp.json();

      if (!resp.ok) {
        var errMsg = (data && data.message) ? data.message : 'Fehler ' + resp.status;
        if (typeof Toast !== 'undefined') Toast.error(errMsg);
        return;
      }

      if (data.success && data.data && data.data.message) {
        if (window.GlBubble && window.GlBubble.addMessage) {
          window.GlBubble.addMessage(data.data.message, 'ai');
        }
        if (window.GlAgentChips) {
          var result = window.GlAgentChips.extractActions(data.data.message);
          if (result.actions && result.actions.length) {
            var lastMsg = document.querySelector('.gl-bubble-messages > :last-child');
            window.GlAgentChips.renderChips(lastMsg, result.actions);
          }
        }
      } else {
        var msg2 = (data && data.message) ? data.message : 'Bildanalyse fehlgeschlagen.';
        if (typeof Toast !== 'undefined') Toast.error(msg2);
      }
    } catch (e) {
      console.error('[Vision] Upload error:', e);
      if (typeof Toast !== 'undefined') Toast.error('Verbindungsfehler bei Bildanalyse.');
    } finally {
      if (window.GlBubble && window.GlBubble.setState) window.GlBubble.setState('idle');
    }
  }

  function setupDragDrop(container) {
    if (!container || container._visionDnd) return;
    container._visionDnd = true;
    container.addEventListener('dragover', function(e) {
      e.preventDefault();
      container.style.outline = '2px dashed var(--accent, #6366f1)';
    });
    container.addEventListener('dragleave', function() {
      container.style.outline = 'none';
    });
    container.addEventListener('drop', function(e) {
      e.preventDefault();
      container.style.outline = 'none';
      var file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
      if (file && ALLOWED.includes(file.type)) processFile(file);
    });
  }

  var observer = new MutationObserver(function() {
    var inputBar = document.querySelector('.gl-bubble-input-bar, .gl-bubble-input');
    if (inputBar) injectButton(inputBar);
    var bubbleChat = document.querySelector('.gl-bubble-chat, .gl-bubble-expanded');
    if (bubbleChat) setupDragDrop(bubbleChat);
  });
  observer.observe(document.body, { childList: true, subtree: true });

  window.GlAgentVision = { openFilePicker: openFilePicker, processFile: processFile };
  console.log('[Vision] Agent Bild-Upload v1.2 geladen');
})();
