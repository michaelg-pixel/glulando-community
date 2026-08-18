/**
 * wsf-room-push-ask-patch.js v1.0 (18.08.2026)
 *
 * Fragt die Push-Erinnerung im WARTERAUM ab — mit dem gebuchten Termin im Text.
 *
 * WARUM HIER UND NICHT IM GENERISCHEN BANNER: push-notifications.js laeuft im
 * Webinarraum ueberhaupt nicht (webinarraum.php ist SSR und laedt nur Resume,
 * Room, Beacon und Chat-Gate). Und selbst im Dashboard fragt es 5 Sekunden
 * nach Login mit "Verpasse keine wichtigen Updates" — ohne Bezug zu dem, was
 * der Nutzer gerade tut. Ergebnis am 18.08.: 1 von 36 Mitgliedern hatte Push
 * aktiv. Hier steht dagegen ein konkreter Nutzen mit konkretem Termin, direkt
 * nachdem sich der Teilnehmer festgelegt hat.
 *
 * WAS DAVON ABHAENGT: Die 10-Minuten-Erinnerung laeuft ueber Push
 * (wsf_steps rem_10m_push). Push kennt keine Mailjet-Warteschlange und ist in
 * Sekunden da; die parallele Mail brauchte unter Kampagnenlast 25 Minuten und
 * kam damit nach dem Start. Ohne Opt-ins ist der schnelle Kanal aber leer.
 *
 * SICHTBAR NUR:
 *  - im Live-Modus mit gebuchtem Slot (data-room.regStart),
 *  - solange der Countdown laeuft — nie ueber dem laufenden Video,
 *  - wenn Notification.permission === 'default' (granted: nichts zu tun,
 *    denied: die Frage waere wirkungslos und nur laestig),
 *  - einmal je Termin (localStorage, an regStart gebunden: neuer Termin =
 *    neue Chance).
 *
 * Authentifiziert wird ueber den reg-Token, nicht ueber ein JWT — im Raum ist
 * der Teilnehmer anwesend, aber nicht eingeloggt. Endpunkt:
 * POST /api/v1/wsf/push-optin (WsfPushOptinController).
 *
 * Bricht bei jedem Fehler still ab. Der Raum darf daran nie scheitern.
 */
