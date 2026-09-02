/**
 * gl-push-state-sync.js v1.0 (02.09.2026)
 *
 * PROBLEM: Push hat zwei Wahrheiten, die nie abgeglichen werden.
 *   - SERVER (push_active aus /consent/marketing -> push_subscriptions):
 *     gilt pro USER. Danach richten sich das Benachrichtigungs-Sheet
 *     (member-newsletter-optin-patch.js v2.6), die "Erste Schritte"-
 *     Checkliste und gl-push-cta-bar.js.
 *   - BROWSER (Notification.permission): gilt pro GERAET/PROFIL. Danach
 *     richtet sich der Soft-Ask #gl-push-bar (push-notifications.js /
 *     gl-push-softask-timing.js) und der Guard-Banner #gl-push-optin-bar.
 *
 *   Real beobachtet (User 550, 02.09.): Subscription um 10:45 angelegt,
 *   um 10:55 zeigt das Sheet die Push-Zeile korrekt NICHT mehr (Server:
 *   aktiv), Sekunden spaeter kommt der Soft-Ask "Benachrichtigungen
 *   aktivieren +50" (Browser: permission 'default'). Der Member wird also
 *   zu etwas aufgefordert, das die Checkliste schon abgehakt hat — und der
 *   beworbene Bonus ist nicht mehr zu holen, denn die Earn-Rule
 *   'push_enabled' ist is_once.
 *
 *   Ausloeser sind Alltagsfaelle: neues Inkognito-Fenster, zweites Geraet,
 *   geloeschte Browserdaten, anderes Browser-Profil.
 *
 * FIX (additiv, keine Basisdatei angefasst), einmal pro Tab-Session:
 *   Server aktiv + lokales Abo vorhanden
 *       -> Soft-Ask hart unterdruecken (gl_push_asked='yes'), Banner raeumen.
 *   Server aktiv + kein lokales Abo + Permission 'granted'
 *       -> still nachlegen (subscribe + POST /push/subscribe), kein Banner.
 *   Server aktiv + kein lokales Abo + Permission 'default'
 *       -> Banner DARF kommen, aber ohne "+X Punkte": Chip wird durch einen
 *          unsichtbaren Platzhalter mit derselben ID ersetzt, damit
 *          member-push-reward-patch.js und gl-push-banner-points-patch.js
 *          ihn nicht im 800-ms-Takt neu setzen. Text wird ehrlich:
 *          "Auch auf diesem Geraet aktivieren".
 *   Server NICHT aktiv
 *       -> nichts tun. Punkte sind offen, der normale Weg stimmt.
 *
 * Ein bewusstes "Alle aus" im Profil loescht die Server-Zeile
 * (member-push-settings.js -> /push/unsubscribe), damit greift Fall 4 —
 * dieser Patch abonniert nie gegen den Willen des Members.
 *
 * Kein MutationObserver (Projektregel), nur ein begrenzter Intervall.
 * Mobile-first: es wird nichts neu gezeichnet, nur bereinigt.
 */
