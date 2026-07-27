/**
 * member-wa-group-feed-extras.js v1.2 (27.07.2026)
 *
 * Weg A: Gruppen sind Feed-basiert. Ergaenzt die WhatsApp-Shell um:
 *   1. Reaktionen  — Chip-Leiste je Gruppen-Beitrag (POST /posts/{id}/react)
 *   3. Entdecken   — oeffentliche Gruppen im "Neuer Chat"-Modal (.wfn-foot)
 *   7. Verpasst?   — KI-Zusammenfassung im Gruppen-Header
 *   9. Teilen      — Beitrag in den Community-Feed (POST /chat-rooms/posts/{id}/share)
 *
 * v1.2: FIX Header-Position des KI-Buttons. Der ⋮-Button
 *       (member-wa-group-actions.js) hat margin-left:auto und wird
 *       zeitversetzt (350ms nach open) angehaengt. Je nach Reihenfolge
 *       rutschte ✨ dadurch an den rechten Rand unter die fixe Icon-Leiste
 *       (#gl-hdr-row). Jetzt sitzen ✨ und ⋮ deterministisch direkt beim
 *       Gruppennamen, bei jedem Tick nachgezogen.
 *
 * Rein additiv: member-wa-group-feed-patch.js und member-wa-fab-new-chat.js
 * bleiben unangetastet. Kein MutationObserver auf body (Projektregel).
 */
