/**
 * admin-course-transcribe-all.js v1.0
 * "KI aktivieren" Button im Kurs-Editor:
 *  1. Alle vorhandenen Transkripte sofort in RAG ingestieren (rag-sync)
 *  2. Videos ohne Transkript sequenziell transkribieren + automatisch RAG
 */
(function () {
  'use strict';
  if (typeof Router === 'undefined') return;

  const TOKEN = () => localStorage.getItem('gl_token');

  // ─── Route-Guard: nur im Kurs-Editor aktiv ───────────────────────────────
  let _currentCourseId = null;

  function getCourseIdFromUrl() {
    const m = location.hash.match(/\/courses\/(\d+)\/edit/);
    return m ? parseInt(m[1]) : null;
  }

  // ─── Button Injection ────────────────────────────────────────────────────
  const _obs = new MutationObserver(() => {
    const id = getCourseIdFromUrl();
    if (!id) return;
    const header = document.querySelector('.ce2-tab-bar, [class*="course-editor"] .tabs, #ce2-tabs');
    const toolbar = document.querySelector('.ce2-toolbar, .ce2-header-actions, [data-ce2-toolbar]');
    const anchor  = toolbar || header;
    if (anchor && !anchor.querySelector('.btn-ki-aktivieren')) {
      _currentCourseId = id;
      injectButton(anchor);
    }
  });
  _obs.observe(document.body, { childList: true, subtree: true });

  setInterval(() => {
    const id = getCourseIdFromUrl();
    if (!id) return;
    const existing = document.querySelector('.btn-ki-aktivieren');
    if (existing) return;
    const anchor = document.querySelector('.ce2-toolbar, .ce2-header-actions, [data-ce2-toolbar], .ce2-tab-bar');
    if (anchor) { _currentCourseId = id; injectButton(anchor); }
  }, 1200);

  function injectButton(anchor) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-primary btn-sm btn-ki-aktivieren';
    btn.style.cssText = 'display:inline-flex;align-items:center;gap:6px;padding:7px 13px;font-size:12px;font-weight:600;border-radius:10px;white-space:nowrap;flex-shrink:0;';
    btn.innerHTML = '<span style="font-size:14px;">🤖</span> KI aktivieren';
    btn.title = 'Alle Videos transkribieren & KI-Wissen aktivieren';
    btn.addEventListener('click', () => startKiActivation(btn));
    anchor.appendChild(btn);
  }

  // ─── Haupt-Logik ─────────────────────────────────────────────────────────
  async function startKiActivation(btn) {
    const courseId = _currentCourseId || getCourseIdFromUrl();
    if (!courseId) { showToast('Kurs-ID nicht gefunden', 'error'); return; }

    btn.disabled = true;
    btn.innerHTML = '<span style="font-size:14px;">⏳</span> Läuft...';

    // Schritt 1: vorhandene Transkripte → RAG
    const overlay = createOverlay('Schritt 1/2: KI-Wissen wird geladen...');
    document.body.appendChild(overlay);

    try {
      const syncRes = await apiPost(`/api/v1/admin/courses/${courseId}/rag-sync`);
      updateOverlay(overlay, syncRes.data?.synced > 0
        ? `✅ ${syncRes.data.synced} Transkripte in KI gespeichert`
        : '✅ Bereits synchronisiert'
      );

      // Schritt 2: fehlende Transkripte laden
      const pendingRes = await apiFetch(`/api/v1/admin/courses/${courseId}/pending-transcripts`);
      const allVideos  = pendingRes.data?.videos || [];
      const toTranscribe = allVideos.filter(v => !v.has_transcript && v.video_url);

      if (toTranscribe.length === 0) {
        overlay.remove();
        btn.innerHTML = '<span>✅</span> KI aktiv';
        btn.style.background = 'var(--success)';
        showToast(`🎉 KI-Wissen vollständig! ${syncRes.data?.synced || 0} Transkripte geladen.`, 'success');
        return;
      }

      // Schritt 2: Videos sequenziell transkribieren
      updateOverlay(overlay, `Schritt 2/2: ${toTranscribe.length} Video(s) transkribieren...`);
      let done = 0, errors = 0;

      for (const video of toTranscribe) {
        updateProgress(overlay, done, toTranscribe.length, video.title);
        try {
          await apiPost('/api/v1/admin/courses/transcribe', {
            video_url: video.video_url,
            video_id: video.id
          });
          done++;
        } catch (e) {
          errors++;
          error_log_soft(`Transkription fehlgeschlagen: ${video.title}`);
        }
      }

      overlay.remove();
      const msg = errors > 0
        ? `⚠️ ${done} transkribiert, ${errors} Fehler`
        : `🎉 Alle ${done} Videos transkribiert & KI aktiviert!`;
      showToast(msg, errors > 0 ? 'warning' : 'success');
      btn.innerHTML = '<span>✅</span> KI aktiv';
      btn.style.background = 'var(--success)';
      btn.disabled = false;

    } catch (err) {
      overlay.remove();
      showToast('❌ Fehler: ' + err.message, 'error');
      btn.innerHTML = '<span>🤖</span> KI aktivieren';
      btn.disabled = false;
    }
  }

  // ─── Overlay ──────────────────────────────────────────────────────────────
  function createOverlay(statusText) {
    const ov = document.createElement('div');
    ov.id = 'ki-activation-overlay';
    ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center;z-index:9999;padding:20px;';
    ov.innerHTML = `
      <div style="background:var(--bg);border-radius:20px;padding:28px 24px;max-width:400px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.3);">
        <div style="text-align:center;margin-bottom:16px;">
          <div style="font-size:40px;margin-bottom:8px;">🤖</div>
          <div style="font-weight:700;font-size:16px;color:var(--text);">KI-Wissen wird aktiviert</div>
        </div>
        <div id="ki-ov-status" style="font-size:13px;color:var(--text-secondary);text-align:center;margin-bottom:14px;">${esc(statusText)}</div>
        <div style="background:var(--bg-input);border-radius:8px;height:6px;overflow:hidden;margin-bottom:8px;">
          <div id="ki-ov-bar" style="height:100%;width:30%;background:linear-gradient(90deg,var(--primary),#10b981);border-radius:8px;transition:width .4s;animation:kia 1.5s ease-in-out infinite alternate;"></div>
        </div>
        <div id="ki-ov-lesson" style="font-size:11px;color:var(--text-secondary);text-align:center;min-height:16px;"></div>
        <div style="font-size:11px;color:var(--text-secondary);text-align:center;margin-top:8px;opacity:.7;">Bitte nicht schließen — 1–3 Min. pro Video</div>
      </div>
      <style>@keyframes kia{from{opacity:.5}to{opacity:1}}</style>`;
    return ov;
  }

  function updateOverlay(ov, text) {
    const el = ov.querySelector('#ki-ov-status');
    if (el) el.textContent = text;
  }

  function updateProgress(ov, done, total, lessonTitle) {
    const bar = ov.querySelector('#ki-ov-bar');
    const lbl = ov.querySelector('#ki-ov-lesson');
    const pct  = total > 0 ? Math.round((done / total) * 100) : 0;
    if (bar) { bar.style.animation = 'none'; bar.style.width = Math.max(10, pct) + '%'; }
    if (lbl) lbl.textContent = lessonTitle ? `📹 ${lessonTitle}` : '';
    const status = ov.querySelector('#ki-ov-status');
    if (status) status.textContent = `Video ${done + 1} von ${total} wird transkribiert...`;
  }

  // ─── API Helpers ──────────────────────────────────────────────────────────
  async function apiFetch(url) {
    const res = await fetch(url, { headers: { 'Authorization': 'Bearer ' + TOKEN() } });
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'API-Fehler');
    return json;
  }

  async function apiPost(url, body = {}) {
    const res = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + TOKEN() },
      body: JSON.stringify(body)
    });
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'API-Fehler');
    return json;
  }

  function error_log_soft(msg) { console.warn('[KI-Aktivierung]', msg); }
  function esc(s) { return (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

  function showToast(msg, type = 'info') {
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    t.textContent = msg;
    let c = document.querySelector('.toast-container');
    if (!c) { c = document.createElement('div'); c.className = 'toast-container'; document.body.appendChild(c); }
    c.appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 6000);
  }
})();
