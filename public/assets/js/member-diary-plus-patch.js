/**
 * member-diary-plus-patch.js v1.0 (20.07.2026)
 * Additive Erweiterung des Erfolgs-Tagebuchs. Aendert weder member-diary.js
 * noch member-diary-verlauf-chart-patch.js, sondern haengt sich an dieselben
 * Verlauf-Tab-Klicks und ergaenzt/prependet nur eigene Bloecke. Fail-silent.
 *
 * Features:
 *  1) Foto-Vergleich (Vorher/Aktuell): erstes + neuestes Fortschritts-Foto
 *     nebeneinander im Verlauf-Tab. Nur wenn >=2 Fotos vorhanden.
 *  2) Trend-Rate & Prognose: kg/Woche (7-Tage-Mittel) + geschaetzte Wochen bis
 *     Zielgewicht (falls Ziel gesetzt). Wird unter die vorhandenen Trend-Karten
 *     des Chart-Patches gehaengt (oder eigenstaendig, falls Patch fehlt).
 *  3) Freeze-Chip: zeigt neben dem Streak, ob diese Woche noch ein Gnadentag
 *     verfuegbar ist (aus /diary/status .freeze). Backend: DiaryController v1.7.
 *
 * Backend unveraendert genutzt: GET /diary/entries + /diary/status.
 */
