/**
 * member-space-tools.js v2.0
 * v2.0: + Direkte Tool↔Space-Zuordnung (generated_tools.space_id).
 *       - Legacy: space_type=resources + Slug "tools-{cat}" → Grid sofort
 *         (Kategorie + zugeordnete Tools, Backend OR-Filter).
 *       - Neu: JEDER resources-Space wird per API geprueft
 *         (/community/tools?space_id=X). Hat er zugeordnete Tools → Grid,
 *         sonst normaler Feed (kein Flicker, Probe laeuft vor dem Rendern).
 * v1.0: Kategorie-Grid fuer "tools-" Spaces.
 *
 * Haengt sich NACH member-wa-space-feed.js in WaContent.open ein.
 */
(function () {
'use strict';

function isResources(s) {
  return !!s && (s.space_type || '').toLowerCase() === 'resources';
}

function isLegacyToolSpace(s) {
  return isResources(s) && (s.slug || '').toLowerCase().indexOf('tools-') === 0;
}

function categoryFromSlug(slug) {
  return (slug || '').toLowerCase().replace(/^tools-/, '') || 'allgemein';
}

function esc(str) {
  if (str == null) return '';
  var d = document.createElement('div');
  d.textContent = String(str);
  return d.innerHTML;
}

function buildQuery(s) {
  var q = 'space_id=' + encodeURIComponent(s.id || 0);
  if (isLegacyToolSpace(s)) q += '&category=' + encodeURIComponent(categoryFromSlug(s.slug));
  return q;
}

function waitHook() {
  if (typeof WaContent === 'undefined' || !WaContent.open) {
    return setTimeout(waitHook, 200);
  }
  var _prev = WaContent.open;
  WaContent.open = function (item) {
    var s = item && item.raw ? item.raw : null;
    if (item && item.type === 'space' && isResources(s)) {
      if (isLegacyToolSpace(s)) { openToolSpace(item, null); return; }
      // Nicht-Legacy resources-Space: erst pruefen ob Tools zugeordnet sind
      var self = this;
      API.get('/community/tools?' + buildQuery(s)).then(function (r) {
        var tools = (r && r.tools) ? r.tools : [];
        if (tools.length) openToolSpace(item, tools);
        else _prev.call(WaContent, item);
      }).catch(function () { _prev.call(WaContent, item); });
      return;
    }
    _prev.call(WaContent, item);
  };
}
waitHook();

function openToolSpace(item, preloadedTools) {
  var ct = document.getElementById('wa-ct');
  if (!ct) return;
  var w = document.getElementById('wa-welcome');
  if (w) w.style.display = 'none';

  var s = item.raw || {};
  var col = s.color || '#6366F1';
  var icon = s.icon || '\uD83D\uDEE0\uFE0F';

  ct.innerHTML =
    '<div class="wa-ct-head"><button class="wa-back" id="wast-back">&#8592;</button>' +
    '<div class="wa-ct-head-av" style="border-radius:12px;background:' + col + '18;font-size:22px;display:flex;align-items:center;justify-content:center">' + esc(icon) + '</div>' +
    '<div class="wa-ct-head-info"><div class="wa-ct-head-name">' + esc(s.name || 'Tools') + '</div>' +
    '<div class="wa-ct-head-sub">' + esc(s.description ? s.description : 'Waehle ein Tool') + '</div></div></div>' +
    '<div class="wa-ct-body wfc-scroll" id="wast-body" style="padding:14px 12px">' +
    '<div id="wast-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px">' +
    '<div style="grid-column:1/-1;text-align:center;padding:30px;opacity:.45">Lade Tools...</div>' +
    '</div></div>';

  document.getElementById('wast-back')?.addEventListener('click', function () {
    document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
  });

  if (preloadedTools) renderGrid(preloadedTools, col);
  else loadTools(s, col);
}

async function loadTools(s, col) {
  try {
    var r = await API.get('/community/tools?' + buildQuery(s));
    renderGrid((r && r.tools) ? r.tools : [], col);
  } catch (e) {
    var grid = document.getElementById('wast-grid');
    if (grid) grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:40px;opacity:.45">Fehler beim Laden.</div>';
  }
}

function renderGrid(tools, col) {
  var grid = document.getElementById('wast-grid');
  if (!grid) return;
  if (!tools.length) {
    grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:40px;opacity:.45">' +
      '<div style="font-size:32px;margin-bottom:6px">\uD83D\uDEE0\uFE0F</div>Noch keine Tools in diesem Space.</div>';
    return;
  }
  grid.innerHTML = tools.map(function (t) {
    var title = esc((t.title || 'Tool').substring(0, 60));
    var desc = esc((t.description || '').substring(0, 70));
    return '<div class="wast-card" data-id="' + t.id + '" style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px;cursor:pointer;transition:box-shadow .2s,transform .2s;min-height:120px;display:flex;flex-direction:column;gap:6px">' +
      '<div style="width:42px;height:42px;border-radius:11px;background:' + col + '18;display:flex;align-items:center;justify-content:center;font-size:22px">\uD83D\uDEE0\uFE0F</div>' +
      '<div style="font-weight:600;font-size:.9rem;line-height:1.25">' + title + '</div>' +
      (desc ? '<div style="font-size:.75rem;color:#6b7280;line-height:1.3">' + desc + '</div>' : '') +
      '</div>';
  }).join('');

  grid.querySelectorAll('.wast-card').forEach(function (card) {
    card.addEventListener('click', function () { openToolOverlay(card.dataset.id); });
    card.addEventListener('mouseover', function () { card.style.boxShadow = '0 4px 14px rgba(0,0,0,.10)'; card.style.transform = 'translateY(-2px)'; });
    card.addEventListener('mouseout', function () { card.style.boxShadow = 'none'; card.style.transform = 'none'; });
  });
}

function openToolOverlay(id) {
  var url = location.origin + '/tool/' + id;
  var ov = document.createElement('div');
  ov.id = 'wast-overlay';
  ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000;display:flex;flex-direction:column;padding:0';
  ov.innerHTML =
    '<div style="background:#fff;flex:1;display:flex;flex-direction:column;max-width:640px;width:100%;margin:auto;border-radius:16px;overflow:hidden;max-height:94vh">' +
    '<div style="display:flex;justify-content:flex-end;padding:8px 12px;border-bottom:1px solid #eee">' +
    '<button id="wast-close" style="background:none;border:none;font-size:1.4rem;cursor:pointer;line-height:1;padding:2px 6px">&#10005;</button></div>' +
    '<iframe src="' + esc(url) + '" style="flex:1;border:none;width:100%"></iframe></div>';
  document.body.appendChild(ov);
  var close = function () { ov.remove(); };
  document.getElementById('wast-close')?.addEventListener('click', close);
  ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
}

})();
