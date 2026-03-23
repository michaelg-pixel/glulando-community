/**
 * bubble-page-context.js v2.4
 * v2.4: AUTO-OPEN zurück — aber korrekt:
 *       Warten bis #ba-feat-circle im DOM, dann erst öffnen
 *       Nur wenn panelOpen===false, nur 1x pro Session pro Seite
 * v2.3: Auto-Open deaktiviert (war zu früh)
 */
(function () {
    if (typeof BubbleAgent === 'undefined') return;

    var PAGE_CONTEXTS = {
        '/admin/members': {
            icon: '&#128101;',
            autoMsg: 'Gib mir eine schnelle Übersicht meiner Plattform: Aktivitätsrate, inaktive Nutzer, Churn-Risiken.',
            chips: [
                { label: '🔴 Churn-Risiken',       msg: 'Welche Nutzer sind churn-gefährdet?' },
                { label: '📲 Push an Inaktive',     msg: 'Erstelle eine KI-Push-Nachricht für inaktive Nutzer.' },
                { label: '🏆 Aktivste Nutzer',      msg: 'Wer sind meine aktivsten Nutzer der letzten 7 Tage?' },
            ],
        },
        '/admin/analytics': {
            icon: '&#128200;',
            autoMsg: 'Gib mir die wichtigsten Zahlen heute: Neuzugänge, Aktivität, Umsatz.',
            chips: [
                { label: '📈 Wachstum heute',       msg: 'Wie ist das Wachstum heute?' },
                { label: '🔥 Top-Content',          msg: 'Welcher Content performt am besten?' },
                { label: '📉 Schwachstellen',       msg: 'Was läuft schlecht?' },
            ],
        },
        '/admin/funnels': {
            icon: '&#127914;',
            autoMsg: 'Kurze Funnel-Übersicht: Welcher performt am besten, wo gehen Leads verloren?',
            chips: [
                { label: '⚠️ Schwache Steps',       msg: 'Wo gehen Leads verloren?' },
                { label: '🤖 Funnel optimieren',    msg: 'Wie kann ich meinen besten Funnel verbessern?' },
            ],
        },
        '/admin/courses': {
            icon: '&#127979;',
            autoMsg: 'Kurze Kurs-Übersicht: Fortschrittsrate, wer hat aufgehört, welcher Kurs läuft am besten?',
            chips: [
                { label: '😴 Aufgehört',            msg: 'Wer hat aufgehört Kurse zu belegen?' },
                { label: '⭐ Top-Kurse',            msg: 'Welche Kurse werden am häufigsten abgeschlossen?' },
            ],
        },
        '/admin/community': {
            icon: '&#127963;',
            autoMsg: 'Kurze Community-Übersicht: Aktivität, trending Beiträge, stille Nutzer.',
            chips: [
                { label: '😶 Stille Nutzer',        msg: 'Wer hat noch nie gepostet?' },
                { label: '✍️ Beitrag verfassen',    msg: 'Hilf mir einen motivierenden Beitrag zu schreiben.' },
            ],
        },
    };

    /* ── CSS ─────────────────────────────────────────────────── */
    var s = document.createElement('style');
    s.id = 'bpc-css';
    s.textContent =
        '#bpc-card{border-radius:12px;padding:12px 14px;margin-bottom:10px;}' +
        '.dark #bpc-card{background:rgba(99,102,241,.1);border:1px solid rgba(99,102,241,.2);}' +
        'body:not(.dark) #bpc-card{background:#eff6ff;border:1px solid #bfdbfe;}' +
        '#bpc-head{font-size:12px;font-weight:600;margin-bottom:6px;color:var(--text-muted,#94a3b8);text-transform:uppercase;letter-spacing:.5px;}' +
        '#bpc-chips{display:flex;flex-direction:column;gap:5px;}' +
        '.bpc-chip{padding:8px 12px;border-radius:9px;font-size:12px;font-weight:500;cursor:pointer;' +
        'border:none;text-align:left;transition:all .15s;touch-action:manipulation;width:100%;}' +
        '.dark .bpc-chip{background:rgba(255,255,255,.07);color:#d1d5db;border:1px solid rgba(255,255,255,.1);}' +
        'body:not(.dark) .bpc-chip{background:#fff;color:#374151;border:1px solid #e2e8f0;}' +
        '.bpc-chip:hover,.bpc-chip:active{border-color:#6366f1;color:#6366f1;}' +
        '#bpc-dismiss{float:right;background:none;border:none;cursor:pointer;font-size:15px;' +
        'color:var(--text-muted,#94a3b8);padding:0;line-height:1;}' +
        '@keyframes bpcPulse{0%,100%{box-shadow:0 0 0 0 rgba(99,102,241,.55)}50%{box-shadow:0 0 0 7px rgba(99,102,241,0)}}';
    document.head.appendChild(s);

    /* ── Helpers ─────────────────────────────────────────────── */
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
    function _esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    /* ── directSend — bypasses IntentRouter ──────────────────── */
    async function directSend(text) {
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;
        msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
        msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="bpc-typing"><span></span><span></span><span></span></div>';
        BubbleAgent._scrollToBottom(msgs);
        BubbleAgent.setState('thinking');
        try {
            var ctx = {
                type: BubbleAgent._getPageType ? BubbleAgent._getPageType() : 'admin_dashboard',
                page: location.pathname, page_title: document.title || '', page_content: '',
            };
            var res = await API.post('/bubble/message', { message: text, context: ctx });
            document.getElementById('bpc-typing')?.remove();
            if (res?.message) {
                BubbleAgent.setState('speaking');
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                if (typeof window.parseAndRenderActions === 'function') html = window.parseAndRenderActions(html);
                msgs.innerHTML += '<div class="ba-msg ba-msg-ai">' + html + '</div>';
                BubbleAgent._scrollToBottom(msgs);
                setTimeout(function () { BubbleAgent.setState('idle'); }, 2000);
            } else { BubbleAgent.setState('idle'); }
        } catch (e) { document.getElementById('bpc-typing')?.remove(); BubbleAgent.setState('idle'); }
    }

    /* ── Chips injizieren ────────────────────────────────────── */
    function injectChips(ctx) {
        if (!ctx || document.getElementById('bpc-card')) return;
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;
        if (msgs.querySelectorAll('.ba-msg:not(.ba-typing)').length > 0) return;

        var card = document.createElement('div');
        card.id = 'bpc-card';
        card.innerHTML =
            '<button id="bpc-dismiss">&#10005;</button>' +
            '<div id="bpc-head">' + ctx.icon + ' Schnellzugriff</div>' +
            '<div id="bpc-chips">' +
            ctx.chips.map(function(c) {
                return '<button class="bpc-chip" data-msg="' + _esc(c.msg) + '">' + c.label + '</button>';
            }).join('') + '</div>';
        msgs.appendChild(card);
        card.querySelector('#bpc-dismiss').onclick = function() { card.remove(); };
        card.querySelectorAll('.bpc-chip').forEach(function(btn) {
            btn.onclick = function() { card.remove(); directSend(btn.dataset.msg); };
        });
    }

    /* ── AUTO-OPEN v2.4 ──────────────────────────────────────── */
    // Strategie: Warten bis #ba-feat-circle im DOM existiert (renderFeature fertig),
    // dann Panel öffnen + Analyse senden. Nur 1x pro Session pro Pfad.
    function tryAutoOpen(ctx, path) {
        if (!ctx || !isAdminPage()) return;

        var sessionKey = 'bpc_done_' + path;
        if (sessionStorage.getItem(sessionKey)) return;
        sessionStorage.setItem(sessionKey, '1');

        var attempts = 0;
        var poll = setInterval(function () {
            attempts++;
            if (attempts > 40) { clearInterval(poll); return; } // max 10s

            // Warten bis renderFeature() #ba-feat-circle erzeugt hat
            var circle = document.getElementById('ba-feat-circle');
            if (!circle) return;

            clearInterval(poll);

            // Nur öffnen wenn Panel noch zu ist
            if (BubbleAgent.panelOpen) {
                // Schon offen — Chips injizieren und Analyse senden
                setTimeout(function () {
                    injectChips(ctx);
                    directSend(ctx.autoMsg);
                }, 200);
                return;
            }

            // Panel öffnen
            if (BubbleAgent.togglePanel) BubbleAgent.togglePanel();

            // Warten bis #ba-panel-msgs gerendert ist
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

    /* ── Seitenwechsel ───────────────────────────────────────── */
    var _lastPath = '';
    setInterval(function () {
        var cur = location.pathname;
        if (cur === _lastPath) return;
        _lastPath = cur;

        // Alte Karte entfernen
        document.getElementById('bpc-card')?.remove();

        if (!isAdminPage()) { setBadge(false); return; }

        var ctx = getCtx();
        setBadge(!!ctx);
        if (ctx) setTimeout(function () { tryAutoOpen(ctx, cur); }, 1800);
    }, 400);

    /* ── Badge ───────────────────────────────────────────────── */
    function setBadge(on) {
        setTimeout(function () {
            var circle = document.getElementById('ba-feat-circle');
            if (!circle) return;
            circle.querySelector('.bpc-badge')?.remove();
            if (!on) return;
            var b = document.createElement('div');
            b.className = 'bpc-badge';
            b.style.cssText = 'position:absolute;top:-2px;right:-2px;width:11px;height:11px;border-radius:50%;background:#6366f1;border:2px solid #0f1117;animation:bpcPulse 2s ease-in-out infinite;pointer-events:none;z-index:20;';
            circle.style.position = 'relative';
            circle.appendChild(b);
        }, 800);
    }

})();
