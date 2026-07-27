/**
 * member-wa-chat-reactions.js v1.0 (27.07.2026)
 * Reaktionen auf Gruppen-/DM-Nachrichten.
 *
 * API : GET  /chat-rooms/messages/reactions?ids=1,2,3
 *       POST /chat-rooms/messages/{id}/react  {emoji}
 *
 * Haengt sich additiv an WaChatRender.render — kein Eingriff in den Renderer.
 * Kein MutationObserver auf body (Projektregel).
 */
(function () {
'use strict';

var EMOJIS = ['\u2764\uFE0F', '\uD83D\uDD25', '\uD83D\uDCA1', '\uD83D\uDC4F', '\uD83C\uDFAF', '\uD83D\uDE02', '\uD83D\uDC4D'];
var _pick = null;

/* ---------- CSS ---------- */
function css() {
  if (document.getElementById('gl-rx-css')) return;
  var s = document.createElement('style');
  s.id = 'gl-rx-css';
  s.textContent = [
    '.gl-rx{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px;align-items:center}',
    '.gl-rx-chip{display:inline-flex;align-items:center;gap:3px;height:22px;padding:0 7px;',
    'border-radius:11px;background:rgba(0,0,0,.06);border:1px solid transparent;font-size:12px;',
    'line-height:1;cursor:pointer;user-select:none;-webkit-tap-highlight-color:transparent}',
    '.gl-rx-chip.mine{background:rgba(0,168,132,.15);border-color:#00a884}',
    '.gl-rx-chip b{font-size:11px;font-weight:600;opacity:.75}',
    '.gl-rx-add{opacity:.45;font-size:13px;padding:0 6px}',
    '.gl-rx-add:hover{opacity:.9}',
    'body.dark .gl-rx-chip{background:rgba(255,255,255,.08)}',
    '.gl-rx-pop{position:fixed;z-index:9500;background:#fff;border-radius:26px;padding:6px 8px;',
    'display:flex;gap:2px;box-shadow:0 6px 24px rgba(0,0,0,.2)}',
    'body.dark .gl-rx-pop{background:#233138}',
    '.gl-rx-pop button{border:none;background:none;font-size:24px;line-height:1;padding:5px;',
    'cursor:pointer;border-radius:50%;-webkit-tap-highlight-color:transparent}',
    '.gl-rx-pop button:active{transform:scale(1.25)}',
    '.gl-rx-bd{position:fixed;inset:0;z-index:9490;background:transparent}',
    '@media(max-width:768px){.gl-rx-pop{left:8px!important;right:8px!important;bottom:16px!important;',
    'top:auto!important;justify-content:space-around;border-radius:20px}}'
  ].join('');
  document.head.appendChild(s);
}

/* ---------- Picker ---------- */
function closePick() {
  if (_pick) { _pick.remove(); _pick = null; }
  var bd = document.getElementById('gl-rx-bd');
  if (bd) bd.remove();
}

function openPick(msgId, anchor) {
  closePick();
  var bd = document.createElement('div');
  bd.id = 'gl-rx-bd';
  bd.className = 'gl-rx-bd';
  bd.addEventListener('click', closePick);
  document.body.appendChild(bd);

  _pick = document.createElement('div');
  _pick.className = 'gl-rx-pop';
  EMOJIS.forEach(function (e) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = e;
    b.addEventListener('click', function (ev) {
      ev.stopPropagation();
      closePick();
      react(msgId, e);
    });
    _pick.appendChild(b);
  });
  document.body.appendChild(_pick);

  if (window.innerWidth > 768 && anchor) {
    var r = anchor.getBoundingClientRect();
    var w = _pick.offsetWidth || 300;
    var left = Math.min(Math.max(8, r.left), window.innerWidth - w - 8);
    var top = r.top - (_pick.offsetHeight || 48) - 8;
    if (top < 8) top = r.bottom + 8;
    _pick.style.left = left + 'px';
    _pick.style.top = top + 'px';
  }
}

/* ---------- Toggle ---------- */
async function react(msgId, emoji) {
  if (typeof API === 'undefined' || !API.post) return;
  try {
    var r = await API.post('/chat-rooms/messages/' + msgId + '/react', { emoji: emoji });
    var d = (r && r.data) ? r.data : r;
    var row = document.querySelector('.wa-mr[data-msg-id="' + msgId + '"]');
    if (row) paintRow(row, (d && d.reactions) ? d.reactions : []);
  } catch (e) {
    if (typeof Toast !== 'undefined') Toast.error('Reaktion fehlgeschlagen');
  }
}

/* ---------- Rendern ---------- */
function paintRow(row, list) {
  var host = row.querySelector('.wa-bub') || row;
  var old = host.querySelector('.gl-rx');
  if (old) old.remove();

  var msgId = row.dataset.msgId;
  if (!msgId) return;

  var bar = document.createElement('div');
  bar.className = 'gl-rx';

  (list || []).forEach(function (rx) {
    var c = document.createElement('span');
    c.className = 'gl-rx-chip' + (rx.mine ? ' mine' : '');
    c.innerHTML = '';
    c.appendChild(document.createTextNode(rx.emoji));
    var b = document.createElement('b');
    b.textContent = rx.count;
    c.appendChild(b);
    c.addEventListener('click', function (ev) {
      ev.stopPropagation();
      react(msgId, rx.emoji);
    });
    bar.appendChild(c);
  });

  var add = document.createElement('span');
  add.className = 'gl-rx-chip gl-rx-add';
  add.textContent = '\u263A+';
  add.title = 'Reagieren';
  add.addEventListener('click', function (ev) {
    ev.stopPropagation();
    openPick(msgId, add);
  });
  bar.appendChild(add);

  host.appendChild(bar);
}

async function decorate(container) {
  if (!container || typeof API === 'undefined' || !API.get) return;
  var rows = container.querySelectorAll('.wa-mr[data-msg-id]');
  if (!rows.length) return;

  var ids = [];
  rows.forEach(function (r) {
    var id = parseInt(r.dataset.msgId, 10);
    if (id > 0 && ids.indexOf(id) === -1) ids.push(id);
  });
  ids = ids.slice(-100);

  var map = {};
  try {
    var res = await API.get('/chat-rooms/messages/reactions?ids=' + ids.join(','));
    var d = (res && res.data) ? res.data : res;
    map = (d && d.reactions) ? d.reactions : {};
  } catch (e) { map = {}; }

  rows.forEach(function (r) {
    paintRow(r, map[r.dataset.msgId] || []);
  });
}

/* ---------- Hook ---------- */
function hook() {
  if (!window.WaChatRender || WaChatRender.__glRx) return !!(window.WaChatRender);
  var orig = WaChatRender.render;
  if (typeof orig !== 'function') return false;
  WaChatRender.render = function (container) {
    var out = orig.apply(this, arguments);
    try { setTimeout(function () { decorate(container); }, 60); } catch (e) {}
    return out;
  };
  WaChatRender.__glRx = 1;
  return true;
}

css();
var tries = 0;
var boot = setInterval(function () {
  tries++;
  if (hook() || tries > 100) clearInterval(boot);
}, 300);

window.addEventListener('resize', closePick);

})();
