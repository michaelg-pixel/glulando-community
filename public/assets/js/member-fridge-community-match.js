/**
 * member-fridge-community-match.js v1.0 (25.07.2026)
 *
 * Idee 4/7: verbindet den Kuehlschrank-Check mit den gesammelten
 * Community-Rezepten. Nach einem Scan wird zusaetzlich zu den KI-Rezepten
 * (member-fridge-recipes.js) gezeigt, welche ECHTEN Tagesrezepte man mit den
 * erkannten Lebensmitteln kochen kann — inkl. fehlender Zutaten.
 *
 * Rein additiv: weder member-fridge-scan.js noch member-fridge-recipes.js
 * werden veraendert. API.post wird erneut umhuellt (Wrapper-Kette, jeder
 * Wrapper ruft den vorherigen auf). Backend: POST /recipes/match
 * (deterministisch, kein AI-Call).
 *
 * Kein MutationObserver (Projekt-Regel). Mobile-first, gl-Praefix.
 */
(function () {
  'use strict';

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }

  function injectStyles() {
    if (document.getElementById('gl-fcm-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-fcm-css';
    s.textContent =
      '.gl-fcm-wrap{margin-top:18px}' +
      '.gl-fcm-h{font-size:15px;font-weight:800;color:var(--text,#1e293b);margin-bottom:4px;display:flex;align-items:center;gap:7px}' +
      '.gl-fcm-sub{font-size:12px;color:var(--text-muted,#94a3b8);margin-bottom:10px;line-height:1.45}' +
      '.gl-fcm-card{background:#f0fdf4;border:1px solid #d1fae5;border-radius:13px;padding:11px 13px;margin-bottom:9px}' +
      '.gl-fcm-t{font-size:14px;font-weight:700;color:#065f46;line-height:1.3}' +
      '.gl-fcm-bar{height:6px;border-radius:4px;background:#dcfce7;margin:7px 0 5px;overflow:hidden}' +
      '.gl-fcm-fill{height:100%;background:#059669;border-radius:4px}' +
      '.gl-fcm-meta{font-size:12px;color:#047857;font-weight:700}' +
      '.gl-fcm-miss{font-size:12px;color:#92400e;margin-top:5px;line-height:1.45}' +
      '@media(max-width:480px){.gl-fcm-card{padding:10px}}';
    document.head.appendChild(s);
  }

  function render(list) {
    var results = document.getElementById('fs-results');
    if (!results) return;
    var old = results.querySelector('.gl-fcm-wrap');
    if (old) old.remove();
    if (!list || !list.length) return;

    injectStyles();
    var html = list.map(function (m) {
      var pct = Math.max(0, Math.min(100, parseInt(m.percent, 10) || 0));
      var miss = (m.missing && m.missing.length)
        ? '<div class="gl-fcm-miss">\uD83D\uDED2 Es fehlt noch: ' + m.missing.map(esc).join(', ') + '</div>'
        : '<div class="gl-fcm-miss" style="color:#047857;">\u2705 Du hast alles da!</div>';
      return '<div class="gl-fcm-card">' +
        '<div class="gl-fcm-t">' + esc(m.title) + '</div>' +
        '<div class="gl-fcm-bar"><div class="gl-fcm-fill" style="width:' + pct + '%"></div></div>' +
        '<div class="gl-fcm-meta">' + m.have + ' von ' + m.total + ' Zutaten (' + pct + '%)' +
        (m.kcal ? ' \u00B7 ca. ' + m.kcal + ' kcal/Portion' : '') + '</div>' +
        miss + '</div>';
    }).join('');

    var wrap = document.createElement('div');
    wrap.className = 'gl-fcm-wrap';
    wrap.innerHTML =
      '<div class="gl-fcm-h">\uD83C\uDF73 Das kannst du aus unseren Rezepten kochen</div>' +
      '<div class="gl-fcm-sub">Echte Rezepte aus der Community \u2014 abgeglichen mit deinen Lebensmitteln.</div>' +
      html;

    var again = document.getElementById('fs-again');
    if (again && again.parentNode === results) results.insertBefore(wrap, again);
    else results.appendChild(wrap);
  }

  function requestMatch(items) {
    if (!items || !items.length) return;
    if (typeof API === 'undefined' || !API.post) return;
    var names = [];
    items.forEach(function (it) {
      var n = it && it.name ? it.name : it;
      if (n) names.push(String(n));
    });
    if (!names.length) return;

    API.post('/recipes/match', { items: names }).then(function (r) {
      if (r && r.matches) setTimeout(function () { render(r.matches); }, 150);
    }).catch(function () { /* still: Feature ist optional */ });
  }

  /* API.post umhuellen — Wrapper-Kette, Original bleibt unangetastet. */
  function hookApi() {
    if (typeof API === 'undefined' || !API.post || !API.get) return setTimeout(hookApi, 250);
    if (API.__fcmHooked) return;

    var _post = API.post.bind(API);
    API.post = function (path, body) {
      var p = _post(path, body);
      if (String(path) === '/fridge-scan' && p && typeof p.then === 'function') {
        p.then(function (r) {
          if (r && r.items) requestMatch(r.items);
        }).catch(function () {});
      }
      return p;
    };

    // Nach Reload: heutiges Ergebnis wird aus /fridge-scan/status wiederhergestellt.
    var _get = API.get.bind(API);
    API.get = function (path) {
      var p = _get(path);
      if (String(path) === '/fridge-scan/status' && p && typeof p.then === 'function') {
        p.then(function (st) {
          if (st && st.today_result && st.today_result.items) {
            setTimeout(function () { requestMatch(st.today_result.items); }, 400);
          }
        }).catch(function () {});
      }
      return p;
    };

    API.__fcmHooked = true;
    console.log('[gl-fridge-match] v1.0 hooks active');
  }

  hookApi();
})();
