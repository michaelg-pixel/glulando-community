/**
 * bubble-push-reminder.js v1.1
 * Intelligenter Push-Reminder in der KI-Bubble.
 *
 * Wenn ein User Push abgelehnt hat, erinnert die KI im richtigen Moment
 * — nicht als nerviges Banner, sondern als Coach-Tipp mit Inline-Card.
 *
 * v1.1: KI erhaelt Push-Status als Kontext-Hinweis im Prompt
 * v1.0: Initial — Card + Observer
 *
 * Trigger: Ab der 3. Nachricht in einer Session, max 1x pro Session.
 * Kontext-Trigger: KI spricht ueber Kurse, Webinare, Erinnerungen.
 */
(function () {
    'use strict';

    if (!('PushManager' in window)) return;

    var SESSION_KEY = 'gl_push_remind_shown';
    var MSG_COUNT_KEY = 'gl_bubble_msg_count';
    var HINT_SENT_KEY = 'gl_push_hint_sent';
    var MIN_MESSAGES = 3;

    /* ── Push-Status ermitteln ───────────────────────────── */

    function getPushStatus() {
        if (!('Notification' in window)) return 'unsupported';
        if (Notification.permission === 'granted') return 'granted';
        if (Notification.permission === 'denied') return 'denied';
        var asked = localStorage.getItem('gl_push_asked');
        if (asked === 'later') return 'declined_soft';
        return 'not_asked';
    }

    function shouldRemind() {
        var status = getPushStatus();
        if (status === 'granted' || status === 'unsupported') return false;
        if (sessionStorage.getItem(SESSION_KEY)) return false;
        var count = parseInt(sessionStorage.getItem(MSG_COUNT_KEY) || '0', 10);
        return count >= MIN_MESSAGES;
    }

    function incrementMsgCount() {
        var c = parseInt(sessionStorage.getItem(MSG_COUNT_KEY) || '0', 10);
        sessionStorage.setItem(MSG_COUNT_KEY, String(c + 1));
    }

    /* ── Kontext-Trigger: passt das Thema? ───────────────── */

    var TRIGGER_WORDS = [
        'kurs', 'webinar', 'erinner', 'empfehl', 'tipp',
        'benachrichtig', 'update', 'neuigkeit', 'verpas',
        'dranbleib', 'fortschritt', 'streak', 'deadline',
        'termin', 'live', 'training', 'lektion', 'modul',
        'naechste schritt', 'plan', 'coaching',
    ];

    function hasContextTrigger(text) {
        if (!text) return false;
        var lower = text.toLowerCase();
        for (var i = 0; i < TRIGGER_WORDS.length; i++) {
            if (lower.indexOf(TRIGGER_WORDS[i]) !== -1) return true;
        }
        return false;
    }

    /* ── Inline-Card rendern ─────────────────────────────── */

    function injectCSS() {
        if (document.getElementById('bpr-css')) return;
        var s = document.createElement('style');
        s.id = 'bpr-css';
        s.textContent =
            '#bpr-card{border-radius:12px;padding:14px 16px;margin:8px 0 4px;' +
            'animation:bprSlideIn .4s ease;}' +
            '.dark #bpr-card{background:rgba(99,102,241,.12);' +
            'border:1px solid rgba(99,102,241,.25);}' +
            'body:not(.dark) #bpr-card{background:#eef2ff;' +
            'border:1px solid #c7d2fe;}' +
            '#bpr-card .bpr-icon{font-size:22px;margin-right:10px;flex-shrink:0;}' +
            '#bpr-card .bpr-text{font-size:13px;line-height:1.45;flex:1;}' +
            '.dark #bpr-card .bpr-text{color:#d1d5db;}' +
            'body:not(.dark) #bpr-card .bpr-text{color:#374151;}' +
            '#bpr-card .bpr-title{font-weight:700;font-size:13px;margin-bottom:4px;}' +
            '.dark #bpr-card .bpr-title{color:#e0e7ff;}' +
            'body:not(.dark) #bpr-card .bpr-title{color:#312e81;}' +
            '#bpr-card .bpr-sub{font-size:11px;opacity:.65;margin-top:4px;}' +
            '#bpr-btn{display:inline-flex;align-items:center;gap:6px;' +
            'margin-top:10px;padding:9px 18px;border-radius:9px;border:none;' +
            'cursor:pointer;font-size:13px;font-weight:600;transition:all .2s;' +
            'width:100%;justify-content:center;}' +
            '.dark #bpr-btn{background:#6366f1;color:#fff;}' +
            'body:not(.dark) #bpr-btn{background:#4f46e5;color:#fff;}' +
            '#bpr-btn:hover{transform:scale(1.02);filter:brightness(1.1);}' +
            '#bpr-dismiss{position:absolute;top:8px;right:10px;background:none;' +
            'border:none;cursor:pointer;font-size:14px;opacity:.4;padding:4px;' +
            'color:inherit;line-height:1;}' +
            '#bpr-dismiss:hover{opacity:.8;}' +
            '@keyframes bprSlideIn{from{opacity:0;transform:translateY(8px)}' +
            'to{opacity:1;transform:translateY(0)}}';
        document.head.appendChild(s);
    }

    function getStatusText() {
        var status = getPushStatus();
        if (status === 'denied') {
            return {
                title: 'Push-Benachrichtigungen blockiert',
                text: 'Du hast Push-Benachrichtigungen blockiert. Dadurch ' +
                      'verpasst du wichtige Updates, Kurs-Erinnerungen und ' +
                      'persoenliche Coaching-Tipps von mir.',
                sub: 'Gehe in deine Browser-Einstellungen und erlaube ' +
                     'Benachrichtigungen fuer diese Seite.',
                btn: 'So geht\u2019s \u2192',
                action: 'settings',
            };
        }
        return {
            title: 'Dein Coach moechte dich erinnern duerfen',
            text: 'Ich schicke dir keine Werbung — versprochen. Nur ' +
                  'persoenliche Erinnerungen: wenn ein Kurs auf dich wartet, ' +
                  'wenn du einen Streak brechen wuerdest, oder wenn es Neues ' +
                  'gibt, das zu dir passt.',
            sub: 'Max. 2 pro Tag. Jederzeit abschaltbar.',
            btn: '\uD83D\uDD14 Push aktivieren',
            action: 'activate',
        };
    }

    function showReminderCard() {
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs || document.getElementById('bpr-card')) return;

        injectCSS();
        sessionStorage.setItem(SESSION_KEY, '1');

        var info = getStatusText();
        var card = document.createElement('div');
        card.id = 'bpr-card';
        card.style.position = 'relative';
        card.innerHTML =
            '<button id="bpr-dismiss">\u2715</button>' +
            '<div style="display:flex;align-items:flex-start">' +
            '<div class="bpr-icon">\uD83D\uDD14</div>' +
            '<div class="bpr-text">' +
            '<div class="bpr-title">' + info.title + '</div>' +
            info.text +
            '<div class="bpr-sub">' + info.sub + '</div>' +
            '</div></div>' +
            '<button id="bpr-btn">' + info.btn + '</button>';

        msgs.appendChild(card);
        if (typeof BubbleAgent !== 'undefined' && BubbleAgent._scrollToBottom) {
            BubbleAgent._scrollToBottom(msgs);
        }

        card.querySelector('#bpr-dismiss').onclick = function () {
            card.style.transition = 'opacity .2s, transform .2s';
            card.style.opacity = '0';
            card.style.transform = 'translateY(8px)';
            setTimeout(function () { card.remove(); }, 220);
        };

        card.querySelector('#bpr-btn').onclick = function () {
            if (info.action === 'settings') {
                showSettingsHelp(card);
            } else {
                activatePush(card);
            }
        };
    }

    /* ── Push aktivieren (Soft-Ask -> Browser-Prompt) ──── */

    async function activatePush(card) {
        var btn = card.querySelector('#bpr-btn');
        btn.textContent = '\u23F3 Einen Moment...';
        btn.disabled = true;

        try {
            var permission = await Notification.requestPermission();
            if (permission === 'granted') {
                localStorage.setItem('gl_push_asked', 'yes');
                var reg = await navigator.serviceWorker.register('/sw.js',
                    { scope: '/' });
                var vapidRes = await fetch('/api/v1/push/vapid-key');
                var vapidData = await vapidRes.json();

                if (vapidData.publicKey) {
                    var padding = '='.repeat(
                        (4 - vapidData.publicKey.length % 4) % 4);
                    var b64 = (vapidData.publicKey + padding)
                        .replace(/-/g, '+').replace(/_/g, '/');
                    var raw = atob(b64);
                    var arr = new Uint8Array(raw.length);
                    for (var i = 0; i < raw.length; i++) {
                        arr[i] = raw.charCodeAt(i);
                    }
                    var sub = await reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: arr,
                    });
                    var json = sub.toJSON();
                    var hdr = { 'Content-Type': 'application/json' };
                    var tk = (typeof State !== 'undefined' && State.token)
                        || localStorage.getItem('gl_token');
                    if (tk) hdr['Authorization'] = 'Bearer ' + tk;

                    await fetch('/api/v1/push/subscribe', {
                        method: 'POST', headers: hdr,
                        body: JSON.stringify({
                            endpoint: json.endpoint, keys: json.keys }),
                    });
                }
                showSuccess(card);
            } else {
                btn.textContent = '\u274C Leider blockiert';
                setTimeout(function () { showSettingsHelp(card); }, 1500);
            }
        } catch (e) {
            console.warn('[PushReminder] Error:', e);
            btn.textContent = '\u274C Fehler aufgetreten';
            setTimeout(function () { card.remove(); }, 2000);
        }
    }

    function showSuccess(card) {
        card.innerHTML =
            '<div style="text-align:center;padding:8px 0">' +
            '<div style="font-size:32px;margin-bottom:6px">\u2705</div>' +
            '<div class="bpr-title" style="font-size:14px">' +
            'Push aktiviert!</div>' +
            '<div class="bpr-text" style="font-size:12px;margin-top:4px">' +
            'Ab jetzt halte ich dich auf dem Laufenden.</div>' +
            '</div>';
        setTimeout(function () {
            card.style.transition = 'opacity .5s';
            card.style.opacity = '0';
            setTimeout(function () { card.remove(); }, 500);
        }, 3000);
    }

    function showSettingsHelp(card) {
        var ua = navigator.userAgent;
        var isChrome = /chrome/i.test(ua) && !/edg/i.test(ua);
        var isFirefox = /firefox/i.test(ua);
        var isSafari = /safari/i.test(ua) && !/chrome/i.test(ua);

        var steps = '';
        if (isChrome) {
            steps = 'Klicke auf das Schloss-Symbol links neben der URL ' +
                '\u2192 Benachrichtigungen \u2192 Zulassen';
        } else if (isFirefox) {
            steps = 'Klicke auf das Schloss-Symbol \u2192 Berechtigungen ' +
                '\u2192 Benachrichtigungen \u2192 Erlauben';
        } else if (isSafari) {
            steps = 'Safari \u2192 Einstellungen \u2192 Websites \u2192 ' +
                'Mitteilungen \u2192 Diese Seite erlauben';
        } else {
            steps = 'Oeffne deine Browser-Einstellungen und erlaube ' +
                'Benachrichtigungen fuer diese Seite.';
        }

        card.querySelector('.bpr-text').innerHTML =
            '<div class="bpr-title">So aktivierst du Push:</div>' +
            '<div style="margin-top:6px">' + steps + '</div>' +
            '<div class="bpr-sub" style="margin-top:8px">' +
            'Danach lade die Seite neu — fertig!</div>';

        var btn = card.querySelector('#bpr-btn');
        if (btn) btn.remove();
    }

    /* ── Context-Injection fuer Backend (KI-Prompt) ──────── */

    var PUSH_HINT =
        '\n\nPUSH-HINWEIS: Der Nutzer hat Push-Benachrichtigungen NICHT ' +
        'aktiviert. Wenn es thematisch passt (Kurse, Erinnerungen, Empfeh' +
        'lungen, Webinare, Termine, Fortschritt), erwaehne beilaeufig in ' +
        '1 Satz, dass du ihn gerne an wichtige Dinge erinnern wuerdest, ' +
        'aber dafuer Push-Benachrichtigungen noetig sind. Betone: KEINE ' +
        'Werbung, nur persoenliche Coach-Erinnerungen (max 2/Tag). Sag ' +
        'so etwas wie: "Uebrigens, ich koennte dich daran erinnern — ' +
        'dafuer muessten Push-Benachrichtigungen aktiv sein. Keine Werbung,' +
        ' versprochen!" WICHTIG: Maximal 1x pro Gespraech erwaehnen, nie ' +
        'als Hauptthema, immer nur als kurzer Nebensatz am Ende.';

    function injectPushContext() {
        var status = getPushStatus();
        if (status === 'granted') return;

        var origPost = (typeof API !== 'undefined') ? API.post : null;
        if (!origPost) return;

        API.post = function (url, data) {
            if (url === '/bubble/message' && data && data.context) {
                data.context.push_status = status;

                /* KI-Prompt-Hint: nur 1x pro Session injizieren */
                var count = parseInt(
                    sessionStorage.getItem(MSG_COUNT_KEY) || '0', 10);
                var hintSent = sessionStorage.getItem(HINT_SENT_KEY);

                if (count >= MIN_MESSAGES && !hintSent) {
                    var existing = data.context.page_content || '';
                    data.context.page_content = existing + PUSH_HINT;
                    sessionStorage.setItem(HINT_SENT_KEY, '1');
                }
            }
            return origPost.apply(API, arguments);
        };
    }

    /* ── Observer: nach jeder KI-Antwort pruefen ─────── */

    function observeBubble() {
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;

        var observer = new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var added = mutations[i].addedNodes;
                for (var j = 0; j < added.length; j++) {
                    var node = added[j];
                    if (!node.classList) continue;

                    if (node.classList.contains('ba-msg-user')) {
                        incrementMsgCount();
                    }

                    if (node.classList.contains('ba-msg-ai')
                        && !node.classList.contains('ba-typing')) {
                        if (shouldRemind()) {
                            var text = node.textContent || '';
                            if (hasContextTrigger(text)) {
                                setTimeout(showReminderCard, 800);
                            }
                        }
                    }
                }
            }
        });

        observer.observe(msgs, { childList: true });
    }

    /* ── Init ────────────────────────────────────────────── */

    function init() {
        var status = getPushStatus();
        if (status === 'granted' || status === 'unsupported') return;

        injectPushContext();

        var attempts = 0;
        var poll = setInterval(function () {
            attempts++;
            if (attempts > 120) { clearInterval(poll); return; }
            var msgs = document.getElementById('ba-panel-msgs');
            if (msgs && !msgs.dataset.bprWatching) {
                msgs.dataset.bprWatching = '1';
                observeBubble();
                clearInterval(poll);
            }
        }, 1000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        setTimeout(init, 1500);
    }
})();
