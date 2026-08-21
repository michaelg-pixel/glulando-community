/**
 * gl-push-banner-points-patch.js v1.0 (21.08.2026)
 *
 * Der violette Opt-in-Banner aus member-push-optin-guard-patch.js v2.0
 * (#gl-push-optin-bar) bewirbt Push, nennt aber die Punkte nicht — im
 * Benachrichtigungs-Sheet stehen sie, im Banner fehlten sie. Fuer den Member
 * sieht es damit so aus, als gaebe es fuer Push nichts.
 *
 * member-push-reward-patch.js v1.2 dekoriert nur den Soft-Ask-Banner aus
 * push-notifications.js (#gl-push-bar / #gl-push-yes) — der Guard-Banner hat
 * andere IDs und ging leer aus.
 *
 * Dieser Patch haengt denselben "+X Punkte"-Chip an den Aktivieren-Button des
 * Guard-Banners und ergaenzt einen Punkte-Hinweis im Text. Punktwert kommt
 * aus den Earn-Rules (Server), damit die Zahl nirgends dupliziert wird.
 *
 * Additiv, kein Eingriff in bestehende Dateien. Mobile-first (Chip bricht
 * nicht um, Touch-Target bleibt >= 44px).
 */
(function () {
  'use strict';

  if (!('Notification' in window)) return;

  var BAR_ID  = 'gl-push-optin-bar';
  var YES_ID  = 'gl-optin-yes';
  var CHIP_ID = 'gl-optin-pts-chip';

  var points = 0;
  var loading = false;
  var loaded = false;

  function loadPoints() {
    if (loaded || loading) return;
    loading = true;
    try {
      if (typeof API === 'undefined' || !API.get) { loading = false; return; }
      API.get('/gamification/earn-rules').then(function (r) {
        var rules = (r && r.rules) || [];
        for (var i = 0; i < rules.length; i++) {
          var k = rules[i].action_key || rules[i].actionKey;
          if (k === 'push_enabled') {
            var p = parseInt(rules[i].points, 10);
            if (!isNaN(p) && p > 0) points = p;
            break;
          }
        }
        loaded = true;
        loading = false;
        decorate();
      }).catch(function () { loading = false; });
    } catch (e) { loading = false; }
  }

  function decorate() {
    var bar = document.getElementById(BAR_ID);
    if (!bar) return;

    loadPoints();
    if (points <= 0) return;

    var yes = document.getElementById(YES_ID);
    if (yes && !document.getElementById(CHIP_ID)) {
      var chip = document.createElement('span');
      chip.id = CHIP_ID;
      chip.textContent = '+' + points;
      chip.style.cssText =
        'display:inline-block;margin-left:8px;background:#22c55e;color:#fff;' +
        'font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;' +
        'vertical-align:middle;white-space:nowrap';
      yes.appendChild(chip);
    }

    // Punkte auch im Fliesstext nennen — der Button allein wird oft ueberlesen.
    var sub = bar.querySelector('div[style*="opacity"]');
    if (sub && sub.getAttribute('data-gl-pts') !== '1') {
      sub.setAttribute('data-gl-pts', '1');
      sub.innerHTML = 'Neue Beitr\u00E4ge & Antworten direkt auf dein Ger\u00E4t. '
        + 'Daf\u00FCr gibt es <b>+' + points + ' Punkte</b>. Jederzeit abschaltbar.';
    }
  }

  // Der Banner erscheint erst nach dem Status-Check des Guards — deshalb
  // ein schlanker Intervall-Check statt eines MutationObservers.
  var ticks = 0;
  var t = setInterval(function () {
    ticks++;
    if (ticks > 150) { clearInterval(t); return; }   // ~2 Minuten
    decorate();
  }, 800);
})();
