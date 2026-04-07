/**
 * admin-infographic-gemini.js v1.0
 * Infografik-Generator: Gemini → Prompt → fal.ai Bild → im Kurs-Editor einfügen
 * Lädt unter: Admin → Kurs-Editor → "Infografik erstellen" Button
 */
(function () {
  'use strict';
  if (typeof Router === 'undefined') return;

  // ─── Nur auf Kurs-Editor Seiten ──────────────────────────
  function isOnCoursePage() {
    var p = location.pathname;
    return p.indexOf('/admin/courses') !== -1;
  }

  // ─── Infografik Dialog ────────────────────────────────────
  function openDialog() {
    if (document.getElementById('ig-overlay')) return;
    var overlay = document.createElement('div');
    overlay.id = 'ig-overlay';
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
      <div class="modal" style="max-width:520px">
        <div class="modal-header">
          <h3>🎨 Infografik mit KI erstellen</h3>
          <button id="ig-close" style="background:none;border:none;color:var(--text-secondary);font-size:20px;cursor:pointer">&times;</button>
        </div>
        <div class="modal-body" id="ig-body">
          <div style="display:flex;flex-direction:column;gap:14px">
            <div>
              <label class="form-label">Thema / Kursinhalt *</label>
              <textarea id="ig-topic" class="form-input" rows="3" placeholder="z.B. Die 5 Stufen des Lernens — visuell erklärt" style="resize:vertical"></textarea>
            </div>
            <div>
              <label class="form-label">Stil</label>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px" id="ig-styles">
                <button class="ig-style-btn active" data-style="modern flat infographic, clean design, icons, bright colors, white background">🎯 Modern & Clean</button>
                <button class="ig-style-btn" data-style="professional business infographic, dark blue and gold, corporate style">💼 Business</button>
                <button class="ig-style-btn" data-style="colorful educational poster, playful style, large typography, pastel colors">📚 Lernposter</button>
                <button class="ig-style-btn" data-style="minimal line art infographic, black and white, elegant, simple icons">⚪ Minimal</button>
              </div>
            </div>
            <div id="ig-preview-area" style="display:none;text-align:center">
              <img id="ig-preview-img" style="max-width:100%;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.15)" alt="Infografik">
              <div style="margin-top:10px;display:flex;gap:8px;justify-content:center">
                <a id="ig-download-btn" class="btn btn-secondary" download="infografik.jpg" style="font-size:13px">⬇ Herunterladen</a>
                <button id="ig-regen-btn" class="btn btn-secondary" style="font-size:13px">🔄 Neu generieren</button>
              </div>
            </div>
            <div id="ig-status" style="font-size:13px;color:var(--text-secondary);text-align:center;display:none"></div>
          </div>
        </div>
        <div class="modal-footer">
          <button id="ig-cancel" class="btn btn-secondary">Abbrechen</button>
          <button id="ig-generate" class="btn btn-primary">🎨 Infografik generieren <span style="font-size:11px;opacity:.7">(3 Credits)</span></button>
        </div>
      </div>`;
    document.body.appendChild(overlay);

    // Style-Buttons
    overlay.querySelectorAll('.ig-style-btn').forEach(function (btn) {
      btn.style.cssText = 'padding:8px 12px;border:1px solid var(--border);background:var(--bg-input);border-radius:8px;cursor:pointer;font-size:12px;color:var(--text);transition:all .2s';
      btn.addEventListener('click', function () {
        overlay.querySelectorAll('.ig-style-btn').forEach(function (b) { b.classList.remove('active'); b.style.borderColor = 'var(--border)'; b.style.background = 'var(--bg-input)'; });
        btn.classList.add('active');
        btn.style.borderColor = 'var(--primary)';
        btn.style.background = 'rgba(59,130,246,.1)';
      });
    });
    overlay.querySelector('.ig-style-btn.active').style.cssText += 'border-color:var(--primary);background:rgba(59,130,246,.1)';

    var close = function () { overlay.remove(); };
    overlay.querySelector('#ig-close').onclick = close;
    overlay.querySelector('#ig-cancel').onclick = close;
    overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });

    overlay.querySelector('#ig-generate').onclick = function () { generate(overlay); };
    overlay.querySelector('#ig-regen-btn') && (overlay.querySelector('#ig-regen-btn').onclick = function () { generate(overlay); });
  }

  async function generate(overlay) {
    var topic = overlay.querySelector('#ig-topic').value.trim();
    if (!topic) { alert('Bitte Thema eingeben.'); return; }

    var style = overlay.querySelector('.ig-style-btn.active')?.dataset?.style || 'modern flat infographic';
    var btn = overlay.querySelector('#ig-generate');
    var status = overlay.querySelector('#ig-status');
    var preview = overlay.querySelector('#ig-preview-area');

    btn.disabled = true;
    btn.textContent = '⏳ Erstelle Infografik...';
    status.style.display = 'block';
    status.textContent = '🧠 Gemini erstellt Infografik-Konzept...';
    preview.style.display = 'none';

    var token = localStorage.getItem('gl_token');

    try {
      // 1. Gemini: Detaillierten Bild-Prompt generieren
      var promptRes = await fetch('/api/v1/admin/infographic/prompt', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
        body: JSON.stringify({ topic: topic, style: style })
      }).then(function (r) { return r.json(); });

      if (!promptRes.success) throw new Error(promptRes.message || 'Prompt-Generierung fehlgeschlagen');

      status.textContent = '🎨 fal.ai rendert deine Infografik...';

      // 2. fal.ai: Bild generieren
      var imgRes = await fetch('/api/v1/admin/infographic/generate', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
        body: JSON.stringify({ prompt: promptRes.data.prompt, topic: topic })
      }).then(function (r) { return r.json(); });

      if (!imgRes.success) throw new Error(imgRes.message || 'Bild-Generierung fehlgeschlagen');

      // 3. Preview zeigen
      var img = overlay.querySelector('#ig-preview-img');
      img.src = imgRes.data.image_url;
      overlay.querySelector('#ig-download-btn').href = imgRes.data.image_url;
      status.style.display = 'none';
      preview.style.display = 'block';

      // Credits-Feedback
      showToast('✅ Infografik erstellt! ' + (imgRes.data.credits_used || 3) + ' Credits verbraucht.', 'success');

    } catch (err) {
      status.textContent = '❌ ' + err.message;
    } finally {
      btn.disabled = false;
      btn.innerHTML = '🎨 Infografik generieren <span style="font-size:11px;opacity:.7">(3 Credits)</span>';
    }
  }

  function showToast(msg, type) {
    var t = document.createElement('div');
    t.className = 'toast toast-' + (type || 'info');
    t.textContent = msg;
    var c = document.querySelector('.toast-container');
    if (!c) { c = document.createElement('div'); c.className = 'toast-container'; document.body.appendChild(c); }
    c.appendChild(t);
    setTimeout(function () { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(function () { t.remove(); }, 300); }, 4000);
  }

  // ─── Button in Kurs-Editor injizieren ────────────────────
  function injectButton() {
    if (!isOnCoursePage()) return;
    if (document.getElementById('ig-inject-btn')) return;

    // Suche nach dem Kurs-Editor Header oder Toolbar
    var toolbar = document.querySelector('.admin-course-toolbar,.course-editor-header,.page-header-actions,.admin-actions');
    if (!toolbar) return;

    var btn = document.createElement('button');
    btn.id = 'ig-inject-btn';
    btn.className = 'btn btn-secondary';
    btn.style.cssText = 'font-size:13px;display:inline-flex;align-items:center;gap:6px';
    btn.innerHTML = '🎨 Infografik';
    btn.title = 'Infografik mit Gemini + fal.ai erstellen';
    btn.onclick = openDialog;
    toolbar.appendChild(btn);
  }

  // ─── Init ─────────────────────────────────────────────────
  setInterval(injectButton, 1500);

})();
