/**
 * member-tool-owned-badge-patch.js v1.1
 * v1.1: markCards() entfernt Klasse wieder, wenn ein Tool nicht (mehr) besitzt.
 * v1.0: Markiert im Tool-Grid (#wast-grid) alle Tools, die der Member bereits
 * freigeschaltet/gekauft hat (GET /tools/my-access -> tool_ids):
 *   - gruener Badge "Freigeschaltet" statt Preis-/Punkte-Badge
 *   - gruener Rahmen + Akzentleiste auf der Karte
 *   - Light- UND Dark-Mode (body.dark)
 * Zusatz: Dark-Fix fuer den Punkte-Badge (#ede9fe) aus member-space-tools.js.
 *
 * Additiv: kein Eingriff in member-space-tools.js / member-tool-paywall-patch.js.
 * Kein MutationObserver auf body — nur ein leichter Intervall-Check mit Guards.
 */
(function () {
'use strict';

var STYLE_ID = 'gl-tool-owned-css';
var owned = null;        // Map<id,true> | null (noch nicht geladen)
var loading = false;
var dirty = false;       // nach Klick/Kauf neu laden
var lastLoad = 0;

/* ── CSS (Light + Dark) ─────────────────────────────── */
function injectCss() {
  if (document.getElementById(STYLE_ID)) return;
  var st = document.createElement('style');
  st.id = STYLE_ID;
  st.textContent =
    '.gl-tool-owned-badge{display:inline-flex;align-items:center;gap:3px;' +
      'font-size:.62rem;font-weight:800;white-space:nowrap;color:#047857;' +
      'background:#d1fae5;border:1px solid #6ee7b7;padding:2px 7px;border-radius:99px;}' +
    '.wast-card.gl-tool-owned{border-color:#a7f3d0!important;' +
      'background:linear-gradient(180deg,#f2fdf8,#ffffff)!important;}' +
    '.wast-card.gl-tool-owned::before{content:"";position:absolute;top:0;left:0;right:0;' +
      'height:3px;background:linear-gradient(90deg,#10b981,#34d399);z-index:1;}' +
    /* Dark */
    'body.dark .gl-tool-owned-badge{background:rgba(16,185,129,.18)!important;' +
      'color:#6ee7b7!important;border-color:rgba(52,211,153,.45)!important;}' +
    'body.dark .wast-card.gl-tool-owned{border-color:rgba(16,185,129,.45)!important;' +
      'background:linear-gradient(180deg,rgba(16,185,129,.10),var(--wad-panel-2,#1f2c33))!important;}' +
    /* Dark-Fix: Punkte-Badge (Inline #ede9fe) war auf Dunkel zu hell */
    'body.dark .wast-card span[style*="#ede9fe"]{background:rgba(139,92,246,.20)!important;' +
      'color:#c4b5fd!important;}' +
    '@media(max-width:480px){.gl-tool-owned-badge{font-size:.58rem;padding:2px 6px;}}';
  document.head.appendChild(st);
}

/* ── Freigeschaltete Tool-IDs laden ─────────────────── */
function loadOwned(cb) {
  if (loading) return;
  if (typeof API === 'undefined' || !API.get) return;
  loading = true;
  API.get('/tools/my-access').then(function (r) {
    var ids = (r && r.tool_ids) ? r.tool_ids : [];
    owned = {};
    for (var i = 0; i < ids.length; i++) owned[String(ids[i])] = true;
    loading = false; dirty = false; lastLoad = Date.now();
    if (cb) cb();
  }).catch(function () {
    loading = false; dirty = false; lastLoad = Date.now();
    if (owned === null) owned = {};
  });
}

/* ── Karten markieren ───────────────────────────────── */
function markCards() {
  var grid = document.getElementById('wast-grid');
  if (!grid || !owned) return;
  var cards = grid.querySelectorAll('.wast-card:not([data-gl-owned])');
  for (var i = 0; i < cards.length; i++) {
    var card = cards[i];
    var id = card.dataset.id;
    if (!id) continue;
    if (!owned[String(id)]) {
      card.dataset.glOwned = '0';
      card.classList.remove('gl-tool-owned');
      continue;
    }
    card.dataset.glOwned = '1';
    card.classList.add('gl-tool-owned');
    var head = card.firstElementChild;
    if (!head) continue;
    var old = head.querySelector('span');
    if (old) old.remove();
    var b = document.createElement('span');
    b.className = 'gl-tool-owned-badge';
    b.textContent = '\u2713 Freigeschaltet';
    head.appendChild(b);
  }
}

/* ── Overlay offen? (dann nicht neu laden/markieren) ── */
function overlayOpen() {
  return !!(document.getElementById('wast-overlay') ||
            document.getElementById('gl-tpw-frame') ||
            document.getElementById('gl-tpw-pay'));
}

/* Klick auf eine Karte -> danach Status neu pruefen (Kauf/Punkte-Einloesung) */
document.addEventListener('click', function (e) {
  var c = e.target && e.target.closest ? e.target.closest('.wast-card') : null;
  if (c) dirty = true;
}, true);

/* ── Leichter Tick (kein Observer auf body) ─────────── */
setInterval(function () {
  var grid = document.getElementById('wast-grid');
  if (!grid) return;
  injectCss();
  if (overlayOpen()) return;
  if (owned === null) { loadOwned(markCards); return; }
  if (dirty && !loading && Date.now() - lastLoad > 1500) {
    loadOwned(function () {
      var cards = grid.querySelectorAll('.wast-card');
      for (var i = 0; i < cards.length; i++) delete cards[i].dataset.glOwned;
      markCards();
    });
    return;
  }
  markCards();
}, 900);

/* Fuer andere Module: Status manuell auffrischen */
window.GlToolOwned = { refresh: function () { dirty = true; lastLoad = 0; } };

})();
