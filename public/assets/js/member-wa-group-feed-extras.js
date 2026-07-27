/**
 * member-wa-group-feed-extras.js v1.0 (27.07.2026)
 *
 * Weg A: Gruppen sind Feed-basiert. Ergaenzt den Gruppen-Feed (#wgf-feed) um:
 *   1. Reaktionen  — Chip-Leiste je Beitrag (POST /posts/{id}/react)
 *   7. Verpasst?   — KI-Zusammenfassung im Gruppen-Header
 *   9. Teilen      — Beitrag in den Community-Feed (POST /chat-rooms/posts/{id}/share)
 *
 * Rein additiv: member-wa-group-feed-patch.js bleibt unangetastet.
 * Reaktionsdaten kommen aus der Feed-Antwort (API.get wird mitgelesen).
 * Kein MutationObserver auf body (Projektregel).
 */
(function () {
'use strict';

/* type -> Emoji (Backend: like, fire, lightbulb, clap, target) */
var TYPES = [
  { t: 'like',      e: '\u2764\uFE0F' },
  { t: 'fire',      e: '\uD83D\uDD25' },
  { t: 'lightbulb', e: '\uD83D\uDCA1' },
  { t: 'clap',      e: '\uD83D\uDC4F' },
  { t: 'target',    e: '\uD83C\uDFAF' }
];

var RX = {};      // postId -> { counts:{type:n}, mine:type|null }
var _pick = null;

function emoji(t) {
  for (var i = 0; i < TYPES.length; i++) if (TYPES[i].t === t) return TYPES[i].e;
  return '\u2764\uFE0F';
}
function toast(k, m) { if (typeof Toast !== 'undefined' && Toast[k]) Toast[k](m); }
function roomId() {
  var it = (typeof WaContent !== 'undefined') ? WaContent._lastItem : null;
  return (it && it.raw && it.raw.id) ? it.raw.id : null;
}

/* ---------- CSS ---------- */
(function css() {
  if (document.getElementById('gl-gfx-css')) return;
  var s = document.createElement('style');
  s.id = 'gl-gfx-css';
  s.textContent = [
    '.wgf-post-actions .wgf-like{display:none}',
    '.gl-gfx-bar{display:flex;flex-wrap:wrap;gap:6px;align-items:center;flex:1}',
    '.gl-gfx-chip{display:inline-flex;align-items:center;gap:4px;height:26px;padding:0 9px;',
    'border-radius:13px;background:rgba(0,0,0,.06);border:1px solid transparent;font-size:13px;',
    'line-height:1;cursor:pointer;user-select:none;-webkit-tap-highlight-color:transparent}',
    '.gl-gfx-chip.mine{background:rgba(0,168,132,.15);border-color:#00a884}',
    '.gl-gfx-chip b{font-size:11px;font-weight:600;opacity:.75}',
    '.gl-gfx-add,.gl-gfx-share{opacity:.45}',
    '.gl-gfx-add:hover,.gl-gfx-share:hover{opacity:.95}',
    'body.dark .gl-gfx-chip{background:rgba(255,255,255,.08)}',
    '.gl-gfx-pop{position:fixed;z-index:9500;background:#fff;border-radius:26px;padding:6px 8px;',
    'display:flex;gap:2px;box-shadow:0 6px 24px rgba(0,0,0,.2)}',
    'body.dark .gl-gfx-pop{background:#233138}',
    '.gl-gfx-pop button{border:none;background:none;font-size:24px;line-height:1;padding:5px;',
    'cursor:pointer;border-radius:50%;-webkit-tap-highlight-color:transparent}',
    '.gl-gfx-pop button:active{transform:scale(1.25)}',
    '.gl-gfx-bd{position:fixed;inset:0;z-index:9490;background:transparent}',
    '#gl-gfx-sum{background:var(--bg-card,#fff);border:1px solid var(--border,#e9edef);',
    'border-radius:12px;padding:12px;margin-bottom:8px;font-size:14px;line-height:1.6;white-space:pre-wrap}',
    '#gl-gfx-sum .gl-gfx-tag{display:inline-block;font-size:10px;font-weight:700;padding:2px 7px;',
    'border-radius:8px;background:#eef2ff;color:#4338ca;margin-bottom:6px}',
    '@media(max-width:768px){.gl-gfx-pop{left:8px!important;right:8px!important;bottom:16px!important;',
    'top:auto!important;justify-content:space-around;border-radius:20px}}'
  ].join('');
  document.head.appendChild(s);
})();

/* ---------- Feed-Antwort mitlesen ---------- */
function hookApi() {
  if (typeof API === 'undefined' || !API.get || API.__glGfx) return;
  var orig = API.get;
  API.get = function (url) {
    var p = orig.apply(this, arguments);
    try {
      if (typeof url === 'string' && /\/chat-rooms\/\d+\/feed/.test(url) && p && p.then) {
        p.then(function (r) {
          var d = (r && r.data) ? r.data : r;
          ((d && d.posts) || []).forEach(function (po) {
            RX[po.id] = { counts: po.reactions || {}, mine: po.my_reaction || null };
          });
        }).catch(function () {});
      }
    } catch (e) {}
    return p;
  };
  API.__glGfx = 1;
}

/* ---------- Picker ---------- */
function closePick() {
  if (_pick) { _pick.remove(); _pick = null; }
  var bd = document.getElementById('gl-gfx-bd');
  if (bd) bd.remove();
}

function openPick(postId, anchor) {
  closePick();
  var bd = document.createElement('div');
  bd.id = 'gl-gfx-bd';
  bd.className = 'gl-gfx-bd';
  bd.addEventListener('click', closePick);
  document.body.appendChild(bd);

  _pick = document.createElement('div');
  _pick.className = 'gl-gfx-pop';
  TYPES.forEach(function (x) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = x.e;
    b.addEventListener('click', function (ev) { ev.stopPropagation(); closePick(); react(postId, x.t); });
    _pick.appendChild(b);
  });
  document.body.appendChild(_pick);

  if (window.innerWidth > 768 && anchor) {
    var r = anchor.getBoundingClientRect();
    var w = _pick.offsetWidth || 260;
    _pick.style.left = Math.min(Math.max(8, r.left), window.innerWidth - w - 8) + 'px';
    var top = r.top - (_pick.offsetHeight || 48) - 8;
    _pick.style.top = (top < 8 ? r.bottom + 8 : top) + 'px';
  }
}

/* ---------- Reagieren ---------- */
function react(postId, type) {
  if (typeof API === 'undefined' || !API.post) return;
  API.post('/posts/' + postId + '/react', { type: type }).then(function (r) {
    var d = (r && r.data) ? r.data : r;
    RX[postId] = { counts: (d && d.counts) || {}, mine: (d && d.reacted) ? d.type : null };
    var card = document.querySelector('.wgf-post[data-post-id="' + postId + '"]');
    if (card) paintCard(card);
  }).catch(function () { toast('error', 'Reaktion fehlgeschlagen'); });
}

/* ---------- Zeichnen ---------- */
function paintCard(card) {
  var acts = card.querySelector('.wgf-post-actions');
  if (!acts) return;
  var pid = card.getAttribute('data-post-id');
  if (!pid) return;

  var old = acts.querySelector('.gl-gfx-bar');
  if (old) old.remove();

  var data = RX[pid] || { counts: {}, mine: null };
  var bar = document.createElement('div');
  bar.className = 'gl-gfx-bar';

  TYPES.forEach(function (x) {
    var n = parseInt(data.counts[x.t], 10) || 0;
    if (n <= 0) return;
    var c = document.createElement('span');
    c.className = 'gl-gfx-chip' + (data.mine === x.t ? ' mine' : '');
    c.appendChild(document.createTextNode(x.e));
    var b = document.createElement('b');
    b.textContent = n;
    c.appendChild(b);
    c.addEventListener('click', function (e) { e.stopPropagation(); react(pid, x.t); });
    bar.appendChild(c);
  });

  var add = document.createElement('span');
  add.className = 'gl-gfx-chip gl-gfx-add';
  add.textContent = '\u263A+';
  add.title = 'Reagieren';
  add.addEventListener('click', function (e) { e.stopPropagation(); openPick(pid, add); });
  bar.appendChild(add);

  var sh = document.createElement('span');
  sh.className = 'gl-gfx-chip gl-gfx-share';
  sh.textContent = '\u2197';
  sh.title = 'In den Community-Feed teilen';
  sh.addEventListener('click', function (e) {
    e.stopPropagation();
    if (!confirm('Diesen Beitrag im Community-Feed teilen?')) return;
    sh.style.opacity = '.2';
    API.post('/chat-rooms/posts/' + pid + '/share').then(function () {
      toast('success', 'Im Feed geteilt'); sh.style.opacity = '.45';
    }).catch(function () { sh.style.opacity = '.45'; toast('error', 'Teilen fehlgeschlagen'); });
  });
  bar.appendChild(sh);

  acts.insertBefore(bar, acts.firstChild);
}

function paintAll() {
  document.querySelectorAll('.wgf-post[data-post-id]').forEach(function (card) {
    if (!card.querySelector('.gl-gfx-bar')) paintCard(card);
  });
}

/* ---------- Zusammenfassung ---------- */
function injectSummaryBtn() {
  var head = document.querySelector('#wa-ct .wa-ct-head');
  if (!head || document.getElementById('gl-gfx-sum-btn')) return;
  if (!document.getElementById('wgf-feed')) return;

  var b = document.createElement('button');
  b.id = 'gl-gfx-sum-btn';
  b.type = 'button';
  b.textContent = '\u2728';
  b.title = 'Was habe ich verpasst?';
  b.style.cssText = 'background:none;border:none;cursor:pointer;font-size:19px;padding:4px 8px;flex-shrink:0';
  b.addEventListener('click', loadSummary);
  head.appendChild(b);
}

function loadSummary() {
  var rid = roomId();
  if (!rid || typeof API === 'undefined') return;
  var feed = document.getElementById('wgf-feed');
  if (!feed) return;

  document.getElementById('gl-gfx-sum')?.remove();
  var box = document.createElement('div');
  box.id = 'gl-gfx-sum';
  box.textContent = 'Zusammenfassung wird erstellt...';
  feed.insertBefore(box, feed.firstChild);

  API.post('/chat-rooms/' + rid + '/summary').then(function (r) {
    var d = (r && r.data) ? r.data : r;
    if (d && d.summary) {
      box.innerHTML = '<div class="gl-gfx-tag">\uD83E\uDD16 KI-generiert</div>';
      box.appendChild(document.createTextNode(d.summary));
    } else {
      box.textContent = 'Du hast nichts Wesentliches verpasst.';
      setTimeout(function () { box.remove(); }, 4000);
    }
  }).catch(function () {
    box.textContent = 'Zusammenfassung gerade nicht moeglich.';
    setTimeout(function () { box.remove(); }, 4000);
  });
}

/* ---------- Loop ---------- */
setInterval(function () {
  if (document.hidden || location.pathname !== '/dashboard') return;
  try { hookApi(); injectSummaryBtn(); paintAll(); } catch (e) {}
}, 1000);

window.addEventListener('resize', closePick);

})();
