/**
 * superadmin-wp-plugins-readiness-patch.js v1.0 (06.08.2026)
 *
 * Verkaufs-Checkliste pro Plugin im SuperAdmin-Plugin-Manager.
 *
 * Zeigt auf einen Blick, was einem Plugin bis zum Verkauf fehlt:
 *   ZIP hochgeladen  -> ohne ZIP kein Download + kein WP-Update
 *   DS24-Produkt     -> ohne Produkt kein Kauf, keine Lizenz, keine Verlaengerung
 *   Version gesetzt  -> Basis fuer den Update-Checker
 *
 * Rein additiv: liest nur GET /superadmin/wp-plugins (Felder existieren
 * bereits in WpPluginController::normalize) und ergaenzt die vorhandene
 * Karten-Liste #wpp-list. Kein Backend-Eingriff.
 *
 * Mobile-first: Chips umbrechen, Panel volle Breite, Badges kompakt.
 */
(function () {
  'use strict';
  if (window.__wppReadinessPatch) return;
  window.__wppReadinessPatch = true;

  var PANEL_ID = 'wpp-readiness-panel';
  var cache = null;
  var cacheAt = 0;
  var activeFilter = 'all';

  function esc(s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function list() { return document.getElementById('wpp-list'); }

  /** Bewertet ein Plugin. Bundles haben keine eigene ZIP/Version. */
  function evaluate(p) {
    var missing = [];
    if (!p.is_bundle) {
      if (!p.has_zip) missing.push('ZIP');
      if (!p.current_version) missing.push('Version');
    }
    if (!p.ds24_product_id) missing.push('DS24');

    return {
      ready: missing.length === 0 && p.status !== 'disabled',
      missing: missing,
      disabled: p.status === 'disabled'
    };
  }

  function bucketOf(ev) {
    if (ev.disabled) return 'disabled';
    if (ev.ready) return 'ready';
    if (ev.missing.indexOf('DS24') >= 0 && ev.missing.length === 1) return 'nods24';
    return 'incomplete';
  }

  async function loadPlugins(force) {
    if (!force && cache && (Date.now() - cacheAt) < 60000) return cache;
    try {
      var r = await API.get('/superadmin/wp-plugins');
      cache = (r && r.plugins) ? r.plugins : [];
      cacheAt = Date.now();
    } catch (e) {
      cache = cache || [];
    }
    return cache;
  }

  /* ── Panel oberhalb der Liste ─────────────────────────────────── */
  function chip(key, label, count, color) {
    var on = activeFilter === key;
    return '<button class="wpp-rd-chip" data-filter="' + key + '" style="' +
      'border:1px solid ' + (on ? color : '#e2e8f0') + ';' +
      'background:' + (on ? color : '#fff') + ';' +
      'color:' + (on ? '#fff' : '#475569') + ';' +
      'border-radius:999px;padding:7px 13px;font-size:12.5px;font-weight:600;' +
      'cursor:pointer;white-space:nowrap">' +
      esc(label) + ' <span style="opacity:.8">' + count + '</span></button>';
  }

  function renderPanel(plugins) {
    var l = list();
    if (!l) return;

    var counts = { all: plugins.length, ready: 0, nods24: 0, incomplete: 0, disabled: 0 };
    plugins.forEach(function (p) { counts[bucketOf(evaluate(p))]++; });

    var panel = document.getElementById(PANEL_ID);
    if (!panel) {
      panel = document.createElement('div');
      panel.id = PANEL_ID;
      panel.style.cssText = 'background:#fff;border:1px solid #e2e8f0;border-radius:10px;' +
        'padding:14px;margin:0 0 16px';
      l.parentNode.insertBefore(panel, l);
    }

    panel.innerHTML =
      '<div style="font-size:13px;font-weight:700;color:#1e293b;margin-bottom:4px">Verkaufs-Status</div>' +
      '<div style="font-size:12px;color:#94a3b8;margin-bottom:11px;line-height:1.45">' +
        'Verkaufsfertig = ZIP + DS24-Produkt + Version. Ohne DS24-Produkt entsteht kein Kauf und keine Lizenz.' +
      '</div>' +
      '<div style="display:flex;flex-wrap:wrap;gap:7px">' +
        chip('all', 'Alle', counts.all, '#475569') +
        chip('ready', '\u2713 Verkaufsfertig', counts.ready, '#16a34a') +
        chip('nods24', 'Nur DS24 fehlt', counts.nods24, '#ea580c') +
        chip('incomplete', 'Unfertig', counts.incomplete, '#dc2626') +
        (counts.disabled ? chip('disabled', 'Deaktiviert', counts.disabled, '#94a3b8') : '') +
      '</div>';

    panel.querySelectorAll('.wpp-rd-chip').forEach(function (b) {
      b.onclick = function () {
        activeFilter = b.getAttribute('data-filter');
        renderPanel(plugins);
        applyFilter(plugins);
      };
    });
  }

  /* ── Badge pro Karte ──────────────────────────────────────────── */
  function cardOf(btn) {
    var l = list();
    if (!l) return null;
    var el = btn;
    while (el && el.parentElement && el.parentElement !== l) el = el.parentElement;
    return (el && el.parentElement === l) ? el : null;
  }

  function badgeHtml(ev) {
    if (ev.disabled) {
      return '<span style="background:#f1f5f9;color:#64748b">Deaktiviert</span>';
    }
    if (ev.ready) {
      return '<span style="background:#dcfce7;color:#15803d">\u2713 Verkaufsfertig</span>';
    }
    return ev.missing.map(function (m) {
      return '<span style="background:#fee2e2;color:#b91c1c">' + esc(m) + ' fehlt</span>';
    }).join('');
  }

  function injectBadges(plugins) {
    var byId = {};
    plugins.forEach(function (p) { byId[String(p.id)] = p; });

    document.querySelectorAll('#wpp-list .wpp-edit').forEach(function (btn) {
      var id = btn.getAttribute('data-id');
      if (!id || !byId[id]) return;

      var card = cardOf(btn);
      if (!card) return;

      var old = card.querySelector('.wpp-rd-badges');
      if (old) old.remove();

      var ev = evaluate(byId[id]);
      var wrap = document.createElement('div');
      wrap.className = 'wpp-rd-badges';
      wrap.setAttribute('data-bucket', bucketOf(ev));
      wrap.style.cssText = 'display:flex;flex-wrap:wrap;gap:5px;margin:8px 0 2px';
      wrap.innerHTML = badgeHtml(ev);
      wrap.querySelectorAll('span').forEach(function (s) {
        s.style.cssText += ';border-radius:5px;padding:3px 8px;font-size:11px;font-weight:600';
      });

      card.appendChild(wrap);
    });
  }

  /* ── Filter auf die Karten anwenden ───────────────────────────── */
  function applyFilter(plugins) {
    var byId = {};
    plugins.forEach(function (p) { byId[String(p.id)] = p; });

    document.querySelectorAll('#wpp-list .wpp-edit').forEach(function (btn) {
      var id = btn.getAttribute('data-id');
      var card = cardOf(btn);
      if (!card || !id || !byId[id]) return;

      var show = activeFilter === 'all' || bucketOf(evaluate(byId[id])) === activeFilter;
      card.style.display = show ? '' : 'none';
    });
  }

  /* ── Lifecycle ────────────────────────────────────────────────── */
  var running = false;
  async function refresh(force) {
    if (running) return;
    if (!list()) return;
    if (!document.querySelector('#wpp-list .wpp-edit')) return;

    running = true;
    try {
      var plugins = await loadPlugins(force);
      if (!plugins.length) return;
      renderPanel(plugins);
      injectBadges(plugins);
      applyFilter(plugins);
    } catch (e) {
      // Fail-silent: die Plugin-Liste selbst darf davon nie betroffen sein
    } finally {
      running = false;
    }
  }

  var debounce = null;
  new MutationObserver(function () {
    clearTimeout(debounce);
    debounce = setTimeout(function () { refresh(false); }, 250);
  }).observe(document.body, { childList: true, subtree: true });

  // Nach ZIP-Upload / Release sind die Daten veraltet -> Cache verwerfen
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || !t.closest) return;
    if (t.closest('#wpp-zip-upload') || t.closest('#rls-submit')) {
      setTimeout(function () { refresh(true); }, 1200);
    }
  }, true);

  refresh(false);

  console.log('[sa-wp-plugins-readiness v1.0] ready');
})();
