/**
 * glulando SPA — Werbelink Status-Patch v1.1
 *
 * v1.1: Robustheits-Fix. v1.0 zeigte nichts an, weil:
 *       - der Injektor erst NACH erfolgreichem /referral/my startete
 *         (schlug der eine Call fehl, blieb cached=null -> Dauer-Abbruch)
 *       - kein Retry existierte
 *       Jetzt: Injektor startet sofort, rendert einen neutralen Zustand
 *       solange keine Daten da sind, und laedt bis zu 5x nach.
 *
 * Zeigt im "Mein Werbelink"-Widget (my_referral) den Status der eigenen
 * Einladungen an. Bisher sah der Member nur den Link — ob eine Einladung
 * ankam, geprueft wird oder abgelehnt wurde, war unsichtbar.
 *
 * Datenquelle: GET /referral/my (existiert bereits).
 * Erwartet: { stats: {...}, recent_rewards: [{status, ...}] }
 * KEINE neue Backend-Route noetig.
 *
 * Mechanik analog member-referral-ds24-patch.js:
 *   - DOM-Poller (Widget wird staendig per innerHTML neu gerendert)
 *   - Event-Delegation auf document (ueberlebt Re-Renders)
 *   - Karten-Erkennung ueber .cw-cta mit Text "Link kopieren"
 *     (siehe renderMyReferral() in community-widgets-sidebar.js)
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;

    var BOX_CLASS = 'gl-ref-status';
    var cached = null;
    var tries = 0;
    var MAX_TRIES = 5;

    function injectCSS() {
        if (document.getElementById('gl-ref-status-css')) return;
        var s = document.createElement('style');
        s.id = 'gl-ref-status-css';
        s.textContent = [
            '.gl-ref-status{margin-top:8px;padding-top:8px;border-top:1px solid #f1f5f9}',
            '.gl-ref-status-row{display:flex;gap:6px;margin-bottom:6px}',
            '.gl-ref-stat{flex:1;text-align:center;background:#f8fafc;border-radius:7px;padding:6px 3px}',
            '.gl-ref-stat-n{font-size:14px;font-weight:800;line-height:1.1}',
            '.gl-ref-stat-l{font-size:9px;color:#94a3b8;margin-top:2px;line-height:1.2}',
            '.gl-ref-hint{font-size:10px;color:#64748b;line-height:1.45;display:flex;gap:5px;',
            'align-items:flex-start;margin-top:2px}',
            '.gl-ref-hint b{color:#475569;font-weight:700}',
            '.gl-ref-more{display:block;width:100%;margin-top:6px;padding:6px;border-radius:7px;',
            'border:1px solid #e2e8f0;background:#fff;color:#0f172a;font-size:10px;font-weight:600;',
            'cursor:pointer;transition:all .15s;text-align:center}',
            '.gl-ref-more:hover{border-color:#00a884;color:#00a884;background:#f0fdf6}',
        ].join('');
        document.head.appendChild(s);
    }

    function loadData() {
        if (cached || tries >= MAX_TRIES) return;
        tries++;
        Promise.resolve(API.get('/referral/my'))
            .then(function (d) {
                if (d && typeof d === 'object') {
                    cached = d;
                    // Bereits gerenderte Boxen einmalig ersetzen.
                    var old = document.querySelectorAll('.' + BOX_CLASS);
                    for (var i = 0; i < old.length; i++) old[i].remove();
                }
            })
            .catch(function () { /* Retry uebernimmt der Poller */ });
    }

    function countByStatus(rewards) {
        var out = { granted: 0, pending: 0, blocked: 0 };
        if (!rewards || !rewards.length) return out;
        for (var i = 0; i < rewards.length; i++) {
            var st = rewards[i].status;
            if (st === 'granted') out.granted++;
            else if (st === 'blocked') out.blocked++;
            else out.pending++;
        }
        return out;
    }

    function hintBox(icon, text) {
        return '<div class="' + BOX_CLASS + '">' +
            '<div class="gl-ref-hint"><span>' + icon + '</span><span>' + text + '</span></div>' +
            '<button type="button" class="gl-ref-more">Details ansehen</button>' +
            '</div>';
    }

    function buildHTML() {
        // Noch keine Daten geladen -> neutraler Zustand mit Link zur Seite.
        if (!cached) {
            return hintBox('\u{1F4A1}',
                'Teile deinen Link \u2014 Punkte gibt es, sobald dein ' +
                'eingeladenes Mitglied aktiv wird.');
        }

        var c = countByStatus(cached.recent_rewards);
        var total = c.granted + c.pending + c.blocked;

        if (total === 0) {
            return hintBox('\u{1F4A1}',
                'Teile deinen Link \u2014 Punkte gibt es, sobald dein ' +
                'eingeladenes Mitglied aktiv wird.');
        }

        var tiles =
            '<div class="gl-ref-stat"><div class="gl-ref-stat-n" style="color:#00a884">' +
                c.granted + '</div><div class="gl-ref-stat-l">Gutgeschrieben</div></div>' +
            '<div class="gl-ref-stat"><div class="gl-ref-stat-n" style="color:#f59e0b">' +
                c.pending + '</div><div class="gl-ref-stat-l">In Pr\u00fcfung</div></div>' +
            (c.blocked > 0
                ? '<div class="gl-ref-stat"><div class="gl-ref-stat-n" style="color:#94a3b8">' +
                  c.blocked + '</div><div class="gl-ref-stat-l">Abgelehnt</div></div>'
                : '');

        var hint = '';
        if (c.pending > 0) {
            hint = '<div class="gl-ref-hint"><span>\u23F3</span><span>Wir pr\u00fcfen jede ' +
                'Einladung. Punkte kommen, sobald dein Mitglied aktiv ist \u2014 ' +
                '<b>bis zu 48 Std.</b></span></div>';
        } else if (c.blocked > 0 && c.granted === 0) {
            hint = '<div class="gl-ref-hint"><span>\u2139\uFE0F</span><span>Einladungen ohne ' +
                'erkennbare Aktivit\u00e4t werden nicht gewertet.</span></div>';
        }

        return '<div class="' + BOX_CLASS + '">' +
            '<div class="gl-ref-status-row">' + tiles + '</div>' +
            hint +
            '<button type="button" class="gl-ref-more">Details ansehen</button>' +
            '</div>';
    }

    function injectBoxes() {
        var cards = document.querySelectorAll('.cw-card');
        for (var i = 0; i < cards.length; i++) {
            var card = cards[i];
            if (card.querySelector('.' + BOX_CLASS)) continue;

            // Die my_referral-Karte erkennt man am "Link kopieren"-Button.
            var ctas = card.querySelectorAll('.cw-cta');
            var cta = null;
            for (var j = 0; j < ctas.length; j++) {
                if ((ctas[j].textContent || '').indexOf('Link kopieren') !== -1) {
                    cta = ctas[j];
                    break;
                }
            }
            if (!cta) continue;

            var box = document.createElement('div');
            box.innerHTML = buildHTML();
            var node = box.firstChild;
            if (!node) continue;

            // Nach dem DS24-Provision-Button einfuegen, falls vorhanden.
            var anchor = card.querySelector('.ds24-prov-btn') || cta;
            if (anchor.nextSibling) anchor.parentNode.insertBefore(node, anchor.nextSibling);
            else anchor.parentNode.appendChild(node);
        }
    }

    // Event-Delegation: ueberlebt jedes Widget-Re-Render.
    document.addEventListener('click', function (e) {
        var t = e.target;
        while (t && t !== document.body) {
            if (t.classList && t.classList.contains('gl-ref-more')) {
                e.preventDefault();
                if (typeof Router !== 'undefined' && Router.navigate) Router.navigate('/referral');
                else window.location.href = '/referral';
                return;
            }
            t = t.parentNode;
        }
    });

    var boot = setInterval(function () {
        if (typeof State !== 'undefined' && State.user) {
            clearInterval(boot);
            injectCSS();
            loadData();
            // Injektor laeuft unabhaengig vom API-Call.
            setInterval(function () {
                if (!cached) loadData();
                injectBoxes();
            }, 800);
        }
    }, 500);
})();
