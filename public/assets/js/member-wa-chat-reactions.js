/**
 * member-wa-chat-reactions.js v2.0 (27.07.2026)
 * Reaktionen auf Gruppen-/DM-Nachrichten.
 *
 * API : GET  /chat-rooms/messages/reactions?ids=1,2,3
 *       POST /chat-rooms/messages/{id}/react  {emoji}
 *
 * v2.0: Unterstuetzt beide Renderer:
 *       - /messages  -> globale msgHtml() aus member-chat-rooms.js (wird
 *         additiv ueberschrieben, damit data-msg-id + KI-Badge vorhanden sind)
 *       - WaChatRender (.wa-mr[data-msg-id]) -> Hook nach render()
 * v1.0: Erstfassung.
 *
 * Kein MutationObserver auf body (Projektregel) — leichter Paint-Intervall
 * mit Signatur-Abbruch.
 */
(function () {
'use strict';

var EMOJIS = ['\u2764\uFE0F', '\uD83D\uDD25', '\uD83D\uDCA1', '\uD83D\uDC4F', '\uD83C\uDFAF', '\uD83D\uDE02', '\uD83D\uDC4D'];
var CACHE = {};      // msgId -> [{emoji,count,mine}]
var LAST_IDS = '';
var _pick = null, _busy = false;

/* ---------- CSS ---------- */
function css() {
  if (document.getElementById('gl-rx-css')) return;
  var s = document.createElement('style');
  s.id = 'gl-rx-css';
  s.textContent = [
    '.gl-rx{display:flex;flex-wrap:wrap;gap:4px;margin-top:3px;align-items:center}',
    '.cr-msg-mine .gl-rx{justify-content:flex-end}',
    '.gl-rx-chip{display:inline-flex;align-items:center;gap:3px;height:22px;padding:0 7px;',
    'border-radius:11px;background:rgba(0,0,0,.06);border:1px solid transparent;font-size:12px;',
    'line-height:1;cursor:pointer;user-select:none;-webkit-tap-highlight-color:transparent}',
    '.gl-rx-chip.mine{background:rgba(0,168,132,.15);border-color:#00a884}',
    '.gl-rx-chip b{font-size:11px;font-weight:600;opacity:.75}',
    '.gl-rx-add{opacity:.4;font-size:13px;padding:0 6px}',
    '.gl-rx-add:hover{opacity:.9}',
    'body.dark .gl-rx-chip{background:rgba(255,255,255,.08)}',
    '.gl-ai-tag{display:inline-block;font-size:10px;font-weight:700;padding:1px 6px;border-radius:8px;',
    'background:#eef2ff;color:#4338ca;margin-bottom:2px}',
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

/* ---------- msgHtml-Override (/messages) ---------- */
function patchMsgHtml() {
  if (typeof window.msgHtml !== 'function' || window.msgHtml.__glRx) return false;
  window.msgHtml = function (m) {
    var esc = (window.H && H.esc) ? H.esc : function (t) { return String(t == null ? '' : t); };
    if (m.message_type === 'system') {
      return '<div class="cr-msg-system">' + esc(m.content) + '</div>';
    }
    var cls = m.is_mine ? 'cr-msg-mine' : 'cr-msg-other';
    var name = !m.is_mine ? '<div class="cr-msg-name">' + esc((m.sender && m.sender.name) || '') + '</div>' : '';
    var ai = m.is_ai ? '<div><span class="gl-ai-tag">\uD83E\uDD16 KI</span></div>' : '';
    var edited = m.is_edited ? ' <span style="opacity:.4;font-size:11px;">(bearbeitet)</span>' : '';
    var time = m.created_at
      ? new Date(m.created_at).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' })
      : '';
    var idAttr = m.id ? ' data-msg-id="' + m.id + '"' : '';
    return '<div class="cr-msg ' + cls + '"' + idAttr + '>' + name + ai +
      '<div class="cr-msg-bubble">' + esc(m.content || '') + edited + '</div>' +
      '<div class="cr-msg-time">' + time + '</div></div>';
  };
  window.msgHtml.__glRx = 1;
  return true;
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
    b.addEventListener('click', function (ev) { ev.stopPropagation(); closePick(); react(msgId, e); });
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
function react(msgId, emoji) {
  if (typeof API === 'undefined' || !API.post) return;
  API.post('/chat-rooms/messages/' + msgId + '/react', { emoji: emoji }).then(function (r) {
    var d = (r && r.data) ? r.data : r;
    CACHE[msgId] = (d && d.reactions) ? d.reactions : [];
    var row = document.querySelector('[data-msg-id="' + msgId + '"]');
    if (row) paintRow(row);
  }).catch(function () {
    if (typeof Toast !== 'undefined') Toast.error('Reaktion fehlgeschlagen');
  });
}

/* ---------- Rendern ---------- */
function paintRow(row) {
  var msgId = row.getAttribute('data-msg-id');
  if (!msgId) return;
  var list = CACHE[msgId] || [];

  var old = row.querySelector(':scope > .gl-rx');
  if (old) old.remove();

  var bar = document.createElement('div');
  bar.className = 'gl-rx';

  list.forEach(function (rx) {
    var c = document.createElement('span');
    c.className = 'gl-rx-chip' + (rx.mine ? ' mine' : '');
    c.appendChild(document.createTextNode(rx.emoji));
    var b = document.createElement('b');
    b.textContent = rx.count;
    c.appendChild(b);
    c.addEventListener('click', function (ev) { ev.stopPropagation(); react(msgId, rx.emoji); });
    bar.appendChild(c);
  });

  var add = document.createElement('span');
  add.className = 'gl-rx-chip gl-rx-add';
  add.textContent = '\u263A+';
  add.title = 'Reagieren';
  add.addEventListener('click', function (ev) { ev.stopPropagation(); openPick(msgId, add); });
  bar.appendChild(add);

  var timeEl = row.querySelector(':scope > .cr-msg-time');
  if (timeEl) row.insertBefore(bar, timeEl); else row.appendChild(bar);
}

function collectIds() {
  var rows = document.querySelectorAll('.cr-msg[data-msg-id], .wa-mr[data-msg-id]');
  var ids = [];
  rows.forEach(function (r) {
    var id = parseInt(r.getAttribute('data-msg-id'), 10);
    if (id > 0 && ids.indexOf(id) === -1) ids.push(id);
  });
  return ids.slice(-100);
}

function paintAll() {
  document.querySelectorAll('.cr-msg[data-msg-id], .wa-mr[data-msg-id]').forEach(paintRow);
}

function sync() {
  if (_busy || typeof API === 'undefined' || !API.get) return;
  var ids = collectIds();
  if (!ids.length) return;
  var sig = ids.join(',');
  if (sig === LAST_IDS) {
    // nur fehlende Balken nachziehen
    document.querySelectorAll('.cr-msg[data-msg-id], .wa-mr[data-msg-id]').forEach(function (r) {
      if (!r.querySelector(':scope > .gl-rx')) paintRow(r);
    });
    return;
  }
  _busy = true;
  API.get('/chat-rooms/messages/reactions?ids=' + sig).then(function (res) {
    var d = (res && res.data) ? res.data : res;
    var map = (d && d.reactions) ? d.reactions : {};
    ids.forEach(function (id) { CACHE[id] = map[id] || []; });
    LAST_IDS = sig;
    paintAll();
  }).catch(function () {}).then(function () { _busy = false; });
}

/* ---------- Hook fuer WaChatRender ---------- */
function hookWa() {
  if (!window.WaChatRender || WaChatRender.__glRx) return;
  var orig = WaChatRender.render;
  if (typeof orig !== 'function') return;
  WaChatRender.render = function () {
    var out = orig.apply(this, arguments);
    setTimeout(sync, 80);
    return out;
  };
  WaChatRender.__glRx = 1;
}

/* ---------- Start ---------- */
css();
var tries = 0;
var boot = setInterval(function () {
  tries++;
  patchMsgHtml();
  hookWa();
  if (tries > 120) clearInterval(boot);
}, 400);

setInterval(function () {
  if (document.hidden) return;
  if (!/^\/messages\//.test(location.pathname) && !document.querySelector('.wa-mr[data-msg-id]')) return;
  sync();
}, 1500);

window.addEventListener('resize', closePick);

})();
