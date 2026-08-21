/**
 * member-push-reward-patch.js v1.2 (21.08.2026)
 *
 * v1.2: BUGFIX — Auto-Award gab bei 'no_subscription' endgueltig auf.
 *   Ablauf war: Notification.permission wird 'granted', 2,5 s spaeter geht
 *   POST /push/reward-optin raus — der Server prueft dort aber auf eine Zeile
 *   in push_subscriptions, und die entsteht erst nach pushManager.subscribe()
 *   plus /push/subscribe. Real gemessen lagen dazwischen 31 Sekunden. Der Call
 *   kam also zu frueh, der Server antwortete 'no_subscription', und weil
 *   _autoChecked bereits gesetzt war, gab es in derselben Session keinen
 *   zweiten Versuch. Ergebnis: Subscription vorhanden, 0 Punkte.
 *   Fix: _autoChecked wird nur noch bei einem verwertbaren Ergebnis gesetzt
 *   (awarded/already). Bei 'no_subscription' laeuft ein Retry mit wachsendem
 *   Abstand, maximal MAX_RETRIES mal. Der localStorage-Guard bleibt die
 *   Bremse ueber Sessions hinweg — er wird weiterhin nur bei awarded/already
 *   gesetzt (auch vom Notify-Sheet, member-newsletter-optin-patch.js v2.4,
 *   das den Award selbst ausloest, sobald die Subscription bestaetigt ist).
 *
 * v1.1: BUGFIX — Punkte wurden NUR beim Klick auf den Soft-Ask-Banner
 *   (#gl-push-yes) vergeben. Aktivierte der Member Push ueber die
 *   Einstellungen (member-push-settings.js) oder einen anderen Weg, wurde
 *   /push/reward-optin nie gerufen -> Subscription vorhanden, 0 Punkte.
 *   Fix: Zusaetzlicher Auto-Award — sobald Notification.permission ===
 *   'granted' UND der User eingeloggt ist, wird EINMAL pro Browser+User
 *   POST /push/reward-optin gerufen (localStorage-Guard). Der Server ist
 *   idempotent (Earn-Rule 'push_enabled' is_once + Subscription-Check),
 *   Doppelvergabe ausgeschlossen. Bei awarded -> Toast, sonst still.
 *
 * v1.0: Banner-Chip "+X Punkte" + Award nach Banner-Klick.
 */
