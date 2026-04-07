/**
 * admin-course-transcribe-patch.js v1.1
 * v1.1: + Untertitel-Toggle pro Lektion (ein/aus)
 * v1.0: "Transkribieren" Button pro Lektion im Kurs-Editor
 */
(function () {
  'use strict';
  if (typeof Router === 'undefined') return;

  const TOKEN = () => localStorage.getItem('gl_token');

  let _injected = false;
  const _obs = new MutationObserver(() => {
    if (document.getElementById('ce2-mod-list') && !_injected) {
      _injected = true;
      setTimeout(injectButtons, 300);
    }
  });
  _obs.observe(document.body, { childList: true, subtree: true });

  setInterval(() => {
    const list = document.getElementById('ce2-mod-list');
    if (list && !list.dataset.transcribePatched) injectButtons();
  }, 1000);

  // ─── Buttons injizieren ───────────────────────────────────────────────────
  function injectButtons() {
    const list = document.getElementById('ce2-mod-list');
    if (!list) return;
    list.dataset.transcribePatched = '1';

    list.querySelectorAll('[data-field="les-url"]').forEach(inp => {
      const wrap = inp.parentNode;
      if (wrap.querySelector('.les-transcribe-btn')) return;

      // Transkribieren-Button
      const transcribeBtn = document.createElement('button');
      transcribeBtn.type = 'button';
      transcribeBtn.className = 'btn btn-secondary btn-sm les-transcribe-btn';
      transcribeBtn.style.cssText = 'padding:5px 8px;font-size:11px;white-space:nowrap;flex-shrink:0;';
      transcribeBtn.title = 'Untertitel + KI-Transkript erstellen (Whisper)';
      transcribeBtn.innerHTML = '📝 Transkribieren';
      transcribeBtn.addEventListener('click', () => runTranscribe(inp, transcribeBtn));
      inp.insertAdjacentElement('afterend', transcribeBtn);

      // Untertitel-Toggle (erscheint wenn Transkript vorhanden)
      const mi = parseInt(inp.dataset.mi ?? -1);
      const li = parseInt(inp.dataset.li ?? -1);
      const state = window._ce2State;
      const lesson = (mi >= 0 && li >= 0 && state) ? state.modules[mi]?.lessons[li] : null;

      if (lesson?.id && lesson?.subtitle_vtt_url) {
        injectSubtitleToggle(transcribeBtn, lesson.id, !!lesson.subtitles_enabled);
      }
    });
  }

  function injectSubtitleToggle(afterEl, videoId, currentlyEnabled) {
    if (afterEl.nextSibling?.classList?.contains('les-subtitle-toggle')) return;

    const toggleWrap = document.createElement('label');
    toggleWrap.className = 'les-subtitle-toggle';
    toggleWrap.style.cssText = 'display:inline-flex;align-items:center;gap:5px;font-size:11px;color:var(--text-secondary);cursor:pointer;flex-shrink:0;user-select:none;';
    toggleWrap.title = 'Untertitel für Members ein-/ausschalten';

    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.checked = currentlyEnabled;
    checkbox.style.cssText = 'accent-color:var(--primary);cursor:pointer;';

    const label = document.createElement('span');
    label.textContent = 'UT';
    label.title = 'Untertitel';

    toggleWrap.appendChild(checkbox);
    toggleWrap.appendChild(label);
    afterEl.insertAdjacentElement('afterend', toggleWrap);

    checkbox.addEventListener('change', async () => {
      checkbox.disabled = true;
      const enabled = checkbox.checked;
      try {
        const res = await fetch(`/api/v1/admin/courses/videos/${videoId}/subtitles`, {
          method: 'PATCH',
          headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + TOKEN() },
          body: JSON.stringify({ enabled })
        }).then(r => r.json());

        if (res.success) {
          showToast(enabled ? '✅ Untertitel aktiviert' : '🚫 Untertitel deaktiviert', 'success');
          label.style.color = enabled ? 'var(--success)' : 'var(--text-secondary)';
        } else {
          checkbox.checked = !enabled; // Zurücksetzen
          showToast('❌ ' + (res.message || 'Fehler'), 'error');
        }
      } catch (e) {
        checkbox.checked = !enabled;
        showToast('Netzwerkfehler', 'error');
      }
      checkbox.disabled = false;
    });
  }

  // ─── Transkription starten ────────────────────────────────────────────────
  async function runTranscribe(urlInput, btn) {
    const videoUrl = urlInput.value?.trim();
    if (!videoUrl) { showToast('Bitte zuerst eine Video-URL eingeben.', 'error'); return; }

    const mi = parseInt(urlInput.dataset.mi ?? -1);
    const li = parseInt(urlInput.dataset.li ?? -1);
    const state = window._ce2State;
    const lesson = (mi >= 0 && li >= 0 && state) ? state.modules[mi]?.lessons[li] : null;
    const videoId = lesson?.id ?? 0;

    const isBunny = /mediadelivery\.net/.test(videoUrl);
    btn.disabled = true;
    btn.innerHTML = isBunny ? '🔄 HLS...' : '🔄 Audio...';

    const overlay = createProgressOverlay(lesson?.title || 'Video', isBunny);
    document.body.appendChild(overlay);

    try {
      const body = { video_url: videoUrl };
      if (videoId > 0) body.video_id = videoId;

      const res = await fetch('/api/v1/admin/courses/transcribe', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + TOKEN() },
        body: JSON.stringify(body)
      }).then(r => r.json());

      overlay.remove();

      if (res.success) {
        const chars = res.data?.length || 0;
        showToast(`✅ Transkript erstellt! ${chars} Zeichen, Untertitel gespeichert.`, 'success');
        btn.innerHTML = '✅ Transkribiert';
        btn.style.color = 'var(--success)';

        // Lesson-State + Toggle aktualisieren
        if (lesson) {
          lesson.transcript = res.data?.transcript || '';
          if (res.data?.vtt_url) lesson.subtitle_vtt_url = res.data.vtt_url;
          // Subtitle-Toggle injizieren (war vorher nicht da weil kein VTT)
          if (videoId > 0 && !btn.nextSibling?.classList?.contains('les-subtitle-toggle')) {
            injectSubtitleToggle(btn, videoId, true);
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
      <div style="background:var(--bg);border-radius:16px;padding:28px 32px;max-width:380px;width:90%;text-align:center;">
        <div style="font-size:36px;margin-bottom:12px;">🎙️</div>
        <div style="font-weight:600;font-size:15px;color:var(--text);margin-bottom:6px;">Transkription läuft...</div>
        <div style="font-size:13px;color:var(--text-secondary);margin-bottom:16px;">${esc(title)}</div>
        <div style="background:var(--bg-input);border-radius:8px;height:6px;overflow:hidden;margin-bottom:10px;">
          <div style="height:100%;background:linear-gradient(90deg,#3b82f6,#10b981);border-radius:8px;animation:tp 2s ease-in-out infinite alternate;"></div>
        </div>
        <div style="font-size:11px;color:var(--text-secondary);">${isBunny ? '🐰 Bunny HLS → ffmpeg → Whisper' : 'yt-dlp → Whisper API'}</div>
        <div style="font-size:11px;color:var(--text-secondary);margin-top:4px;">1–3 Minuten</div>
      </div>
      <style>@keyframes tp{from{opacity:.4}to{opacity:1}}</style>`;
    return ov;
  }

  function esc(s) { return (s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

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
