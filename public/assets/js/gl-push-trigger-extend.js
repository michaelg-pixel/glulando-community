/**
 * gl-push-trigger-extend.js v1.0 (21.08.2026)
 *
 * Erweitert die Ausloeser des Push-Soft-Asks um zwei Wege, die auch reine
 * Leser erreichen.
 *
 * PROBLEM: gl-push-softask-timing.js v1.0 unterdrueckt den Banner beim Login
 *   und zeigt ihn ausschliesslich auf 'glPointsRefresh' — das Event feuert in
 *   gamification-post-refresh-patch.js erst nach POST /posts bzw. /comments.
 *   Wer sich registriert und nur liest, wird nie gefragt; erst nach 7 Tagen
 *   greift der Fallback in member-push-reask-patch.js. Stand 21.08.2026:
 *   12 von 58 Membern seit 01.08. mit Subscription, der Grossteil davon aus
 *   dem Workshop-Warteraum (wsf-room-push-ask-patch.js), nicht aus der App.
 *
 * LOESUNG (additiv, kein Duplikat der Banner-Logik): Diese Datei rendert
 *   NICHTS. Sie feuert nur 'glPointsRefresh' und laesst damit die bestehende,
 *   getestete Kette laufen — showBanner() -> window.GlPushOptin()
 *   (member-push-reask-patch.js) -> Punkte-Chip (member-push-reward-patch.js)
 *   -> auf iOS die Install-Anleitung (gl-push-ios-bridge.js).
 *   Der Nebeneffekt des Events ist ein Punkte-Chip-Refresh: ein GET, kein
 *   Toast, funktional folgenlos.
 *
 * NEUE TRIGGER:
 *   1) ENGAGEMENT — Reaktion, Bookmark, Kurs-Start, Event-Zusage, Follow.
 *      Der Member hat gerade aktiv etwas gewaehlt; gleiche Logik wie beim
 *      Posten, nur mit deutlich groesserer Reichweite.
 *   2) VERWEILDAUER — 90 Sekunden aktiv sichtbare Zeit, kumuliert ueber
 *      Sessions (localStorage). Faengt den Leser, der nie irgendwo tippt.
 *
 * BEWUSST NICHT ANGETASTET: Hat der Member den Banner selbst weggetippt
 *   ('gl_push_asked' = 'later' OHNE unseren Defer-Marker), bleibt
 *   _armed in gl-push-softask-timing.js false und das Event verpufft.
 *   Die 7-Tage-Sperre gilt weiter. Wir fragen nie oefter, nur frueher.
 *
 * Kein MutationObserver. setInterval mit Guard-Flag, raeumt sich selbst ab.
 */
(function () {
    'use strict';

    if (!('Notification' in window)) return;
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
    if (Notification.permission !== 'default') return;

    // Ohne den Timing-Patch zeigt die Basisdatei ihren eigenen 5s-Banner.
    if (!window.__glPushSoftAskTiming) return;

    var MS_KEY    = 'gl_push_active_ms';
    var THRESHOLD = 90000;   // 90 s aktive Zeit
    var TICK      = 5000;
    var GRACE     = 8000;    // Vorlauf nach Boot, bevor die Uhr laeuft

    var fired = false;
    var booted = Date.now();

    function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function set(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }

    function isLoggedIn() {
        try {
            if (typeof State !== 'undefined' && State.user && State.user.id) return true;
        } catch (e) {}
        if (window.GL_USER && window.GL_USER.id) return true;
        return !!get('gl_token');
    }

    /** Admin-/Superadmin-Oberflaeche und Auth-Seiten ausnehmen. */
    function inMemberArea() {
        var h = String(location.hash || '');
        var p = String(location.pathname || '');
        if (/#\/?(admin|superadmin)/i.test(h)) return false;
        if (/^\/(admin|superadmin)/i.test(p)) return false;
        if (/#\/?(login|register|signup|verify|reset)/i.test(h)) return false;
        return true;
    }

    function ready() {
        return isLoggedIn()
            && inMemberArea()
            && Notification.permission === 'default'
            && !document.getElementById('gl-push-bar')
            && !document.getElementById('gl-pwa-bar');
    }

    function fire() {
        if (fired || !ready()) return;
        fired = true;
        try { document.dispatchEvent(new CustomEvent('glPointsRefresh')); } catch (e) {}
    }

    // ── Trigger 1: Engagement ─────────────────────────────────────
    var ENGAGE = /(reaction|reactions|like|bookmark|favorit|enroll|rsvp|attend|follow|join|lesson|progress)/i;

    function isEngage(url) {
        if (!url) return false;
        var u = String(url);
        if (u.indexOf('/admin') !== -1 || u.indexOf('/superadmin') !== -1) return false;
        return ENGAGE.test(u);
    }

    function hookApi() {
        if (typeof window.API === 'undefined' || typeof window.API.post !== 'function') return false;
        if (window.API.__glPushTriggerHook) return true;
        window.API.__glPushTriggerHook = true;

        var orig = window.API.post;
        window.API.post = function () {
            var args = arguments;
            var p = orig.apply(this, args);
            try {
                if (isEngage(args[0])) {
                    Promise.resolve(p).then(function (res) {
                        if (res !== false && res !== null) setTimeout(fire, 1200);
                    }).catch(function () {});
                }
            } catch (e) {}
            return p;
        };
        return true;
    }

    if (!hookApi()) {
        var tries = 0;
        var hv = setInterval(function () {
            tries++;
            if (hookApi() || tries > 40) clearInterval(hv);
        }, 300);
    }

    // ── Trigger 2: aktive Verweildauer ────────────────────────────
    var acc = parseInt(get(MS_KEY) || '0', 10);
    if (!isFinite(acc) || acc < 0) acc = 0;

    var iv = setInterval(function () {
        if (fired) { clearInterval(iv); return; }

        if (Notification.permission !== 'default') { clearInterval(iv); return; }
        if (Date.now() - booted < GRACE) return;
        if (document.visibilityState !== 'visible') return;
        if (!isLoggedIn() || !inMemberArea()) return;

        acc += TICK;
        set(MS_KEY, String(acc));

        // Schwelle erreicht: versuchen. Klappt es gerade nicht (Banner schon
        // da, PWA-Bar aktiv), bleibt der Timer stehen und probiert es beim
        // naechsten Tick erneut — sonst waere der Trigger fuer die ganze
        // Session verloren.
        if (acc >= THRESHOLD) {
            fire();
            if (fired) clearInterval(iv);
        }
    }, TICK);

    window.__glPushTriggerExtend = '1.0';
})();
