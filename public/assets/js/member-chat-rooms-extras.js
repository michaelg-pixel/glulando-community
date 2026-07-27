/**
 * member-chat-rooms-extras.js v1.0 (27.07.2026)
 *
 * Erweitert den Gruppenchat um:
 *  1. "Entdecken"  — oeffentliche Gruppen finden + beitreten (/chat-rooms/discover)
 *  2. "Verpasst?"  — KI-Zusammenfassung ungelesener Nachrichten (/chat-rooms/{id}/summary)
 *  3. "Teilen"     — Nachricht in den Community-Feed (/chat-rooms/messages/{id}/share)
 *  4. "Diskutieren"— Gruppe aus einem Feed-Post (/chat-rooms/from-post/{id})
 *
 * Rein additiv, kein Eingriff in bestehende Dateien.
 * Kein MutationObserver auf body (Projektregel) — Paint-Intervall mit Guards.
 */
(function () {
'use strict';

function api() { return (typeof API !== 'undefined' && API.get) ? API : null; }
function unwrap(r) { return (r && r.data) ? r.data : r; }
function roomId() { var m = location.pathname.match(/^\/messages\/(\d+)/); return m ? m[1] : null; }

/* ---------- CSS ---------- */
(function css() {
  if (document.getElementById('gl-crx-css')) return;
  var s = document.createElement('style');
  s.id = 'gl-crx-css';
  s.textContent = [
    '.gl-crx-card{display:flex;gap:10px;align-items:center;padding:10px 12px;border:1px solid var(--border);',
    'border-radius:12px;margin-bottom:8px}',
    '.gl-crx-ico{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;',
    'font-size:19px;background:rgba(0,0,0,.05);flex-shrink:0}',
    '.gl-crx-meta{flex:1;min-width:0}',
    '.gl-crx-meta b{display:block;font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
    '.gl-crx-meta span{font-size:12px;opacity:.65}',
    '.gl-crx-sum{font-size:14px;line-height:1.6;white-space:pre-wrap}',
    '.gl-discuss-btn{display:inline-flex;align-items:center;gap:5px;margin:6px 0 0;padding:5px 10px;',
    'border:1px solid var(--border);border-radius:14px;background:none;font-size:12px;cursor:pointer}',
    '.gl-share{opacity:.4}', '.gl-share:hover{opacity:.9}'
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

/* ---------- 1. Entdecken ---------- */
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
      body.innerHTML = '<p class="text-muted">Aktuell gibt es keine \u00f6ffentlichen Gruppen. ' +
        'Erstelle eine und setze sie auf \u00f6ffentlich.</p>';
      return;
    }
    body.innerHTML = g.map(function (x) {
      var esc = (window.H && H.esc) ? H.esc : function (t) { return t; };
      var btn = x.is_member
        ? '<button class="btn btn-ghost btn-sm" data-open="' + x.id + '">\u00d6ffnen</button>'
        : (x.is_full
            ? '<span class="text-sm text-muted">Voll</span>'
            : '<button class="btn btn-primary btn-sm" data-join="' + x.id + '">Beitreten</button>');
      return '<div class="gl-crx-card">' +
        '<div class="gl-crx-ico">' + (x.emoji || '\uD83D\uDC65') + '</div>' +
        '<div class="gl-crx-meta"><b>' + esc(x.name || 'Gruppe') + '</b>' +
        '<span>' + x.member_count + '/' + x.max_members + ' Mitglieder' +
        (x.description ? ' \u00b7 ' + esc(String(x.description).substring(0, 50)) : '') + '</span></div>' +
        btn + '</div>';
    }).join('');
  }).catch(function () {
    var body = document.getElementById('gl-crx-body');
    if (body) body.innerHTML = '<p class="text-muted">Konnte nicht geladen werden.</p>';
  });

  o.addEventListener('click', function (e) {
    var j = e.target.closest('[data-join]');
    var op = e.target.closest('[data-open]');
    if (op) { o.remove(); Router.navigate('/messages/' + op.dataset.open); return; }
    if (!j) return;
    var id = j.dataset.join;
    j.disabled = true; j.textContent = '...';
    api().post('/chat-rooms/' + id + '/join-public').then(function () {
      o.remove();
      if (typeof Toast !== 'undefined') Toast.success('Beigetreten');
      Router.navigate('/messages/' + id);
    }).catch(function () {
      j.disabled = false; j.textContent = 'Beitreten';
      if (typeof Toast !== 'undefined') Toast.error('Beitritt fehlgeschlagen');
    });
  });
}

/* ---------- 2. Verpasst-Zusammenfassung ---------- */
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
  var o = modal('\u2728 Was du verpasst hast', '<div class="skeleton" style="height:80px"></div>');
  api().post('/chat-rooms/' + id + '/summary').then(function (r) {
    var d = unwrap(r) || {};
    var body = document.getElementById('gl-crx-body');
    if (!body) return;
    if (!d.summary) {
      body.innerHTML = '<p class="text-muted">Du hast nichts Wesentliches verpasst.</p>';
      return;
    }
    var esc = (window.H && H.esc) ? H.esc : function (t) { return t; };
    body.innerHTML = '<div style="margin-bottom:8px"><span class="gl-ai-tag">\uD83E\uDD16 KI-generiert</span></div>' +
      '<div class="gl-crx-sum">' + esc(d.summary) + '</div>';
  }).catch(function () {
    var body = document.getElementById('gl-crx-body');
    if (body) body.innerHTML = '<p class="text-muted">Zusammenfassung gerade nicht m\u00f6glich.</p>';
  });
  void o;
}

