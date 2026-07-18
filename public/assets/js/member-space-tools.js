/**
 * member-space-tools.js v1.0
 * Rendert in einem "Tool-Space" (space_type=resources, slug beginnt mit "tools-")
 * ein Kachel-Grid der Admin-Tools einer Kategorie statt des normalen Feeds.
 * Kategorie = slug ohne "tools-" Prefix (z.B. tools-abnehmen -> abnehmen).
 * Tool oeffnet sich in einem Overlay-iframe (/tool/{id}).
 *
 * Haengt sich NACH member-wa-space-feed.js in WaContent.open ein.
 */
(function () {
'use strict';

function isToolSpace(s) {
  if (!s) return false;
  var slug = (s.slug || '').toLowerCase();
  var type = (s.space_type || '').toLowerCase();
  return type === 'resources' && slug.indexOf('tools-') === 0;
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

function waitHook() {
  if (typeof WaContent === 'undefined' || !WaContent.open) {
    return setTimeout(waitHook, 200);
  }
  var _prev = WaContent.open;
  WaContent.open = function (item) {
    var s = item && item.raw ? item.raw : null;
    if (item && item.type === 'space' && isToolSpace(s)) {
      openToolSpace(item);
      return;
    }
    _prev.call(WaContent, item);
  };
}
waitHook();

function openToolSpace(item) {
  var ct = document.getElementById('wa-ct');
  if (!ct) return;
  var w = document.getElementById('wa-welcome');
  if (w) w.style.display = 'none';

  var s = item.raw || {};
  var col = s.color || '#6366F1';
  var cat = categoryFromSlug(s.slug);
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

  loadTools(cat, col);
}

async function loadTools(cat, col) {
  var grid = document.getElementById('wast-grid');
  if (!grid) return;
  try {
    var r = await API.get('/community/tools?category=' + encodeURIComponent(cat));
    var tools = (r && r.tools) ? r.tools : [];
    if (!tools.length) {
      grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:40px;opacity:.45">' +
        '<div style="font-size:32px;margin-bottom:6px">\uD83D\uDEE0\uFE0F</div>Noch keine Tools in dieser Kategorie.</div>';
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
  } catch (e) {
    grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:40px;opacity:.45">Fehler beim Laden.</div>';
  }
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
