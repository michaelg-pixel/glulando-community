/**
 * member-welcome-popup.js v1.7 (10.08.2026)
 *
 * v1.7: KURS-PLAYER-GUARD. Das Skript hatte KEINEN Pfad-Check — der Boot-
 *       Timer fragte den Endpoint auf jeder Seite und legte das Vollbild-
 *       Modal ueber die gerade offene Ansicht. Wer per Auto-Login-Link aus
 *       der Kauf-Mail direkt im Kurs-Player landete (/courses/{slug}/learn),
 *       sah seinen Kurs also nur kurz, bekam dann das Willkommens-Video
 *       darueber und wurde ueber dessen einzigen Button ("Stell deine erste
 *       Frage im Feed") nach /feed -> /dashboard geschickt, wo die grosse
 *       Willkommenstour startete. Der frisch gekaufte Kurs war weg.
 *       Jetzt: auf dem Kurs-Player wird NICHT gefragt und NICHT gerendert.
 *       Das Popup ist damit nicht verloren — der Boot-Timer laeuft weiter
 *       und holt es beim ersten Dashboard-/Feed-Besuch nach (asked bleibt
 *       false, solange der Player offen ist).
 *       Im Player uebernimmt course-player-tour-patch.js: eine 4-Schritt-
 *       Tour direkt am Video, die am Ende in die Community fuehrt und dort
 *       die grosse Tour startet. Genau der Weg, den ein Kurs-Kaeufer
 *       erwartet — erst der gekaufte Inhalt, dann die Community.
 *       Bestandskunden sind ohnehin nicht betroffen: das Backend liefert
 *       fuer sie show:false (member_welcome_seen = 1).
 * v1.6: LAYOUT-FIX — 'document.body.style.overflow = hidden' entfernt. Das
 *       stauchte das SPA-Layout (Community hinter dem transparenten Video
 *       sah falsch aus) und liess nach Klick auf den CTA die Feed-Seite
 *       kaputt erscheinen bis zum Refresh. Modal ueberdeckt via position:fixed
 *       ohnehin alles. CTA-Klick entfernt jetzt ZUERST das Overlay und
 *       navigiert DANN (seen-POST fire-and-forget, blockiert Navigation nicht).
 * v1.5: UX — Hintergrund transparent (rgba .45 statt .92, Blur 2px) sodass
 *       die Community durchscheint. CTA-Button wird jetzt bei 50% des Videos
 *       freigeschaltet (Bunny/Vimeo timeupdate) statt erst am Ende. Fallback
 *       45s. Hinweistext angepasst.
 * v1.4: FIX — Boot-Bedingung pruefte 'window.API', aber im Lite-Setup ist
 *       API nur als blanke Globale 'API' vorhanden (window.API === undefined).
 * v1.3: KRITISCHER FIX — 'if (typeof API === undefined) return;' ganz oben
 *       entfernt (brach das gesamte Skript beim Laden ab).
 * v1.2: Trigger nach Muster aus member-coach-dm.js neu gebaut.
 *
 * Einmaliges Begruessungs-Video-Modal beim ersten Login eines MEMBERS
 * (role member|free). Admins/Superadmins sehen es NIE (Backend liefert
 * show:false). Popup nur in Plattform-Community (tenant_id=1, Backend-seitig).
 *
 * Backend:  MemberWelcomePopupController
 *   GET  /api/v1/member/welcome-popup       -> { show, video }
 *   POST /api/v1/member/welcome-popup/seen  -> member_welcome_seen = 1
 */