(function () {
  'use strict';

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }
  function nf(n) { return Number(n).toLocaleString('de-DE', { maximumFractionDigits: 1 }); }
  function fmtDate(s) {
    var d = new Date(s);
    return isNaN(d) ? String(s) : d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit' });
  }

  function injectStyles() {
    if (document.getElementById('gl-dyp-styles')) return;
    var css =
      '.gl-dyp-cmp{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:14px 12px;margin-bottom:12px}' +
      '.gl-dyp-cmp-h{font-size:13px;font-weight:800;color:#1e293b;margin-bottom:10px;text-align:center}' +
      '.gl-dyp-cmp-row{display:flex;gap:10px}' +
      '.gl-dyp-cmp-col{flex:1;text-align:center}' +
      '.gl-dyp-cmp-col img{width:100%;aspect-ratio:1/1;object-fit:cover;border-radius:12px;border:1px solid #e5e7eb;display:block}' +
      '.gl-dyp-cmp-lbl{font-size:11px;font-weight:700;color:#94a3b8;margin-top:6px}' +
      '.gl-dyp-cmp-date{font-size:11px;color:#cbd5e1;font-weight:600}' +
      '.gl-dyp-cmp-arrow{display:flex;align-items:center;color:#00a884;font-size:18px;font-weight:900}' +
      '.gl-dyp-rate{background:#f0fdf6;border:1px solid #bbf7d0;border-radius:14px;padding:11px 13px;margin-bottom:12px;font-size:12.5px;line-height:1.5;color:#166534;font-weight:600}' +
      '.gl-dyp-rate b{color:#065f46}' +
      '.gl-dyp-freeze{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:700;padding:5px 11px;border-radius:999px;margin-top:6px;margin-left:6px}' +
      '.gl-dyp-freeze-on{background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8}' +
      '.gl-dyp-freeze-off{background:#f8fafc;border:1px solid #e2e8f0;color:#94a3b8}';
    var s = document.createElement('style');
    s.id = 'gl-dyp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── 1) Foto-Vergleich ──
  function photoCompareHtml(entries) {
    var withPhoto = entries.filter(function (e) { return e.photo_url; });
    if (withPhoto.length < 2) return '';
    // entries kommen DESC (neu -> alt). Neuestes = [0], aeltestes = [last].
    var newest = withPhoto[0];
    var oldest = withPhoto[withPhoto.length - 1];
    return '<div class="gl-dyp-cmp">' +
      '<div class="gl-dyp-cmp-h">\uD83D\uDCF8 Dein Fortschritt im Bild</div>' +
      '<div class="gl-dyp-cmp-row">' +
        '<div class="gl-dyp-cmp-col">' +
          '<img src="' + esc(oldest.photo_url) + '" loading="lazy">' +
          '<div class="gl-dyp-cmp-lbl">Vorher</div>' +
          '<div class="gl-dyp-cmp-date">' + esc(fmtDate(oldest.entry_date)) + '</div>' +
        '</div>' +
        '<div class="gl-dyp-cmp-arrow">\u2192</div>' +
        '<div class="gl-dyp-cmp-col">' +
          '<img src="' + esc(newest.photo_url) + '" loading="lazy">' +
          '<div class="gl-dyp-cmp-lbl">Aktuell</div>' +
          '<div class="gl-dyp-cmp-date">' + esc(fmtDate(newest.entry_date)) + '</div>' +
        '</div>' +
      '</div></div>';
  }

  // ── 2) Rate + Prognose ──
  function rateHtml(entries, goal) {
    var w = entries.slice().reverse().filter(function (e) { return e.weight != null; })
      .map(function (e) { return { d: new Date(e.entry_date), w: parseFloat(e.weight) }; })
      .filter(function (p) { return !isNaN(p.d); });
    if (w.length < 2) return '';

    // kg/Woche ueber die gesamte Spanne (robuster als nur letzte 2 Punkte)
    var first = w[0], last = w[w.length - 1];
    var days = Math.max(1, (last.d - first.d) / 86400000);
    var perWeek = ((last.w - first.w) / days) * 7;
    var absWeek = Math.abs(perWeek);
    if (absWeek < 0.02) return ''; // praktisch kein Trend -> nichts anzeigen

    var dir = perWeek < 0 ? 'ab' : 'zu';
    var line = 'Aktuelles Tempo: <b>' + nf(absWeek) + ' kg/Woche</b> (' + dir + 'nehmend).';

    // Prognose bis Zielgewicht
    if (goal && goal.target_weight != null && last.w != null) {
      var remaining = last.w - parseFloat(goal.target_weight);
      // Nur sinnvoll, wenn Trend in Zielrichtung zeigt
      var towardGoal = (remaining > 0 && perWeek < 0) || (remaining < 0 && perWeek > 0);
      if (towardGoal && absWeek > 0.02) {
        var weeks = Math.abs(remaining) / absWeek;
        if (weeks >= 0.5 && weeks < 260) {
          var eta = new Date(last.d.getTime() + weeks * 7 * 86400000);
          var etaStr = eta.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: '2-digit' });
          line += ' In diesem Tempo erreichst du dein Ziel in <b>~' + Math.round(weeks) +
            ' Woche' + (Math.round(weeks) === 1 ? '' : 'n') + '</b> (ca. ' + etaStr + ').';
        }
      } else if (!towardGoal) {
        line += ' Der Trend zeigt gerade von deinem Ziel weg \u2014 dranbleiben lohnt sich. \uD83D\uDCAA';
      }
    }
    return '<div class="gl-dyp-rate">\uD83D\uDCC9 ' + line + '</div>';
  }

  async function enhanceVerlauf() {
    injectStyles();
    var body = document.getElementById('gl-dy-body');
    if (!body) return;
    // Doppel-Insert vermeiden
    if (body.querySelector('.gl-dyp-cmp') || body.querySelector('.gl-dyp-rate')) return;

    var entries = [], goal = null;
    try {
      var r = await API.get('/diary/entries?limit=60');
      entries = (r && r.entries) || [];
    } catch (e) { return; }
    try {
      var st = await API.get('/diary/status');
      goal = (st && st.goal) || null;
    } catch (e) {}
    if (!entries.length) return;

    // Foto-Vergleich ganz oben, Rate direkt darunter.
    var cmp = photoCompareHtml(entries);
    var rate = rateHtml(entries, goal);
    if (!cmp && !rate) return;

    // Nach dem ersten Chart-/Info-Block einfuegen, sonst an den Anfang.
    var anchor = body.querySelector('.gl-dvc-chart-card, .gl-dy-card');
    var html = cmp + rate;
    if (anchor && anchor.parentNode) {
      anchor.insertAdjacentHTML('afterend', html);
    } else {
      body.insertAdjacentHTML('afterbegin', html);
    }
  }

  // ── 3) Freeze-Chip am Streak ──
  async function addFreezeChip() {
    var box = document.getElementById('gl-dy-streak-box');
    if (!box || box.querySelector('.gl-dyp-freeze')) return;
    try {
      var st = await API.get('/diary/status');
      var f = st && st.freeze;
      if (!f) return;
      // Nur anzeigen, wenn ueberhaupt eine Serie laeuft (sonst irrelevant)
      if (!st.streak || st.streak < 2) return;
      var chip = f.available
        ? '<span class="gl-dyp-freeze gl-dyp-freeze-on" title="Ein verpasster Tag pro Woche unterbricht deine Serie nicht.">\u2744\uFE0F Gnadentag frei</span>'
        : '<span class="gl-dyp-freeze gl-dyp-freeze-off" title="Diese Woche bereits genutzt \u2014 ab Montag wieder verfuegbar.">\u2744\uFE0F Gnadentag genutzt</span>';
      box.insertAdjacentHTML('beforeend', chip);
    } catch (e) {}
  }

  function isVerlaufActive() {
    return !!document.querySelector('.gl-dy-tab.on[data-t="verlauf"]');
  }

  function attachHook() {
    if (document.__glDypHook) return;
    document.__glDypHook = true;
    document.addEventListener('click', function (ev) {
      var t = ev.target && ev.target.closest ? ev.target.closest('.gl-dy-tab[data-t="verlauf"]') : null;
      if (!t) return;
      // Nach dem Chart-Patch (der bei 40ms/400ms rendert) laufen -> 600ms.
      setTimeout(function () { if (isVerlaufActive()) enhanceVerlauf(); }, 600);
    }, true);

    // Freeze-Chip: erscheint wenn die Streak-Box da ist (Check-in-Tab / Load).
    var tries = 0;
    (function pollChip() {
      if (document.getElementById('gl-dy-streak-box')) { addFreezeChip(); }
      if (tries++ < 30) setTimeout(pollChip, 400);
    })();

    console.log('[member-diary-plus v1.0] active');
  }

  attachHook();

  // Deep-Link: Verlauf bereits offen -> einmal erweitern.
  var t2 = 0;
  (function bootOnce() {
    if (isVerlaufActive() && document.getElementById('gl-dy-body')) {
      setTimeout(enhanceVerlauf, 600);
      return;
    }
    if (t2++ < 25) setTimeout(bootOnce, 250);
  })();
})();
