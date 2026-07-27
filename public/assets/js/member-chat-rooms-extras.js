/**
 * member-chat-rooms-extras.js v1.1 (27.07.2026)
 *
 *  1. "Entdecken"   — oeffentliche Gruppen finden + beitreten
 *  2. "Verpasst?"   — KI-Zusammenfassung ungelesener Nachrichten
 *  3. "Teilen"      — Nachricht in den Community-Feed
 *  4. "Diskutieren" — Gruppe aus einem Feed-Post
 *  5. v1.1: Einlade-Leiste direkt ueber dem Gruppen-Composer (#wgf-feed),
 *           sichtbar ohne ⋮-Menue. Nur Owner/Admin, nur echte Gruppen.
 *
 * Rein additiv. Kein MutationObserver auf body (Projektregel).
 */
(function () {
'use strict';

function api() { return (typeof API !== 'undefined' && API.get) ? API : null; }
function unwrap(r) { return (r && r.data) ? r.data : r; }
function roomId() { var m = location.pathname.match(/^\/messages\/(\d+)/); return m ? m[1] : null; }
function esc(t) { return (window.H && H.esc) ? H.esc(t) : String(t == null ? '' : t); }
function toast(kind, msg) { if (typeof Toast !== 'undefined' && Toast[kind]) Toast[kind](msg); }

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
    '.gl-discuss-btn{display:inline-flex;align-items:center;gap:5px;margin:6px 0 0;padding:5px 10px;border:1px solid var(--border);border-radius:14px;background:none;font-size:12px;cursor:pointer}',
    '.gl-share{opacity:.4}.gl-share:hover{opacity:.9}',
    '#gl-inv-bar{background:var(--bg-card,#fff);border:1px solid var(--border,#e9edef);border-radius:12px;padding:10px 12px;margin-bottom:8px}',
    '#gl-inv-bar .gl-inv-top{display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;margin-bottom:8px}',
    '#gl-inv-url{width:100%;font-size:11px;padding:7px 9px;border:1px solid var(--border,#e9edef);border-radius:8px;background:transparent;color:inherit;margin-bottom:8px}',
    '#gl-inv-bar .gl-inv-btns{display:flex;gap:8px}',
    '#gl-inv-bar .gl-inv-btns button{flex:1;padding:8px;border-radius:8px;border:none;font-size:13px;font-weight:600;cursor:pointer}',
    '#gl-inv-copy{background:var(--primary,#00a884);color:#fff}',
    '#gl-inv-share{background:rgba(0,0,0,.07);color:inherit}'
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
    if (op) { o.remove(); Router.navigate('/messages/' + op.dataset.open); return; }
    if (!j) return;
    j.disabled = true; j.textContent = '...';
    api().post('/chat-rooms/' + j.dataset.join + '/join-public').then(function () {
      var id = j.dataset.join;
      o.remove(); toast('success', 'Beigetreten');
      Router.navigate('/messages/' + id);
    }).catch(function () {
      j.disabled = false; j.textContent = 'Beitreten';
      toast('error', 'Beitritt fehlgeschlagen');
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
      if (!api()) return;
      b.disabled = true; b.textContent = 'Wird erstellt...';
      api().post('/chat-rooms/from-post/' + card.dataset.pid).then(function (r) {
        var d = unwrap(r) || {};
        if (d.room_id) { toast('success', 'Gruppe erstellt'); Router.navigate('/messages/' + d.room_id); }
        else { b.disabled = false; b.textContent = '\uD83D\uDCAC Diskussion starten'; }
      }).catch(function () {
        b.disabled = false; b.textContent = '\uD83D\uDCAC Diskussion starten';
        toast('error', 'Nicht m\u00f6glich');
      });
    });
    card.appendChild(b);
  });
}

/* ---------- 5. Einlade-Leiste im Gruppen-Feed ---------- */
var _invTried = {};

function injectInviteBar() {
  var feed = document.getElementById('wgf-feed');
  if (!feed || document.getElementById('gl-inv-bar')) return;

  var item = (typeof WaContent !== 'undefined') ? WaContent._lastItem : null;
  var rid = item && item.raw && item.raw.id;
  if (!rid || !api()) return;
  if (_invTried[rid]) return;
  _invTried[rid] = 1;

  api().post('/chat-rooms/' + rid + '/invite-link').then(function (r) {
    var d = unwrap(r) || {};
    if (!d.link) return;
    var f = document.getElementById('wgf-feed');
    if (!f || document.getElementById('gl-inv-bar')) return;

    var bar = document.createElement('div');
    bar.id = 'gl-inv-bar';
    bar.innerHTML =
      '<div class="gl-inv-top">\uD83D\uDD17 Einlade-Link</div>' +
      '<input id="gl-inv-url" value="' + esc(d.link) + '" readonly>' +
      '<div class="gl-inv-btns">' +
      '<button id="gl-inv-copy" type="button">Kopieren</button>' +
      '<button id="gl-inv-share" type="button">Teilen</button></div>';
    f.insertBefore(bar, f.firstChild);

    function copy() {
      var i = document.getElementById('gl-inv-url');
      if (!i) return;
      if (navigator.clipboard) {
        navigator.clipboard.writeText(i.value).then(function () { toast('success', 'Link kopiert!'); })
          .catch(fallback);
      } else { fallback(); }
      function fallback() {
        i.removeAttribute('readonly'); i.select(); i.setSelectionRange(0, 99999);
        try { document.execCommand('copy'); toast('success', 'Link kopiert!'); } catch (e) {}
        i.setAttribute('readonly', 'readonly');
      }
    }

    document.getElementById('gl-inv-copy').addEventListener('click', copy);
    document.getElementById('gl-inv-share').addEventListener('click', function () {
      var nm = (item.name || (item.raw && item.raw.name) || 'Gruppe');
      if (navigator.share) {
        navigator.share({ title: nm, text: 'Komm in die Gruppe "' + nm + '":', url: d.link }).catch(function () {});
      } else { copy(); toast('info', 'Link kopiert \u2014 jetzt einf\u00fcgen und versenden'); }
    });
  }).catch(function () { /* kein Owner/Admin oder kein Gruppen-Raum */ });
}

/* ---------- Paint-Loop ---------- */
setInterval(function () {
  if (document.hidden) return;
  try {
    if (location.pathname === '/messages') injectDiscoverBtn();
    if (roomId()) { injectSummaryBtn(); injectShareChips(); }
    if (location.pathname === '/dashboard') { injectDiscussBtns(); injectInviteBar(); }
  } catch (e) {}
}, 1200);

})();