(function () {
  'use strict';

  if (!('Notification' in window)) return;

  var BAR_ID = 'gl-push-bar';
  var YES_ID = 'gl-push-yes';
  var CHIP_ID = 'gl-push-reward-chip';
  var LS_PREFIX = 'gl_push_reward_done_';   // + userId
  var _points = 15;
  var _pointsLoaded = false;
  var _awardTriggered = false;
  var _autoChecked = false;

  // v1.2: Retry-Steuerung fuer den Fall, dass die Subscription serverseitig
  // noch nicht angekommen ist.
  var MAX_RETRIES = 6;
  var _retries = 0;
  var _nextTryAt = 0;

  async function loadPoints() {
    if (_pointsLoaded) return;
    _pointsLoaded = true;
    try {
      if (typeof API === 'undefined' || !API.get) return;
      var r = await API.get('/gamification/earn-rules');
      var rules = (r && r.rules) || [];
      for (var i = 0; i < rules.length; i++) {
        var k = rules[i].action_key || rules[i].actionKey;
        if (k === 'push_enabled') {
          var p = parseInt(rules[i].points, 10);
          if (!isNaN(p) && p > 0) _points = p;
          break;
        }
      }
    } catch (e) { /* Fallback bleibt */ }
    updateChip();
  }

  function updateChip() {
    var chip = document.getElementById(CHIP_ID);
    if (chip) chip.textContent = '+' + _points + ' Punkte';
  }

  function decorateBanner() {
    var bar = document.getElementById(BAR_ID);
    if (!bar) return;
    var yes = document.getElementById(YES_ID);
    if (!yes || document.getElementById(CHIP_ID)) return;

    var chip = document.createElement('span');
    chip.id = CHIP_ID;
    chip.textContent = '+' + _points + ' Punkte';
    chip.style.cssText =
      'display:inline-block;margin-left:8px;background:#22c55e;color:#fff;' +
      'font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;' +
      'vertical-align:middle;white-space:nowrap';
    yes.appendChild(chip);
    loadPoints();
  }

  function userId() {
    try { return (typeof State !== 'undefined' && State.user && State.user.id) ? State.user.id : 0; }
    catch (e) { return 0; }
  }

  function lsDone(uid) {
    try { return localStorage.getItem(LS_PREFIX + uid) === '1'; } catch (e) { return false; }
  }
  function lsMark(uid) {
    try { localStorage.setItem(LS_PREFIX + uid, '1'); } catch (e) {}
  }

  /**
   * v1.2: liefert true, wenn das Ergebnis endgueltig ist (awarded/already).
   * false bedeutet: noch keine Subscription am Server -> spaeter erneut.
   */
  async function awardOptin(uid) {
    try {
      if (typeof API === 'undefined' || !API.post) return false;
      var r = await API.post('/push/reward-optin', {});
      if (r && (r.awarded || r.already)) {
        lsMark(uid);
        if (r.awarded && r.points > 0) {
          if (typeof Toast !== 'undefined' && Toast.success) {
            Toast.success('\uD83D\uDD14 Benachrichtigungen aktiv \u2014 +' + r.points + ' Punkte!');
          }
          try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (e) {}
        }
        return true;
      }
      // reason 'no_subscription' -> NICHT markieren, spaeter erneut versuchen
      return false;
    } catch (e) {
      return false; // Netzwerkfehler -> Retry erlauben
    }
  }

  // v1.0-Pfad: Banner-Klick -> Permission-Poll -> Award
  function watchYesClick(e) {
    var t = e.target;
    if (!t) return;
    var btn = (t.id === YES_ID) ? t : (t.closest ? t.closest('#' + YES_ID) : null);
    if (!btn) return;
    if (_awardTriggered) return;
    _awardTriggered = true;
    pollThenAward(0);
  }

  function pollThenAward(tries) {
    if (Notification.permission === 'granted') {
      setTimeout(function () { awardOptin(userId()); }, 1200);
      return;
    }
    if (Notification.permission === 'denied') return;
    if (tries >= 24) return;
    setTimeout(function () { pollThenAward(tries + 1); }, 500);
  }

  // v1.1-Pfad: Auto-Award unabhaengig vom Aktivierungsweg
  // v1.2: mit Retry, solange der Server noch keine Subscription sieht.
  function autoAwardTick() {
    if (_autoChecked) return;
    if (Notification.permission !== 'granted') return;
    var uid = userId();
    if (!uid) return;
    if (lsDone(uid)) { _autoChecked = true; return; }
    if (typeof API === 'undefined' || !API.post) return;

    var now = Date.now();
    if (now < _nextTryAt) return;

    // Abstaende: 2,5s / 5s / 10s / 15s / 20s / 25s — deckt auch langsame
    // Service-Worker-Registrierungen ab, ohne den Server zu fluten.
    var delay = _retries === 0 ? 2500 : Math.min(25000, _retries * 5000);
    _nextTryAt = now + delay + 30000; // Sperre bis zum Ergebnis
    _retries++;

    setTimeout(function () {
      awardOptin(uid).then(function (done) {
        if (done) { _autoChecked = true; return; }
        if (_retries >= MAX_RETRIES) { _autoChecked = true; return; }
        _nextTryAt = Date.now(); // naechster Tick darf sofort
      });
    }, delay);
  }

  document.addEventListener('click', watchYesClick, true);

  setInterval(function () {
    decorateBanner();
    autoAwardTick();
  }, 800);
})();
