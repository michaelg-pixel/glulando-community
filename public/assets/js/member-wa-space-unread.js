/**
 * member-wa-space-unread.js v1.0.1 (27.07.2026)
 * Ungelesen-Badges pro Space — loest Feed-Ueberflutung bei vielen Mitgliedern.
 *
 * Quelle : GET  /feed-unread   -> {spaces:{id:count}, feed:n, total:n}
 * Mark   : POST /feed-read     {space_id}
 *
 * Anzeige:
 *   - Mobile Space-Strip  (.wa-strip-it)  -> Punkt mit Zahl am Avatar
 *   - Desktop Space-Pills (.wa-sdesk-it)  -> Zahl-Chip in der Pill
 *   - Space-Liste links   (.wa-it[data-id^="sp-"]) -> Zahl-Chip rechts
 *
 * v1.0.1: Signatur beruecksichtigt die Anzahl vorhandener Badges. Der Spaces-Strip
 *   rendert sein innerHTML periodisch neu und loescht dabei die Badges — vorher
 *   blieb die Signatur gleich und die Badges kamen nicht zurueck.
 *
 * Kein MutationObserver auf body (Projektregel) — leichter Repaint-Intervall,
 * der bei unveraendertem Stand sofort abbricht.
 */
(function () {
'use strict';

var POLL_MS = 60000, PAINT_MS = 2000;
var COUNTS = {}, FEED_UNREAD = 0, LAST_SIG = '', _busy = false, _pollT = null;

function onDash() { return location.pathname === '/dashboard'; }
function ready() { return typeof API !== 'undefined' && API.get && typeof State !== 'undefined' && State.user; }
function isSuper() { return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin'; }

function injectCSS() {
  if (document.getElementById('gl-unr-css')) return;
  var s = document.createElement('style');
  s.id = 'gl-unr-css';
  s.textContent = [
    '.wa-strip-it{position:relative}',
    '.gl-unr-dot{position:absolute;top:0;right:6px;min-width:17px;height:17px;padding:0 4px;',
    'border-radius:9px;background:#ef4444;color:#fff;font-size:10px;font-weight:700;line-height:17px;',
    'text-align:center;box-shadow:0 0 0 2px #fff;pointer-events:none;z-index:2}',
    'body.dark .gl-unr-dot{box-shadow:0 0 0 2px #111b21}',
    '.gl-unr-chip{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;',
    'padding:0 5px;margin-left:6px;border-radius:9px;background:#ef4444;color:#fff;font-size:10px;',
    'font-weight:700;line-height:1;flex:0 0 auto}',
    '.wa-sdesk-it.active .gl-unr-chip{background:#00a884}',
    '.gl-unr-row{margin-left:auto}'
  ].join('');
  document.head.appendChild(s);
}

function fmt(n) { return n > 99 ? '99+' : String(n); }

/* ---------- Laden ---------- */
async function load() {
  if (_busy || !ready() || isSuper()) return;
  _busy = true;
  try {
    var r = await API.get('/feed-unread');
    var d = (r && r.data) ? r.data : r;
    COUNTS = (d && d.spaces) ? d.spaces : {};
    FEED_UNREAD = (d && d.feed) ? parseInt(d.feed, 10) || 0 : 0;
    LAST_SIG = '';
    paint();
  } catch (e) { /* still */ }
  _busy = false;
}

/* ---------- Zeichnen ---------- */
function sig() {
  var k = Object.keys(COUNTS).sort();
  var counts = k.map(function (id) { return id + ':' + COUNTS[id]; }).join(',');
  var slots = document.querySelectorAll('.wa-strip-it,.wa-sdesk-it,.wa-it[data-id^="sp-"]').length;
  var drawn = document.querySelectorAll('.gl-unr-dot,.gl-unr-chip').length;
  return counts + '|f' + FEED_UNREAD + '|s' + slots + '|d' + drawn;
}

function paint() {
  if (!onDash() || isSuper()) return;
  var s = sig();
  if (s === LAST_SIG) return;

  document.querySelectorAll('.gl-unr-dot,.gl-unr-chip').forEach(function (e) { e.remove(); });

  // Mobile-Strip
  document.querySelectorAll('.wa-strip-it').forEach(function (el) {
    var n = parseInt(COUNTS[el.dataset.sid], 10) || 0;
    if (n <= 0) return;
    var b = document.createElement('span');
    b.className = 'gl-unr-dot';
    b.textContent = fmt(n);
    el.appendChild(b);
  });

  // Desktop-Pills
  document.querySelectorAll('.wa-sdesk-it').forEach(function (el) {
    var n = parseInt(COUNTS[el.dataset.sid], 10) || 0;
    if (n <= 0) return;
    var b = document.createElement('span');
    b.className = 'gl-unr-chip';
    b.textContent = fmt(n);
    el.appendChild(b);
  });

  // Space-Liste (linke Spalte)
  document.querySelectorAll('.wa-it[data-id^="sp-"]').forEach(function (el) {
    var sid = (el.dataset.id || '').replace('sp-', '');
    var n = parseInt(COUNTS[sid], 10) || 0;
    if (n <= 0) return;
    var row = el.querySelector('.wa-it-row') || el;
    var b = document.createElement('span');
    b.className = 'gl-unr-chip gl-unr-row';
    b.textContent = fmt(n);
    row.appendChild(b);
  });

  LAST_SIG = sig();
}

/* ---------- Gelesen markieren ---------- */
function markRead(sid) {
  if (typeof API === 'undefined' || !API.post) return;
  var id = parseInt(sid, 10);
  if (isNaN(id) || id < 0) return;
  try {
    API.post('/feed-read', { space_id: id }).then(function () {
      if (id > 0) { delete COUNTS[id]; } else { FEED_UNREAD = 0; }
      LAST_SIG = '';
      paint();
      setTimeout(load, 1500);
    }).catch(function () {});
  } catch (e) {}
}

document.addEventListener('click', function (e) {
  if (!onDash()) return;

  var strip = e.target.closest('.wa-strip-it,.wa-sdesk-it');
  if (strip && strip.dataset.sid) { markRead(strip.dataset.sid); return; }

  var item = e.target.closest('.wa-it[data-id^="sp-"]');
  if (item) { markRead((item.dataset.id || '').replace('sp-', '')); return; }

  var feedTab = e.target.closest('[data-s="feed"]');
  if (feedTab) { setTimeout(function () { markRead(0); }, 800); }
}, true);

/* ---------- Start ---------- */
function start() {
  if (_pollT) return;
  injectCSS();
  load();
  _pollT = setInterval(function () {
    if (document.hidden || !onDash()) return;
    load();
  }, POLL_MS);
  setInterval(paint, PAINT_MS);
}

document.addEventListener('visibilitychange', function () {
  if (!document.hidden && onDash()) load();
});

var _boot = setInterval(function () {
  if (!ready()) return;
  clearInterval(_boot);
  if (onDash()) start();
}, 400);

var _lastPath = location.pathname;
setInterval(function () {
  if (location.pathname === _lastPath) return;
  _lastPath = location.pathname;
  if (onDash() && ready()) { start(); LAST_SIG = ''; load(); }
}, 700);

window.glRefreshUnread = function () { LAST_SIG = ''; load(); };

})();