(function () {
  'use strict';

  if (!('Notification' in window)) return;
  if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
  if (Notification.permission !== 'default') return;

  var root = document.getElementById('glRoom');
  var cd = document.getElementById('glCountdown');
  if (!root || !cd) return;

  var D;
  try { D = JSON.parse(root.getAttribute('data-room') || '{}'); } catch (e) { return; }
  if (D.mode !== 'live') return;

  var slot = String(D.regStart || '');
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/.test(slot)) return;

  var token = null;
  try { token = new URLSearchParams(location.search).get('reg'); } catch (e) { return; }
  if (!token) return;

  var KEY = 'gl_wsf_push_ask_' + slot;
  try { if (localStorage.getItem(KEY)) return; } catch (e) {}

  var CARD_ID = 'glWsfPushAsk';
  var shown = false, done = false;

  // ── Terminformat fuer den Text ────────────────────────────────
  function slotLabel() {
    var m = slot.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/);
    if (!m) return '';
    var dt = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], 0);
    if (isNaN(dt.getTime())) return '';
    var days = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
    var today = new Date();
    var sameDay = dt.getFullYear() === today.getFullYear()
      && dt.getMonth() === today.getMonth()
      && dt.getDate() === today.getDate();
    var when = sameDay ? 'heute' : days[dt.getDay()];
    return when + ' um ' + m[4] + ':' + m[5] + ' Uhr';
  }

  // ── Karte ─────────────────────────────────────────────────────
  function el(tag, css, text) {
    var n = document.createElement(tag);
    if (css) n.style.cssText = css;
    if (text) n.textContent = text;
    return n;
  }

  function showCard() {
    if (shown || document.getElementById(CARD_ID)) return;
    if (!cd.parentNode) return;
    shown = true;

    var lbl = slotLabel();

    var card = el('div', 'position:absolute;left:12px;right:12px;bottom:12px;z-index:8;'
      + 'background:#fff;border:1px solid #a7f3d0;border-radius:14px;'
      + 'padding:14px 16px;box-shadow:0 8px 24px -8px rgba(0,0,0,.35);'
      + 'font-family:-apple-system,BlinkMacSystemFont,sans-serif;text-align:center');
    card.id = CARD_ID;

    card.appendChild(el('div', 'font-size:22px;line-height:1;margin-bottom:6px', '\uD83D\uDD14'));
    card.appendChild(el('div', 'font-size:14.5px;font-weight:800;color:#111827;margin-bottom:4px',
      lbl ? ('Dein Platz ' + lbl + ' ist reserviert') : 'Dein Platz ist reserviert'));
    card.appendChild(el('div', 'font-size:13px;line-height:1.5;color:#6b7280;margin-bottom:12px',
      'Sollen wir dich 10 Minuten vorher erinnern? Kostenlos und jederzeit abschaltbar.'));

    var yes = el('button', 'display:block;width:100%;background:#10b981;color:#fff;border:0;'
      + 'padding:13px 18px;border-radius:50px;font-size:15px;font-weight:800;cursor:pointer',
      'Ja, erinnere mich');
    yes.type = 'button';
    card.appendChild(yes);

    var no = el('button', 'display:block;width:100%;background:none;border:0;color:#9ca3af;'
      + 'font-size:12.5px;padding:9px 0 2px;cursor:pointer', 'Nein danke');
    no.type = 'button';
    card.appendChild(no);

    var status = el('div', 'font-size:12.5px;color:#6b7280;margin-top:8px;display:none');
    card.appendChild(status);

    var wrap = document.getElementById('glVideoWrap');
    if (wrap) {
      try { if (getComputedStyle(wrap).position === 'static') wrap.style.position = 'relative'; }
      catch (e) {}
      wrap.appendChild(card);
    } else {
      cd.parentNode.appendChild(card);
    }

    no.addEventListener('click', function () {
      mark();
      remove();
    });

    yes.addEventListener('click', function () {
      if (done) return;
      done = true;
      yes.disabled = true;
      yes.textContent = 'Wird aktiviert \u2026';
      no.style.display = 'none';
      enable(function (ok) {
        if (ok) {
          mark();
          yes.style.display = 'none';
          status.textContent = '\u2705 Erinnerung aktiv \u2014 du bekommst 10 Minuten vorher '
            + 'eine Benachrichtigung.';
          status.style.display = 'block';
          setTimeout(remove, 4000);
          return;
        }
        // Fehlgeschlagen oder abgelehnt: nicht markieren, damit es beim
        // naechsten Besuch erneut angeboten wird.
        done = false;
        yes.disabled = false;
        yes.textContent = 'Ja, erinnere mich';
        no.style.display = 'block';
        status.textContent = 'Das hat nicht geklappt. Du bekommst die Erinnerung per E-Mail.';
        status.style.display = 'block';
      });
    });
  }

  function remove() {
    var c = document.getElementById(CARD_ID);
    if (c && c.parentNode) c.parentNode.removeChild(c);
  }

  function mark() {
    try { localStorage.setItem(KEY, '1'); } catch (e) {}
  }

  // ── Push aktivieren ───────────────────────────────────────────
  function b64ToUint8(s) {
    var pad = '='.repeat((4 - s.length % 4) % 4);
    var b64 = (s + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(b64);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
  }

  function enable(cb) {
    var reg = null;
    navigator.serviceWorker.register('/sw.js', { scope: '/' })
      .then(function (r) {
        reg = r;
        return fetch('/api/v1/push/vapid-key');
      })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (d) {
        var key = d && d.publicKey;
        if (!reg || !key) throw new Error('vapid');
        return reg.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: b64ToUint8(key)
        });
      })
      .then(function (sub) {
        var j = sub.toJSON();
        return fetch('/api/v1/wsf/push-optin', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ reg: token, endpoint: j.endpoint, keys: j.keys })
        });
      })
      .then(function (res) { cb(!!(res && res.ok)); })
      .catch(function () { cb(false); });
  }

  // ── Nur waehrend des Countdowns zeigen ────────────────────────
  function cdVisible() {
    try { return getComputedStyle(cd).display !== 'none'; } catch (e) { return false; }
  }

  var iv = setInterval(function () {
    if (cdVisible()) { showCard(); return; }
    // Countdown weg = Video laeuft. Karte raus, Skript abraeumen.
    if (shown) remove();
    clearInterval(iv);
  }, 700);
})();
