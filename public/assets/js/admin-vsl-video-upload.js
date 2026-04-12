/**
 * admin-vsl-video-upload.js v1.0
 * Patcht den VSL-Editor: Video-Upload-Button neben dem URL-Feld (ve-video)
 * Upload geht direkt zu Bunny.net → Embed-URL wird ins ve-video Feld eingetragen
 */
(function () {
  'use strict';

  const POLL_MS = 300;
  let _injected = false;
  let _timer = null;

  // Warte bis das ve-video Feld im DOM erscheint (VSL-Editor oeffnet modal)
  function _startPolling() {
    if (_timer) return;
    _timer = setInterval(() => {
      const videoInput = document.getElementById('ve-video');
      if (!videoInput) { _injected = false; return; }
      if (_injected) return;
      _injected = true;
      _inject(videoInput);
    }, POLL_MS);
  }

  // Starte Polling sofort und bei jedem Klick (Modal koennte sich neu oeffnen)
  _startPolling();
  document.addEventListener('click', () => {
    setTimeout(() => {
      if (!document.getElementById('ve-video')) _injected = false;
    }, 200);
  });

  function _inject(videoInput) {
    if (videoInput.dataset.bunnyInjected) return;
    videoInput.dataset.bunnyInjected = '1';

    const parent = videoInput.parentNode;
    if (!parent) return;

    // Wrapper: Input + Upload-Button nebeneinander
    const row = document.createElement('div');
    row.style.cssText = 'display:flex;gap:8px;align-items:stretch;';
    parent.insertBefore(row, videoInput);
    row.appendChild(videoInput);
    videoInput.style.flex = '1';
    videoInput.style.minWidth = '0';

    // Upload-Button
    const btn = document.createElement('button');
    btn.id = 've-video-upload-btn';
    btn.type = 'button';
    btn.className = 'btn btn-secondary';
    btn.style.cssText = 'white-space:nowrap;flex-shrink:0;padding:0 14px;font-size:13px;';
    btn.innerHTML = '&#x2B06; Video';
    row.appendChild(btn);

    // Verstecktes File-Input
    const fileInput = document.createElement('input');
    fileInput.type = 'file';
    fileInput.accept = 'video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov';
    fileInput.style.display = 'none';
    fileInput.id = 've-video-file-input';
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
    if (file.size > 500 * 1024 * 1024) {
      if (window.Toast) Toast.error('Max 500 MB erlaubt.');
      return;
    }
    const ext = file.name.split('.').pop().toLowerCase();
    if (!['mp4', 'webm', 'mov'].includes(ext)) {
      if (window.Toast) Toast.error('Nur MP4, WEBM oder MOV erlaubt.');
      return;
    }

    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-sm"></span>';

    const progress = _createProgressBar(btn.closest('div') || btn.parentNode);
    const fd = new FormData();
    fd.append('file', file);

    try {
      const token = localStorage.getItem('gl_token');
      const xhr = new XMLHttpRequest();

      xhr.upload.addEventListener('progress', (e) => {
        if (!e.lengthComputable) return;
        const pct = Math.round((e.loaded / e.total) * 100);
        progress.fill.style.width = pct + '%';
        progress.label.textContent = pct + '%';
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

      // URL eintragen + Live-Preview im Editor triggern
      videoInput.value = embedUrl;
      videoInput.dispatchEvent(new Event('input', { bubbles: true }));

      progress.wrap.remove();
      if (window.Toast) Toast.success('\u2705 Video hochgeladen!');
    } catch (err) {
      progress.wrap.remove();
      if (window.Toast) Toast.error(err.message || 'Upload-Fehler');
    } finally {
      btn.disabled = false;
      btn.innerHTML = '&#x2B06; Video';
    }
  }

  function _createProgressBar(container) {
    const wrap = document.createElement('div');
    wrap.style.cssText = 'margin-top:6px;';
    wrap.innerHTML = `
      <div style="background:var(--bg-input,#f3f4f6);border-radius:6px;height:6px;overflow:hidden;">
        <div id="ve-vup-fill" style="height:100%;background:var(--primary,#6366f1);width:0%;border-radius:6px;transition:width .2s;"></div>
      </div>
      <div id="ve-vup-label" style="font-size:11px;color:var(--text-secondary,#6b7280);margin-top:3px;text-align:right;">0%</div>`;
    if (container) container.appendChild(wrap);
    return {
      wrap,
      fill: wrap.querySelector('#ve-vup-fill'),
      label: wrap.querySelector('#ve-vup-label'),
    };
  }

})();
