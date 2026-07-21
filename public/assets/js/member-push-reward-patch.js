/**
 * member-push-reward-patch.js v1.1 (21.07.2026)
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

  async function awardOptin(uid) {
    try {
      if (typeof API === 'undefined' || !API.post) return;
      var r = await API.post('/push/reward-optin', {});
      // awarded ODER already (schon vergeben) -> nie wieder callen
      if (r && (r.awarded || r.already)) lsMark(uid);
      if (r && r.awarded && r.points > 0) {
        if (typeof Toast !== 'undefined' && Toast.success) {
          Toast.success('\uD83D\uDD14 Benachrichtigungen aktiv \u2014 +' + r.points + ' Punkte!');
        }
        try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (e) {}
      }
      // reason 'no_subscription' -> NICHT markieren, spaeter erneut versuchen
    } catch (e) { /* fail-silent */ }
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
  function autoAwardTick() {
    if (_autoChecked) return;
    if (Notification.permission !== 'granted') return;
    var uid = userId();
    if (!uid) return;
    if (lsDone(uid)) { _autoChecked = true; return; }
    if (typeof API === 'undefined' || !API.post) return;
    _autoChecked = true;
    // kurzer Nachlauf, damit /push/subscribe serverseitig durch ist
    setTimeout(function () { awardOptin(uid); }, 2500);
  }

  document.addEventListener('click', watchYesClick, true);

  setInterval(function () {
    decorateBanner();
    autoAwardTick();
  }, 800);
})();
