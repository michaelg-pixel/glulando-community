/**
 * bubble-page-context.js v2.6
 * v2.6: Umlaute korrigiert
 * v2.5: directSend holt echte DB-Daten via /admin/intelligence
 *       KI bekommt Snapshot als Kontext — keine leeren Analysen mehr
 * v2.4: AUTO-OPEN + Chips
 */
(function () {
    if (typeof BubbleAgent === 'undefined') return;

    var PAGE_CONTEXTS = {
        '/admin/members': {
            icon: '&#128101;',
            autoMsg: 'Analysiere meine Member-Daten: Aktivit\u00e4tsrate, inaktive Nutzer, Churn-Risiken. Gib konkrete Zahlen und Handlungsempfehlungen.',
            chips: [
                { label: '\uD83D\uDD34 Churn-Risiken',   msg: 'Welche Nutzer sind churn-gef\u00e4hrdet? Nenne konkrete Namen und Inaktivit\u00e4tsdauer.' },
                { label: '\uD83D\uDCF2 Push an Inaktive', msg: 'Erstelle eine KI-Push-Nachricht f\u00fcr inaktive Nutzer.' },
                { label: '\uD83C\uDFC6 Aktivste Nutzer',  msg: 'Wer sind meine aktivsten Nutzer der letzten 7 Tage?' },
            ],
        },
        '/admin/analytics': {
            icon: '&#128200;',
            autoMsg: 'Analysiere meine Plattform-Daten: Neuzug\u00e4nge, Aktivit\u00e4t, Credits, Kurse, Funnels. Gib konkrete Zahlen, Trends und 3 Handlungsempfehlungen.',
            chips: [
                { label: '\uD83D\uDCC8 Wachstum',    msg: 'Wie ist mein Member-Wachstum? Zeig Trends und Vergleich zur Vorwoche.' },
                { label: '\uD83D\uDD25 Top-Content',  msg: 'Welcher Content performt am besten? Kurse, Posts, Webinare.' },
                { label: '\uD83D\uDCC9 Schwachstellen', msg: 'Was l\u00e4uft schlecht? Wo verliere ich Nutzer?' },
            ],
        },
        '/admin/funnels': {
            icon: '&#127914;',
            autoMsg: 'Analysiere meine Funnels: Welcher performt am besten, wo gehen Leads verloren? Konkrete Zahlen und Optimierungstipps.',
            chips: [
                { label: '\u26A0\uFE0F Schwache Steps', msg: 'Wo gehen Leads verloren? Zeig die Drop-off-Punkte.' },
                { label: '\uD83E\uDD16 Optimieren',     msg: 'Wie kann ich meinen besten Funnel verbessern?' },
            ],
        },
        '/admin/courses': {
            icon: '&#127979;',
            autoMsg: 'Analysiere meine Kurse: Teilnehmerzahlen, Fortschrittsrate, Abbr\u00fcche. Welcher Kurs l\u00e4uft am besten?',
            chips: [
                { label: '\uD83D\uDE34 Abbrecher',  msg: 'Wer hat aufgeh\u00f6rt Kurse zu belegen?' },
                { label: '\u2B50 Top-Kurse',         msg: 'Welche Kurse werden am h\u00e4ufigsten abgeschlossen?' },
            ],
        },
        '/admin/community': {
            icon: '&#127963;',
            autoMsg: 'Analysiere meine Community: Posts, Kommentare, stille Nutzer, trending Themen. Gib konkrete Zahlen.',
            chips: [
                { label: '\uD83D\uDE36 Stille Nutzer',   msg: 'Wer hat noch nie gepostet?' },
                { label: '\u270D\uFE0F Beitrag schreiben', msg: 'Hilf mir einen motivierenden Beitrag zu schreiben.' },
            ],
        },
    };

    /* ── CSS ─────────────────────────────────────────────────── */
    if (!document.getElementById('bpc-css')) {
        var s = document.createElement('style'); s.id = 'bpc-css';
        s.textContent =
            '#bpc-card{border-radius:12px;padding:12px 14px;margin-bottom:10px;}' +
            '.dark #bpc-card{background:rgba(99,102,241,.1);border:1px solid rgba(99,102,241,.2);}' +
            'body:not(.dark) #bpc-card{background:#eff6ff;border:1px solid #bfdbfe;}' +
            '#bpc-head{font-size:12px;font-weight:600;margin-bottom:6px;color:var(--text-muted,#94a3b8);text-transform:uppercase;letter-spacing:.5px;}' +
            '#bpc-chips{display:flex;flex-direction:column;gap:5px;}' +
            '.bpc-chip{padding:8px 12px;border-radius:9px;font-size:12px;font-weight:500;cursor:pointer;border:none;text-align:left;transition:all .15s;touch-action:manipulation;width:100%;}' +
            '.dark .bpc-chip{background:rgba(255,255,255,.07);color:#d1d5db;border:1px solid rgba(255,255,255,.1);}' +
            'body:not(.dark) .bpc-chip{background:#fff;color:#374151;border:1px solid #e2e8f0;}' +
            '.bpc-chip:hover,.bpc-chip:active{border-color:#6366f1;color:#6366f1;}' +
            '#bpc-dismiss{float:right;background:none;border:none;cursor:pointer;font-size:15px;color:var(--text-muted,#94a3b8);padding:0;line-height:1;}' +
            '@keyframes bpcPulse{0%,100%{box-shadow:0 0 0 0 rgba(99,102,241,.55)}50%{box-shadow:0 0 0 7px rgba(99,102,241,0)}}';
        document.head.appendChild(s);
    }

    function getCtx() {
        var p = location.pathname;
        if (PAGE_CONTEXTS[p]) return PAGE_CONTEXTS[p];
        for (var k in PAGE_CONTEXTS) { if (p.startsWith(k)) return PAGE_CONTEXTS[k]; }
        return null;
    }
    function isAdminPage() {
        var p = location.pathname;
        return p.startsWith('/admin/') && p !== '/admin/home' && p !== '/admin';
    }

    /* ── v2.5: Echte Daten holen via Intelligence-Endpoint ───── */
    var _snapshotCache = null;
    var _snapshotTime = 0;

    async function getSnapshot() {
        /* Cache 2 Minuten */
        if (_snapshotCache && (Date.now() - _snapshotTime) < 120000) return _snapshotCache;
        try {
            var res = await API.get('/admin/intelligence');
            if (res && res.snapshot) {
                _snapshotCache = res.snapshot;
                _snapshotTime = Date.now();
                return res.snapshot;
            }
        } catch (e) { /* Fallback: Dashboard-Daten */ }
        try {
            var dash = await API.get('/admin/dashboard');
            if (dash) {
                _snapshotCache = {
                    members_total: dash.member_count || 0,
                    credits_balance: dash.credits_balance || 0,
                    courses: dash.courses || 0,
                    open_tickets: dash.open_tickets || 0,
                };
                _snapshotTime = Date.now();
                return _snapshotCache;
            }
        } catch (e) {}
        return null;
    }

    function snapshotToText(snap) {
        if (!snap) return '';
        var lines = ['=== LIVE PLATTFORM-DATEN ==='];
        if (snap.members_total !== undefined) lines.push('Members: ' + snap.members_total + ' gesamt | ' + (snap.members_new_7d || 0) + ' neu (7d) | ' + (snap.members_active_7d || 0) + ' aktiv (7d) | ' + (snap.members_inactive_14d || 0) + ' inaktiv (14d+)');
        if (snap.courses !== undefined) lines.push('Content: ' + snap.courses + ' Kurse | ' + (snap.webinars || 0) + ' Webinare | ' + (snap.funnels || 0) + ' Funnels');
        if (snap.posts_7d !== undefined) lines.push('Aktivit\u00e4t (7d): ' + snap.posts_7d + ' Posts | ' + (snap.chats_7d || 0) + ' KI-Chats | ' + (snap.leads_7d || 0) + ' Funnel-Leads');
        if (snap.credits_balance !== undefined) lines.push('Credits: ' + snap.credits_balance + ' Guthaben | ' + (snap.credits_used_7d || 0) + ' verbraucht (7d)');
        if (snap.open_tickets) lines.push('Offene Tickets: ' + snap.open_tickets);
        if (snap.top_courses && snap.top_courses.length) lines.push('Top-Kurse: ' + snap.top_courses.join(', '));
        if (snap.anomalies && snap.anomalies.length) lines.push('PRIORIT\u00c4TEN: ' + snap.anomalies.join(' | '));
        return lines.join('\n');
    }

    /* ── directSend v2.5 — mit echtem Daten-Kontext ──────────── */
    async function directSend(text) {
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;
        msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
        msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="bpc-typing"><span></span><span></span><span></span></div>';
        if (BubbleAgent._scrollToBottom) BubbleAgent._scrollToBottom(msgs);
        if (BubbleAgent.setState) BubbleAgent.setState('thinking');

        /* v2.5: Echte Daten als page_content mitgeben */
        var snapshot = await getSnapshot();
        var dataText = snapshotToText(snapshot);

        try {
            var ctx = {
                type: 'admin_dashboard',
                page: location.pathname,
                page_title: document.title || '',
                page_content: dataText,
            };
            var res = await API.post('/bubble/message', { message: text, context: ctx });
            document.getElementById('bpc-typing')?.remove();
            if (res && res.message) {
                if (BubbleAgent.setState) BubbleAgent.setState('speaking');
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                if (typeof window.parseAndRenderActions === 'function') html = window.parseAndRenderActions(html);
                msgs.innerHTML += '<div class="ba-msg ba-msg-ai">' + html + '</div>';
                if (BubbleAgent._scrollToBottom) BubbleAgent._scrollToBottom(msgs);
                setTimeout(function () { if (BubbleAgent.setState) BubbleAgent.setState('idle'); }, 2000);
            } else {
                if (BubbleAgent.setState) BubbleAgent.setState('idle');
            }
        } catch (e) {
            document.getElementById('bpc-typing')?.remove();
            if (BubbleAgent.setState) BubbleAgent.setState('idle');
        }
    }

    /* ── Chips ────────────────────────────────────────────────── */
    function injectChips(ctx) {
        if (!ctx || document.getElementById('bpc-card')) return;
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;
        if (msgs.querySelectorAll('.ba-msg:not(.ba-typing)').length > 0) return;
        var card = document.createElement('div'); card.id = 'bpc-card';
        card.innerHTML = '<button id="bpc-dismiss">&#10005;</button>' +
            '<div id="bpc-head">' + ctx.icon + ' Schnellzugriff</div>' +
            '<div id="bpc-chips">' + ctx.chips.map(function(c) {
                return '<button class="bpc-chip" data-msg="' + H.esc(c.msg) + '">' + c.label + '</button>';
            }).join('') + '</div>';
        msgs.appendChild(card);
        card.querySelector('#bpc-dismiss').onclick = function() { card.remove(); };
        card.querySelectorAll('.bpc-chip').forEach(function(btn) {
            btn.onclick = function() { card.remove(); directSend(btn.dataset.msg); };
        });
    }

    /* ── Auto-Open ───────────────────────────────────────────── */
    function tryAutoOpen(ctx, path) {
        if (!ctx || !isAdminPage()) return;
        var sessionKey = 'bpc_done_' + path;
        if (sessionStorage.getItem(sessionKey)) return;
        sessionStorage.setItem(sessionKey, '1');

        var attempts = 0;
        var poll = setInterval(function () {
            attempts++;
            if (attempts > 40) { clearInterval(poll); return; }
            var circle = document.getElementById('ba-feat-circle');
            if (!circle) return;
            clearInterval(poll);

            if (BubbleAgent.panelOpen) {
                setTimeout(function () { injectChips(ctx); directSend(ctx.autoMsg); }, 200);
                return;
            }
            if (BubbleAgent.togglePanel) BubbleAgent.togglePanel();
            var innerAttempts = 0;
            var innerPoll = setInterval(function () {
                innerAttempts++;
                if (innerAttempts > 20) { clearInterval(innerPoll); return; }
                var msgs = document.getElementById('ba-panel-msgs');
                if (!msgs) return;
                clearInterval(innerPoll);
                injectChips(ctx);
                directSend(ctx.autoMsg);
            }, 100);
        }, 250);
    }

    /* ── Route-Watch ─────────────────────────────────────────── */
    var _lastPath = '';
    setInterval(function () {
        var cur = location.pathname;
        if (cur === _lastPath) return;
        _lastPath = cur;
        document.getElementById('bpc-card')?.remove();
        _snapshotCache = null; /* Cache invalidieren bei Seitenwechsel */
        if (!isAdminPage()) { setBadge(false); return; }
        var ctx = getCtx();
        setBadge(!!ctx);
        if (ctx) setTimeout(function () { tryAutoOpen(ctx, cur); }, 1800);
    }, 400);

    function setBadge(on) {
        setTimeout(function () {
            var circle = document.getElementById('ba-feat-circle');
            if (!circle) return;
            circle.querySelector('.bpc-badge')?.remove();
            if (!on) return;
            var b = document.createElement('div'); b.className = 'bpc-badge';
            b.style.cssText = 'position:absolute;top:-2px;right:-2px;width:11px;height:11px;border-radius:50%;background:#6366f1;border:2px solid #0f1117;animation:bpcPulse 2s ease-in-out infinite;pointer-events:none;z-index:20;';
            circle.style.position = 'relative';
            circle.appendChild(b);
        }, 800);
    }
})();
