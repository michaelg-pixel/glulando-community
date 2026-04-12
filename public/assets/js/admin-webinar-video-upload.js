/**
 * admin-webinar-video-upload.js v1.0
 * Patcht den Webinar-Editor: Video-Upload-Button neben dem URL-Feld
 * Upload geht direkt zu Bunny.net → URL wird ins we-video Feld eingetragen
 */
(function () {
  'use strict';

  const POLL_MS = 400;
  let _injected = false;

  // Warte bis das we-video Feld im DOM erscheint
  const _iv = setInterval(() => {
    const videoInput = document.getElementById('we-video');
    if (!videoInput || _injected) return;

    const parent = videoInput.parentNode;
    if (!parent) return;

    _injected = true;
    clearInterval(_iv);
    _inject(videoInput, parent);
  }, POLL_MS);

  // Re-inject bei Step-Wechsel im Editor (renderStep ersetzt DOM)
  document.addEventListener('click', (e) => {
    if (!e.target.closest('#we-next') && !e.target.closest('#we-back')) return;
    _injected = false;
    setTimeout(() => {
      const videoInput = document.getElementById('we-video');
      if (videoInput && !_injected) {
        _injected = true;
        _inject(videoInput, videoInput.parentNode);
      }
    }, 150);
  });

  function _inject(videoInput, parent) {
    if (parent.querySelector('#we-video-upload-btn')) return;

    // Wrapper um Input + Button
    const row = document.createElement('div');
    row.style.cssText = 'display:flex;gap:8px;align-items:stretch;';

    // Input in Wrapper verschieben
    videoInput.parentNode.insertBefore(row, videoInput);
    row.appendChild(videoInput);
    videoInput.style.flex = '1';

    // Upload-Button
    const btn = document.createElement('button');
    btn.id = 'we-video-upload-btn';
    btn.type = 'button';
    btn.className = 'btn btn-secondary';
    btn.style.cssText = 'white-space:nowrap;flex-shrink:0;padding:0 14px;';
    btn.innerHTML = '\u2B06 Video hochladen';
    row.appendChild(btn);

    // Verstecktes File-Input
    const fileInput = document.createElement('input');
    fileInput.type = 'file';
    fileInput.accept = 'video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov';
    fileInput.style.display = 'none';
    fileInput.id = 'we-video-file-input';
    document.body.appendChild(fileInput);

    btn.addEventListener('click', () => fileInput.click());

    fileInput.addEventListener('change', () => {
      const file = fileInput.files && fileInput.files[0];
      fileInput.value = '';
      if (!file) return;
      _upload(file, videoInput, btn);
    });
  }

  async function _upload(file, videoInput, btn) {
    const MAX_MB = 500;
    if (file.size > MAX_MB * 1024 * 1024) {
      Toast.error('Max ' + MAX_MB + ' MB erlaubt.');
      return;
    }

    const ext = file.name.split('.').pop().toLowerCase();
    if (!['mp4', 'webm', 'mov'].includes(ext)) {
      Toast.error('Nur MP4, WEBM oder MOV erlaubt.');
      return;
    }

    // UI: Ladestate
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-sm"></span> Upload...';

    const bar = _createProgressBar(btn.closest('div') || btn.parentNode);

    const fd = new FormData();
    fd.append('file', file);

    try {
      const token = localStorage.getItem('gl_token');
      const xhr = new XMLHttpRequest();

      xhr.upload.addEventListener('progress', (e) => {
        if (e.lengthComputable) {
          const pct = Math.round((e.loaded / e.total) * 100);
          bar.fill.style.width = pct + '%';
          bar.label.textContent = pct + '%';
        }
      });

      const result = await new Promise((resolve, reject) => {
        xhr.open('POST', '/api/v1/admin/upload/bunny-video');
        xhr.setRequestHeader('Authorization', 'Bearer ' + token);
        xhr.onload = () => {
          try { resolve(JSON.parse(xhr.responseText)); }
          catch (_) { reject(new Error('Antwort konnte nicht gelesen werden.')); }
        };
        xhr.onerror = () => reject(new Error('Netzwerkfehler beim Upload.'));
        xhr.send(fd);
      });

      if (!result.success && !result.data?.embed_url) {
        throw new Error(result.message || 'Upload fehlgeschlagen.');
      }

      const embedUrl = result.data?.embed_url || result.embed_url;
      if (!embedUrl) throw new Error('Keine Bunny-URL erhalten.');

      // URL ins Feld eintragen
      videoInput.value = embedUrl;
      videoInput.dispatchEvent(new Event('input', { bubbles: true }));

      bar.wrap.remove();
      Toast.success('\u2705 Video hochgeladen! URL eingetragen.');
    } catch (err) {
      bar.wrap.remove();
      Toast.error(err.message || 'Upload-Fehler');
    } finally {
      btn.disabled = false;
      btn.innerHTML = '\u2B06 Video hochladen';
    }
  }

  function _createProgressBar(container) {
    const wrap = document.createElement('div');
    wrap.style.cssText = 'margin-top:8px;';
    wrap.innerHTML = `
      <div style="background:var(--bg-input);border-radius:6px;height:8px;overflow:hidden;position:relative;">
        <div id="we-vup-fill" style="height:100%;background:var(--primary);width:0%;border-radius:6px;transition:width 0.2s;"></div>
      </div>
      <div id="we-vup-label" style="font-size:11px;color:var(--text-secondary);margin-top:4px;text-align:right;">0%</div>`;

    if (container) container.appendChild(wrap);
    return {
      wrap,
      fill: wrap.querySelector('#we-vup-fill'),
      label: wrap.querySelector('#we-vup-label'),
    };
  }

  console.log('[WebinarVideoUpload] v1.0 geladen');
})();
