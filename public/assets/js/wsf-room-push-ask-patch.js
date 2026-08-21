/**
 * wsf-room-push-ask-patch.js v1.2 (21.08.2026)
 *
 * Fragt die Push-Erinnerung im WARTERAUM ab — mit dem gebuchten Termin im Text.
 *
 * v1.2 21.08.2026: TEXT ABHAENGIG VOM VORLAUF. Die Slots sind "einer in 5
 *      Minuten, dazu zwei feste Termine am Tag". Beim Sofort-Slot war die
 *      Karte sinnlos: sie bot eine Erinnerung "10 Minuten vorher" an, die
 *      rechnerisch nie mehr kommen kann. Wer das liest, lehnt zu Recht ab —
 *      und genau durch diesen Warteraum laeuft der groesste Teil der
 *      Teilnehmer. Ab jetzt zwei Varianten:
 *        - Vorlauf > 30 Min: unveraendert, Erinnerung 10 Minuten vorher
 *          (Step rem_10m_push).
 *        - Vorlauf <= 30 Min: kein Erinnerungs-Versprechen mehr, sondern der
 *          Nutzen DANACH — Geschenk und Antworten aus dem Workshop. Das ist
 *          gedeckt: die Follow-up-Posts laufen ueber den Community-Feed und
 *          loesen seit member-wa-notify-members-toggle.js v1.4 einen Push aus.
 *      Nichts wird versprochen, was das System nicht auch liefert.
 *
 * v1.1 18.08.2026: KARTE WAR AUF MOBIL UNSICHTBAR. Sie hing absolut
 *      positioniert in #glVideoWrap — auf Mobil ist der Player nur der obere
 *      Streifen und traegt das Countdown-Overlay, die Karte lag also im
 *      kleinsten, dunkelsten Bereich. Jetzt haengt sie IM FLUSS in #glMsgs
 *      (Chat), dort ist auf Mobil die freie Flaeche und das Gate-Panel nennt
 *      die Erinnerung bereits. Kein position:absolute mehr, also kein
 *      z-index-Wettlauf mit Countdown/Join/Beacon. Player bleibt Fallback,
 *      falls chat_enabled=0. Hinweis: wsf-room-chat-gate.js raeumt in #glMsgs
 *      nur .gl-wr-msg ohne data-gate ab — diese Karte traegt die Klasse nicht.
 *
 * WARUM HIER UND NICHT IM GENERISCHEN BANNER: push-notifications.js laeuft im
 * Webinarraum ueberhaupt nicht (webinarraum.php ist SSR und laedt nur Resume,
 * Room, Beacon und Chat-Gate). Und selbst im Dashboard fragt es 5 Sekunden
 * nach Login mit "Verpasse keine wichtigen Updates" — ohne Bezug zu dem, was
 * der Nutzer gerade tut. Ergebnis am 18.08.: 1 von 36 Mitgliedern hatte Push
 * aktiv. Hier steht dagegen ein konkreter Nutzen, direkt nachdem sich der
 * Teilnehmer festgelegt hat.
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
  var LEAD_MIN = 30;          // v1.2: ab hier lohnt die 10-Minuten-Erinnerung
  var shown = false, done = false;

  // ── Slot als Date (lokale Zeit, wie im Markup geliefert) ──────
  function slotDate() {
    var m = slot.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/);
    if (!m) return null;
    var dt = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], 0);
    return isNaN(dt.getTime()) ? null : dt;
  }

  /** v1.2: Minuten bis zum Start, null wenn unbekannt. */
  function minutesUntil() {
    var dt = slotDate();
    if (!dt) return null;
    return Math.round((dt.getTime() - Date.now()) / 60000);
  }

  // ── Terminformat fuer den Text ────────────────────────────────
  function slotLabel() {
    var dt = slotDate();
    if (!dt) return '';
    var days = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
    var today = new Date();
    var sameDay = dt.getFullYear() === today.getFullYear()
      && dt.getMonth() === today.getMonth()
      && dt.getDate() === today.getDate();
    var when = sameDay ? 'heute' : days[dt.getDay()];
    var hh = ('0' + dt.getHours()).slice(-2);
    var mm = ('0' + dt.getMinutes()).slice(-2);
    return when + ' um ' + hh + ':' + mm + ' Uhr';
  }

  /**
   * v1.2: Textvariante nach Vorlauf.
   * soon = Sofort-Slot -> Nutzen liegt NACH dem Workshop, nicht davor.
   */
  function copy() {
    var mins = minutesUntil();
    var soon = (mins === null) || (mins <= LEAD_MIN);
    if (soon) {
      return {
        icon: '\uD83C\uDF81',
        head: 'Gleich geht es los',
        sub: 'Nach dem Workshop bekommst du dein Geschenk und die wichtigsten '
           + 'Antworten. Sollen wir dir Bescheid geben? Kostenlos und jederzeit '
           + 'abschaltbar.',
        yes: 'Ja, Bescheid geben',
        ok: '\u2705 Aktiv \u2014 du h\u00F6rst von uns, sobald es etwas f\u00FCr dich gibt.'
      };
    }
    var lbl = slotLabel();
    return {
      icon: '\uD83D\uDD14',
      head: lbl ? ('Dein Platz ' + lbl + ' ist reserviert') : 'Dein Platz ist reserviert',
      sub: 'Sollen wir dich 10 Minuten vorher erinnern? Kostenlos und jederzeit abschaltbar.',
      yes: 'Ja, erinnere mich',
      ok: '\u2705 Erinnerung aktiv \u2014 du bekommst 10 Minuten vorher eine Benachrichtigung.'
    };
  }

  // ── Karte ─────────────────────────────────────────────────────
  function el(tag, css, text) {
    var n = document.createElement(tag);
    if (css) n.style.cssText = css;
    if (text) n.textContent = text;
    return n;
  }

  /**
   * v1.1: Zielcontainer. Bevorzugt der Chat-Bereich — dort ist auf Mobil die
   * freie Flaeche und der Hinweis auf die Erinnerung steht schon daneben.
   * Ohne Chat (chat_enabled=0) bleibt der Player als Rueckfallebene.
   * @return {{node:Element, absolute:boolean}|null}
   */
  function host() {
    var msgs = document.getElementById('glMsgs');
    if (msgs) return { node: msgs, absolute: false };
    var wrap = document.getElementById('glVideoWrap');
    if (wrap) return { node: wrap, absolute: true };
    if (cd.parentNode) return { node: cd.parentNode, absolute: false };
    return null;
  }

  function showCard() {
    if (shown || document.getElementById(CARD_ID)) return;
    var h = host();
    if (!h) return;
    shown = true;

    var C = copy();

    // Im Fluss (Chat) statt absolut (Player) — v1.1.
    var base = 'background:#fff;border:1px solid #a7f3d0;border-radius:14px;'
      + 'padding:16px;box-shadow:0 4px 16px -6px rgba(0,0,0,.18);'
      + 'font-family:-apple-system,BlinkMacSystemFont,sans-serif;text-align:center;'
      + 'flex-shrink:0';
    var css = h.absolute
      ? 'position:absolute;left:12px;right:12px;bottom:12px;z-index:8;' + base
      : base;

    var card = el('div', css);
    card.id = CARD_ID;

    card.appendChild(el('div', 'font-size:26px;line-height:1;margin-bottom:8px', C.icon));
    card.appendChild(el('div', 'font-size:15px;font-weight:800;color:#111827;margin-bottom:6px', C.head));
    card.appendChild(el('div', 'font-size:13px;line-height:1.55;color:#6b7280;margin-bottom:14px', C.sub));

    var yes = el('button', 'display:block;width:100%;background:#10b981;color:#fff;border:0;'
      + 'padding:14px 18px;border-radius:50px;font-size:15px;font-weight:800;cursor:pointer',
      C.yes);
    yes.type = 'button';
    card.appendChild(yes);

    var no = el('button', 'display:block;width:100%;background:none;border:0;color:#9ca3af;'
      + 'font-size:12.5px;padding:10px 0 0;cursor:pointer', 'Nein danke');
    no.type = 'button';
    card.appendChild(no);

    var status = el('div', 'font-size:12.5px;line-height:1.5;color:#6b7280;margin-top:10px;display:none');
    card.appendChild(status);

    if (h.absolute) {
      try { if (getComputedStyle(h.node).position === 'static') h.node.style.position = 'relative'; }
      catch (e) {}
    }
    h.node.appendChild(card);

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
          status.textContent = C.ok;
          status.style.display = 'block';
          setTimeout(remove, 4000);
          return;
        }
        // Fehlgeschlagen oder abgelehnt: nicht markieren, damit es beim
        // naechsten Besuch erneut angeboten wird.
        done = false;
        yes.disabled = false;
        yes.textContent = C.yes;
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
