/**
 * gl-push-cta-bar.js v1.0 (21.08.2026)
 *
 * Warum eine eigene Leiste?
 * Bisher gab es ZWEI Wege, Push anzubieten, und beide greifen nur in einem
 * schmalen Sonderfall:
 *   - push-notifications.js (Soft-Ask #gl-push-bar): laeuft ausschliesslich
 *     bei Notification.permission === 'default' und zusaetzlich nur, wenn
 *     'gl_push_asked' noch nicht gesetzt ist.
 *   - member-push-optin-guard-patch.js (#gl-push-optin-bar): laeuft
 *     ausschliesslich bei permission === 'granted' OHNE serverseitiges
 *     Opt-in — also nur, wenn der Browser die Origin schon kannte.
 * Wer das Benachrichtigungs-Sheet weggeklickt hat oder bei wem
 * pushManager.subscribe() gescheitert ist, faellt durch beide Raster: es gibt
 * keine Subscription, aber auch keine Aufforderung mehr.
 *
 * Diese Leiste schliesst genau diese Luecke. Massgeblich ist der SERVER-
 * Status (push_active aus /consent/marketing, abgeleitet aus
 * push_subscriptions), nicht die Browser-Permission — nur so wird der Fall
 * "Permission erteilt, Abo trotzdem nicht angekommen" ueberhaupt sichtbar.
 *
 * Anzeige nur wenn ALLES zutrifft:
 *   - Member/Free, eingeloggt, auf /dashboard, /feed oder /
 *   - Push technisch moeglich, Permission nicht 'denied'
 *   - serverseitig KEINE Subscription
 *   - das Benachrichtigungs-Sheet ist gerade nicht offen
 *   - nicht in den letzten 24 h weggeklickt (gl_pushcta_snooze)
 *
 * Der Punktwert kommt aus den Earn-Rules (Server), damit die Zahl nirgends
 * dupliziert wird. Nach erfolgreichem Abo wird /push/reward-optin gerufen —
 * zu diesem Zeitpunkt steht die Subscription garantiert.
 *
 * Mobile-first: Touch-Targets >= 44px, safe-area, kein Overlay ueber der
 * Eingabezeile (bottom-Abstand). Additiv, keine fremde Datei geaendert.
 */
