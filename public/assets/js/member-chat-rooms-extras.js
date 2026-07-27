/**
 * member-chat-rooms-extras.js v1.3 (27.07.2026)
 *
 * v1.3: FIX Selektor fuer Feed-Karten. Die Dashboard-Karten heissen
 *       .wfc-card[data-post-id] (member-wa-feed-cards-patch.js v6.6),
 *       nicht .wa-fc[data-pid]. Der Button "Diskussion starten" sitzt jetzt
 *       als Icon in der Kopfzeile der Karte (.wfc-menu) — dort ist immer
 *       Platz, auch auf schmalen Displays.
 * v1.2: Einlade-Leiste im Gruppen-Feed (jetzt in member-wa-group-feed-extras.js)
 * v1.1: Erstfassung
 *
 * Inhalt:
 *   8. "Diskussion starten" — Gruppe aus einem Feed-Post (Dashboard)
 *   3./7./9. fuer die alte /messages-Seite (Shell-Variante liegt in
 *            member-wa-group-feed-extras.js)
 *
 * Kein MutationObserver auf body (Projektregel).
 */
(function () {
'use strict';

function api() { return (typeof API !== 'undefined' && API.get) ? API : null; }
function unwrap(r) { return (r && r.data) ? r.data : r; }
function roomId() { var m = location.pathname.match(/^\/messages\/(\d+)/); return m ? m[1] : null; }
function esc(t) { return (window.H && H.esc) ? H.esc(t) : String(t == null ? '' : t); }
function toast(k, m) { if (typeof Toast !== 'undefined' && Toast[k]) Toast[k](m); }

/* ---------- CSS ---------- */
(function css() {
  if (document.getElementById('gl-crx-css')) return;
  var s = document.createElement('style');
  s.id = 'gl-crx-css';
  s.textContent = [
    '.gl-crx-card{display:flex;gap:10px;align-items:center;padding:10px 12px;border:1px solid var(--border);border-radius:12px;margin-bottom:8px}',
    '.gl-crx-ico{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:19px;background:rgba(0,0,0,.05);flex-shrink:0}',
    '.gl-crx-meta{flex:1;min-width:0}',
    '.gl-crx-meta b{display:block;font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
    '.gl-crx-meta span{font-size:12px;opacity:.65}',
    '.gl-crx-sum{font-size:14px;line-height:1.6;white-space:pre-wrap}',
    '.gl-discuss-btn{background:none;border:none;cursor:pointer;padding:2px;color:#8696a0;font-size:14px;line-height:1}',
    '.gl-discuss-btn:hover{color:#00a884}',
    '.gl-share{opacity:.4}.gl-share:hover{opacity:.9}'
  ].join('');
  document.head.appendChild(s);
})();

/* ---------- Modal ---------- */
function modal(title, bodyHtml) {
  document.getElementById('gl-crx-modal')?.remove();
  var o = document.createElement('div');
  o.className = 'modal-overlay';
  o.id = 'gl-crx-modal';
  o.innerHTML = '<div class="modal" style="max-width:460px;">' +
    '<div class="modal-header"><h3>' + title + '</h3>' +
    '<button class="btn btn-ghost btn-sm" data-gl-close>&#10005;</button></div>' +
    '<div class="modal-body" id="gl-crx-body">' + bodyHtml + '</div></div>';
  document.body.appendChild(o);
  o.addEventListener('click', function (e) {
    if (e.target === o || e.target.closest('[data-gl-close]')) o.remove();
  });
  return o;
}

/* ---------- 8. Diskussion aus Post (Dashboard-Feed) ---------- */
function injectDiscussBtns() {
  document.querySelectorAll('.wfc-card[data-post-id]').forEach(function (card) {
    if (card.querySelector('.gl-discuss-btn')) return;
    var menu = card.querySelector('.wfc-menu');
    if (!menu) return;

    var b = document.createElement('button');
    b.className = 'gl-discuss-btn';
    b.type = 'button';
    b.title = 'Diskussion in eigener Gruppe starten';
    b.innerHTML = '&#128172;';
    b.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      startDiscussion(card.getAttribute('data-post-id'), b);
    });
    menu.insertBefore(b, menu.firstChild);
  });
}

function startDiscussion(pid, btn) {
  if (!pid || !api()) return;
  if (!confirm('Eigene Gruppe zu diesem Beitrag starten?')) return;
  btn.disabled = true;
  btn.style.opacity = '.3';
  api().post('/chat-rooms/from-post/' + pid).then(function (r) {
    var d = unwrap(r) || {};
    if (d.room_id) {
      toast('success', 'Gruppe erstellt');
      location.href = '/dashboard?openRoom=' + d.room_id;
    } else {
      btn.disabled = false; btn.style.opacity = '';
    }
  }).catch(function () {
    btn.disabled = false; btn.style.opacity = '';
    toast('error', 'Nicht moeglich');
  });
}

/* ---------- 3. Entdecken (alte /messages-Seite) ---------- */
function injectDiscoverBtn() {
  var anchor = document.getElementById('cr-new-group');
  if (!anchor || document.getElementById('gl-discover-btn')) return;
  var b = document.createElement('button');
  b.className = 'btn btn-secondary btn-sm';
  b.id = 'gl-discover-btn';
  b.style.marginRight = '8px';
  b.textContent = '\uD83D\uDD0D Entdecken';
  b.addEventListener('click', openDiscover);
  anchor.parentNode.insertBefore(b, anchor);
}