(function () {
'use strict';

var TYPES = [
  { t: 'like',      e: '\u2764\uFE0F' },
  { t: 'fire',      e: '\uD83D\uDD25' },
  { t: 'lightbulb', e: '\uD83D\uDCA1' },
  { t: 'clap',      e: '\uD83D\uDC4F' },
  { t: 'target',    e: '\uD83C\uDFAF' }
];

var RX = {};
var _pick = null;

function toast(k, m) { if (typeof Toast !== 'undefined' && Toast[k]) Toast[k](m); }
function esc(t) { return (window.H && H.esc) ? H.esc(t) : String(t == null ? '' : t); }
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
    '.gl-gfx-tag{display:inline-block;font-size:10px;font-weight:700;padding:2px 7px;',
    'border-radius:8px;background:#eef2ff;color:#4338ca;margin-bottom:6px}',
    /* v1.2: Header-Buttons bleiben beim Titel, nie am rechten Rand */
    '#wa-ct .wa-ct-head #gl-gfx-sum-btn,#wa-ct .wa-ct-head .wa-grp-del-btn{',
    'margin-left:2px!important;margin-right:0!important;flex:0 0 auto}',
    '.wfn-btn-disc{flex:1;background:#f3f4f6;color:#374151;border:none;padding:10px;',
    'border-radius:10px;font-size:14px;font-weight:600;cursor:pointer}',
    '.gl-gfx-grp{display:flex;gap:10px;align-items:center;padding:10px 12px;border:1px solid #eee;',
    'border-radius:12px;margin-bottom:8px}',
    '.gl-gfx-grp .ic{width:36px;height:36px;border-radius:10px;background:#f0f2f5;display:flex;',
    'align-items:center;justify-content:center;font-size:18px;flex-shrink:0}',
    '.gl-gfx-grp .mt{flex:1;min-width:0}.gl-gfx-grp .mt b{display:block;font-size:14px}',
    '.gl-gfx-grp .mt span{font-size:12px;opacity:.6}',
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
  document.getElementById('gl-gfx-bd')?.remove();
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
  var pid = card.getAttribute('data-post-id');
  if (!acts || !pid) return;

  acts.querySelector('.gl-gfx-bar')?.remove();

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

/* ---------- Zusammenfassung (Header-Button) ---------- */
function injectSummaryBtn() {
  var head = document.querySelector('#wa-ct .wa-ct-head');
  if (!head) return;
  if (!document.getElementById('wgf-feed')) return;

  var b = document.getElementById('gl-gfx-sum-btn');
  if (!b) {
    b = document.createElement('button');
    b.id = 'gl-gfx-sum-btn';
    b.type = 'button';
    b.textContent = '\u2728';
    b.title = 'Was habe ich verpasst?';
    b.style.cssText = 'background:none;border:none;cursor:pointer;font-size:19px;padding:4px 6px';
    b.addEventListener('click', loadSummary);
  }

  /* v1.2: Reihenfolge deterministisch — [Titel] [✨] [⋮].
     Der ⋮-Button traegt margin-left:auto (Inline) und wuerde sich und
     alles danach an den rechten Rand schieben. */
  var dots = head.querySelector('.wa-grp-del-btn');
  if (dots) {
    dots.style.setProperty('margin-left', '2px', 'important');
    if (dots.previousElementSibling !== b) head.insertBefore(b, dots);
  } else if (b.parentNode !== head) {
    head.appendChild(b);
  }
}

function loadSummary() {
  var rid = roomId();
  var feed = document.getElementById('wgf-feed');
  if (!rid || !feed || typeof API === 'undefined') return;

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

/* ---------- Entdecken (im "Neuer Chat"-Modal) ---------- */
function injectDiscoverBtn() {
  var foot = document.querySelector('#wfn-overlay .wfn-foot');
  if (!foot || foot.querySelector('.wfn-btn-disc')) return;
  var b = document.createElement('button');
  b.className = 'wfn-btn-disc';
  b.type = 'button';
  b.textContent = '\uD83D\uDD0D Entdecken';
  b.addEventListener('click', showDiscover);
  foot.insertBefore(b, foot.firstChild);
}

function showDiscover() {
  var list = document.getElementById('wfn-list');
  if (!list || typeof API === 'undefined') return;
  list.innerHTML = '<div class="wfn-empty">Lade Gruppen...</div>';

  API.get('/chat-rooms/discover').then(function (r) {
    var d = (r && r.data) ? r.data : r;
    var g = (d && d.groups) || [];
    if (!g.length) {
      list.innerHTML = '<div class="wfn-empty">Keine oeffentlichen Gruppen vorhanden.</div>';
      return;
    }
    list.innerHTML = g.map(function (x) {
      var act = x.is_member ? '<button class="btn btn-ghost btn-sm" data-open="' + x.id + '">Oeffnen</button>'
        : (x.is_full ? '<span class="wfn-mail">Voll</span>'
                     : '<button class="wfn-btn-disc" style="flex:0 0 auto;padding:6px 12px" data-join="' + x.id + '">Beitreten</button>');
      return '<div class="gl-gfx-grp"><div class="ic">' + (x.emoji || '\uD83D\uDC65') + '</div>' +
        '<div class="mt"><b>' + esc(x.name || 'Gruppe') + '</b><span>' + x.member_count + '/' +
        x.max_members + ' Mitglieder</span></div>' + act + '</div>';
    }).join('');

    list.querySelectorAll('[data-join]').forEach(function (b) {
      b.addEventListener('click', function () {
        var id = b.dataset.join;
        b.disabled = true; b.textContent = '...';
        API.post('/chat-rooms/' + id + '/join-public').then(function () {
          toast('success', 'Beigetreten');
          location.href = '/dashboard?openRoom=' + id;
        }).catch(function () { b.disabled = false; b.textContent = 'Beitreten'; toast('error', 'Fehlgeschlagen'); });
      });
    });
    list.querySelectorAll('[data-open]').forEach(function (b) {
      b.addEventListener('click', function () { location.href = '/dashboard?openRoom=' + b.dataset.open; });
    });
  }).catch(function () {
    list.innerHTML = '<div class="wfn-empty">Konnte nicht geladen werden.</div>';
  });
}

/* ---------- Loop ---------- */
setInterval(function () {
  if (document.hidden || location.pathname !== '/dashboard') return;
  try { hookApi(); injectSummaryBtn(); injectDiscoverBtn(); paintAll(); } catch (e) {}
}, 1000);

window.addEventListener('resize', closePick);

})();