(function () {
  'use strict';

  if (!('Notification' in window)) return;
  if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;

  var BAR_ID = 'gl-push-cta-bar';
  var SNOOZE_KEY = 'gl_pushcta_snooze';
  var SNOOZE_MS = 86400000;          // 24 h
  var points = 0;
  var checked = false;

  function token() {
    try {
      if (typeof State !== 'undefined' && State.token) return State.token;
      return localStorage.getItem('gl_token') || '';
    } catch (e) { return ''; }
  }

  function headers() {
    var h = { 'Content-Type': 'application/json' };
    var t = token();
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
  }

  function isMember() {
    try {
      return typeof State !== 'undefined' && State.user &&
        (State.user.role === 'member' || State.user.role === 'free');
    } catch (e) { return false; }
  }

  function onApp() {
    var p = (location.pathname || '').replace(/\/+$/, '') || '/';
    if (p.indexOf('/admin') === 0 || p.indexOf('/superadmin') === 0) return false;
    return p === '/dashboard' || p === '/feed' || p === '/';
  }

  function snoozed() {
    try { return parseInt(localStorage.getItem(SNOOZE_KEY) || '0', 10) > Date.now(); }
    catch (e) { return false; }
  }

  function snooze() {
    try { localStorage.setItem(SNOOZE_KEY, String(Date.now() + SNOOZE_MS)); } catch (e) {}
  }

  function b64ToUint8(s) {
    var pad = '='.repeat((4 - s.length % 4) % 4);
    var b64 = (s + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(b64);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
  }

  function toastOk(m) { try { if (typeof Toast !== 'undefined' && Toast.success) Toast.success(m); } catch (e) {} }
  function toastErr(m) { try { if (typeof Toast !== 'undefined' && Toast.error) Toast.error(m); } catch (e) {} }

  /** Server-Status: gibt es wirklich eine Subscription? */
  function status() {
    return fetch('/api/v1/consent/marketing', { headers: headers(), credentials: 'include' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var d = (res && res.data) || {};
        points = parseInt(d.points_push, 10) || 0;
        return !!d.push_active;
      });
  }

  /** Kompletter Opt-in-Weg. Gibt true zurueck, wenn die Subscription steht. */
  function subscribeNow() {
    return Notification.requestPermission()
      .then(function (perm) {
        if (perm !== 'granted') return false;
        return navigator.serviceWorker.register('/sw.js', { scope: '/' })
          .then(function (reg) {
            return fetch('/api/v1/push/vapid-key')
              .then(function (r) { return r.json(); })
              .then(function (d) {
                var key = d.publicKey || (d.data && d.data.publicKey);
                if (!key) return false;
                return reg.pushManager.subscribe({
                  userVisibleOnly: true,
                  applicationServerKey: b64ToUint8(key)
                }).then(function (sub) {
                  var j = sub.toJSON();
                  return fetch('/api/v1/push/subscribe', {
                    method: 'POST', headers: headers(), credentials: 'include',
                    body: JSON.stringify({ endpoint: j.endpoint, keys: j.keys })
                  }).then(function (res) { return res.ok; });
                });
              });
          });
      })
      .catch(function () { return false; });
  }

  function award() {
    return fetch('/api/v1/push/reward-optin', {
      method: 'POST', headers: headers(), credentials: 'include', body: '{}'
    })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var d = (j && j.data) || j || {};
        return (d.awarded && d.points > 0) ? parseInt(d.points, 10) : 0;
      })
      .catch(function () { return 0; });
  }

  function show() {
    if (document.getElementById(BAR_ID)) return;

    var bar = document.createElement('div');
    bar.id = BAR_ID;
    bar.style.cssText =
      'position:fixed;left:0;right:0;bottom:0;z-index:99997;background:#4f46e5;color:#fff;' +
      'padding:14px 16px calc(14px + env(safe-area-inset-bottom,0px));display:flex;' +
      'align-items:center;gap:12px;flex-wrap:wrap;box-shadow:0 -4px 24px rgba(0,0,0,.28);' +
      'font-family:-apple-system,BlinkMacSystemFont,sans-serif';

    var chip = points > 0
      ? '<span style="display:inline-block;margin-left:8px;background:#22c55e;color:#fff;' +
        'font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;vertical-align:middle;' +
        'white-space:nowrap">+' + points + '</span>'
      : '';

    bar.innerHTML =
      '<div style="font-size:24px;flex-shrink:0">\uD83D\uDD14</div>' +
      '<div style="flex:1;min-width:170px">' +
        '<div style="font-weight:700;font-size:15px;margin-bottom:2px">Benachrichtigungen aktivieren</div>' +
        '<div style="font-size:12.5px;opacity:.88">Neue Beitr\u00E4ge & Antworten direkt aufs Ger\u00E4t.' +
        (points > 0 ? ' Daf\u00FCr gibt es <b>+' + points + ' Punkte</b>.' : '') +
        ' Jederzeit abschaltbar.</div>' +
      '</div>' +
      '<button id="gl-pushcta-yes" style="background:#fff;color:#4f46e5;border:none;padding:12px 20px;' +
        'border-radius:9px;cursor:pointer;font-size:14px;font-weight:700;white-space:nowrap;' +
        'min-height:44px;flex-shrink:0;font-family:inherit;-webkit-tap-highlight-color:transparent">' +
        'Aktivieren' + chip + '</button>' +
      '<button id="gl-pushcta-no" style="background:transparent;color:#fff;opacity:.6;border:none;' +
        'cursor:pointer;font-size:12px;white-space:nowrap;min-height:44px;padding:0 6px;flex-shrink:0;' +
        'font-family:inherit;-webkit-tap-highlight-color:transparent">Sp\u00E4ter</button>';

    document.body.appendChild(bar);

    var yes = document.getElementById('gl-pushcta-yes');
    var no = document.getElementById('gl-pushcta-no');

    yes.addEventListener('click', function () {
      yes.disabled = true;
      yes.textContent = '\u2026';
      subscribeNow().then(function (ok) {
        if (!ok) {
          yes.disabled = false;
          yes.innerHTML = 'Aktivieren' + chip;
          toastErr('Aktivierung nicht m\u00F6glich \u2014 bitte Benachrichtigungen im Browser erlauben.');
          return;
        }
        return award().then(function (p) {
          try { bar.remove(); } catch (e) {}
          toastOk(p > 0
            ? '\uD83D\uDD14 Aktiviert \u2014 +' + p + ' Punkte gutgeschrieben!'
            : '\uD83D\uDD14 Benachrichtigungen aktiviert!');
          try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (e) {}
        });
      });
    });

    no.addEventListener('click', function () {
      snooze();
      try { bar.remove(); } catch (e) {}
    });
  }

  function maybeShow() {
    if (checked) return;
    if (!isMember() || !token() || !onApp()) return;
    if (Notification.permission === 'denied') return;
    if (snoozed()) return;
    // Sheet und die beiden alten Banner haben Vorrang — nie zwei Abfragen.
    if (document.getElementById('gl-notify-sheet')) return;
    if (document.getElementById('gl-push-optin-bar')) return;
    if (document.getElementById('gl-push-bar')) return;

    checked = true;
    status().then(function (active) {
      if (active) return;
      if (document.getElementById('gl-notify-sheet')) { checked = false; return; }
      show();
    }).catch(function () { checked = false; });
  }

  // Erst nach dem Sheet-Fenster starten (das prueft bei ~1,8 s + 1,2 s Delay).
  setTimeout(maybeShow, 9000);
  setTimeout(maybeShow, 20000);

  window.addEventListener('popstate', function () {
    if (!onApp()) {
      var b = document.getElementById(BAR_ID);
      if (b) { try { b.remove(); } catch (e) {} }
      return;
    }
    setTimeout(maybeShow, 3000);
  });
})();
