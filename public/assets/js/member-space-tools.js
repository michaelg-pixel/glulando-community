/**
 * member-space-tools.js v2.3
 * v2.3: FIX Vermischung Space/Kategorie. Bei Legacy-Tool-Spaces (Slug
 *       "tools-{cat}") wurde IMMER &category mitgeschickt; das Backend
 *       verknuepft space_id und category per ODER — dadurch erschienen auch
 *       Tools OHNE Space-Zuordnung im Space, sobald ihre Kategorie passte.
 *       Jetzt: erst nur nach space_id laden. Nur wenn dem Space KEIN Tool
 *       zugeordnet ist, greift der Kategorie-Fallback (alte Tenants bleiben
 *       funktionsfaehig). Explizite Zuordnung schlaegt Kategorie.
 * v2.2: FIX Punkte-Tools. (1) Badge zeigt jetzt "⭐ X Punkte" statt "Gratis",
 *       wenn ein points_price gesetzt ist (auch ohne is_paid). (2) Klick auf
 *       eine Karte laeuft nun ueber GET /tools/{id}/access -> bei Sperre
 *       Paywall (window.GlToolPaywall) statt das Tool direkt (ohne Token) zu
 *       oeffnen. So greift die Punkte-/DS24-Paywall zuverlaessig, unabhaengig
 *       vom Capture-Handler.
 * v2.1: Karten-Redesign — Kategorie-basierte Icons statt Einheits-Werkzeug,
 *       bereinigte Titel (entfernt "Erstelle einen/ein ..."-Prompt-Praefix),
 *       Gratis/Premium-Badge (is_paid + price_eur aus /community/tools).
 * v2.0: + Direkte Tool↔Space-Zuordnung (generated_tools.space_id).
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

/** v2.3: Nur space_id. Der Kategorie-Fallback laeuft ueber buildQueryCat(). */
function buildQuery(s) {
  return 'space_id=' + encodeURIComponent(s.id || 0);
}

/** v2.3: Legacy-Fallback — nur Kategorie, ohne space_id (kein OR-Mix). */
function buildQueryCat(s) {
  return 'category=' + encodeURIComponent(categoryFromSlug(s.slug));
}

// v2.1: Passendes Emoji anhand Titel/Beschreibung/Kategorie
function toolIcon(t) {
  var h = ((t.title || '') + ' ' + (t.description || '') + ' ' + (t.category || '')).toLowerCase();
  if (/rechner|kalkul|calc|makro|kalorien|bmi/.test(h)) return '\uD83E\uDDEE'; // 🧮
  if (/tracker|track|protokoll|log|tagebuch/.test(h)) return '\uD83D\uDCCA'; // 📊
  if (/quiz|test|frage/.test(h)) return '\u2753'; // ❓
  if (/generat|ideen|vorschlag|erstell/.test(h)) return '\u2728'; // ✨
  if (/planer|plan|kalender|woche|tages/.test(h)) return '\uD83D\uDDD3\uFE0F'; // 🗓️
  if (/check|pruef|analyse|scan/.test(h)) return '\u2705'; // ✅
  if (/dashboard|fortschritt|ueberblick|übersicht/.test(h)) return '\uD83D\uDCC8'; // 📈
  if (/rezept|essen|mahlzeit|snack|lebensmittel/.test(h)) return '\uD83E\uDD57'; // 🥗
  if (/wasser|trink|hydrat/.test(h)) return '\uD83D\uDCA7'; // 💧
  return '\uD83D\uDEE0\uFE0F'; // 🛠️ Fallback
}

// v2.1: Prompt-Praefixe abschneiden fuer lesbare Titel
function cleanTitle(t) {
  var s = (t || '').trim();
  s = s.replace(/^erstelle\s+(einen|eine|ein)\s+/i, '');
  s = s.replace(/^(baue|mache|generiere|bau)\s+(mir\s+)?(einen|eine|ein)\s+/i, '');
  s = s.replace(/^(ein\s+)?tool\s+f(ü|ue)r\s+/i, '');
  if (s.length) s = s.charAt(0).toUpperCase() + s.slice(1);
  var dot = s.indexOf('. ');
  if (dot > 12) s = s.slice(0, dot);
  return s.substring(0, 60);
}

