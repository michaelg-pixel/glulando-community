/**
 * admin-course-transcribe-patch.js v1.0
 * "Transkribieren" Button pro Lektion im Kurs-Editor
 * Unterstützt Bunny.net Embed-URLs automatisch via HLS/ffmpeg
 */
(function () {
  'use strict';
  if (typeof Router === 'undefined') return;

  const TOKEN = () => localStorage.getItem('gl_token');

  // ─── Observer: warte auf Kurs-Editor DOM ─────────────────────────────────
  let _injected = false;
  const _obs = new MutationObserver(() => {
    if (document.getElementById('ce2-mod-list') && !_injected) {
      _injected = true;
      setTimeout(injectButtons, 300);
    }
  });
  _obs.observe(document.body, { childList: true, subtree: true });

  // Re-inject nach Tab-Wechsel
  setInterval(() => {
    const list = document.getElementById('ce2-mod-list');
    if (list && !list.dataset.transcribePatched) injectButtons();
  }, 1000);

  // ─── Buttons in alle Lektionen injizieren ─────────────────────────────────
  function injectButtons() {
    const list = document.getElementById('ce2-mod-list');
    if (!list) return;
    list.dataset.transcribePatched = '1';

    list.querySelectorAll('[data-field="les-url"]').forEach(inp => {
      if (inp.parentNode.querySelector('.les-transcribe-btn')) return;

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-secondary btn-sm les-transcribe-btn';
      btn.style.cssText = 'padding:5px 8px;font-size:11px;white-space:nowrap;flex-shrink:0;';
      btn.title = 'Untertitel + KI-Transkript erstellen (Whisper)';
      btn.innerHTML = '📝 Transkribieren';

      btn.addEventListener('click', () => runTranscribe(inp, btn));
      inp.insertAdjacentElement('afterend', btn);
    });
  }

  // ─── Transkription starten ────────────────────────────────────────────────
  async function runTranscribe(urlInput, btn) {
    const videoUrl = urlInput.value?.trim();
    if (!videoUrl) {
      showToast('Bitte zuerst eine Video-URL eingeben.', 'error');
      return;
    }

    // video_id aus Editor-State lesen (course_videos.id)
    const mi = parseInt(urlInput.dataset.mi ?? -1);
    const li = parseInt(urlInput.dataset.li ?? -1);
    const state = window._ce2State;
    const lesson = (mi >= 0 && li >= 0 && state)
      ? state.modules[mi]?.lessons[li]
      : null;
    const videoId = lesson?.id ?? 0;

    // Bunny-URL erkennen und Hinweis zeigen
    const isBunny = /mediadelivery\.net/.test(videoUrl);
    btn.disabled = true;
    btn.innerHTML = isBunny ? '🔄 HLS-Extraktion...' : '🔄 Extrahiere Audio...';

    // Progress-Overlay
    const overlay = createProgressOverlay(lesson?.title || 'Video', isBunny);
    document.body.appendChild(overlay);

    try {
      const body = { video_url: videoUrl };
      if (videoId > 0) body.video_id = videoId;

      const res = await fetch('/api/v1/admin/courses/transcribe', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': 'Bearer ' + TOKEN()
        },
        body: JSON.stringify(body)
      }).then(r => r.json());

      overlay.remove();

      if (res.success) {
        const chars = res.data?.length || 0;
        showToast(`✅ Transkript erstellt! ${chars} Zeichen, Untertitel gespeichert.`, 'success');
        btn.innerHTML = '✅ Transkribiert';
        btn.style.color = 'var(--success)';

        // Lesson-State aktualisieren
        if (lesson && res.data?.transcript) {
          lesson.transcript = res.data.transcript;
          // Transcript-Badge aktualisieren
          const row = urlInput.closest('[data-field-row]') || urlInput.closest('.les-row');
          if (row && !row.querySelector('.transcribed-badge')) {
            const badge = document.createElement('span');
            badge.className = 'transcribed-badge';
            badge.style.cssText = 'font-size:10px;background:rgba(16,185,129,.15);color:#059669;padding:2px 6px;border-radius:4px;';
            badge.textContent = '📝';
            badge.title = 'Transkript vorhanden';
            row.appendChild(badge);
          }
        }
      } else {
        showToast('❌ ' + (res.message || 'Transkription fehlgeschlagen'), 'error');
        btn.innerHTML = '📝 Erneut versuchen';
        btn.disabled = false;
      }
    } catch (err) {
      overlay.remove();
      showToast('Netzwerkfehler: ' + err.message, 'error');
      btn.innerHTML = '📝 Transkribieren';
      btn.disabled = false;
    }
  }

  // ─── Progress-Overlay ─────────────────────────────────────────────────────
  function createProgressOverlay(title, isBunny) {
    const ov = document.createElement('div');
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;z-index:9999;';
    ov.innerHTML = `
      <div style="background:var(--bg);border-radius:16px;padding:28px 32px;max-width:400px;width:90%;text-align:center;box-shadow:0 8px 40px rgba(0,0,0,.3);">
        <div style="font-size:36px;margin-bottom:12px;">🎙️</div>
        <div style="font-weight:600;font-size:15px;color:var(--text);margin-bottom:8px;">Transkription läuft...</div>
        <div style="font-size:13px;color:var(--text-secondary);margin-bottom:20px;">${escHtml(title)}</div>
        <div style="background:var(--bg-input);border-radius:8px;height:6px;overflow:hidden;margin-bottom:12px;">
          <div style="height:100%;background:linear-gradient(90deg,#3b82f6,#10b981);border-radius:8px;width:100%;animation:tr-progress 2s ease-in-out infinite alternate;"></div>
        </div>
        ${isBunny ? `<div style="font-size:11px;color:var(--text-secondary);">🐰 Bunny.net → HLS → ffmpeg → Whisper</div>` : '<div style="font-size:11px;color:var(--text-secondary);">yt-dlp → Whisper API</div>'}
        <div style="font-size:11px;color:var(--text-secondary);margin-top:6px;">Kann 1–3 Minuten dauern</div>
      </div>
      <style>@keyframes tr-progress{from{opacity:.4}to{opacity:1}}</style>`;
    return ov;
  }

  function escHtml(s) { return (s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

  function showToast(msg, type = 'info') {
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    t.textContent = msg;
    let c = document.querySelector('.toast-container');
    if (!c) { c = document.createElement('div'); c.className = 'toast-container'; document.body.appendChild(c); }
    c.appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 5000);
  }
})();
