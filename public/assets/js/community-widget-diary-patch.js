/**
 * community-widget-diary-patch.js v1.1 (26.07.2026)
 * Rendert das 'diary_checkin'-Widget in der Widget-Sidebar/Drawer.
 * Die Basis (community-widgets-sidebar.js) rendert unbekannte Typen als
 * <div class="cw-empty">diary_checkin</div> -> dieser Patch ersetzt den
 * Body durch Streak + Heute-Status + Gewichts-Sparkline + CTA -> /diary.
 * Daten: GET /diary/status (60s Cache). Kein MutationObserver (CPU!),
 * leichter 1s-Poll nur auf Widget-Routen, analog Basis-Pattern.
 * v1.1: Klick auf CTA schliesst den Widget-Drawer (mobile), damit die
 *       Tagebuch-Ansicht sichtbar wird.
 */
(function () {
  'use strict';

  var CACHE_MS = 60 * 1000;
  var _data = null;
  var _fetchedAt = 0;
  var _fetching = false;

  function injectCSS() {
    if (document.getElementById('gl-cwdy-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-cwdy-css';
    s.textContent =
      '.gl-cwdy-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}' +
      '.gl-cwdy-streak{font-size:15px;font-weight:800;color:#c2410c}' +
      '.gl-cwdy-state{font-size:10.5px;font-weight:700;padding:3px 8px;border-radius:999px}' +
      '.gl-cwdy-state.ok{background:#f0fdf6;color:#15803d;border:1px solid #bbf7d0}' +
      '.gl-cwdy-state.todo{background:#fff7ed;color:#c2410c;border:1px solid #fed7aa}' +
      '.gl-cwdy-svg{width:100%;height:36px;display:block;margin-bottom:4px}' +
      '.gl-cwdy-hint{font-size:10px;color:#94a3b8;margin-bottom:2px}';
    document.head.appendChild(s);
  }

  async function getData() {
    var now = Date.now();
    if (_data && (now - _fetchedAt) < CACHE_MS) return _data;
    if (_fetching) return _data;
    _fetching = true;
    try {
      var r = await API.get('/diary/status');
      _data = r || null;
      _fetchedAt = Date.now();
    } catch (e) { /* Widget bleibt im Fallback */ }
    _fetching = false;
    return _data;
  }

  function sparkline(weights) {
    if (!weights || weights.length < 2) return '';
    var w = 240, h = 36, pad = 4;
    var min = Math.min.apply(null, weights), max = Math.max.apply(null, weights);
    var span = (max - min) || 1;
    var pts = weights.map(function (v, i) {
      var x = pad + (i * (w - 2 * pad)) / (weights.length - 1);
      var y = h - pad - ((v - min) / span) * (h - 2 * pad);
      return x.toFixed(1) + ',' + y.toFixed(1);
    }).join(' ');
    return '<div class="gl-cwdy-hint">Gewicht \u00b7 letzte 7 Tage</div>' +
      '<svg class="gl-cwdy-svg" viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none">' +
      '<polyline points="' + pts + '" fill="none" stroke="#00a884" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  }

  function bodyHtml(d) {
    var streak = (d && d.streak) || 0;
    var done = !!(d && d.done_today);
    var weights = [];
    if (d && d.last7) {
      d.last7.forEach(function (e) { if (e.weight != null) weights.push(parseFloat(e.weight)); });
    }
    var state = done
      ? '<span class="gl-cwdy-state ok">\u2713 Heute erledigt</span>'
      : '<span class="gl-cwdy-state todo">Heute offen</span>';
    var cta = done ? 'Tagebuch \u00f6ffnen' : 'Jetzt einchecken (+Punkte)';
    return '<div class="gl-cwdy-top">' +
        '<span class="gl-cwdy-streak">\uD83D\uDD25 ' + streak + '</span>' + state +
      '</div>' +
      sparkline(weights) +
      '<a class="cw-cta gl-cwdy-cta" href="/diary" data-link>' + cta + '</a>';
  }

  function findPendingCards() {
    var out = [];
    document.querySelectorAll('.cw-card:not([data-gl-dy]) .cw-empty').forEach(function (empty) {
      if ((empty.textContent || '').trim() === 'diary_checkin') {
        var card = empty.closest('.cw-card');
        if (card) out.push({ card: card, empty: empty });
      }
    });
    return out;
  }

  async function tick() {
    var pending = findPendingCards();
    if (!pending.length) return;
    injectCSS();
    var d = await getData();
    // Nach dem await erneut pruefen (Sidebar koennte neu gerendert sein)
    findPendingCards().forEach(function (p) {
      p.card.setAttribute('data-gl-dy', '1');
      p.empty.outerHTML = bodyHtml(d);
    });
  }

  /* v1.1: Drawer schliessen, damit /diary sichtbar wird (mobile). */
  function closeWidgetDrawer() {
    var d = document.getElementById('cw-drawer');
    var b = document.getElementById('cw-backdrop');
    if (d) d.classList.remove('cw-d-open');
    if (b) b.classList.remove('cw-d-open');
  }

  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || !t.closest) return;
    if (t.closest('.gl-cwdy-cta')) closeWidgetDrawer();
  }, true);

  setInterval(function () {
    if (typeof State === 'undefined' || !State.user) return;
    if (typeof API === 'undefined') return;
    tick();
  }, 1000);
})();
