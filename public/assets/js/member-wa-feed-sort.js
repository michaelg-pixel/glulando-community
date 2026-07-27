/**
 * member-wa-feed-sort.js v1.0 (27.07.2026)
 * Sortier-Chips ueber dem Aktuelles-Feed: Neu | Beliebt | Ungelesen.
 *
 * "Neu"       -> nativer Renderer (WaDash.switchSection('feed'))
 * "Beliebt"   -> GET /feed-sorted?sort=top     (30 Tage, Reaktionen+Kommentare)
 * "Ungelesen" -> GET /feed-sorted?sort=unread  (seit letztem Lesen, ohne eigene)
 *
 * Muster bewusst wie member-wa-feed-search.js: #wa-items wird ersetzt,
 * Rueckkehr ueber switchSection('feed'). Kein Eingriff in den Basis-Renderer.
 */
(function () {
'use strict';

var BAR = 'gl-feed-sort', MODE = 'new', _loading = false;

function onDash() { return location.pathname === '/dashboard'; }
function ready() { return typeof API !== 'undefined' && API.get && typeof H !== 'undefined'; }
function isSuper() { return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin'; }

function isFeedActive() {
  return !!(document.querySelector('.wa-rb[data-s="feed"].active') ||
            document.querySelector('.wa-mob-tabs button[data-s="feed"].active'));
}

function injectCSS() {
  if (document.getElementById('gl-fsort-css')) return;
  var s = document.createElement('style');
  s.id = 'gl-fsort-css';
  s.textContent = [
    '#' + BAR + '{display:none;gap:6px;padding:8px 10px;background:#fff;',
    'border-bottom:1px solid #e9edef;overflow-x:auto;scrollbar-width:none;flex-shrink:0}',
    '#' + BAR + '::-webkit-scrollbar{display:none}',
    '#' + BAR + '.show{display:flex}',
    '.gl-fs-chip{flex:0 0 auto;padding:5px 12px;border-radius:15px;background:#f0f2f5;color:#54656f;',
    'font-size:12px;font-weight:600;cursor:pointer;border:1px solid transparent;white-space:nowrap;',
    '-webkit-tap-highlight-color:transparent;user-select:none;transition:background .15s}',
    '.gl-fs-chip:hover{background:#e9edef}',
    '.gl-fs-chip.active{background:rgba(0,168,132,.12);color:#00a884;border-color:#00a884}',
    'body.dark #' + BAR + '{background:#111b21;border-bottom-color:#222d34}',
    'body.dark .gl-fs-chip{background:#202c33;color:#8696a0}'
  ].join('');
  document.head.appendChild(s);
}

function ensureBar() {
  var list = document.querySelector('.wa-list');
  var items = document.getElementById('wa-items');
  if (!list || !items) return null;
  var b = document.getElementById(BAR);
  if (b) {
    if (b.nextSibling !== items) list.insertBefore(b, items);
    return b;
  }
  b = document.createElement('div');
  b.id = BAR;
  b.innerHTML = [
    '<div class="gl-fs-chip active" data-m="new">Neu</div>',
    '<div class="gl-fs-chip" data-m="top">\uD83D\uDD25 Beliebt</div>',
    '<div class="gl-fs-chip" data-m="unread">Ungelesen</div>'
  ].join('');
  list.insertBefore(b, items);
  b.addEventListener('click', function (e) {
    var chip = e.target.closest('.gl-fs-chip');
    if (!chip) return;
    setMode(chip.dataset.m);
  });
  return b;
}

function paintChips() {
  var b = document.getElementById(BAR);
  if (!b) return;
  b.querySelectorAll('.gl-fs-chip').forEach(function (c) {
    c.classList.toggle('active', c.dataset.m === MODE);
  });
}

function setMode(m) {
  if (!m || m === MODE) return;
  MODE = m;
  paintChips();
  if (m === 'new') {
    try { if (typeof WaDash !== 'undefined' && WaDash.switchSection) WaDash.switchSection('feed'); } catch (e) {}
    return;
  }
  loadSorted(m);
}

function itemHtml(p) {
  var a = p.author || {};
  var name = a.name || 'Mitglied';
  var ini = (name[0] || '?').toUpperCase();
  var av = a.avatar ? '<img src="' + H.esc(a.avatar) + '">' : ini;
  var meta = MODE === 'top'
    ? '\u2764\uFE0F ' + (p.likes_count || 0) + '  \uD83D\uDCAC ' + (p.comments_count || 0)
    : H.ago(p.created_at);
  return '<div class="wa-it-av">' + av + '</div>' +
    '<div class="wa-it-info">' +
      '<div class="wa-it-row"><span class="wa-it-name">' + H.esc(name) + '</span>' +
      '<span class="wa-it-time">' + meta + '</span></div>' +
      '<div class="wa-it-row"><span class="wa-it-msg">' +
        H.esc(H.truncate(p.content || '', 50)) + '</span></div>' +
    '</div>';
}

async function loadSorted(mode) {
  var box = document.getElementById('wa-items');
  if (!box || _loading) return;
  _loading = true;
  var old = document.getElementById('wlm-btn');
  if (old) old.remove();
  box.innerHTML = '<div class="wa-empty">Laden...</div>';

  try {
    var r = await API.get('/feed-sorted?sort=' + encodeURIComponent(mode) + '&limit=50');
    var d = (r && r.data) ? r.data : r;
    var posts = (d && d.posts) || [];

    if (!posts.length) {
      box.innerHTML = '<div class="wa-empty">' +
        (mode === 'unread' ? 'Alles gelesen \u2713' : 'Noch keine beliebten Beitr\u00e4ge') +
        '</div>';
      _loading = false;
      return;
    }

    box.innerHTML = '';
    posts.forEach(function (p) {
      var d2 = document.createElement('div');
      d2.className = 'wa-it';
      d2.dataset.id = 'fp-' + p.id;
      if (p.author && p.author.id) d2.dataset.author = '' + p.author.id;
      d2.innerHTML = itemHtml(p);
      d2.addEventListener('click', function () {
        try {
          if (typeof WaContent !== 'undefined' && WaContent.open) {
            WaContent.open({
              id: 'fp-' + p.id, type: 'feed',
              name: (p.author && p.author.name) || 'Mitglied', raw: p
            });
            var sh = document.getElementById('wa-shell');
            if (sh) sh.classList.add('wa-show-ct');
          }
        } catch (e) {}
      });
      box.appendChild(d2);
    });
  } catch (e) {
    box.innerHTML = '<div class="wa-empty">Konnte nicht geladen werden</div>';
  }
  _loading = false;
}

/* Sichtbarkeit: nur im Aktuelles-Tab */
function tick() {
  if (!onDash() || isSuper()) {
    var b0 = document.getElementById(BAR);
    if (b0) b0.classList.remove('show');
    return;
  }
  var b = ensureBar();
  if (!b) return;
  if (isFeedActive()) { b.classList.add('show'); paintChips(); }
  else { b.classList.remove('show'); }
}

/* Wechsel auf einen anderen Tab setzt die Sortierung zurueck */
document.addEventListener('click', function (e) {
  var tab = e.target.closest('[data-s]');
  if (!tab) return;
  if (tab.dataset.s !== 'feed' && MODE !== 'new') { MODE = 'new'; paintChips(); }
}, true);

var _boot = setInterval(function () {
  if (!ready()) return;
  if (!document.getElementById('wa-items')) return;
  clearInterval(_boot);
  injectCSS();
  tick();
  setInterval(tick, 1000);
}, 400);

})();
