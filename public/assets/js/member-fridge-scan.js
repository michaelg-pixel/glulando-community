/**
 * member-fridge-scan.js v1.1 (19.07.2026)
 *
 * Kuehlschrank-Check (/fridge-scan): Member fotografiert Kuehlschrank ->
 * Vision-KI Ampel-Bewertung pro Lebensmittel + Fazit.
 * v1.1: 3 Gratis-Scans GESAMT (nicht pro Tag), danach Paywall -> DS24-Kauf =
 *       unbegrenzt. Gekaufte Member sehen kein Limit. Paywall bei remaining=0
 *       oder wenn /scan HTTP 402 liefert.
 * Mobil-first: capture="environment" oeffnet direkt die Kamera,
 * Client-Resize auf max 1024px (kleine Payload).
 * Backend: GET /fridge-scan/status, POST /fridge-scan, POST /fridge-scan/checkout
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
    gruen: { dot: '\uD83D\uDFE2', label: 'Gesund',      cls: 'fs-g' },
    gelb:  { dot: '\uD83D\uDFE1', label: 'In Ma\u00dfen', cls: 'fs-y' },
    rot:   { dot: '\uD83D\uDD34', label: 'Reduzieren',   cls: 'fs-r' }
  };

  // State (pro Seiten-Aufbau)
  var S = { limit: 3, remaining: 3, purchased: false, price: 0, purchasable: false, dataUrl: '' };

  function injectStyles() {
    if (document.getElementById('fs-styles')) return;
    var css =
      '.fs-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.fs-head{text-align:center;margin-bottom:18px}' +
      '.fs-head p{font-size:13.5px;color:var(--text-muted,#64748b);line-height:1.5;margin-top:6px}' +
      '.fs-quota{display:inline-flex;align-items:center;gap:6px;background:#f0fdf4;border:1px solid #bbf7d0;color:#15803d;font-size:12.5px;font-weight:700;padding:5px 12px;border-radius:999px;margin-top:10px}' +
      '.fs-quota.fs-quota-off{background:#fef2f2;border-color:#fecaca;color:#b91c1c}' +
      '.fs-quota.fs-quota-pro{background:#fefce8;border-color:#fde68a;color:#a16207}' +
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
      /* Paywall */
      '.fs-pay{background:linear-gradient(135deg,#0f172a,#1e1b4b);color:#fff;border-radius:20px;padding:26px 20px;text-align:center;box-shadow:0 16px 40px rgba(0,0,0,.25)}' +
      '.fs-pay-ico{font-size:44px;line-height:1;margin-bottom:6px}' +
      '.fs-pay h2{font-size:19px;font-weight:800;margin:6px 0 8px}' +
      '.fs-pay p{font-size:13.5px;color:#cbd5e1;line-height:1.55;margin-bottom:14px}' +
      '.fs-pay-price{font-size:30px;font-weight:800;background:linear-gradient(90deg,#a78bfa,#60a5fa);-webkit-background-clip:text;background-clip:text;color:transparent;margin-bottom:4px}' +
      '.fs-pay-note{font-size:11.5px;color:#94a3b8;margin-bottom:16px}' +
      '.fs-pay-buy{width:100%;min-height:48px;border:0;border-radius:12px;background:linear-gradient(90deg,#059669,#10b981);color:#fff;font-weight:800;font-size:15px;cursor:pointer;box-shadow:0 6px 18px rgba(16,185,129,.4)}' +
      '.fs-pay-buy:disabled{opacity:.6}' +
      '.fs-pay-check{width:100%;margin-top:8px;min-height:44px;border:1px solid rgba(255,255,255,.2);border-radius:12px;background:transparent;color:#cbd5e1;font-size:12.5px;cursor:pointer}' +
      '.fs-pay ul{list-style:none;padding:0;margin:0 0 16px;text-align:left;max-width:280px;margin-left:auto;margin-right:auto}' +
      '.fs-pay li{font-size:13px;color:#e2e8f0;padding:4px 0;display:flex;gap:8px;align-items:flex-start}' +
      '@media(max-width:480px){.fs-wrap{padding:12px}.fs-cam{padding:24px 12px}}';
    var s = document.createElement('style');
    s.id = 'fs-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function fmtPrice(p) {
    var n = Number(p || 0);
    return (n % 1 === 0 ? n.toFixed(0) : n.toFixed(2).replace('.', ',')) + ' \u20AC';
  }

  function quotaHtml() {
    if (S.purchased) return '<span class="fs-quota fs-quota-pro">\u2b50 Unbegrenzter Zugang aktiv</span>';
    if (S.remaining <= 0) return '<span class="fs-quota fs-quota-off">\uD83D\uDD12 Gratis-Scans aufgebraucht</span>';
    return '<span class="fs-quota">\u26A1 Noch ' + S.remaining + ' von ' + S.limit + ' Gratis-Scans</span>';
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

  function paywallHtml() {
    var priceBlock = S.price ? '<div class="fs-pay-price">' + fmtPrice(S.price) + '</div>' +
      '<div class="fs-pay-note">Einmalig \u2014 keine Abo-Kosten</div>' : '';
    var buyBtn = S.purchasable
      ? '<button class="fs-pay-buy" id="fs-buy">Jetzt unbegrenzt freischalten \u2192</button>'
      : '<div class="fs-pay-note">Freischaltung ist gerade nicht verf\u00fcgbar.</div>';
    return '<div class="fs-pay">' +
      '<div class="fs-pay-ico">\uD83D\uDD13</div>' +
      '<h2>Weiter scannen \u2014 unbegrenzt</h2>' +
      '<p>Du hast deine 3 Gratis-Scans genutzt. Schalte den K\u00fchlschrank-Check dauerhaft frei:</p>' +
      '<ul>' +
        '<li>\u2705 Unbegrenzt K\u00fchlschrank scannen</li>' +
        '<li>\u2705 Ampel-Bewertung f\u00fcr jedes Lebensmittel</li>' +
        '<li>\u2705 Gesunde Alternativen speziell ab 40</li>' +
      '</ul>' +
      priceBlock + buyBtn +
      '<button class="fs-pay-check" id="fs-check">Schon gekauft? Zugang pr\u00fcfen</button>' +
    '</div>';
  }

  async function PageFridgeScan(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('K\u00fchlschrank-Check');
    injectStyles();
    S.dataUrl = '';

    el.innerHTML =
      '<div class="fs-wrap">' +
        '<div class="fs-head">' +
          '<h1 class="page-title">\uD83E\uDD57 K\u00fchlschrank-Check</h1>' +
          '<p>Fotografiere deinen K\u00fchlschrank \u2014 die KI zeigt dir sofort, was dein Wohlbefinden ab 40 unterst\u00fctzt und was es bremst.</p>' +
          '<div id="fs-quota-box"></div>' +
        '</div>' +
        '<div id="fs-error"></div>' +
        '<div id="fs-main"></div>' +
        '<div id="fs-results"></div>' +
        '<div class="fs-disc">Die Bewertung ist eine KI-gest\u00fctzte Einsch\u00e4tzung und ersetzt keine medizinische oder ern\u00e4hrungswissenschaftliche Beratung.</div>' +
      '</div>';

    // Status laden
    try {
      var st = await API.get('/fridge-scan/status');
      if (st) {
        S.limit = st.limit || 3;
        S.remaining = (st.remaining == null) ? 0 : st.remaining;
        S.purchased = !!st.purchased;
        S.price = st.price_eur || 0;
        S.purchasable = !!st.purchasable;
      }
    } catch (e) { /* Scan-Endpoint prueft serverseitig */ }

    renderQuota();
    renderMain();
  }

  function renderQuota() {
    var box = document.getElementById('fs-quota-box');
    if (box) box.innerHTML = quotaHtml();
  }

  function showErr(msg) {
    var e = document.getElementById('fs-error');
    if (e) e.innerHTML = '<div class="fs-err">' + esc(msg) + '</div>';
  }
  function clearErr() { var e = document.getElementById('fs-error'); if (e) e.innerHTML = ''; }

  // Zeigt entweder Kamera-Bereich ODER Paywall
  function renderMain() {
    var main = document.getElementById('fs-main');
    if (!main) return;

    if (!S.purchased && S.remaining <= 0) {
      main.innerHTML = paywallHtml();
      wirePaywall();
      return;
    }

    main.innerHTML =
      '<div class="fs-cam" id="fs-cam">' +
        '<div class="fs-cam-ico">\uD83D\uDCF8</div>' +
        '<div class="fs-cam-t">K\u00fchlschrank scannen</div>' +
        '<div class="fs-cam-s">Tippen zum Fotografieren oder Foto ausw\u00e4hlen</div>' +
      '</div>' +
      '<input type="file" id="fs-file" accept="image/*" capture="environment" style="display:none">' +
      '<img class="fs-preview" id="fs-preview" alt="Vorschau">' +
      '<button class="fs-btn" id="fs-analyze" style="display:none">Jetzt analysieren</button>';
    wireCamera();
  }

  function wireCamera() {
    var camBox  = document.getElementById('fs-cam');
    var fileInp = document.getElementById('fs-file');
    var preview = document.getElementById('fs-preview');
    var btn     = document.getElementById('fs-analyze');
    if (!camBox || !fileInp) return;

    camBox.addEventListener('click', function () { fileInp.click(); });

    fileInp.addEventListener('change', async function () {
      clearErr();
      var f = fileInp.files && fileInp.files[0];
      if (!f) return;
      try {
        S.dataUrl = await resizeImage(f);
        preview.src = S.dataUrl;
        preview.style.display = 'block';
        btn.style.display = 'flex';
        btn.disabled = false;
        btn.innerHTML = 'Jetzt analysieren';
        document.getElementById('fs-results').innerHTML = '';
      } catch (e) {
        showErr('Das Bild konnte nicht verarbeitet werden. Bitte versuche ein anderes Foto.');
      }
      fileInp.value = '';
    });

    btn.addEventListener('click', doScan);
  }

  async function doScan() {
    var btn = document.getElementById('fs-analyze');
    if (!S.dataUrl || (btn && btn.disabled)) return;
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="fs-spin"></span> KI analysiert dein Foto \u2026'; }
    clearErr();
    try {
      var r = await API.post('/fridge-scan', { image: S.dataUrl });
      var items = (r && r.items) || [];
      if (r && r.purchased) S.purchased = true;
      if (r && r.remaining != null) S.remaining = r.remaining;
      renderQuota();

      var html = items.length ? items.map(itemCard).join('')
        : '<div class="fs-err">Auf dem Foto wurden keine Lebensmittel erkannt \u2014 versuche es mit mehr Licht oder n\u00e4her dran.</div>';
      if (r && r.fazit) html += '<div class="fs-fazit">\u2728 ' + esc(r.fazit) + '</div>';

      var results = document.getElementById('fs-results');
      results.innerHTML = html;
      S.dataUrl = '';

      // Kamera-Bereich neu aufbauen (oder Paywall, falls Kontingent jetzt leer)
      renderMain();
      if (S.purchased || S.remaining > 0) {
        results.insertAdjacentHTML('beforeend',
          '<button class="fs-btn fs-btn-ghost" id="fs-again">\uD83D\uDCF8 Noch ein Foto scannen</button>');
        var again = document.getElementById('fs-again');
        if (again) again.addEventListener('click', function () {
          var fi = document.getElementById('fs-file'); if (fi) fi.click();
        });
      }
    } catch (e) {
      // 402 = Paywall
      var status = (e && (e.status || e.statusCode)) || 0;
      var msg = (e && e.message) ? e.message : '';
      if (status === 402 || /Gratis-Scans/i.test(msg)) {
        S.remaining = 0;
        renderQuota();
        renderMain();
        return;
      }
      showErr(msg || 'Analyse fehlgeschlagen \u2014 bitte erneut versuchen.');
      if (btn) { btn.disabled = false; btn.innerHTML = 'Nochmal versuchen'; }
    }
  }

  function wirePaywall() {
    var buy = document.getElementById('fs-buy');
    if (buy) buy.addEventListener('click', function () {
      buy.disabled = true; buy.textContent = '\u23F3 \u00d6ffne Checkout \u2026';
      API.post('/fridge-scan/checkout', {}).then(function (r) {
        if (r && r.checkout_url) {
          window.open(r.checkout_url, '_blank');
          buy.disabled = false; buy.textContent = 'Jetzt unbegrenzt freischalten \u2192';
        } else {
          buy.textContent = (r && r.message) ? r.message : 'Fehler';
          setTimeout(function () { buy.disabled = false; buy.textContent = 'Jetzt unbegrenzt freischalten \u2192'; }, 2500);
        }
      }).catch(function () {
        buy.disabled = false; buy.textContent = 'Fehler \u2014 nochmal versuchen';
      });
    });

    var chk = document.getElementById('fs-check');
    if (chk) chk.addEventListener('click', function () {
      chk.textContent = '\u23F3 Pr\u00fcfe \u2026';
      API.get('/fridge-scan/status').then(function (st) {
        if (st && st.purchased) {
          S.purchased = true; renderQuota(); renderMain();
        } else {
          chk.textContent = 'Noch kein Kauf gefunden \u2014 sp\u00e4ter erneut pr\u00fcfen';
          setTimeout(function () { chk.textContent = 'Schon gekauft? Zugang pr\u00fcfen'; }, 2800);
        }
      }).catch(function () { chk.textContent = 'Schon gekauft? Zugang pr\u00fcfen'; });
    });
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

  // ── Route registrieren ──────────────────────────────────────────
  if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/fridge-scan', PageFridgeScan, { auth: true });
    console.log('[member-fridge-scan v1.1] route registered');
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
