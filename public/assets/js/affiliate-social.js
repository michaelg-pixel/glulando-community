/**
 * affiliate-social.js — Social-Media-Grafik-Generator fuer /affiliate.
 * Erzeugt conversion-starke Post-Grafiken (Feed 1:1, Story 9:16) per Canvas
 * im Glulando-Goldstil mit Produktcover-Overlay. Download als PNG + fertige
 * Captions mit dem individuellen Affiliate-Link.
 * Wird von affiliate.php eingebunden. Liest Cover aus window.AF_COVER,
 * Link aus dem #afLink-Feld des Mail-Generators.
 */
(function () {
  'use strict';
  var GOLD = '#e8c97a', GOLD2 = '#d4b766', INK = '#0f0f0f';
  var cover = new Image();
  cover.crossOrigin = 'anonymous';
  var coverReady = false;
  cover.onload = function () { coverReady = true; };
  cover.src = (window.AF_COVER || '/uploads/wp-plugin-covers/memberpilot_cf0a166b_full.png');

  // Zwei Formate: quadratischer Feed-Post + hochkant Story/Reel.
  var FORMATS = [
    { key: 'feed', label: 'Feed-Post (1:1)', w: 1080, h: 1080 },
    { key: 'story', label: 'Story / Reel (9:16)', w: 1080, h: 1920 }
  ];

  function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function drawCard(ctx, W, H) {
    // Hintergrund (dunkel, edel)
    ctx.fillStyle = INK;
    ctx.fillRect(0, 0, W, H);
    // Gold-Glow oben
    var g = ctx.createRadialGradient(W * 0.5, H * 0.28, 40, W * 0.5, H * 0.28, W * 0.75);
    g.addColorStop(0, 'rgba(232,201,122,0.28)');
    g.addColorStop(1, 'rgba(232,201,122,0)');
    ctx.fillStyle = g;
    ctx.fillRect(0, 0, W, H);

    var cx = W / 2;
    var pad = W * 0.09;

    // Badge
    ctx.font = '700 ' + Math.round(W * 0.033) + 'px -apple-system,Segoe UI,Roboto,sans-serif';
    var badge = '★ NUR 5 € STATT 199 €/JAHR';
    var bw = ctx.measureText(badge).width + W * 0.08;
    roundRect(ctx, cx - bw / 2, H * 0.10, bw, W * 0.075, W * 0.038);
    ctx.fillStyle = 'rgba(232,201,122,0.16)';
    ctx.fill();
    ctx.strokeStyle = GOLD; ctx.lineWidth = 2; ctx.stroke();
    ctx.fillStyle = GOLD;
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText(badge, cx, H * 0.10 + W * 0.0375);

    // Headline
    ctx.fillStyle = '#ffffff';
    ctx.font = '800 ' + Math.round(W * 0.072) + 'px -apple-system,Segoe UI,Roboto,sans-serif';
    var hy = H * 0.20;
    ctx.fillText('Dein Kursbereich', cx, hy);
    ctx.fillText('für WordPress', cx, hy + W * 0.085);
    ctx.fillStyle = GOLD;
    ctx.font = '800 ' + Math.round(W * 0.06) + 'px -apple-system,Segoe UI,Roboto,sans-serif';
    ctx.fillText('mit MemberPilot', cx, hy + W * 0.175);

    // Produktcover
    var imgMaxW = W - pad * 2;
    var iw = imgMaxW, ih = imgMaxW * 0.62;
    if (coverReady && cover.width) {
      var ratio = cover.height / cover.width;
      ih = iw * ratio;
      var maxIh = H * (H > W ? 0.30 : 0.34);
      if (ih > maxIh) { ih = maxIh; iw = ih / ratio; }
    }
    var ix = cx - iw / 2, iy = H * (H > W ? 0.40 : 0.42);
    ctx.save();
    ctx.shadowColor = 'rgba(0,0,0,0.5)'; ctx.shadowBlur = 40; ctx.shadowOffsetY = 20;
    roundRect(ctx, ix, iy, iw, ih, W * 0.02);
    ctx.fillStyle = '#fff'; ctx.fill();
    ctx.restore();
    if (coverReady) {
      ctx.save();
      roundRect(ctx, ix, iy, iw, ih, W * 0.02);
      ctx.clip();
      ctx.drawImage(cover, ix, iy, iw, ih);
      ctx.restore();
    }

    // Feature-Zeile
    ctx.fillStyle = '#c9cdd8';
    ctx.font = '500 ' + Math.round(W * 0.032) + 'px -apple-system,Segoe UI,Roboto,sans-serif';
    var fy = iy + ih + H * (H > W ? 0.06 : 0.07);
    ctx.fillText('Videokurse · KI-Generator · Quizzes · Zertifikate', cx, fy);

    // CTA-Button
    var btnW = W * 0.62, btnH = W * 0.11;
    var by = H * (H > W ? 0.82 : 0.80);
    roundRect(ctx, cx - btnW / 2, by, btnW, btnH, btnH / 2);
    var bg = ctx.createLinearGradient(cx - btnW / 2, 0, cx + btnW / 2, 0);
    bg.addColorStop(0, GOLD); bg.addColorStop(1, GOLD2);
    ctx.fillStyle = bg; ctx.fill();
    ctx.fillStyle = INK;
    ctx.font = '800 ' + Math.round(W * 0.038) + 'px -apple-system,Segoe UI,Roboto,sans-serif';
    ctx.fillText('Jetzt für 5 € sichern →', cx, by + btnH / 2 + 2);

    // Domain unten
    ctx.fillStyle = 'rgba(255,255,255,0.55)';
    ctx.font = '600 ' + Math.round(W * 0.028) + 'px -apple-system,Segoe UI,Roboto,sans-serif';
    ctx.fillText('glulando.de', cx, by + btnH + H * 0.03);
  }

  function render(fmt, canvas) {
    canvas.width = fmt.w; canvas.height = fmt.h;
    drawCard(canvas.getContext('2d'), fmt.w, fmt.h);
  }

  function download(fmt, canvas) {
    render(fmt, canvas);
    canvas.toBlob(function (blob) {
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'memberpilot-' + fmt.key + '.png';
      document.body.appendChild(a); a.click();
      document.body.removeChild(a);
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    }, 'image/png');
  }

  function previewInto(prev, fmt) {
    var c = document.createElement('canvas');
    render(fmt, c);
    prev.innerHTML = '';
    var img = document.createElement('img');
    img.alt = fmt.label; img.loading = 'lazy';
    img.src = c.toDataURL('image/png');
    prev.appendChild(img);
  }

  function init() {
    var host = document.getElementById('afSocial');
    if (!host) return;
    var html = '';
    FORMATS.forEach(function (f, i) {
      html += '<div class="af-soc">'
        + '<div class="af-soc-prev" id="afSocPrev' + i + '"></div>'
        + '<div class="af-soc-meta"><span class="af-soc-t">' + f.label + '</span>'
        + '<button class="af-soc-dl" type="button" data-fmt="' + i + '">Bild herunterladen</button></div>'
        + '</div>';
    });
    host.innerHTML = html;

    FORMATS.forEach(function (f, i) {
      previewInto(document.getElementById('afSocPrev' + i), f);
    });

    var work = document.createElement('canvas');
    host.addEventListener('click', function (e) {
      var btn = e.target.closest('.af-soc-dl');
      if (!btn) return;
      download(FORMATS[+btn.dataset.fmt], work);
      var o = btn.textContent; btn.textContent = 'Wird geladen…';
      setTimeout(function () { btn.textContent = o; }, 1400);
    });
  }

  // Cover kann spaeter laden -> Vorschau neu zeichnen
  cover.addEventListener('load', function () {
    var host = document.getElementById('afSocial');
    if (host && host.children.length) {
      FORMATS.forEach(function (f, i) {
        var prev = document.getElementById('afSocPrev' + i);
        if (prev) previewInto(prev, f);
      });
    }
  });

  // ── Social-Captions (nutzen denselben Link wie der Mail-Generator) ──
  var CAPS = [
    {
      t: 'Instagram / Feed',
      body: 'Kompletter Kursbereich für WordPress – für 5 € statt 199 €/Jahr 🚀\n\nMemberPilot macht aus deiner Seite eine Kursplattform:\n✅ Videokurse & KI-Kursgenerator\n✅ Quizzes, Zertifikate, Gamification\n✅ Digistore24-Anbindung\n\nLink in Bio / hier sichern 👇\n{LINK}\n\n#onlinekurse #wordpress #onlinebusiness #passiveseinkommen #digitaleprodukte'
    },
    {
      t: 'Facebook / Meta',
      body: 'Du willst online Kurse verkaufen, ohne teure Monatsabos?\n\nMemberPilot verwandelt WordPress in einen vollwertigen Mitgliederbereich – mit Videokursen, KI-Kursgenerator, Quizzes, Zertifikaten und Digistore24-Anbindung.\n\nStatt 199 €/Jahr gerade einmalig nur 5 €:\n👉 {LINK}\n\nEinmalig, kein Abo, sofort einsatzbereit.'
    },
    {
      t: 'Story / kurz',
      body: 'Kursbereich für WordPress ⚡\nNur 5 € statt 199 €/Jahr\n\n👉 {LINK}'
    }
  ];

  function afLink() {
    var el = document.getElementById('afLink');
    var v = el ? el.value.trim() : '';
    return v || 'https://glulando.de/memberpilot';
  }
  function hasId() {
    var el = document.getElementById('afId');
    return el && el.value.trim().replace(/[^a-zA-Z0-9_\-]/g, '') !== '';
  }
  function esc(s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

  function renderCaps() {
    var host = document.getElementById('afCapList');
    if (!host) return;
    var link = afLink();
    var html = '';
    CAPS.forEach(function (c, i) {
      var body = c.body.replace(/\{LINK\}/g, link);
      html += '<div class="af-mail"><div class="af-mail-head"><span class="t">' + c.t + '</span>'
        + '<button class="af-mailcopy" type="button" data-cap="' + i + '">Text kopieren</button></div>'
        + '<div class="af-mail-body"><pre>' + esc(body) + '</pre></div></div>';
    });
    host.innerHTML = html;
  }

  function copyCap(i, btn) {
    var text = CAPS[i].body.replace(/\{LINK\}/g, afLink());
    var done = function () {
      var o = btn.textContent; btn.textContent = 'Kopiert!'; btn.classList.add('ok');
      setTimeout(function () { btn.textContent = o; btn.classList.remove('ok'); }, 1600);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () { fb(text); done(); });
    } else { fb(text); done(); }
  }
  function fb(text) {
    var ta = document.createElement('textarea');
    ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
    document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
  }

  function initCaps() {
    var host = document.getElementById('afCapList');
    if (!host) return;
    renderCaps();
    var idEl = document.getElementById('afId'), camEl = document.getElementById('afCam');
    if (idEl) idEl.addEventListener('input', renderCaps);
    if (camEl) camEl.addEventListener('input', renderCaps);
    host.addEventListener('click', function (e) {
      var btn = e.target.closest('.af-mailcopy');
      if (!btn) return;
      if (!hasId()) {
        var warn = document.getElementById('afWarn');
        if (warn) warn.classList.add('show');
        if (idEl) idEl.focus();
        var gen = document.getElementById('generator');
        if (gen) window.scrollTo({ top: gen.offsetTop - 20, behavior: 'smooth' });
        return;
      }
      copyCap(+btn.dataset.cap, btn);
    });
  }

  function boot() { init(); initCaps(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
