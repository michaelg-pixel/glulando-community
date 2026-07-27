/**
 * member-join-open-room-patch.js v1.0 (27.07.2026)
 *
 * Problem: /messages/join/{token} landete nach dem Beitritt auf /messages/{id}
 * (alte Chat-Seite) statt in der Gruppe der WhatsApp-Shell.
 *
 * Loesung:
 *  1. Join wird beim Laden der URL selbst ausgefuehrt (nicht ueber die Route)
 *     -> danach Redirect auf /dashboard?openRoom={id}
 *  2. Nicht eingeloggt? Token wird gemerkt und nach dem Login automatisch
 *     eingeloest (Einladung von ausserhalb funktioniert dadurch).
 *  3. ?openRoom={id} oeffnet den Raum in der Shell (analog openSpace).
 *
 * Kein MutationObserver auf body (Projektregel).
 */
(function () {
'use strict';

var KEY = 'gl_pending_join';

function joinToken() {
  var m = location.pathname.match(/^\/messages\/join\/([A-Za-z0-9]{16,})/);
  return m ? m[1] : null;
}

function openRoomParam() {
  try {
    var v = new URLSearchParams(location.search).get('openRoom');
    return v && /^\d+$/.test(v) ? parseInt(v, 10) : null;
  } catch (e) { return null; }
}

function clearParam() {
  try {
    var u = new URL(location.href);
    u.searchParams.delete('openRoom');
    history.replaceState({}, '', u.pathname + (u.search || '') + (u.hash || ''));
  } catch (e) {}
}

function ready() {
  return typeof API !== 'undefined' && API.post &&
         typeof State !== 'undefined' && State.token;
}

/* ---------- 1 + 2: Beitritt ---------- */
function doJoin(token) {
  API.post('/chat-rooms/join/' + token).then(function (r) {
    var d = (r && r.data) ? r.data : r;
    try { localStorage.removeItem(KEY); } catch (e) {}
    if (d && d.room_id) {
      if (typeof Toast !== 'undefined') {
        Toast[d.already_member ? 'info' : 'success'](
          d.already_member ? 'Du bist bereits Mitglied.' : 'Willkommen in der Gruppe!'
        );
      }
      location.replace('/dashboard?openRoom=' + d.room_id);
    } else {
      if (typeof Toast !== 'undefined') Toast.error('Beitritt fehlgeschlagen');
      location.replace('/dashboard');
    }
  }).catch(function () {
    try { localStorage.removeItem(KEY); } catch (e) {}
    if (typeof Toast !== 'undefined') Toast.error('Einlade-Link ungueltig oder abgelaufen');
    location.replace('/dashboard');
  });
}

function handleJoinUrl() {
  var t = joinToken();
  if (!t) return;
  try { localStorage.setItem(KEY, t); } catch (e) {}

  var tries = 0;
  var iv = setInterval(function () {
    if (ready()) { clearInterval(iv); doJoin(t); return; }
    if (++tries > 40) clearInterval(iv); // ~10s -> Login-Redirect uebernimmt
  }, 250);
}

function handlePendingAfterLogin() {
  var t = null;
  try { t = localStorage.getItem(KEY); } catch (e) {}
  if (!t || joinToken()) return;

  var tries = 0;
  var iv = setInterval(function () {
    if (ready()) { clearInterval(iv); doJoin(t); return; }
    if (++tries > 40) clearInterval(iv);
  }, 250);
}

/* ---------- 3: Raum in der Shell oeffnen ---------- */
function waitFor(check, cb, maxTries, ms) {
  var n = 0;
  var iv = setInterval(function () {
    if (check()) { clearInterval(iv); cb(); return; }
    if (++n > (maxTries || 50)) { clearInterval(iv); clearParam(); }
  }, ms || 200);
}

function openRoom(id) {
  waitFor(
    function () { return typeof WaDash !== 'undefined' && WaDash.switchSection && typeof WaContent !== 'undefined' && WaContent.open; },
    function () {
      // Warten bis der initiale Auto-Open durch ist (sonst ueberschreibt er uns)
      var n = 0;
      var iv = setInterval(function () {
        var shell = document.getElementById('wa-shell');
        if ((shell && shell.classList.contains('wa-show-ct')) || ++n > 10) {
          clearInterval(iv);
          go(id);
        }
      }, 200);
    }
  );
}

function go(id) {
  try { WaDash.switchSection('chats'); } catch (e) {}
  API.get('/chat-rooms/' + id + '/messages?limit=1').then(function (r) {
    var d = (r && r.data) ? r.data : r;
    var room = d && d.room;
    if (!room) { clearParam(); return; }
    setTimeout(function () {
      try {
        WaContent.open({
          type: 'room',
          name: room.name || 'Gruppe',
          ico: room.emoji || '\uD83D\uDC65',
          raw: {
            id: room.id,
            name: room.name,
            type: room.type,
            member_count: room.member_count
          }
        });
        document.getElementById('wa-shell')?.classList.add('wa-show-ct');
      } catch (e) {}
      clearParam();
    }, 300);
  }).catch(function () { clearParam(); });
}

/* ---------- Start ---------- */
if (joinToken()) {
  handleJoinUrl();
} else if (location.pathname === '/dashboard') {
  var rid = openRoomParam();
  if (rid) openRoom(rid);
  else handlePendingAfterLogin();
}

})();