(function () {
    'use strict';

    var shown = false;   // Modal bereits angezeigt -> nie doppelt
    var asked = false;   // Endpoint bereits erfolgreich gefragt

    // v1.7: Seiten, auf denen das Popup NICHT aufpoppen darf.
    // /courses/{slug}/learn = Kurs-Player (Ziel des Auto-Login-Links aus der
    // Kauf-Mail). Dort fuehrt course-player-tour-patch.js durch den Kurs.
    var LEARN_RE = /^\/courses\/[^\/]+\/learn\/?$/;

    function onCoursePlayer() {
        try { return LEARN_RE.test(location.pathname); } catch (e) { return false; }
    }

    function isMember() {
        return typeof State !== 'undefined' && State.user &&
               (State.user.role === 'member' || State.user.role === 'free');
    }

    async function tryShow() {
        if (shown || asked) return;
        if (!isMember()) return;
        // v1.7: Im Kurs-Player nichts fragen und nichts rendern. 'asked' bleibt
        // false -> sobald der Kaeufer die Community oeffnet, wird das Popup
        // vom weiterlaufenden Boot-Timer nachgeholt.
        if (onCoursePlayer()) return;
        if (typeof API === 'undefined' || typeof API.get !== 'function') return;

        var res;
        try {
            res = await API.get('/member/welcome-popup');
        } catch (e) {
            return; // Fehler -> beim naechsten Intervall erneut versuchen
        }

        // Erfolgreiche Antwort erhalten -> nicht erneut fragen.
        asked = true;
        if (!res || res.show !== true || !res.video) return;

        // v1.7: Zwischen Antwort und Render kann der Nutzer navigiert haben.
        if (onCoursePlayer()) { asked = false; return; }

        shown = true;
        renderModal(res.video);
    }

    function buildEmbedUrl(video) {
        if (video.video_type === 'vimeo') {
            return 'https://player.vimeo.com/video/' + video.video_id + '?autoplay=1&playsinline=1&title=0&byline=0&portrait=0';
        }
        if (video.video_type === 'bunny') {
            // video_id Format "{LIB_ID}/{GUID}"
            return 'https://iframe.mediadelivery.net/embed/' + video.video_id + '?autoplay=true&loop=false&muted=false&preload=true&responsive=true';
        }
        return video.video_url || '';
    }

    function goToFeed() {
        try {
            if (typeof Router !== 'undefined' && typeof Router.navigate === 'function') {
                Router.navigate('/feed');
                return;
            }
        } catch (e) { /* fallthrough */ }
        window.location.href = '/feed';
    }

    function escHtml(s) {
        return String(s || '').replace(/[<>]/g, '');
    }

    function renderModal(video) {
        var existing = document.getElementById('member-welcome-modal');
        if (existing) existing.remove();

        var overlay = document.createElement('div');
        overlay.id = 'member-welcome-modal';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');

        var title = escHtml(video.title || 'Willkommen in der Community!');
        var desc  = escHtml(video.description || '');
        var embed = buildEmbedUrl(video);

        overlay.innerHTML =
          '<style>' +
            '#member-welcome-modal{position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.45);backdrop-filter:blur(2px);padding:16px;animation:mwFade .3s ease}' +
            '@keyframes mwFade{from{opacity:0}to{opacity:1}}' +
            '#member-welcome-modal .mw-card{background:#fff;border-radius:16px;max-width:880px;width:100%;max-height:96vh;overflow:hidden;box-shadow:0 25px 60px rgba(0,0,0,.4);display:flex;flex-direction:column}' +
            '#member-welcome-modal .mw-head{padding:18px 22px 12px;border-bottom:1px solid #e5e7eb}' +
            '#member-welcome-modal .mw-head h2{margin:0;font-size:18px;font-weight:700;color:#0f172a;line-height:1.3}' +
            '#member-welcome-modal .mw-head p{margin:6px 0 0;font-size:14px;color:#64748b;line-height:1.5}' +
            '#member-welcome-modal .mw-video{position:relative;width:100%;background:#000;aspect-ratio:16/9}' +
            '#member-welcome-modal .mw-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}' +
            '#member-welcome-modal .mw-foot{padding:14px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid #e5e7eb;background:#f8fafc}' +
            '#member-welcome-modal .mw-hint{font-size:12px;color:#64748b}' +
            '#member-welcome-modal .mw-btn{appearance:none;border:0;border-radius:10px;padding:11px 22px;font-weight:600;font-size:14px;cursor:pointer;transition:all .2s}' +
            '#member-welcome-modal .mw-btn[disabled]{background:#e2e8f0;color:#94a3b8;cursor:not-allowed}' +
            '#member-welcome-modal .mw-btn:not([disabled]){background:linear-gradient(135deg,#059669,#10b981);color:#fff;box-shadow:0 4px 12px rgba(16,185,129,.35)}' +
            '@media (max-width:640px){' +
              '#member-welcome-modal{padding:0;align-items:stretch}' +
              '#member-welcome-modal .mw-card{border-radius:0;max-width:100%;max-height:100vh;height:100%}' +
              '#member-welcome-modal .mw-head{padding:14px 16px 10px}' +
              '#member-welcome-modal .mw-foot{padding:12px 16px;flex-direction:column;align-items:stretch}' +
              '#member-welcome-modal .mw-btn{width:100%;padding:13px 22px}' +
              '#member-welcome-modal .mw-hint{text-align:center}' +
            '}' +
          '</style>' +
          '<div class="mw-card">' +
            '<div class="mw-head">' +
              '<h2>' + title + '</h2>' +
              (desc ? '<p>' + desc + '</p>' : '') +
            '</div>' +
            '<div class="mw-video">' +
              '<iframe id="mw-iframe" src="' + embed + '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>' +
            '</div>' +
            '<div class="mw-foot">' +
              '<span class="mw-hint" id="mw-hint">\u23F3 Schau kurz rein \u2014 gleich kannst du loslegen</span>' +
              '<button id="mw-continue" class="mw-btn" disabled>Stell deine erste Frage im Feed \u2192</button>' +
            '</div>' +
          '</div>';

        document.body.appendChild(overlay);

        var blockEsc = function (e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); } };
        document.addEventListener('keydown', blockEsc, true);

        var btn  = overlay.querySelector('#mw-continue');
        var hint = overlay.querySelector('#mw-hint');

        var enableBtn = function () {
            if (!btn.disabled) return;
            btn.disabled = false;
            hint.textContent = '\u2705 Los geht\u0027s \u2014 stell jetzt deine erste Frage!';
        };

        if (video.video_type === 'vimeo') {
            var ensureVimeoSdk = function (cb) {
                if (window.Vimeo && window.Vimeo.Player) return cb();
                var s = document.createElement('script');
                s.src = 'https://player.vimeo.com/api/player.js';
                s.onload = cb;
                s.onerror = function () {};
                document.head.appendChild(s);
            };
            ensureVimeoSdk(function () {
                try {
                    var player = new window.Vimeo.Player(overlay.querySelector('#mw-iframe'));
                    var dur = 0;
                    player.getDuration().then(function (d) { dur = d; }).catch(function () {});
                    player.on('timeupdate', function (data) {
                        var d = dur || (data && data.duration) || 0;
                        if (d > 0 && data && data.seconds >= d * 0.5) enableBtn();
                    });
                    player.on('ended', enableBtn);
                } catch (e) { /* Fallback uebernimmt */ }
            });
        }

        if (video.video_type === 'bunny') {
            window.addEventListener('message', function (ev) {
                if (!ev || !ev.data) return;
                var d = typeof ev.data === 'string' ? (function () { try { return JSON.parse(ev.data); } catch (e) { return null; } })() : ev.data;
                if (!d) return;
                var evt = (d.event || d.type || '').toString().toLowerCase();
                // Bunny/Player.js sendet timeupdate mit currentTime + duration
                var cur = d.currentTime != null ? d.currentTime : (d.seconds != null ? d.seconds : null);
                var dur = d.duration != null ? d.duration : null;
                if (cur != null && dur && dur > 0 && cur >= dur * 0.5) enableBtn();
                if (evt.indexOf('end') !== -1) enableBtn();
            });
        }

        // Fallback: nach 45s freischalten (falls keine Player-Events kommen)
        setTimeout(enableBtn, 45000);

        btn.addEventListener('click', async function () {
            btn.disabled = true;
            // Zuerst Overlay sauber entfernen, DANN navigieren. Sonst rendert
            // die SPA-Navigation in einen noch ueberlagerten Zustand -> Layout
            // sieht kaputt aus bis zum Refresh.
            document.removeEventListener('keydown', blockEsc, true);
            overlay.remove();
            try {
                if (typeof API !== 'undefined' && typeof API.post === 'function') {
                    API.post('/member/welcome-popup/seen', {});
                }
            } catch (e) { /* fire-and-forget, Navigation nicht blockieren */ }
            goToFeed();
        });
    }

    // Bewaehrtes Boot-Muster (wie member-coach-dm.js): warte auf State.user,
    // dann tryShow(). Laeuft weiter bis erfolgreich gefragt wurde, damit auch
    // ein spaeter Login (DOI-Flow) sicher erfasst wird — und damit das Popup
    // nach dem Verlassen des Kurs-Players (v1.7) nachgeholt wird.
    var bootInt = setInterval(function () {
        if (shown || asked) { clearInterval(bootInt); return; }
        if (typeof State !== 'undefined' && State.user && typeof API !== 'undefined') {
            tryShow();
        }
    }, 600);

    window.__memberWelcomePopupLoaded = '1.7';
})();