function openDiscover() {
  var A = api(); if (!A) return;
  var o = modal('\u00D6ffentliche Gruppen', '<div class="skeleton" style="height:120px"></div>');
  A.get('/chat-rooms/discover').then(function (r) {
    var g = (unwrap(r) || {}).groups || [];
    var body = document.getElementById('gl-crx-body');
    if (!body) return;
    if (!g.length) {
      body.innerHTML = '<p class="text-muted">Aktuell gibt es keine \u00f6ffentlichen Gruppen.</p>';
      return;
    }
    body.innerHTML = g.map(function (x) {
      var btn = x.is_member
        ? '<button class="btn btn-ghost btn-sm" data-open="' + x.id + '">\u00d6ffnen</button>'
        : (x.is_full ? '<span class="text-sm text-muted">Voll</span>'
                     : '<button class="btn btn-primary btn-sm" data-join="' + x.id + '">Beitreten</button>');
      return '<div class="gl-crx-card"><div class="gl-crx-ico">' + (x.emoji || '\uD83D\uDC65') + '</div>' +
        '<div class="gl-crx-meta"><b>' + esc(x.name || 'Gruppe') + '</b><span>' +
        x.member_count + '/' + x.max_members + ' Mitglieder</span></div>' + btn + '</div>';
    }).join('');
  }).catch(function () {
    var body = document.getElementById('gl-crx-body');
    if (body) body.innerHTML = '<p class="text-muted">Konnte nicht geladen werden.</p>';
  });

  o.addEventListener('click', function (e) {
    var j = e.target.closest('[data-join]');
    var op = e.target.closest('[data-open]');
    if (op) { o.remove(); location.href = '/dashboard?openRoom=' + op.dataset.open; return; }
    if (!j) return;
    var id = j.dataset.join;
    j.disabled = true; j.textContent = '...';
    api().post('/chat-rooms/' + id + '/join-public').then(function () {
      o.remove(); toast('success', 'Beigetreten');
      location.href = '/dashboard?openRoom=' + id;
    }).catch(function () {
      j.disabled = false; j.textContent = 'Beitreten';
      toast('error', 'Beitritt fehlgeschlagen');
    });
  });
}

/* ---------- 7. Zusammenfassung (alte /messages-Seite) ---------- */
function injectSummaryBtn() {
  var head = document.getElementById('cr-header');
  if (!head || !roomId() || document.getElementById('gl-sum-btn')) return;
  var b = document.createElement('button');
  b.className = 'btn btn-ghost btn-sm';
  b.id = 'gl-sum-btn';
  b.title = 'Was habe ich verpasst?';
  b.textContent = '\u2728';
  b.style.fontSize = '16px';
  b.addEventListener('click', openSummary);
  var info = document.getElementById('cr-info-btn');
  if (info) head.insertBefore(b, info); else head.appendChild(b);
}

function openSummary() {
  var id = roomId(); if (!id || !api()) return;
  modal('\u2728 Was du verpasst hast', '<div class="skeleton" style="height:80px"></div>');
  api().post('/chat-rooms/' + id + '/summary').then(function (r) {
    var d = unwrap(r) || {};
    var body = document.getElementById('gl-crx-body');
    if (!body) return;
    body.innerHTML = d.summary
      ? '<div style="margin-bottom:8px"><span class="gl-ai-tag">\uD83E\uDD16 KI-generiert</span></div>' +
        '<div class="gl-crx-sum">' + esc(d.summary) + '</div>'
      : '<p class="text-muted">Du hast nichts Wesentliches verpasst.</p>';
  }).catch(function () {
    var body = document.getElementById('gl-crx-body');
    if (body) body.innerHTML = '<p class="text-muted">Zusammenfassung gerade nicht m\u00f6glich.</p>';
  });
}

/* ---------- 9. Nachricht teilen (alte /messages-Seite) ---------- */
function injectShareChips() {
  document.querySelectorAll('.gl-rx').forEach(function (bar) {
    if (bar.querySelector('.gl-share')) return;
    var row = bar.closest('[data-msg-id]');
    if (!row) return;
    var c = document.createElement('span');
    c.className = 'gl-rx-chip gl-share';
    c.title = 'In den Feed teilen';
    c.textContent = '\u2197';
    c.addEventListener('click', function (e) {
      e.stopPropagation();
      var id = row.getAttribute('data-msg-id');
      if (!id || !api()) return;
      if (!confirm('Diese Nachricht im Community-Feed teilen?')) return;
      c.style.opacity = '.2';
      api().post('/chat-rooms/messages/' + id + '/share').then(function () {
        toast('success', 'Im Feed geteilt'); c.style.opacity = '.4';
      }).catch(function () { c.style.opacity = '.4'; toast('error', 'Teilen fehlgeschlagen'); });
    });
    bar.appendChild(c);
  });
}

/* ---------- Paint-Loop ---------- */
setInterval(function () {
  if (document.hidden) return;
  try {
    if (location.pathname === '/dashboard') injectDiscussBtns();
    if (location.pathname === '/messages') injectDiscoverBtn();
    if (roomId()) { injectSummaryBtn(); injectShareChips(); }
  } catch (e) {}
}, 1200);

})();