/**
 * v2.3: Tools eines Spaces laden. Zuerst strikt nach Zuordnung (space_id).
 * Nur wenn nichts zugeordnet ist UND es ein Legacy-Space ist, wird auf die
 * Kategorie zurueckgefallen.
 */
function fetchTools(s) {
  return API.get('/community/tools?' + buildQuery(s)).then(function (r) {
    var tools = (r && r.tools) ? r.tools : [];
    if (tools.length || !isLegacyToolSpace(s)) return tools;
    return API.get('/community/tools?' + buildQueryCat(s)).then(function (r2) {
      return (r2 && r2.tools) ? r2.tools : [];
    }).catch(function () { return []; });
  });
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

function loadTools(s, col) {
  fetchTools(s).then(function (tools) {
    renderGrid(tools, col);
  }).catch(function () {
    var grid = document.getElementById('wast-grid');
    if (grid) grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:40px;opacity:.45">Fehler beim Laden.</div>';
  });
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
    var title = esc(cleanTitle(t.title || 'Tool'));
    var desc = esc((t.description || '').substring(0, 66));
    var icon = toolIcon(t);
    var paid = Number(t.is_paid) === 1;
    var pts = t.points_price ? Number(t.points_price) : 0;
    var price = paid && t.price_eur ? Number(t.price_eur).toFixed(2).replace('.', ',') + '\u20AC' : '';
    // v2.2: Badge-Prioritaet: DS24-Preis > Punkte > Gratis.
    var badge;
    if (paid) {
      badge = '<span style="display:inline-flex;align-items:center;gap:3px;font-size:.66rem;font-weight:700;color:#92400e;background:linear-gradient(135deg,#fde68a,#fcd34d);padding:2px 8px;border-radius:99px">\uD83D\uDD12 ' + (price || 'Premium') + '</span>';
    } else if (pts > 0) {
      badge = '<span style="display:inline-flex;align-items:center;gap:3px;font-size:.66rem;font-weight:700;color:#6d28d9;background:#ede9fe;padding:2px 8px;border-radius:99px">\u2B50 ' + pts + ' Punkte</span>';
    } else {
      badge = '<span style="font-size:.66rem;font-weight:700;color:#047857;background:#d1fae5;padding:2px 8px;border-radius:99px">Gratis</span>';
    }
    return '<div class="wast-card" data-id="' + t.id + '" style="position:relative;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:14px;cursor:pointer;transition:box-shadow .2s,transform .2s,border-color .2s;min-height:132px;display:flex;flex-direction:column;gap:8px">' +
      '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:6px">' +
      '<div style="width:44px;height:44px;border-radius:12px;background:' + col + '18;display:flex;align-items:center;justify-content:center;font-size:23px;flex-shrink:0">' + icon + '</div>' +
      badge + '</div>' +
      '<div style="font-weight:600;font-size:.9rem;line-height:1.25;color:#111827">' + title + '</div>' +
      (desc ? '<div style="font-size:.74rem;color:#6b7280;line-height:1.35;margin-top:auto">' + desc + '</div>' : '') +
      '</div>';
  }).join('');

  grid.querySelectorAll('.wast-card').forEach(function (card) {
    card.addEventListener('click', function () { openToolOverlay(card.dataset.id); });
    card.addEventListener('mouseover', function () { card.style.boxShadow = '0 6px 18px rgba(0,0,0,.10)'; card.style.transform = 'translateY(-2px)'; card.style.borderColor = col; });
    card.addEventListener('mouseout', function () { card.style.boxShadow = 'none'; card.style.transform = 'none'; card.style.borderColor = '#e5e7eb'; });
  });
}

/**
 * v2.2: Tool-Zugang zentral ueber /access aufloesen. Erlaubt -> Tool im
 * Overlay mit Token-URL. Gesperrt (is_paid/points_price) -> bestehende
 * Paywall (window.GlToolPaywall) mit Punkte-/DS24-Button.
 */
function openToolOverlay(id) {
  API.get('/tools/' + id + '/access').then(function (r) {
    if (r && r.allowed && r.url) {
      showFrame(location.origin + r.url);
    } else if (r && (r.is_paid || r.points_price) && window.GlToolPaywall) {
      window.GlToolPaywall.openPaywall(id, r);
    } else {
      showFrame(location.origin + '/tool/' + id);
    }
  }).catch(function () {
    showFrame(location.origin + '/tool/' + id);
  });
}

function showFrame(url) {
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
