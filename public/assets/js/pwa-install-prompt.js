/**
 * glulando — PWA Install Prompt (mobil) v1.0
 * Zeigt mobilen Nutzern einen Hinweis, die Community als WebApp
 * zu installieren (bessere Push-Zustellung).
 * Android: beforeinstallprompt → nativer Dialog
 * iOS: Anleitung (Teilen → Zum Home-Bildschirm)
 * 20260721-v001
 */
(function() {
    'use strict';

    var KEY = 'gl_pwa_ask';
    var SNOOZE_MS = 14 * 86400000; // 14 Tage
    var deferredPrompt = null;

    function isStandalone() {
        return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
            || window.navigator.standalone === true;
    }

    function isMobile() {
        return /Android|iPhone|iPad|iPod/i.test(navigator.userAgent)
            || (navigator.maxTouchPoints > 1 && /Macintosh/.test(navigator.userAgent)); // iPadOS
    }

    function isIOS() {
        return /iPhone|iPad|iPod/i.test(navigator.userAgent)
            || (navigator.maxTouchPoints > 1 && /Macintosh/.test(navigator.userAgent));
    }

    function isSnoozed() {
        var v = localStorage.getItem(KEY);
        if (!v) return false;
        if (v === 'installed') return true;
        var t = parseInt(v, 10);
        if (isNaN(t)) return true;
        if (Date.now() - t > SNOOZE_MS) { localStorage.removeItem(KEY); return false; }
        return true;
    }

    function isLoggedIn() {
        if (typeof State !== 'undefined' && State.user && State.user.id) return true;
        if (window.GL_USER && window.GL_USER.id) return true;
        return !!localStorage.getItem('gl_token');
    }

    window.addEventListener('beforeinstallprompt', function(e) {
        e.preventDefault();
        deferredPrompt = e;
    });

    window.addEventListener('appinstalled', function() {
        localStorage.setItem(KEY, 'installed');
        var el = document.getElementById('gl-pwa-bar');
        if (el) el.remove();
    });

    function showBanner() {
        if (document.getElementById('gl-pwa-bar') || document.getElementById('gl-push-bar')) return;
        var ios = isIOS();
        if (!ios && !deferredPrompt) return; // Android ohne Prompt: nichts zeigen

        var hint = ios
            ? 'Tippe auf <strong>Teilen</strong> <span style="font-size:15px">&#x2191;</span> und dann <strong>&bdquo;Zum Home-Bildschirm&ldquo;</strong>.'
            : 'Ein Tipp gen&uuml;gt &mdash; danach erreichst du uns direkt vom Home-Bildschirm.';

        var bar = document.createElement('div');
        bar.id = 'gl-pwa-bar';
        bar.innerHTML =
            '<div style="position:fixed;bottom:0;left:0;right:0;z-index:99998;' +
                'background:#0F172A;color:#fff;padding:16px;' +
                'display:flex;align-items:center;gap:12px;flex-wrap:wrap;' +
                'box-shadow:0 -4px 24px rgba(0,0,0,.35);border-top:2px solid rgba(255,255,255,.15);' +
                'padding-bottom:calc(16px + env(safe-area-inset-bottom,0px));">' +
                '<div style="font-size:26px;flex-shrink:0">&#x1F4F2;</div>' +
                '<div style="flex:1;min-width:180px">' +
                    '<div style="font-weight:700;font-size:14px;margin-bottom:2px">Als App installieren</div>' +
                    '<div style="font-size:12.5px;opacity:.85;line-height:1.4">' +
                        'So empf&auml;ngst du Push-Nachrichten zuverl&auml;ssig. ' + hint +
                    '</div>' +
                '</div>' +
                (ios ? '' :
                '<button id="gl-pwa-yes" style="background:#4f46e5;color:#fff;border:none;' +
                    'padding:10px 20px;border-radius:8px;cursor:pointer;font-size:14px;' +
                    'font-weight:700;white-space:nowrap;flex-shrink:0">Installieren</button>') +
                '<button id="gl-pwa-no" style="background:transparent;color:#fff;opacity:.6;' +
                    'border:none;cursor:pointer;font-size:12px;flex-shrink:0;padding:8px">' +
                    (ios ? 'Verstanden' : 'Sp&auml;ter') + '</button>' +
            '</div>';
        document.body.appendChild(bar);

        var yes = document.getElementById('gl-pwa-yes');
        if (yes) yes.onclick = function() {
            bar.remove();
            if (!deferredPrompt) return;
            deferredPrompt.prompt();
            deferredPrompt.userChoice.then(function(r) {
                localStorage.setItem(KEY, r && r.outcome === 'accepted' ? 'installed' : String(Date.now()));
                deferredPrompt = null;
            });
        };
        document.getElementById('gl-pwa-no').onclick = function() {
            bar.remove();
            localStorage.setItem(KEY, String(Date.now()));
        };
    }

    function init() {
        if (!isMobile() || isStandalone() || isSnoozed()) return;
        var attempts = 0;
        var check = function() {
            attempts++;
            if (isLoggedIn()) {
                // warten bis Push-Banner (5s) ggf. weg ist
                var tryShow = function(n) {
                    if (document.getElementById('gl-push-bar')) {
                        if (n < 30) setTimeout(function() { tryShow(n + 1); }, 2000);
                        return;
                    }
                    showBanner();
                };
                setTimeout(function() { tryShow(0); }, 12000);
            } else if (attempts < 20) {
                setTimeout(check, 500);
            }
        };
        setTimeout(check, 2000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
