/**
 * gl-push-ios-bridge.js v1.0 (20.08.2026)
 *
 * Schliesst die Luecke zwischen PWA-Installation und Push-Opt-in.
 *
 * PROBLEM 1 — iOS erfaehrt nie, dass es Push gibt:
 *   push-notifications.js beginnt mit
 *     if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
 *   Auf iOS Safari existiert PushManager NUR, wenn die Seite vorher zum
 *   Home-Bildschirm hinzugefuegt wurde. Ohne Install steigt das Modul still
 *   aus: kein Soft-Ask, kein Punkte-Chip, kein Hinweis. pwa-install-prompt.js
 *   zeigt zwar die Install-Anleitung, erwaehnt aber weder Push noch Punkte —
 *   der Member sieht keinen Grund zu installieren.
 *
 * PROBLEM 2 — GlPushOptin() scheitert still:
 *   member-push-reask-patch.js v1.1 stellt window.GlPushOptin() fuer die
 *   Onboarding-Checkliste bereit. Fehlt PushManager, liefert die Funktion
 *   sofort false — der Member tippt auf die Aufgabe und es passiert nichts.
 *
 * FIX (rein additiv, beide Basisdateien unangetastet):
 *   1) Punkte-Chip + Push-Satz im Install-Banner (#gl-pwa-bar). Punktzahl
 *      wird live aus /gamification/earn-rules gelesen (Regel push_enabled),
 *      damit eine Aenderung im Admin nicht zu falschen Versprechen fuehrt.
 *   2) GlPushOptin() wird umhuellt: ohne PushManager erscheint statt eines
 *      stillen false die Install-Anleitung mit Punkte-Hinweis.
 *
 * Muster: setInterval mit Idempotenz-Guards (kein MutationObserver auf body).
 * Laedt NACH pwa-install-prompt.js und member-push-reask-patch.js.
 */