(function () {
  'use strict';

  if (!('Notification' in window)) return;
  if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;

  var SOFT_BAR   = 'gl-push-bar';
  var SOFT_YES   = 'gl-push-yes';
  var SOFT_CHIP  = 'gl-push-reward-chip';
  var GUARD_BAR  = 'gl-push-optin-bar';
  var GUARD_YES  = 'gl-optin-yes';
  var GUARD_CHIP = 'gl-optin-pts-chip';
  var FLAG       = 'gl_push_statesync_done';

  var MODE_OFF      = 0;   // nichts tun
  var MODE_SUPPRESS = 1;   // alles passt -> Banner weg
  var MODE_NOPOINTS = 2;   // erneut fragen, aber ohne Punkteversprechen

  var mode = MODE_OFF;
  var ticks = 0;
  var timer = null;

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

  function isLoggedIn() {
    try {
      if (typeof State !== 'undefined' && State.user && State.user.id) return true;
      if (window.GL_USER && window.GL_USER.id) return true;
    } catch (e) {}
    return !!token();
  }

  function b64ToUint8(s) {
    var pad = '='.repeat((4 - s.length % 4) % 4);
    var b64 = (s + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(b64);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
  }

  function serverActive() {
    return fetch('/api/v1/consent/marketing', { headers: headers(), credentials: 'include' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var d = (res && res.data) || {};
        return !!d.push_active;
      })
      .catch(function () { return null; });   // null = unbekannt -> nichts tun
  }

  function localSub() {
    return navigator.serviceWorker.getRegistration('/')
      .then(function (reg) { return reg ? reg.pushManager.getSubscription() : null; })
      .catch(function () { return null; });
  }

  /** Stilles Nachlegen — nur bei bereits erteilter Permission. */
  function silentSubscribe() {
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
      })
      .catch(function () { return false; });
  }

  function markAsked() {
    try {
      localStorage.setItem('gl_push_asked', 'yes');
      localStorage.removeItem('gl_push_asked_ts');
      localStorage.removeItem('gl_push_deferred');
    } catch (e) {}
  }

  function removeBar(id) {
    var b = document.getElementById(id);
    if (b) { try { b.remove(); } catch (e) {} }
  }

  /** Platzhalter-Chip mit der Original-ID: blockiert das Nachsetzen. */
  function blockChip(yesId, chipId) {
    var yes = document.getElementById(yesId);
    if (!yes) return;
    var old = document.getElementById(chipId);
    if (old && old.getAttribute('data-gl-ghost') === '1') return;
    if (old) { try { old.remove(); } catch (e) {} }
    var ghost = document.createElement('span');
    ghost.id = chipId;
    ghost.setAttribute('data-gl-ghost', '1');
    ghost.style.display = 'none';
    yes.appendChild(ghost);
  }

  function retext(bar, title, desc) {
    if (!bar || bar.getAttribute('data-gl-retext') === '1') return;
    bar.setAttribute('data-gl-retext', '1');
    var t = bar.querySelector('div[style*="font-weight:700"]');
    if (t) t.textContent = title;
    var d = bar.querySelector('div[style*="opacity"]');
    if (d) {
      d.setAttribute('data-gl-pts', '1');   // stoppt gl-push-banner-points-patch
      d.textContent = desc;
    }
  }

  var TITLE = 'Auch auf diesem Ger\u00E4t aktivieren';
  var DESC  = 'Push ist bei dir schon aktiv \u2014 auf diesem Ger\u00E4t noch nicht. '
            + 'Punkte gibt es daf\u00FCr nur einmal. Jederzeit abschaltbar.';

  function tick() {
    ticks++;
    if (ticks > 150) { clearInterval(timer); timer = null; return; }   // ~2 Min

    if (mode === MODE_SUPPRESS) {
      markAsked();
      removeBar(SOFT_BAR);
      removeBar(GUARD_BAR);
      return;
    }

    if (mode === MODE_NOPOINTS) {
      var soft = document.getElementById(SOFT_BAR);
      if (soft) { blockChip(SOFT_YES, SOFT_CHIP); retext(soft, TITLE, DESC); }
      var guard = document.getElementById(GUARD_BAR);
      if (guard) { blockChip(GUARD_YES, GUARD_CHIP); retext(guard, TITLE, DESC); }
    }
  }

  function start(m) {
    mode = m;
    if (mode === MODE_OFF) return;
    tick();
    if (!timer) timer = setInterval(tick, 800);
  }

  function run() {
    try { if (sessionStorage.getItem(FLAG)) return; } catch (e) {}
    try { sessionStorage.setItem(FLAG, '1'); } catch (e) {}

    if (Notification.permission === 'denied') return;

    serverActive().then(function (active) {
      if (active !== true) return;              // false/null -> normaler Weg
      return localSub().then(function (sub) {
        if (sub) { start(MODE_SUPPRESS); return; }
        if (Notification.permission === 'granted') {
          return silentSubscribe().then(function (ok) {
            start(ok ? MODE_SUPPRESS : MODE_NOPOINTS);
          });
        }
        start(MODE_NOPOINTS);                   // permission 'default'
      });
    }).catch(function () { /* fail-silent */ });
  }

  function waitForAuth() {
    var n = 0;
    var check = function () {
      n++;
      if (isLoggedIn()) { run(); return; }
      if (n < 20) setTimeout(check, 500);
    };
    setTimeout(check, 2500);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', waitForAuth);
  } else {
    waitForAuth();
  }

  window.__glPushStateSync = '1.0';
})();
