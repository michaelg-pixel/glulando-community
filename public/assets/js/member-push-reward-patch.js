/**
 * member-push-reward-patch.js v1.0 (21.07.2026)
 *
 * Belohnt Member mit EINMALIGEN Punkten, wenn sie Push-Benachrichtigungen
 * aktivieren. Zwei Aufgaben, beide additiv (kein Eingriff in
 * push-notifications.js):
 *
 *  1) Banner-Hinweis: Sobald der Soft-Ask-Banner (#gl-push-bar) erscheint,
 *     wird ein kleiner "+15 Punkte"-Chip am "Jetzt aktivieren"-Button ergaenzt.
 *  2) Award: Klickt der Member auf den Aktivieren-Button (#gl-push-yes),
 *     pollt der Patch kurz auf Notification.permission === 'granted' und ruft
 *     dann POST /push/reward-optin. Die Punktevergabe selbst ist serverseitig
 *     einmalig (Earn-Rule 'push_enabled', is_once) + Anti-Farming
 *     (aktive Subscription muss existieren). Bei Erfolg: Toast.
 *
 * Punktebetrag wird NICHT hart codiert angezeigt-kritisch: Der Chip zeigt den
 * Wert aus den Earn-Rules (/gamification/earn-rules), Fallback 15.
 */
(function () {
  'use strict';

  if (!('Notification' in window)) return;

  var BAR_ID = 'gl-push-bar';
  var YES_ID = 'gl-push-yes';
  var CHIP_ID = 'gl-push-reward-chip';
  var _points = 15;          // Fallback bis Earn-Rules geladen sind
  var _pointsLoaded = false;
  var _awardTriggered = false;

  // Punkte aus Earn-Rules laden (einmalig, fail-silent)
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

  // Chip an den Aktivieren-Button haengen (sobald Banner da ist)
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
    // hinter dem Button-Text platzieren (im Button selbst)
    yes.appendChild(chip);
    loadPoints();
  }

  // Nach Klick auf "Jetzt aktivieren": auf Permission warten, dann Award callen
  function watchYesClick(e) {
    var t = e.target;
    if (!t) return;
    // Klick kann auf Button ODER dem Chip landen -> hochlaufen
    var btn = (t.id === YES_ID) ? t : (t.closest ? t.closest('#' + YES_ID) : null);
    if (!btn) return;
    if (_awardTriggered) return;
    _awardTriggered = true;
    pollThenAward(0);
  }

  function pollThenAward(tries) {
    // Bis zu ~12s auf Permission-Grant + Subscription warten
    if (Notification.permission === 'granted') {
      // kurzer Nachlauf, damit /push/subscribe serverseitig durch ist
      setTimeout(awardOptin, 1200);
      return;
    }
    if (Notification.permission === 'denied') return;  // abgelehnt -> nichts
    if (tries >= 24) return;
    setTimeout(function () { pollThenAward(tries + 1); }, 500);
  }

  async function awardOptin() {
    try {
      if (typeof API === 'undefined' || !API.post) return;
      var r = await API.post('/push/reward-optin', {});
      if (r && r.awarded && r.points > 0) {
        if (typeof Toast !== 'undefined' && Toast.success) {
          Toast.success('\uD83D\uDD14 Benachrichtigungen aktiv \u2014 +' + r.points + ' Punkte!');
        }
      }
    } catch (e) { /* fail-silent */ }
  }

  // Klick-Delegation (Banner wird dynamisch eingefuegt)
  document.addEventListener('click', watchYesClick, true);

  // Leichter Poll, um den Banner zu dekorieren (kein MutationObserver auf body)
  setInterval(decorateBanner, 800);
})();