(function () {
'use strict';

var CHIP_ID  = 'gl-pwa-points-chip';
var LINE_ID  = 'gl-pwa-push-line';
var HINT_ID  = 'gl-ios-push-hint';
var PWA_KEY  = 'gl_pwa_ask';

var _points = 50;
var _pointsLoaded = false;

function pushSupported() {
    return ('serviceWorker' in navigator) && ('PushManager' in window);
}
function isIOS() {
    return /iPhone|iPad|iPod/i.test(navigator.userAgent)
        || (navigator.maxTouchPoints > 1 && /Macintosh/.test(navigator.userAgent));
}
function isStandalone() {
    return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
        || window.navigator.standalone === true;
}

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
    var chip = document.getElementById(CHIP_ID);
    if (chip) chip.textContent = '+' + _points + ' Punkte';
}

/** Findet im Install-Banner das Titel-Element (Blatt-Knoten, kein Wrapper). */
function findTitleEl(bar) {
    var divs = bar.getElementsByTagName('div');
    for (var i = 0; i < divs.length; i++) {
        if (divs[i].children.length === 0
            && divs[i].textContent.indexOf('Als App installieren') === 0) {
            return divs[i];
        }
    }
    return null;
}

/** 1) Punkte-Chip + Push-Satz in #gl-pwa-bar. */
function decorateInstallBanner() {
    var bar = document.getElementById('gl-pwa-bar');
    if (!bar || document.getElementById(CHIP_ID)) return;
    var title = findTitleEl(bar);
    if (!title) return;

    var chip = document.createElement('span');
    chip.id = CHIP_ID;
    chip.textContent = '+' + _points + ' Punkte';
    chip.style.cssText =
        'display:inline-block;margin-left:8px;background:#22c55e;color:#fff;' +
        'font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;' +
        'vertical-align:middle;white-space:nowrap';
    title.appendChild(chip);

    if (!document.getElementById(LINE_ID) && title.parentNode) {
        var line = document.createElement('div');
        line.id = LINE_ID;
        line.style.cssText = 'font-size:12px;opacity:.75;margin-top:4px;line-height:1.4';
        line.textContent = 'Danach kannst du Benachrichtigungen aktivieren \u2014 daf\u00fcr gibt es '
            + _points + ' Punkte.';
        title.parentNode.appendChild(line);
    }

    loadPoints();
}

/** 2) Install-Anleitung, wenn Push technisch (noch) nicht moeglich ist. */
function showIosHint() {
    if (document.getElementById(HINT_ID)) return;
    var ios = isIOS();

    var steps = ios
        ? '<li style="margin-bottom:6px">Tippe unten auf <strong>Teilen</strong> <span style="font-size:15px">&#x2191;</span></li>'
          + '<li style="margin-bottom:6px">W&auml;hle <strong>&bdquo;Zum Home-Bildschirm&ldquo;</strong></li>'
          + '<li>&Ouml;ffne die App von dort &mdash; dann kannst du Benachrichtigungen aktivieren</li>'
        : '<li style="margin-bottom:6px">Installiere die Community &uuml;ber das Men&uuml; deines Browsers als App</li>'
          + '<li>&Ouml;ffne sie von dort &mdash; dann kannst du Benachrichtigungen aktivieren</li>';

    var box = document.createElement('div');
    box.id = HINT_ID;
    box.innerHTML =
        '<div style="position:fixed;inset:0;z-index:100000;background:rgba(15,23,42,.72);' +
            'display:flex;align-items:center;justify-content:center;padding:20px">' +
            '<div style="background:#fff;color:#0F172A;border-radius:16px;max-width:380px;' +
                'width:100%;padding:22px;box-shadow:0 12px 40px rgba(0,0,0,.35);' +
                'max-height:85vh;overflow:auto">' +
                '<div style="font-size:30px;margin-bottom:8px">&#x1F4F2;</div>' +
                '<div style="font-weight:800;font-size:17px;margin-bottom:6px">' +
                    'Noch ein Schritt' +
                    '<span style="display:inline-block;margin-left:8px;background:#22c55e;color:#fff;' +
                        'font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;' +
                        'vertical-align:middle">+' + _points + ' Punkte</span>' +
                '</div>' +
                '<div style="font-size:13.5px;line-height:1.5;opacity:.8;margin-bottom:12px">' +
                    'Auf diesem Ger&auml;t sind Benachrichtigungen erst m&ouml;glich, wenn du die ' +
                    'Community als App gespeichert hast.' +
                '</div>' +
                '<ol style="font-size:13.5px;line-height:1.5;padding-left:20px;margin:0 0 16px">' +
                    steps +
                '</ol>' +
                '<button id="gl-ios-push-ok" style="width:100%;background:#4f46e5;color:#fff;' +
                    'border:none;padding:13px;border-radius:10px;font-size:15px;font-weight:700;' +
                    'cursor:pointer">Verstanden</button>' +
            '</div>' +
        '</div>';
    document.body.appendChild(box);

    var ok = document.getElementById('gl-ios-push-ok');
    if (ok) ok.onclick = function () {
        box.remove();
        // Install-Banner wieder freigeben, damit die Anleitung erneut auftaucht.
        try { localStorage.removeItem(PWA_KEY); } catch (e) {}
    };

    loadPoints();
}

/** Umhuellt window.GlPushOptin, sobald es existiert. */
function wrapOptin() {
    var fn = window.GlPushOptin;
    if (typeof fn !== 'function' || fn.__glIosWrapped) return;

    var wrapped = async function () {
        if (!pushSupported()) { showIosHint(); return false; }
        return await fn.apply(this, arguments);
    };
    wrapped.__glIosWrapped = true;
    window.GlPushOptin = wrapped;
}

setInterval(function () {
    decorateInstallBanner();
    wrapOptin();
}, 800);

// Ohne Push-Support gibt es keinen Soft-Ask -> Punkte einmal vorab laden,
// damit Chip und Modal sofort die richtige Zahl zeigen.
if (!pushSupported() && !isStandalone()) setTimeout(loadPoints, 3000);

window.__glPushIosBridge = '1.0';
})();
