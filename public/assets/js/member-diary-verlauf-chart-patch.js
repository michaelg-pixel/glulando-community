/**
 * member-diary-verlauf-chart-patch.js v1.1 (20.07.2026)
 * Wertet den "Verlauf"-Tab des Erfolgs-Tagebuchs grafisch auf.
 * Haengt sich an die Verlauf-Tab-Klicks (member-diary.js bleibt unveraendert)
 * und ersetzt den Body-Inhalt durch die neue Grafik. Neu:
 *  1) Ansprechender Gewichts-Chart (Flaeche + Gradient + Punkte + Y-Achse +
 *     Start-/Ziel-Referenzlinien). Farbe richtungsabhaengig: gruen = Richtung
 *     Ziel, rot = Gegenrichtung. Faellt auf neutral zurueck, wenn kein Ziel.
 *  2) Trend-Karte: Gesamtveraenderung + letzte 7 Tage, farbcodiert.
 *  3) Ohne Gewichtsdaten: einladende Hinweiskarte (statt leer).
 *  4) Bestehende Eintragsliste + Teilen-Buttons bleiben erhalten.
 * v1.1: Hinweiskarte bei 0 Gewichten + doppeltes Render (Race mit internem
 *       async renderVerlauf abgefangen).
 * Backend unveraendert: GET /diary/entries + /diary/status + /diary/week-summary.
 * Fail-silent.
 */
