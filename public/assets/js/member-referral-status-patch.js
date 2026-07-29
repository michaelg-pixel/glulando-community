/**
 * glulando SPA — Werbelink Status-Patch v1.4.1
 *
 * v1.4.1: Haertung — waehrend kurzer Phasen ohne State.user (Session-
 *       Restore) wird der Cache NICHT verworfen und kein Request
 *       gefeuert. Verhindert Reset-Loop + Request-Schleife im Poller.
 * v1.4: BUGFIX Fremd-Daten. `cached` war modulweit und wurde nie
 *       invalidiert. Bei einem User-Wechsel ohne harten Reload
 *       (SPA-Login, Impersonate, Session-Restore) blieb die Antwort des
 *       vorherigen Users im Speicher — ein frisch registriertes Mitglied
 *       sah dadurch fremde Zaehler (z.B. "2 Gutgeschrieben / 1 Abgelehnt"),
 *       obwohl sein eigener Link noch nie benutzt wurde.
 *       Jetzt: Cache ist an die aktuelle User-ID gebunden (cachedUid).
 *       Bei Abweichung wird sofort verworfen, neu geladen und alle bereits
 *       injizierten Boxen entfernt. Zusaetzlich verwirft der Response-
 *       Handler Antworten, die zwischenzeitlich zu einem alten User
 *       gehoeren (Race bei schnellem Wechsel).
 * v1.3: BUGFIX KPI-Widerspruch. Die Kachel "Einladungen" las ausschliesslich
 *       stats.total_referrals (= affiliates.total_sales). Dieser Zaehler wird
 *       erst bei status='granted' erhoeht. Jetzt: Maximum aus
 *       total_referrals und der tatsaechlich gelisteten Anzahl.
 * v1.2: KEIN Routen-Sprung mehr. "Details ansehen" oeffnet ein Modal
 *       ueber dem Feed statt Router.navigate('/referral').
 * v1.1: Robustheits-Fix — Injektor laeuft unabhaengig vom API-Call, 5x Retry.
 *
 * Datenquelle: GET /referral/my (bereits vorhanden, serverseitig auf den
 * eigenen affiliates-Datensatz gescoped). KEINE neue Backend-Route noetig.
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;

    var BOX_CLASS = 'gl-ref-status';
    var MODAL_ID = 'gl-ref-modal';
    var cached = null;
    var cachedUid = null;
    var tries = 0;
    var MAX_TRIES = 5;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /** v1.4: aktuelle User-ID aus dem SPA-State ('' = noch unbekannt). */
    function currentUid() {
        try {
            var u = (typeof State !== 'undefined' && State.user) ? State.user : null;
            if (!u) return '';
            return String(u.id || u.user_id || u.sub || '');
        } catch (e) { return ''; }
    }

    /** v1.4.1: true, wenn der Cache zum aktuellen User gehoert. */
    function cacheValid() {
        if (!cached) return false;
        var u = currentUid();
        return u === '' ? true : cachedUid === u;
    }

    function removeBoxes() {
        var old = document.querySelectorAll('.' + BOX_CLASS);
        for (var i = 0; i < old.length; i++) old[i].remove();
    }

    /** v1.4: Cache verwerfen und UI bereinigen (bei User-Wechsel). */
    function resetCache(uid) {
        cached = null;
        cachedUid = uid;
        tries = 0;
        removeBoxes();
        closeModal();
    }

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
            /* Modal */
            '.gl-ref-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:80;display:flex;',
            'align-items:center;justify-content:center;padding:16px}',
            '.gl-ref-modal-inner{background:#fff;border-radius:14px;max-width:440px;width:100%;',
            'max-height:82vh;display:flex;flex-direction:column;color:#1e293b}',
            '.gl-ref-modal-head{padding:14px 18px;border-bottom:1px solid #e2e8f0;display:flex;',
            'justify-content:space-between;align-items:center;flex-shrink:0}',
            '.gl-ref-modal-head h3{margin:0;font-size:16px;font-weight:700}',
            '.gl-ref-modal-x{background:none;border:none;font-size:22px;cursor:pointer;',
            'color:#64748b;line-height:1;padding:0 4px}',
            '.gl-ref-modal-body{padding:16px 18px 18px;overflow-y:auto}',
            '.gl-ref-kpi{display:flex;gap:8px;margin-bottom:14px}',
            '.gl-ref-kpi>div{flex:1;text-align:center;background:#f8fafc;border-radius:9px;padding:10px 4px}',
            '.gl-ref-kpi-n{font-size:19px;font-weight:800;line-height:1.1}',
            '.gl-ref-kpi-l{font-size:10px;color:#94a3b8;margin-top:3px}',
            '.gl-ref-steps{background:#f8fafc;border-radius:9px;padding:12px 14px;margin-bottom:14px}',
            '.gl-ref-step{display:flex;gap:9px;font-size:12px;line-height:1.5;color:#475569;',
            'margin-bottom:7px}',
            '.gl-ref-step:last-child{margin-bottom:0}',
            '.gl-ref-step-n{flex-shrink:0;width:18px;height:18px;border-radius:50%;background:#00a884;',
            'color:#fff;font-size:10px;font-weight:700;display:flex;align-items:center;',
            'justify-content:center;margin-top:1px}',
            '.gl-ref-list-h{font-size:12px;font-weight:700;color:#475569;margin:0 0 8px}',
            '.gl-ref-item{display:flex;align-items:center;gap:9px;padding:8px 0;',
            'border-bottom:1px solid #f1f5f9}',
            '.gl-ref-item:last-child{border-bottom:none}',
            '.gl-ref-item-m{flex:1;min-width:0}',
            '.gl-ref-item-n{font-size:12px;font-weight:600;color:#1e293b;white-space:nowrap;',
            'overflow:hidden;text-overflow:ellipsis}',
            '.gl-ref-item-d{font-size:10px;color:#94a3b8;margin-top:1px}',
            '.gl-ref-badge{font-size:10px;font-weight:700;padding:3px 8px;border-radius:6px;flex-shrink:0}',
            '.gl-ref-b-ok{background:#dcfce7;color:#15803d}',
            '.gl-ref-b-wait{background:#fef3c7;color:#b45309}',
            '.gl-ref-b-no{background:#f1f5f9;color:#64748b}',
            '.gl-ref-note{font-size:11px;color:#64748b;line-height:1.5;margin-top:12px;',
            'padding:10px 12px;background:#f8fafc;border-radius:8px;display:flex;gap:7px;',
            'align-items:flex-start}',
            '@media(max-width:520px){.gl-ref-modal{padding:0;align-items:flex-end}',
            '.gl-ref-modal-inner{border-radius:16px 16px 0 0;max-height:88vh}}',
        ].join('');
        document.head.appendChild(s);
    }

    function loadData() {
        var uid = currentUid();

        // v1.4.1: State noch nicht bereit -> nichts verwerfen, nichts laden.
        if (uid === '') return;

        // v1.4: User gewechselt -> alten Cache sofort verwerfen.
        if (cachedUid !== uid) resetCache(uid);

        if (cached || tries >= MAX_TRIES) return;
        tries++;

        var reqUid = uid;
        Promise.resolve(API.get('/referral/my'))
            .then(function (d) {
                // v1.4: Antwort verwerfen, wenn inzwischen ein anderer User aktiv ist.
                var now = currentUid();
                if (now !== '' && now !== reqUid) return;
                if (d && typeof d === 'object') {
                    cached = d;
                    cachedUid = reqUid;
                    removeBoxes();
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
        // v1.4: Daten nur verwenden, wenn sie zum aktuellen User gehoeren.
        if (!cacheValid()) {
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

    // ─── Modal ───────────────────────────────────────────────

    function fmtDate(s) {
        if (!s) return '';
        var d = new Date(String(s).replace(' ', 'T'));
        if (isNaN(d.getTime())) return '';
        var p = function (n) { return n < 10 ? '0' + n : n; };
        return p(d.getDate()) + '.' + p(d.getMonth() + 1) + '.' + d.getFullYear();
    }

    function badgeFor(status) {
        if (status === 'granted')  return '<span class="gl-ref-badge gl-ref-b-ok">Gutgeschrieben</span>';
        if (status === 'blocked')  return '<span class="gl-ref-badge gl-ref-b-no">Abgelehnt</span>';
        return '<span class="gl-ref-badge gl-ref-b-wait">In Pr\u00fcfung</span>';
    }

    function modalBody() {
        // v1.4: gleiche User-Bindung wie im Widget.
        if (!cacheValid()) {
            return '<div class="gl-ref-note"><span>\u{1F4A1}</span><span>Deine Daten werden ' +
                'geladen \u2014 versuch es gleich noch einmal.</span></div>';
        }

        var st = cached.stats || {};
        var c = countByStatus(cached.recent_rewards);
        var pts = parseInt(cached.xp_per_referral || 0, 10);

        var listed = c.granted + c.pending + c.blocked;
        var invites = Math.max(parseInt(st.total_referrals || 0, 10), listed);

        var kpi = '<div class="gl-ref-kpi">' +
            '<div><div class="gl-ref-kpi-n">' + (parseInt(st.total_clicks || 0, 10)) +
                '</div><div class="gl-ref-kpi-l">Klicks</div></div>' +
            '<div><div class="gl-ref-kpi-n">' + invites +
                '</div><div class="gl-ref-kpi-l">Einladungen</div></div>' +
            '<div><div class="gl-ref-kpi-n" style="color:#00a884">' +
                (parseInt(st.credits_earned || 0, 10)) +
                '</div><div class="gl-ref-kpi-l">Punkte</div></div>' +
            '</div>';

        var steps = '<div class="gl-ref-steps">' +
            '<div class="gl-ref-step"><span class="gl-ref-step-n">1</span>' +
                '<span>Link teilen \u2014 per WhatsApp, Social Media oder E-Mail.</span></div>' +
            '<div class="gl-ref-step"><span class="gl-ref-step-n">2</span>' +
                '<span>Dein Kontakt registriert sich und wird aktives Mitglied.</span></div>' +
            '<div class="gl-ref-step"><span class="gl-ref-step-n">3</span>' +
                '<span>Du bekommst ' + (pts > 0 ? '<b>' + pts + ' Punkte</b>' : 'deine Punkte') +
                ' \u2014 einl\u00f6sbar im Rewards-Shop.</span></div>' +
            '</div>';

        var list = '';
        var rw = cached.recent_rewards || [];
        if (rw.length) {
            list = '<div class="gl-ref-list-h">Deine Einladungen</div>';
            for (var i = 0; i < rw.length; i++) {
                var r = rw[i];
                var granted = parseInt(r.credits_granted || 0, 10);
                var sub = fmtDate(r.created_at);
                if (r.status === 'granted' && granted > 0) sub += (sub ? ' \u00b7 ' : '') + '+' + granted + ' Punkte';
                list += '<div class="gl-ref-item">' +
                    '<div class="gl-ref-item-m">' +
                        '<div class="gl-ref-item-n">' + esc(r.referred_name || 'Neues Mitglied') + '</div>' +
                        (sub ? '<div class="gl-ref-item-d">' + esc(sub) + '</div>' : '') +
                    '</div>' + badgeFor(r.status) +
                '</div>';
            }
        }

        var note = '';
        if (c.pending > 0) {
            note = '<div class="gl-ref-note"><span>\u23F3</span><span>Zum Schutz vor Missbrauch ' +
                'pr\u00fcfen wir jede Einladung. Punkte werden gutgeschrieben, sobald dein ' +
                'eingeladenes Mitglied aktiv ist \u2014 das kann bis zu 48 Stunden dauern.</span></div>';
        } else if (c.blocked > 0) {
            note = '<div class="gl-ref-note"><span>\u2139\uFE0F</span><span>Einladungen ohne ' +
                'erkennbare Aktivit\u00e4t des neuen Mitglieds werden nicht gewertet.</span></div>';
        }

        return kpi + steps + list + note;
    }

    function openModal() {
        if (document.getElementById(MODAL_ID)) return;
        var wrap = document.createElement('div');
        wrap.className = 'gl-ref-modal';
        wrap.id = MODAL_ID;
        wrap.innerHTML =
            '<div class="gl-ref-modal-inner">' +
                '<div class="gl-ref-modal-head">' +
                    '<h3>\u{1F381} Deine Empfehlungen</h3>' +
                    '<button class="gl-ref-modal-x" id="gl-ref-x">&times;</button>' +
                '</div>' +
                '<div class="gl-ref-modal-body">' + modalBody() + '</div>' +
            '</div>';
        document.body.appendChild(wrap);
        wrap.addEventListener('click', function (e) { if (e.target === wrap) closeModal(); });
        var x = document.getElementById('gl-ref-x');
        if (x) x.onclick = closeModal;
    }

    function closeModal() {
        var m = document.getElementById(MODAL_ID);
        if (m) m.remove();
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
                openModal();
                return;
            }
            t = t.parentNode;
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeModal();
    });

    var boot = setInterval(function () {
        if (typeof State !== 'undefined' && State.user) {
            clearInterval(boot);
            injectCSS();
            loadData();
            setInterval(function () {
                // v1.4: User-Wechsel erkennen -> Cache verwerfen + neu laden.
                if (!cacheValid()) loadData();
                injectBoxes();
            }, 800);
        }
    }, 500);
})();
