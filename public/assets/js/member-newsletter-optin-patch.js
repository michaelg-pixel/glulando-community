/**
 * glulando — Benachrichtigungen: Push + Newsletter v2.4
 * 21.08.2026
 *
 * v2.4 21.08.2026: FIX — Push-Punkte kamen nicht an. Vergeben hat sie bisher
 *   allein member-push-reward-patch.js: der pollt Notification.permission und
 *   ruft ~2,5 s nach 'granted' /push/reward-optin. Der Server prueft dort aber
 *   auf eine EXISTIERENDE Zeile in push_subscriptions — und die entsteht erst,
 *   wenn pushManager.subscribe() durch ist und /push/subscribe geantwortet hat.
 *   Real gemessen lagen dazwischen 31 Sekunden (Consent 06:59:55, Subscription
 *   07:00:26). Der Call kam also zu frueh -> 'no_subscription' -> keine Punkte.
 *   Der Patch setzt danach sein _autoChecked-Flag und versucht es in derselben
 *   Session nicht erneut.
 *   Loesung hier, ohne fremde Datei anzufassen: das Sheet ruft reward-optin
 *   SELBST, direkt nachdem /push/subscribe mit ok geantwortet hat — zu diesem
 *   Zeitpunkt steht die Subscription garantiert. Anschliessend wird der
 *   localStorage-Guard des anderen Patches gesetzt, damit dort kein zweiter
 *   Toast fuer dieselbe Sache aufpoppt.
 *   Der Toast meldet jetzt die Gesamtsumme beider Kanaele.
 *
 * v2.3 21.08.2026: PUNKTE SICHTBAR MACHEN. Der Status-Endpoint liefert
 *   points_mail + points_push (Earn-Rules, keine Zahlen im Frontend
 *   dupliziert). Beide Zeilen bekommen einen "+X"-Chip, nach dem Zusagen
 *   kommt ein Toast und 'gulu:points-changed' feuert, damit Widgets/Chips
 *   sofort nachziehen. Punkte fuer E-Mail vergibt der Server
 *   (MarketingConsentController v1.2).
 *
 * v2.2 07.08.2026: Doppelte Push-Abfrage beseitigt. member-push-optin-guard-
 *   patch.js fragt /push/optin-status rund eine Sekunde nach dem Login ab —
 *   dieses Sheet erscheint erst nach ~3 Sekunden. Der Guard sah also noch
 *   kein Opt-in und zeigte seinen eigenen Banner ("Verpasse nichts in der
 *   Community!"), direkt nachdem der Member hier bereits zugestimmt hatte.
 *   Loesung ohne Eingriff in die Guard-Datei: dessen eigener Snooze-Key
 *   (gl_optin_snooze) wird beim Start kurz gesetzt und je nach Ausgang
 *   wieder freigegeben oder auf 7 Tage verlaengert. Ein bereits sichtbarer
 *   Banner wird zusaetzlich entfernt, wenn dieses Sheet aufgeht.
 *
 * v2.1 07.08.2026: "Spaeter" bedeutet jetzt spaeter statt nie. Der Button
 *   schickte bisher ein "Nein" zum Newsletter und setzte das Sheet dauerhaft
 *   still — wer nur wegtippen wollte, wurde nie wieder gefragt. Jetzt geht
 *   ein { postpone: true } raus; nach 7 Tagen erscheint das Sheet erneut,
 *   bis der Member sich tatsaechlich entschieden hat.
 *
 * v2.0: Aus der reinen Newsletter-Karte wird ein Bottom-Sheet mit BEIDEN
 *   Opt-ins. Zwei Gruende:
 *   1. Push war fuer Member praktisch unerreichbar. member-push-settings.js
 *      haengt seine Karte an '#telephony-consent-panel' bzw. eine Datenschutz-
 *      Card auf /profile — Telephony ist im Lite-Cleanup entfernt worden, der
 *      Anker existiert also nicht mehr und die Karte rendert nie.
 *   2. Die Feed-Karte aus v1.0 hing an '#page-content'. Auf dem Mobile-Feed
 *      (WA-Layout) ist das nicht zuverlaessig der richtige Container.
 *
 *   Loesung: fixed positioniertes Sheet direkt an document.body — unabhaengig
 *   davon, wie der Feed gerade aufgebaut ist. Erscheint EINMALIG kurz nach dem
 *   Beitritt, fragt beides in einem Zug, laesst sich wegwischen.
 *
 *   Zusaetzlich: dauerhafter Einstieg auf /profile als Fallback, falls die
 *   Push-Karte dort fehlt — sonst kaeme man nach einem "Spaeter" nie wieder
 *   an die Einstellungen.
 *
 * v1.0: Newsletter-Karte im Feed (ersetzt die weggefallene Checkbox).
 *
 * Additiv: keine bestehende Datei geaendert.
 */