(function () {
  'use strict';

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }
  function nf(n) { return Number(n).toLocaleString('de-DE', { maximumFractionDigits: 1 }); }

  function injectStyles() {
    if (document.getElementById('gl-dvc-styles')) return;
    var css =
      '.gl-dvc-chart-card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:14px 12px 10px;margin-bottom:12px}' +
      '.gl-dvc-chart-head{display:flex;justify-content:space-between;align-items:baseline;margin-bottom:6px;padding:0 2px}' +
      '.gl-dvc-chart-title{font-size:13px;font-weight:800;color:#1e293b}' +
      '.gl-dvc-chart-cur{font-size:13px;font-weight:800;color:#00a884}' +
      '.gl-dvc-svg{width:100%;height:auto;display:block;touch-action:pan-y}' +
      '.gl-dvc-legend{display:flex;flex-wrap:wrap;gap:10px;justify-content:center;font-size:10.5px;color:#94a3b8;font-weight:600;margin-top:6px}' +
      '.gl-dvc-legend span{display:inline-flex;align-items:center;gap:4px}' +
      '.gl-dvc-legend i{width:14px;height:0;border-top-width:2px;border-top-style:solid;display:inline-block}' +
      '.gl-dvc-trend{display:flex;gap:8px;margin-bottom:12px}' +
      '.gl-dvc-trend-box{flex:1;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:11px 12px;text-align:center}' +
      '.gl-dvc-trend-lbl{font-size:10.5px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.3px}' +
      '.gl-dvc-trend-val{font-size:19px;font-weight:900;margin-top:3px;line-height:1.1}' +
      '.gl-dvc-trend-sub{font-size:10.5px;color:#94a3b8;font-weight:600;margin-top:2px}' +
      '.gl-dvc-down{color:#00a884}.gl-dvc-up{color:#ef4444}.gl-dvc-flat{color:#64748b}' +
      '.gl-dvc-ki{background:#f0fdf6;border:1px solid #bbf7d0;border-radius:14px;padding:12px 13px;margin-bottom:12px;font-size:13px;line-height:1.5;color:#166534}' +
      '.gl-dvc-ki-badge{display:inline-block;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;background:#dcfce7;color:#15803d;padding:2px 8px;border-radius:6px;margin-bottom:6px}' +
      '@media(max-width:400px){.gl-dvc-trend-val{font-size:17px}}';
    var s = document.createElement('style');
    s.id = 'gl-dvc-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // Baut den Gewichts-Chart als SVG. pts: [{d:Date-label, w:Number}], aufsteigend.
  function weightChart(pts, goal) {
    var W = 600, H = 200, padL = 40, padR = 14, padT = 14, padB = 26;
    var ws = pts.map(function (p) { return p.w; });
    var lo = Math.min.apply(null, ws), hi = Math.max.apply(null, ws);
    // Ziel-/Startlinie in die Skala einbeziehen
    var start = goal && goal.start_weight != null ? +goal.start_weight : null;
    var target = goal && goal.target_weight != null ? +goal.target_weight : null;
    if (start != null) { lo = Math.min(lo, start); hi = Math.max(hi, start); }
    if (target != null) { lo = Math.min(lo, target); hi = Math.max(hi, target); }
    var span = (hi - lo) || 1;
    lo -= span * 0.12; hi += span * 0.12; span = hi - lo;

    var plotW = W - padL - padR, plotH = H - padT - padB;
    function X(i) { return padL + (i * plotW) / Math.max(pts.length - 1, 1); }
    function Y(v) { return padT + plotH - ((v - lo) / span) * plotH; }

    // Richtung: nimmt Ziel als Referenz. Sinkt Richtung Ziel -> gruen.
    var first = ws[0], last = ws[ws.length - 1];
    var line = '#00a884', fillHex = '#00a884';
    if (target != null) {
      var towardGoal = Math.abs(last - target) <= Math.abs(first - target);
      if (!towardGoal) { line = '#ef4444'; fillHex = '#ef4444'; }
    } else if (last > first) { line = '#f59e0b'; fillHex = '#f59e0b'; }

    var lineD = '', areaD = '';
    pts.forEach(function (p, i) {
      var x = X(i).toFixed(1), y = Y(p.w).toFixed(1);
      lineD += (i ? 'L' : 'M') + x + ',' + y + ' ';
      areaD += (i ? 'L' : 'M') + x + ',' + y + ' ';
    });
    areaD += 'L' + X(pts.length - 1).toFixed(1) + ',' + (padT + plotH) +
             ' L' + X(0).toFixed(1) + ',' + (padT + plotH) + ' Z';

    // Y-Achsen-Ticks (3 Stueck)
    var ticks = '';
    for (var t = 0; t <= 2; t++) {
      var v = lo + (span * t) / 2;
      var y = Y(v).toFixed(1);
      ticks += '<line x1="' + padL + '" y1="' + y + '" x2="' + (W - padR) + '" y2="' + y +
        '" stroke="#f1f5f9" stroke-width="1"/>' +
        '<text x="' + (padL - 6) + '" y="' + (+y + 3.5) + '" text-anchor="end" font-size="9.5" fill="#94a3b8">' +
        nf(v) + '</text>';
    }

    // Referenzlinien Start/Ziel
    var refs = '';
    if (start != null) {
      var ys = Y(start).toFixed(1);
      refs += '<line x1="' + padL + '" y1="' + ys + '" x2="' + (W - padR) + '" y2="' + ys +
        '" stroke="#cbd5e1" stroke-width="1.2" stroke-dasharray="4 4"/>' +
        '<text x="' + (W - padR) + '" y="' + (+ys - 4) + '" text-anchor="end" font-size="9" fill="#94a3b8">Start ' + nf(start) + '</text>';
    }
    if (target != null) {
      var yt = Y(target).toFixed(1);
      refs += '<line x1="' + padL + '" y1="' + yt + '" x2="' + (W - padR) + '" y2="' + yt +
        '" stroke="#00a884" stroke-width="1.2" stroke-dasharray="5 4"/>' +
        '<text x="' + (W - padR) + '" y="' + (+yt - 4) + '" text-anchor="end" font-size="9" fill="#00a884" font-weight="700">Ziel ' + nf(target) + '</text>';
    }

    // Datenpunkte + letzter Punkt hervorgehoben
    var dots = '';
    pts.forEach(function (p, i) {
      var isLast = i === pts.length - 1;
      dots += '<circle cx="' + X(i).toFixed(1) + '" cy="' + Y(p.w).toFixed(1) + '" r="' +
        (isLast ? 4 : 2.6) + '" fill="' + (isLast ? line : '#fff') + '" stroke="' + line +
        '" stroke-width="' + (isLast ? 0 : 2) + '"/>';
    });

    // X-Achsen-Labels (erstes, mittleres, letztes)
    var xl = '';
    [0, Math.floor((pts.length - 1) / 2), pts.length - 1].forEach(function (i, k, arr) {
      if (arr.indexOf(i) !== k) return; // Duplikate vermeiden
      var anchor = i === 0 ? 'start' : (i === pts.length - 1 ? 'end' : 'middle');
      xl += '<text x="' + X(i).toFixed(1) + '" y="' + (H - 8) + '" text-anchor="' + anchor +
        '" font-size="9.5" fill="#94a3b8">' + esc(pts[i].d) + '</text>';
    });

    var gid = 'gl-dvc-grad-' + Math.floor(Math.random() * 1e6);
    return '<svg class="gl-dvc-svg" viewBox="0 0 ' + W + ' ' + H + '" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Gewichtsverlauf">' +
      '<defs><linearGradient id="' + gid + '" x1="0" y1="0" x2="0" y2="1">' +
      '<stop offset="0%" stop-color="' + fillHex + '" stop-opacity="0.16"/>' +
      '<stop offset="100%" stop-color="' + fillHex + '" stop-opacity="0"/></linearGradient></defs>' +
      ticks + refs +
      '<path d="' + areaD + '" fill="url(#' + gid + ')"/>' +
      '<path d="' + lineD + '" fill="none" stroke="' + line + '" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>' +
      dots + xl +
      '</svg>';
  }

  function trendCards(pts, goal) {
    var ws = pts.map(function (p) { return p.w; });
    var first = ws[0], last = ws[ws.length - 1];
    var totalDelta = last - first;
    // Letzte 7 Tage
    var weekPts = pts.slice(-Math.min(pts.length, 7));
    var weekDelta = weekPts.length >= 2 ? weekPts[weekPts.length - 1].w - weekPts[0].w : 0;

    // Bei Zunehm-Ziel (target > start) ist "hoch" gut -> Farben invertieren.
    var gainGoal = goal && goal.start_weight != null && goal.target_weight != null &&
      (+goal.target_weight > +goal.start_weight);
    function cls(delta) {
      if (Math.abs(delta) < 0.05) return 'gl-dvc-flat';
      var good = gainGoal ? (delta > 0) : (delta < 0);
      return good ? 'gl-dvc-down' : 'gl-dvc-up';
    }
    function fmt(delta) {
      var sign = delta > 0.05 ? '+' : (delta < -0.05 ? '\u2212' : '\u00B1');
      return sign + nf(Math.abs(delta)) + ' kg';
    }

    return '<div class="gl-dvc-trend">' +
      '<div class="gl-dvc-trend-box"><div class="gl-dvc-trend-lbl">Gesamt</div>' +
        '<div class="gl-dvc-trend-val ' + cls(totalDelta) + '">' + fmt(totalDelta) + '</div>' +
        '<div class="gl-dvc-trend-sub">seit Start</div></div>' +
      '<div class="gl-dvc-trend-box"><div class="gl-dvc-trend-lbl">7 Tage</div>' +
        '<div class="gl-dvc-trend-val ' + cls(weekDelta) + '">' + fmt(weekDelta) + '</div>' +
        '<div class="gl-dvc-trend-sub">letzte Woche</div></div>' +
      (goal && goal.progress_pct != null
        ? '<div class="gl-dvc-trend-box"><div class="gl-dvc-trend-lbl">Ziel</div>' +
          '<div class="gl-dvc-trend-val gl-dvc-down">' + (goal.progress_pct | 0) + '%</div>' +
          '<div class="gl-dvc-trend-sub">geschafft</div></div>'
        : '') +
    '</div>';
  }

  // KI-Analyse (fail-silent): nutzt /diary/week-summary (bereits gecacht).
  async function loadKiAnalysis(boxId) {
    var box = document.getElementById(boxId);
    if (!box) return;
    try {
      var r = await API.get('/diary/week-summary');
      if (r && r.summary) {
        box.innerHTML = '<span class="gl-dvc-ki-badge">KI-Verlaufsanalyse</span>' +
          '<div style="white-space:pre-wrap">' + esc(r.summary) + '</div>';
        box.style.display = '';
      } else {
        box.style.display = 'none';
      }
    } catch (e) { box.style.display = 'none'; }
  }

  async function renderVerlauf() {
    injectStyles();
    var b = document.getElementById('gl-dy-body');
    if (!b) return;
    b.innerHTML = '<div class="gl-dvc-chart-card"><div style="text-align:center;color:#94a3b8;font-size:13px;padding:24px">L\u00e4dt \u2026</div></div>';

    var entries = [], goal = null;
    try {
      var r = await API.get('/diary/entries?limit=60');
      entries = (r && r.entries) || [];
    } catch (e) {}
    try {
      var st = await API.get('/diary/status');
      goal = (st && st.goal) || null;
    } catch (e) {}

    if (!entries.length) {
      b.innerHTML = '<div class="gl-dvc-chart-card"><div style="text-align:center;color:#94a3b8;font-size:13px;padding:24px">' +
        'Noch keine Eintr\u00e4ge \u2014 starte mit deinem ersten Check-in!</div></div>';
      return;
    }

    // Gewichtsverlauf aufsteigend, nur mit Gewicht
    var wEntries = entries.slice().reverse().filter(function (e) { return e.weight != null; });
    var pts = wEntries.map(function (e) {
      var d = new Date(e.entry_date);
      return {
        d: isNaN(d) ? String(e.entry_date) : d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }),
        w: parseFloat(e.weight)
      };
    });

    var html = '';
    if (pts.length >= 2) {
      var cur = pts[pts.length - 1].w;
      html += '<div class="gl-dvc-chart-card">' +
        '<div class="gl-dvc-chart-head"><span class="gl-dvc-chart-title">\uD83D\uDCC8 Gewichtsverlauf</span>' +
        '<span class="gl-dvc-chart-cur">Aktuell ' + nf(cur) + ' kg</span></div>' +
        weightChart(pts, goal) +
        '<div class="gl-dvc-legend">' +
          '<span><i style="border-color:#00a884"></i>Verlauf</span>' +
          (goal && goal.target_weight != null ? '<span><i style="border-color:#00a884;border-top-style:dashed"></i>Ziel</span>' : '') +
          (goal && goal.start_weight != null ? '<span><i style="border-color:#cbd5e1;border-top-style:dashed"></i>Start</span>' : '') +
        '</div></div>';
      html += trendCards(pts, goal);
    } else if (pts.length === 1) {
      html += '<div class="gl-dvc-chart-card"><div class="gl-dvc-chart-head">' +
        '<span class="gl-dvc-chart-title">\uD83D\uDCC8 Gewichtsverlauf</span></div>' +
        '<div style="text-align:center;color:#64748b;font-size:13px;padding:14px 6px">' +
        'Aktuell <b>' + nf(pts[0].w) + ' kg</b>. Ab dem zweiten Wiege-Eintrag siehst du hier deinen grafischen Verlauf. \uD83D\uDCAA</div></div>';
    } else {
      // Noch keine Gewichts-Eintraege: einladende Hinweiskarte statt leer.
      html += '<div class="gl-dvc-chart-card" style="text-align:center;padding:22px 16px">' +
        '<div style="font-size:34px;line-height:1">\uD83D\uDCC8</div>' +
        '<div style="font-size:15px;font-weight:800;color:#1e293b;margin-top:6px">Dein Gewichtsverlauf</div>' +
        '<div style="font-size:13px;color:#64748b;line-height:1.5;margin-top:6px">' +
        'Trage beim Check-in dein Gewicht ein \u2014 sobald du dich <b>2\u00d7 gewogen</b> hast, ' +
        'erscheint hier deine grafische Kurve mit Trend und Ziel-Linie. \uD83D\uDCAA</div></div>';
    }

    // KI-Analyse-Platzhalter (lazy)
    html += '<div class="gl-dvc-ki" id="gl-dvc-ki" style="display:none"></div>';

    // Eintragsliste (wie im Original) + Teilen-Buttons
    var moods = ['', '\uD83D\uDE14', '\uD83D\uDE15', '\uD83D\uDE10', '\uD83D\uDE42', '\uD83D\uDE04'];
    html += '<div class="gl-dy-card">' + entries.map(function (e) {
      var d = new Date(e.entry_date);
      var date = isNaN(d) ? esc(e.entry_date) : d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' });
      var meta = [];
      if (e.weight != null) meta.push(parseFloat(e.weight).toLocaleString('de-DE') + ' kg');
      if (e.mood) meta.push(moods[e.mood] || '');
      if (e.sleep) meta.push('\uD83D\uDE34' + e.sleep);
      var canShare = e.q_good || e.nsv;
      var share = '';
      if (canShare) {
        var label = e.shared_post_id ? '\uD83D\uDD04 Update teilen' : '\uD83C\uDF89 Teilen (+5 P.)';
        share = '<button class="gl-dy-share" data-share="' + e.id + '" data-photo="' + (e.photo_url ? '1' : '0') + '">' + label + '</button>';
      } else if (e.shared_post_id) {
        share = '<span class="gl-dy-shared">\u2713 In der Community geteilt</span>';
      }
      return '<div class="gl-dy-entry">' +
        '<div class="gl-dy-e-head"><span>' + date + '</span><span class="gl-dy-e-meta">' + meta.join(' \u00b7 ') + '</span></div>' +
        (e.q_good ? '<div class="gl-dy-e-txt">\u2705 ' + esc(e.q_good) + '</div>' : '') +
        (e.nsv ? '<div class="gl-dy-e-nsv">\uD83C\uDFC6 ' + esc(e.nsv) + '</div>' : '') +
        (e.q_bad ? '<div class="gl-dy-e-txt">\u26A0\uFE0F ' + esc(e.q_bad) + '</div>' : '') +
        (e.photo_url ? '<img class="gl-dy-e-photo" src="' + esc(e.photo_url) + '" loading="lazy">' : '') +
        share +
      '</div>';
    }).join('') + '</div>';

    b.innerHTML = html;

    b.querySelectorAll('.gl-dy-share[data-share]').forEach(function (btn) {
      btn.onclick = function () {
        shareFallback(parseInt(btn.dataset.share, 10), btn, btn.dataset.photo === '1');
      };
    });

    // KI-Analyse nachladen (nur wenn genug Daten)
    if (pts.length >= 2) loadKiAnalysis('gl-dvc-ki');
  }

  async function shareFallback(entryId, btn, hasPhoto) {
    var includePhoto = false;
    if (hasPhoto) includePhoto = confirm('M\u00f6chtest du dein Fortschritts-Foto mit teilen?\n\nOK = mit Foto\nAbbrechen = ohne Foto');
    var prev = btn ? btn.textContent : '';
    if (btn) { btn.disabled = true; btn.textContent = 'Teilt \u2026'; }
    try {
      var r = await API.post('/diary/share', { entry_id: entryId, include_photo: includePhoto });
      if (typeof Toast !== 'undefined') Toast.success((r && r.message) || 'Geteilt!');
      if (btn) { btn.disabled = false; btn.textContent = '\uD83D\uDD04 Update teilen'; }
    } catch (e) {
      if (typeof Toast !== 'undefined') Toast.error((e && e.message) || 'Teilen fehlgeschlagen');
      if (btn) { btn.disabled = false; btn.textContent = prev || 'Teilen'; }
    }
  }

  // member-diary.js ruft sein internes renderVerlauf() direkt (Closure) auf,
  // nicht ueber window.GlDiary. Wir haengen uns daher an die Verlauf-Tab-Klicks
  // und ersetzen den Body-Inhalt nach dem internen Render. Delegierter Listener.
  function isVerlaufActive() {
    return !!document.querySelector('.gl-dy-tab.on[data-t="verlauf"]');
  }

  function attachTabHook() {
    if (document.__glDvcTabHook) return;
    document.__glDvcTabHook = true;
    document.addEventListener('click', function (ev) {
      var t = ev.target && ev.target.closest ? ev.target.closest('.gl-dy-tab[data-t="verlauf"]') : null;
      if (!t) return;
      // Das interne renderVerlauf() laedt async und fuellt den Body evtl. erst
      // nach kurzer Zeit. Wir rendern deshalb sofort UND nach 400ms nochmal,
      // damit unsere Version das Original zuverlaessig ersetzt.
      setTimeout(function () { if (isVerlaufActive()) renderVerlauf(); }, 40);
      setTimeout(function () { if (isVerlaufActive()) renderVerlauf(); }, 400);
    }, true);
    console.log('[member-diary-verlauf-chart v1.1] tab hook active');
  }

  attachTabHook();

  // Deep-Link-Fall: Verlauf-Tab bereits aktiv -> einmal rendern.
  var tries = 0;
  (function bootOnce() {
    if (isVerlaufActive() && document.getElementById('gl-dy-body')) {
      renderVerlauf();
      return;
    }
    if (tries++ < 25) setTimeout(bootOnce, 200);
  })();
})();
