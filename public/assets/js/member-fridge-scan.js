/**
 * member-fridge-scan.js v1.0 (19.07.2026)
 *
 * Kuehlschrank-Check (/fridge-scan): Member fotografiert Kuehlschrank ->
 * Vision-KI Ampel-Bewertung pro Lebensmittel + Fazit. Tageslimit-Anzeige.
 * Mobil-first: capture="environment" oeffnet direkt die Kamera,
 * Client-Resize auf max 1024px (kleine Payload). Sidebar-Link fuer Member.
 * Backend: GET /api/v1/fridge-scan/status, POST /api/v1/fridge-scan
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  var AMPEL = {
    gruen: { dot: '\uD83D\uDFE2', label: 'Gesund',    cls: 'fs-g' },
    gelb:  { dot: '\uD83D\uDFE1', label: 'In Ma\u00dfen', cls: 'fs-y' },
    rot:   { dot: '\uD83D\uDD34', label: 'Reduzieren', cls: 'fs-r' }
  };

  function injectStyles() {
    if (document.getElementById('fs-styles')) return;
    var css =
      '.fs-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.fs-head{text-align:center;margin-bottom:18px}' +
      '.fs-head p{font-size:13.5px;color:var(--text-muted,#64748b);line-height:1.5;margin-top:6px}' +
      '.fs-quota{display:inline-flex;align-items:center;gap:6px;background:#f0fdf4;border:1px solid #bbf7d0;color:#15803d;font-size:12.5px;font-weight:700;padding:5px 12px;border-radius:999px;margin-top:10px}' +
      '.fs-quota.fs-quota-off{background:#fef2f2;border-color:#fecaca;color:#b91c1c}' +
      '.fs-cam{display:flex;flex-direction:column;align-items:center;gap:10px;background:var(--card-bg,#fff);border:2px dashed #cbd5e1;border-radius:18px;padding:28px 16px;cursor:pointer;text-align:center;margin-bottom:14px}' +
      '.fs-cam:active{background:#f8fafc}' +
      '.fs-cam-ico{font-size:42px;line-height:1}' +
      '.fs-cam-t{font-weight:800;font-size:16px;color:var(--text,#1e293b)}' +
      '.fs-cam-s{font-size:12.5px;color:var(--text-muted,#94a3b8)}' +
      '.fs-preview{width:100%;border-radius:14px;margin-bottom:12px;display:none;max-height:320px;object-fit:cover}' +
      '.fs-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:48px;border:0;border-radius:12px;background:#10B981;color:#fff;font-weight:800;font-size:15.5px;cursor:pointer;font-family:inherit}' +
      '.fs-btn:disabled{opacity:.55;cursor:default}' +
      '.fs-btn-ghost{background:transparent;color:#475569;border:1px solid #e2e8f0;font-weight:600;margin-top:8px;min-height:44px}' +
      '.fs-spin{width:18px;height:18px;border:2.5px solid rgba(255,255,255,.4);border-top-color:#fff;border-radius:50%;animation:fs-rot .7s linear infinite}' +
      '@keyframes fs-rot{to{transform:rotate(360deg)}}' +
      '.fs-card{display:flex;gap:12px;align-items:flex-start;background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-left-width:4px;border-radius:12px;padding:13px 14px;margin-bottom:10px}' +
      '.fs-card.fs-g{border-left-color:#22c55e}.fs-card.fs-y{border-left-color:#eab308}.fs-card.fs-r{border-left-color:#ef4444}' +
      '.fs-dot{font-size:22px;line-height:1.2;flex-shrink:0}' +
      '.fs-body{flex:1;min-width:0}' +
      '.fs-name{font-weight:800;font-size:14.5px;color:var(--text,#1e293b)}' +
      '.fs-tag{font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.3px;margin-left:6px}' +
      '.fs-g .fs-tag{color:#15803d}.fs-y .fs-tag{color:#a16207}.fs-r .fs-tag{color:#b91c1c}' +
      '.fs-grund{font-size:13px;color:#475569;line-height:1.45;margin-top:3px}' +
      '.fs-alt{font-size:12.5px;color:#0369a1;background:#f0f9ff;border-radius:8px;padding:6px 9px;margin-top:7px;line-height:1.4}' +
      '.fs-fazit{background:linear-gradient(135deg,#ecfdf5,#f0fdfa);border:1px solid #a7f3d0;border-radius:14px;padding:14px 16px;font-size:13.5px;color:#065f46;line-height:1.55;margin:14px 0;font-weight:600}' +
      '.fs-disc{font-size:11px;color:var(--text-muted,#94a3b8);text-align:center;line-height:1.5;margin-top:16px;padding:0 8px}' +
      '.fs-err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:12px;padding:12px 14px;font-size:13.5px;line-height:1.5;margin-bottom:12px}' +
      '@media(max-width:480px){.fs-wrap{padding:12px}.fs-cam{padding:24px 12px}}';
    var s = document.createElement('style');
    s.id = 'fs-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // Client-Resize: max 1024px Kante, JPEG q0.8 -> kleine Payload
  function resizeImage(file) {
    return new Promise(function (resolve, reject) {
      var img = new Image();
      var url = URL.createObjectURL(file);
      img.onload = function () {
        try {
          var max = 1024, w = img.width, h = img.height;
          if (w > max || h > max) {
            if (w >= h) { h = Math.round(h * max / w); w = max; }
            else { w = Math.round(w * max / h); h = max; }
          }
          var c = document.createElement('canvas');
          c.width = w; c.height = h;
          c.getContext('2d').drawImage(img, 0, 0, w, h);
          URL.revokeObjectURL(url);
          resolve(c.toDataURL('image/jpeg', 0.8));
        } catch (e) { URL.revokeObjectURL(url); reject(e); }
      };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('Bild konnte nicht gelesen werden')); };
      img.src = url;
    });
  }

  function quotaHtml(remaining, limit) {
    if (remaining <= 0) {
      return '<span class="fs-quota fs-quota-off">\uD83C\uDF19 Tageslimit erreicht \u2014 morgen wieder ' + limit + ' Scans</span>';
    }
    return '<span class="fs-quota">\u26A1 Heute noch ' + remaining + ' von ' + limit + ' Scans</span>';
  }

  function itemCard(it) {
    var a = AMPEL[it.ampel] || AMPEL.gelb;
    var alt = (it.alternative && it.ampel !== 'gruen')
      ? '<div class="fs-alt">\uD83D\uDCA1 Besser: ' + esc(it.alternative) + '</div>' : '';
    return '<div class="fs-card ' + a.cls + '">' +
      '<div class="fs-dot">' + a.dot + '</div>' +
      '<div class="fs-body">' +
        '<div class="fs-name">' + esc(it.name) + '<span class="fs-tag">' + a.label + '</span></div>' +
        (it.grund ? '<div class="fs-grund">' + esc(it.grund) + '</div>' : '') +
        alt +
      '</div></div>';
  }

  async function PageFridgeScan(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('K\u00fchlschrank-Check');
    injectStyles();

    el.innerHTML =
      '<div class="fs-wrap">' +
        '<div class="fs-head">' +
          '<h1 class="page-title">\uD83E\uDD57 K\u00fchlschrank-Check</h1>' +
          '<p>Fotografiere deinen K\u00fchlschrank \u2014 die KI zeigt dir sofort, was dein Wohlbefinden ab 40 unterst\u00fctzt und was es bremst.</p>' +
          '<div id="fs-quota-box"></div>' +
        '</div>' +
        '<div id="fs-error"></div>' +
        '<div class="fs-cam" id="fs-cam">' +
          '<div class="fs-cam-ico">\uD83D\uDCF8</div>' +
          '<div class="fs-cam-t">K\u00fchlschrank scannen</div>' +
          '<div class="fs-cam-s">Tippen zum Fotografieren oder Foto ausw\u00e4hlen</div>' +
        '</div>' +
        '<input type="file" id="fs-file" accept="image/*" capture="environment" style="display:none">' +
        '<img class="fs-preview" id="fs-preview" alt="Vorschau">' +
        '<button class="fs-btn" id="fs-analyze" style="display:none">Jetzt analysieren</button>' +
        '<div id="fs-results"></div>' +
        '<div class="fs-disc">Die Bewertung ist eine KI-gest\u00fctzte Einsch\u00e4tzung und ersetzt keine medizinische oder ern\u00e4hrungswissenschaftliche Beratung.</div>' +
      '</div>';

    var camBox   = document.getElementById('fs-cam');
    var fileInp  = document.getElementById('fs-file');
    var preview  = document.getElementById('fs-preview');
    var btn      = document.getElementById('fs-analyze');
    var results  = document.getElementById('fs-results');
    var errBox   = document.getElementById('fs-error');
    var quotaBox = document.getElementById('fs-quota-box');

    var limit = 3, remaining = 3, dataUrl = '';

    function renderQuota() {
      quotaBox.innerHTML = quotaHtml(remaining, limit);
      if (remaining <= 0) { camBox.style.display = 'none'; btn.style.display = 'none'; }
      else { camBox.style.display = ''; }
    }
    function showErr(msg) { errBox.innerHTML = '<div class="fs-err">' + esc(msg) + '</div>'; }

    try {
      var st = await API.get('/fridge-scan/status');
      if (st) { limit = st.limit || 3; remaining = (typeof st.remaining === 'number') ? st.remaining : 3; }
    } catch (e) { /* Status optional — Scan-Endpoint prueft serverseitig */ }
    renderQuota();

    camBox.addEventListener('click', function () { fileInp.click(); });

    fileInp.addEventListener('change', async function () {
      errBox.innerHTML = '';
      var f = fileInp.files && fileInp.files[0];
      if (!f) return;
      try {
        dataUrl = await resizeImage(f);
        preview.src = dataUrl;
        preview.style.display = 'block';
        btn.style.display = 'flex';
        btn.disabled = false;
        btn.innerHTML = 'Jetzt analysieren';
        results.innerHTML = '';
      } catch (e) {
        showErr('Das Bild konnte nicht verarbeitet werden. Bitte versuche ein anderes Foto.');
      }
      fileInp.value = '';
    });

    btn.addEventListener('click', async function () {
      if (!dataUrl || btn.disabled) return;
      btn.disabled = true;
      btn.innerHTML = '<span class="fs-spin"></span> KI analysiert dein Foto \u2026';
      errBox.innerHTML = '';
      try {
        var r = await API.post('/fridge-scan', { image: dataUrl });
        var items = (r && r.items) || [];
        remaining = (r && typeof r.remaining === 'number') ? r.remaining : Math.max(0, remaining - 1);
        renderQuota();
        var html = items.map(itemCard).join('');
        if (!items.length) {
          html = '<div class="fs-err">Auf dem Foto wurden keine Lebensmittel erkannt \u2014 versuche es mit mehr Licht oder n\u00e4her dran.</div>';
        }
        if (r && r.fazit) html += '<div class="fs-fazit">\u2728 ' + esc(r.fazit) + '</div>';
        results.innerHTML = html;
        preview.style.display = 'none';
        btn.style.display = 'none';
        dataUrl = '';
        if (remaining > 0) {
          results.insertAdjacentHTML('beforeend',
            '<button class="fs-btn fs-btn-ghost" id="fs-again">\uD83D\uDCF8 Noch ein Foto scannen</button>');
          var again = document.getElementById('fs-again');
          if (again) again.addEventListener('click', function () { fileInp.click(); });
        }
      } catch (e) {
        var msg = (e && e.message) ? e.message : 'Analyse fehlgeschlagen \u2014 bitte erneut versuchen.';
        showErr(msg);
        btn.disabled = false;
        btn.innerHTML = 'Nochmal versuchen';
        if (/Tageslimit/i.test(msg)) { remaining = 0; renderQuota(); }
      }
    });
  }

  // ── Route registrieren ──────────────────────────────────────────
  if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/fridge-scan', PageFridgeScan, { auth: true });
    console.log('[member-fridge-scan v1.0] route registered');
  }

  // ── Sidebar-Link (nur Member, nicht Admin/Superadmin) ───────────
  var ICO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="5" y1="10" x2="19" y2="10"/><line x1="9" y1="5" x2="9" y2="7"/><line x1="9" y1="14" x2="9" y2="17"/></svg>';
  var iv = setInterval(function () {
    if (typeof State === 'undefined' || !State.user) return;
    var role = State.user.role || '';
    if (role === 'admin' || role === 'superadmin') { clearInterval(iv); return; }
    var nav = document.querySelector('.sidebar-nav');
    if (!nav) return;
    if (document.getElementById('member-link-fridge-scan')) { clearInterval(iv); return; }
    var link = document.createElement('a');
    link.id = 'member-link-fridge-scan';
    link.href = '/fridge-scan';
    link.setAttribute('data-link', '');
    link.innerHTML = '<span class="icon">' + ICO + '</span> K\u00fchlschrank-Check';
    var anchor = nav.querySelector('a[data-link][href="/profile"]')
      || nav.querySelector('a[data-link][href="/spaces"]');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(link, anchor);
    else nav.appendChild(link);
  }, 700);
  window.addEventListener('beforeunload', function () { clearInterval(iv); });
})();