(function () {
  'use strict';

  var SHEET_ID = 'gl-notify-sheet';
  var PUSH_API = '/api/v1/push';
  var shown = false;

  // v2.3: Punktwerte kommen aus den Earn-Rules (Server), nicht aus dem Code.
  var ptsMail = 0;
  var ptsPush = 0;

  // ─── Helfer ───

  function token() {
    try {
      if (typeof State !== 'undefined' && State.token) return State.token;
      return localStorage.getItem('gl_token') || '';
    } catch (e) { return ''; }
  }

  function userId() {
    try {
      return (typeof State !== 'undefined' && State.user && State.user.id) ? State.user.id : 0;
    } catch (e) { return 0; }
  }

  function headers() {
    var h = { 'Content-Type': 'application/json' };
    var t = token();
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
  }

  function inApp() {
    var p = (location.pathname || '').replace(/\/+$/, '') || '/';
    if (p.indexOf('/admin') === 0 || p.indexOf('/superadmin') === 0) return false;
    return p === '/dashboard' || p === '/feed' || p === '/';
  }

  function pushSupported() {
    return ('serviceWorker' in navigator) && ('PushManager' in window)
      && typeof Notification !== 'undefined';
  }

  function b64ToUint8(s) {
    var pad = '='.repeat((4 - s.length % 4) % 4);
    var b64 = (s + pad).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(b64);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
  }

  function toast(msg) {
    try {
      if (typeof Toast !== 'undefined' && Toast.success) Toast.success(msg);
    } catch (e) {}
  }

  function pointsChanged() {
    try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (e) {}
  }

  // ─── Push aktivieren (Logik analog member-push-settings.js) ───

  function enablePush() {
    if (!pushSupported()) return Promise.resolve(false);
    return Notification.requestPermission()
      .then(function (perm) {
        if (perm !== 'granted') return false;
        return navigator.serviceWorker.register('/sw.js', { scope: '/' })
          .then(function (reg) {
            return fetch(PUSH_API + '/vapid-key')
              .then(function (r) { return r.json(); })
              .then(function (d) {
                var key = d.publicKey || (d.data && d.data.publicKey);
                if (!key) return false;
                return reg.pushManager.subscribe({
                  userVisibleOnly: true,
                  applicationServerKey: b64ToUint8(key)
                }).then(function (sub) {
                  var j = sub.toJSON();
                  return fetch(PUSH_API + '/subscribe', {
                    method: 'POST', headers: headers(),
                    body: JSON.stringify({ endpoint: j.endpoint, keys: j.keys })
                  }).then(function (res) {
                    if (res.ok) { try { localStorage.setItem('gl_push_asked', 'yes'); } catch (e) {} }
                    return res.ok;
                  });
                });
              });
          });
      })
      .catch(function () { return false; });
  }

  /**
   * v2.4: Push-Punkte anfordern. Wird NUR aufgerufen, wenn /push/subscribe
   * bereits mit ok geantwortet hat — der serverseitige Subscription-Check
   * in rewardOptin() kann dann nicht mehr ins Leere laufen.
   * Der Endpoint antwortet mit rohem JSON (kein data-Wrapper), deshalb beide
   * Formen abfangen. Doppelvergabe verhindert die Earn-Rule (is_once).
   */
  function awardPush() {
    return fetch(PUSH_API + '/reward-optin', {
      method: 'POST', headers: headers(), credentials: 'include', body: '{}'
    })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var d = (j && j.data) || j || {};
        // awarded ODER already -> der Reward-Patch muss nicht mehr nachlegen
        if (d.awarded || d.already) markPushRewardDone();
        return (d.awarded && d.points > 0) ? parseInt(d.points, 10) : 0;
      })
      .catch(function () { return 0; });
  }

  /**
   * Guard von member-push-reward-patch.js setzen. Der Patch prueft diesen
   * Key vor seinem eigenen Auto-Award — so bleibt es bei EINER Meldung.
   */
  function markPushRewardDone() {
    try {
      var uid = userId();
      if (uid) localStorage.setItem('gl_push_reward_done_' + uid, '1');
    } catch (e) {}
  }

  /**
   * v2.3: liefert die tatsaechlich vergebenen Punkte zurueck (0 wenn keine).
   * Die Earn-Rule ist is_once — der Server vergibt nie doppelt.
   */
  function setNewsletter(accepted) {
    return sendConsent({ accepted: accepted })
      .then(function (res) {
        if (!res || !res.json) return 0;
        return res.json().then(function (j) {
          var d = (j && j.data) || {};
          return parseInt(d.points, 10) || 0;
        }).catch(function () { return 0; });
      })
      .catch(function () { return 0; });
  }

  // v2.1: Vertagen statt ablehnen — keine Entscheidung, nur "nicht jetzt".
  function postpone() {
    return sendConsent({ postpone: true });
  }

  // ─── Koordination mit dem alten Push-Banner ───
  // member-push-optin-guard-patch.js respektiert gl_optin_snooze. Wir setzen
  // den Key beim Start kurz, damit sein Banner nicht vor diesem Sheet
  // aufpoppt, und geben ihn wieder frei, sobald klar ist, dass hier nichts
  // kommt. So bleibt der Guard fuer alle anderen Faelle voll funktionsfaehig.
  var LEGACY_KEY = 'gl_optin_snooze';
  var holdingLegacy = false;

  function holdLegacy(seconds) {
    try {
      localStorage.setItem(LEGACY_KEY, String(Date.now() + seconds * 1000));
      holdingLegacy = true;
    } catch (e) {}
  }

  function releaseLegacy() {
    if (!holdingLegacy) return;
    try { localStorage.removeItem(LEGACY_KEY); } catch (e) {}
    holdingLegacy = false;
  }

  function snoozeLegacyDays(days) {
    try { localStorage.setItem(LEGACY_KEY, String(Date.now() + days * 86400000)); } catch (e) {}
    holdingLegacy = false;
  }

  function removeLegacyBanner() {
    var b = document.getElementById('gl-push-optin-bar');
    if (b) { try { b.remove(); } catch (e) {} }
  }

  function sendConsent(payload) {
    return fetch('/api/v1/consent/marketing', {
      method: 'POST', headers: headers(), credentials: 'include',
      body: JSON.stringify(payload)
    }).catch(function () { /* fail-silent */ });
  }

  // ─── Sheet ───

  function styles() {
    if (document.getElementById('gl-notify-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-notify-css';
    s.textContent =
      '#' + SHEET_ID + '{position:fixed;left:0;right:0;bottom:0;z-index:99998;background:#fff;' +
        'border-radius:18px 18px 0 0;box-shadow:0 -8px 40px rgba(0,0,0,.28);padding:20px 18px ' +
        'calc(18px + env(safe-area-inset-bottom,0px));font-family:-apple-system,BlinkMacSystemFont,sans-serif;' +
        'transform:translateY(110%);transition:transform .35s cubic-bezier(.16,1,.3,1);max-width:520px;margin:0 auto}' +
      '#' + SHEET_ID + '.on{transform:translateY(0)}' +
      '.gl-nt-t{font-size:17px;font-weight:700;color:#111827;margin-bottom:4px}' +
      '.gl-nt-s{font-size:13px;line-height:1.5;color:#6b7280;margin-bottom:16px}' +
      '.gl-nt-row{display:flex;align-items:flex-start;gap:12px;padding:12px 0;border-top:1px solid #f1f5f9}' +
      '.gl-nt-ico{font-size:22px;width:26px;text-align:center;flex-shrink:0;line-height:1.3}' +
      '.gl-nt-lab{font-weight:600;font-size:14px;color:#111827;margin-bottom:2px}' +
      '.gl-nt-desc{font-size:12px;line-height:1.45;color:#6b7280}' +
      '.gl-nt-pts{display:inline-block;margin-left:6px;background:#22c55e;color:#fff;font-size:11px;' +
        'font-weight:800;padding:2px 7px;border-radius:999px;vertical-align:middle;white-space:nowrap}' +
      '.gl-nt-sw{position:relative;width:44px;height:26px;flex-shrink:0;margin-top:2px}' +
      '.gl-nt-sw input{opacity:0;width:0;height:0;position:absolute}' +
      '.gl-nt-sl{position:absolute;inset:0;background:#cbd5e1;border-radius:26px;cursor:pointer;transition:.2s}' +
      '.gl-nt-sl:before{content:"";position:absolute;height:20px;width:20px;left:3px;top:3px;background:#fff;' +
        'border-radius:50%;transition:.2s;box-shadow:0 1px 3px rgba(0,0,0,.25)}' +
      '.gl-nt-sw input:checked + .gl-nt-sl{background:#6d28d9}' +
      '.gl-nt-sw input:checked + .gl-nt-sl:before{transform:translateX(18px)}' +
      '.gl-nt-btn{display:block;width:100%;background:#6d28d9;color:#fff;border:none;border-radius:12px;' +
        'padding:15px;font-size:16px;font-weight:600;cursor:pointer;margin-top:16px;font-family:inherit}' +
      '.gl-nt-btn:disabled{opacity:.6}' +
      '.gl-nt-skip{display:block;width:100%;background:none;border:none;color:#9ca3af;font-size:13px;' +
        'padding:12px;margin-top:4px;cursor:pointer;font-family:inherit}';
    document.head.appendChild(s);
  }

  function chip(points) {
    if (!points || points <= 0) return '';
    return '<span class="gl-nt-pts">+' + points + '</span>';
  }

  function row(id, icon, label, desc, checked, points) {
    return '<div class="gl-nt-row">' +
      '<div class="gl-nt-ico">' + icon + '</div>' +
      '<div style="flex:1;min-width:0"><div class="gl-nt-lab">' + label + chip(points) + '</div>' +
      '<div class="gl-nt-desc">' + desc + '</div></div>' +
      '<label class="gl-nt-sw"><input type="checkbox" id="' + id + '"' + (checked ? ' checked' : '') + '>' +
      '<span class="gl-nt-sl"></span></label></div>';
  }

  function openSheet() {
    if (shown || document.getElementById(SHEET_ID)) return;
    shown = true;
    styles();
    // Falls der Guard schneller war: seinen Banner entfernen, sonst stehen
    // zwei Push-Abfragen uebereinander.
    removeLegacyBanner();

    var canPush = pushSupported() && Notification.permission !== 'denied';
    var total = (canPush ? ptsPush : 0) + ptsMail;

    var el = document.createElement('div');
    el.id = SHEET_ID;
    el.innerHTML =
      '<div class="gl-nt-t">&#128276; Nichts verpassen?</div>' +
      '<div class="gl-nt-s">Du entscheidest, wie wir dich erreichen. Beides l&auml;sst sich jederzeit wieder abschalten.' +
        (total > 0 ? ' Daf&uuml;r gibt es <b>+' + total + ' Punkte</b>.' : '') + '</div>' +
      (canPush ? row('gl-nt-push', '&#128241;', 'Push aufs Handy',
        'Wenn jemand auf deinen Beitrag antwortet oder es Neues gibt.', true, ptsPush) : '') +
      row('gl-nt-mail', '&#128231;', 'Tipps per E-Mail',
        'Gelegentlich Impulse und Neuigkeiten aus der Community.', true, ptsMail) +
      '<button class="gl-nt-btn" id="gl-nt-ok">Passt so</button>' +
      '<button class="gl-nt-skip" id="gl-nt-no">Sp&auml;ter</button>';

    document.body.appendChild(el);
    requestAnimationFrame(function () { el.classList.add('on'); });

    document.getElementById('gl-nt-ok').addEventListener('click', function () {
      var btn = this;
      btn.disabled = true;
      btn.textContent = 'Einen Moment\u2026';

      var pushEl = document.getElementById('gl-nt-push');
      var mailEl = document.getElementById('gl-nt-mail');
      var wantPush = !!(pushEl && pushEl.checked);
      var wantMail = !!(mailEl && mailEl.checked);

      var jobs = [setNewsletter(wantMail)];
      if (wantPush) jobs.push(enablePush());

      Promise.all(jobs).then(function (res) {
        // Push aktiviert -> der Guard sieht das Opt-in serverseitig und
        // haelt von selbst still, Sperre also freigeben. Push abgelehnt
        // oder fehlgeschlagen -> 7 Tage Ruhe, damit nicht direkt danach
        // dieselbe Frage nochmal kommt.
        var pushOk = wantPush && res && res.length > 1 && res[1] === true;
        if (pushOk) releaseLegacy(); else snoozeLegacyDays(7);
        removeLegacyBanner();

        var mailPts = parseInt(res && res[0], 10) || 0;

        // v2.4: Push-Punkte erst JETZT anfordern — die Subscription steht.
        return (pushOk ? awardPush() : Promise.resolve(0)).then(function (pushPts) {
          var sum = mailPts + (parseInt(pushPts, 10) || 0);
          if (sum > 0) {
            toast('\uD83C\uDF89 Aktiviert \u2014 +' + sum + ' Punkte gutgeschrieben!');
            pointsChanged();
          }
          close(el);
        });
      }).catch(function () {
        snoozeLegacyDays(7);
        close(el);
      });
    });

    document.getElementById('gl-nt-no').addEventListener('click', function () {
      // v2.1: Kein "Nein" — nur vertagen. Nach 7 Tagen fragt das Sheet
      // erneut, bis eine echte Entscheidung vorliegt. Ueber /profile ist
      // es jederzeit auch vorher erreichbar.
      postpone();
      // Gleiche Frist fuer den alten Banner — sonst uebernimmt der sofort.
      snoozeLegacyDays(7);
      removeLegacyBanner();
      close(el);
    });
  }

  function close(el) {
    el.classList.remove('on');
    setTimeout(function () { try { el.remove(); } catch (e) {} }, 400);
  }

  // ─── Trigger ───

  function fetchStatus() {
    return fetch('/api/v1/consent/marketing', { headers: headers(), credentials: 'include' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var d = (res && res.data) || {};
        ptsMail = parseInt(d.points_mail, 10) || 0;
        ptsPush = parseInt(d.points_push, 10) || 0;
        return d;
      });
  }

  function check() {
    if (shown || !inApp() || !token()) return;
    fetchStatus()
      .then(function (d) {
        if (d.show) { setTimeout(openSheet, 1200); return; }
        // Kein Sheet -> der Guard darf ungehindert arbeiten.
        releaseLegacy();
      })
      .catch(function () { releaseLegacy(); });
  }

  // ─── Dauerhafter Einstieg auf /profile ───
  // Fallback: nur wenn member-push-settings.js seine Karte NICHT gerendert hat
  // (deren Anker existiert im Lite-Layout nicht mehr).
  function profileEntry() {
    if ((location.pathname || '') !== '/profile') return;
    if (document.getElementById('push-settings-card')) return;
    if (document.getElementById('gl-nt-entry')) return;

    var host = document.getElementById('page-content') || document.querySelector('.main-content');
    if (!host) return;

    styles();
    var card = document.createElement('div');
    card.id = 'gl-nt-entry';
    card.style.cssText = 'background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;' +
      'padding:16px;margin:16px 0;font-family:inherit;';
    card.innerHTML =
      '<div class="gl-nt-lab" style="margin-bottom:8px;">&#128276; Benachrichtigungen</div>' +
      '<div class="gl-nt-desc" style="margin-bottom:12px;">Push aufs Handy und Tipps per E-Mail verwalten.</div>' +
      '<button class="gl-nt-btn" id="gl-nt-open" style="margin-top:0;">Einstellen</button>';
    host.appendChild(card);

    document.getElementById('gl-nt-open').addEventListener('click', function () {
      shown = false;
      // v2.3: Punktwerte nachladen, damit die Chips auch hier stimmen.
      // Faellt der Call aus, oeffnet das Sheet trotzdem — nur ohne Chips.
      fetchStatus().then(openSheet).catch(openSheet);
    });
  }

  function boot() {
    // Sofort und synchron: der Guard startet sein Polling bereits nach ~500ms.
    // 90 Sekunden reichen, bis dieses Sheet beantwortet ist; danach wird die
    // Sperre je nach Ausgang freigegeben oder verlaengert.
    if (inApp() && token()) holdLegacy(90);
    setTimeout(check, 1800);
    setTimeout(profileEntry, 1200);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

  window.addEventListener('popstate', function () {
    setTimeout(function () { check(); profileEntry(); }, 900);
  });
})();