/* ---------- 3. Nachricht teilen ---------- */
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
      shareMsg(row.getAttribute('data-msg-id'), c);
    });
    bar.appendChild(c);
  });
}

function shareMsg(id, chip) {
  if (!id || !api()) return;
  if (!confirm('Diese Nachricht im Community-Feed teilen?')) return;
  chip.style.opacity = '.2';
  api().post('/chat-rooms/messages/' + id + '/share').then(function () {
    if (typeof Toast !== 'undefined') Toast.success('Im Feed geteilt');
    chip.style.opacity = '.4';
  }).catch(function () {
    chip.style.opacity = '.4';
    if (typeof Toast !== 'undefined') Toast.error('Teilen fehlgeschlagen');
  });
}

/* ---------- 4. Diskussion aus Post ---------- */
function injectDiscussBtns() {
  document.querySelectorAll('.wa-fc[data-pid]').forEach(function (card) {
    if (card.querySelector('.gl-discuss-btn')) return;
    var b = document.createElement('button');
    b.className = 'gl-discuss-btn';
    b.type = 'button';
    b.textContent = '\uD83D\uDCAC Diskussion starten';
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      startDiscussion(card.dataset.pid, b);
    });
    card.appendChild(b);
  });
}

function startDiscussion(pid, btn) {
  if (!pid || !api()) return;
  btn.disabled = true;
  btn.textContent = 'Wird erstellt...';
  api().post('/chat-rooms/from-post/' + pid).then(function (r) {
    var d = unwrap(r) || {};
    if (d.room_id) {
      if (typeof Toast !== 'undefined') Toast.success('Gruppe erstellt');
      Router.navigate('/messages/' + d.room_id);
    } else {
      btn.disabled = false;
      btn.textContent = '\uD83D\uDCAC Diskussion starten';
    }
  }).catch(function () {
    btn.disabled = false;
    btn.textContent = '\uD83D\uDCAC Diskussion starten';
    if (typeof Toast !== 'undefined') Toast.error('Nicht m\u00f6glich');
  });
}

/* ---------- Paint-Loop ---------- */
setInterval(function () {
  if (document.hidden) return;
  try {
    if (location.pathname === '/messages') injectDiscoverBtn();
    if (roomId()) { injectSummaryBtn(); injectShareChips(); }
    if (location.pathname === '/dashboard') injectDiscussBtns();
  } catch (e) {}
}, 1200);

})();
