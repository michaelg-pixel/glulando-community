/**
 * bubble-page-context.js v2.2
 * v2.2: FIX — autoMsg enthielt Keywords die DIRECT_INTENTS triggerten → Router-Navigation
 *       FIX — directSend() bypassed IntentRouter komplett
 * v2.1: togglePanel() statt open(), ba-panel-msgs warten
 * v2.0: Auto-Open + Auto-Analyse
 */
(function () {
    if (typeof BubbleAgent === 'undefined') return;

    var PAGE_CONTEXTS = {
        '/admin/members': {
            icon: '&#128101;',
            // WICHTIG: keine Keywords aus DIRECT_INTENTS (member, mitglieder etc.)
            autoMsg: 'Analysiere bitte meine gesamte Plattform: Aktivitätsrate, inaktive Nutzer, Churn-Risiken — kurze Übersicht.',
            chips: [
                { label: '🔴 Churn-Risiken',       msg: 'Welche Nutzer sind churn-gefährdet? Zeig mir inaktive Personen.' },
                { label: '📲 Push an Inaktive',     msg: 'Erstelle eine KI-Push-Nachricht für inaktive Nutzer.' },
                { label: '🏆 Aktivste Nutzer',      msg: 'Wer sind die aktivsten Nutzer der letzten 7 Tage?' },
            ],
        },
        '/admin/analytics': {
            icon: '&#128200;',
            autoMsg: 'Gib mir eine kurze Zusammenfassung der wichtigsten Zahlen heute: Neuzugänge, Aktivität, Umsatz.',
            chips: [
                { label: '📈 Wachstum diese Woche', msg: 'Wie ist das Wachstum diese Woche?' },
                { label: '🔥 Top-Content',          msg: 'Welcher Content performt am besten?' },
                { label: '📉 Schwachstellen',       msg: 'Was läuft schlecht? Zeig mir Schwachstellen.' },
            ],
        },
        '/admin/funnels': {
            icon: '&#127914;',
            autoMsg: 'Gib mir eine kurze Übersicht meiner Verkaufstrichter: Welcher performt am besten, wo gehen Leads verloren?',
            chips: [
                { label: '⚠️ Schwache Steps',       msg: 'Wo gehen Leads in den Trichtern verloren?' },
                { label: '🤖 Optimieren',           msg: 'Wie kann ich den besten Verkaufstrichter verbessern?' },
            ],
        },
        '/admin/courses': {
            icon: '&#127979;',
            autoMsg: 'Gib mir eine kurze Kurs-Übersicht: Fortschrittsrate, wer hat aufgehört, welcher Kurs läuft am besten?',
            chips: [
                { label: '😴 Aufgehört',            msg: 'Wer hat aufgehört Kurse zu belegen?' },
                { label: '⭐ Top-Kurse',            msg: 'Welche Kurse werden am häufigsten abgeschlossen?' },
            ],
        },
        '/admin/community': {
            icon: '&#127963;',
            autoMsg: 'Kurze Community-Übersicht: Wie aktiv ist die Gemeinschaft, trending Beiträge, stille Nutzer?',
            chips: [
                { label: '😶 Stille Nutzer',        msg: 'Wer hat noch nie einen Beitrag verfasst?' },
                { label: '✍️ Beitrag verfassen',    msg: 'Hilf mir einen motivierenden Gemeinschafts-Beitrag zu schreiben.' },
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
        '#bpc-head{font-size:13px;font-weight:600;margin-bottom:6px;}' +
        '#bpc-chips{display:flex;flex-direction:column;gap:5px;margin-top:8px;}' +
        '.bpc-chip{padding:8px 12px;border-radius:9px;font-size:12px;font-weight:500;cursor:pointer;' +
        'border:none;text-align:left;transition:all .15s;touch-action:manipulation;width:100%;}' +
        '.dark .bpc-chip{background:rgba(255,255,255,.07);color:#d1d5db;border:1px solid rgba(255,255,255,.1);}' +
        'body:not(.dark) .bpc-chip{background:#fff;color:#374151;border:1px solid #e2e8f0;}' +
        '.bpc-chip:hover,.bpc-chip:active{border-color:#6366f1;color:#6366f1;}' +
        '#bpc-dismiss{float:right;background:none;border:none;cursor:pointer;font-size:15px;' +
        'color:var(--text-muted,#94a3b8);padding:0;}' +
        '#bpc-toast{position:fixed;bottom:86px;right:74px;z-index:9999;border-radius:10px;' +
        'padding:7px 13px;font-size:12px;font-weight:600;pointer-events:none;white-space:nowrap;' +
        'background:#6366f1;color:#fff;' +
        'animation:bpcIn .3s ease,bpcOut .4s ease 2s forwards;}' +
        '@keyframes bpcIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}' +
        '@keyframes bpcOut{to{opacity:0}}' +
        '@keyframes bpcPulse{0%,100%{box-shadow:0 0 0 0 rgba(99,102,241,.55)}50%{box-shadow:0 0 0 7px rgba(99,102,241,0)}}' +
        '@media(max-width:640px){#bpc-toast{right:68px;bottom:76px;font-size:11px;}}';
    document.head.appendChild(s);

    /* ── Helpers ─────────────────────────────────────────────── */
    function getCtx() {
        var p = location.pathname;
        if (PAGE_CONTEXTS[p]) return PAGE_CONTEXTS[p];
        for (var k in PAGE_CONTEXTS) { if (p.startsWith(k)) return PAGE_CONTEXTS[k]; }
        return null;
    }
    function isAdmin() { return location.pathname.startsWith('/admin/') && location.pathname !== '/admin/home'; }
    function autoEnabled() { return localStorage.getItem('bpc_auto_off') !== '1'; }
    function _esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    /* ── directSend: BubbleAgent-Send OHNE IntentRouter ─────── */
    // Schickt direkt an die API — umgeht DIRECT_INTENTS-Navigation
    async function directSend(text) {
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;

        // Panel öffnen falls zu
        if (!BubbleAgent.panelOpen && BubbleAgent.togglePanel) BubbleAgent.togglePanel();

        // User-Message anzeigen
        msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
        msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="bpc-typing"><span></span><span></span><span></span></div>';
        BubbleAgent._scrollToBottom(msgs);
        BubbleAgent.setState('thinking');

        try {
            var ctx = {
                type: BubbleAgent._getPageType ? BubbleAgent._getPageType() : 'admin_dashboard',
                page: location.pathname,
                page_title: document.title || '',
                page_content: BubbleAgent._getPageContent ? BubbleAgent._getPageContent() : '',
            };
            var res = await API.post('/bubble/message', { message: text, context: ctx });
            document.getElementById('bpc-typing')?.remove();
            if (res?.message) {
                BubbleAgent.setState('speaking');
                var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
                msgs.innerHTML += '<div class="ba-msg ba-msg-ai">' + html + '</div>';
                BubbleAgent._scrollToBottom(msgs);
                setTimeout(function () { BubbleAgent.setState('idle'); }, 2000);
            } else {
                BubbleAgent.setState('idle');
            }
        } catch (e) {
            document.getElementById('bpc-typing')?.remove();
            BubbleAgent.setState('idle');
        }
    }

    /* ── Panel öffnen ────────────────────────────────────────── */
    function openPanel() {
        if (!BubbleAgent.panelOpen && BubbleAgent.togglePanel) BubbleAgent.togglePanel();
    }

    /* ── Kontext-Chips injizieren ────────────────────────────── */
    function injectCard(ctx) {
        if (!ctx || document.getElementById('bpc-card')) return;
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;
        if (msgs.querySelectorAll('.ba-msg:not(.ba-typing)').length > 2) return;

        var card = document.createElement('div');
        card.id = 'bpc-card';
        card.innerHTML =
            '<button id="bpc-dismiss">&#10005;</button>' +
            '<div id="bpc-head">' + ctx.icon + ' Weitere Aktionen</div>' +
            '<div id="bpc-chips">' +
            ctx.chips.map(function(c) {
                return '<button class="bpc-chip" data-msg="' + _esc(c.msg) + '">' + c.label + '</button>';
            }).join('') + '</div>';

        msgs.appendChild(card);
        card.querySelector('#bpc-dismiss').onclick = function() { card.remove(); };
        card.querySelectorAll('.bpc-chip').forEach(function(btn) {
            btn.onclick = function() {
                card.remove();
                directSend(btn.dataset.msg);
            };
        });
    }

    function showToast(icon) {
        document.getElementById('bpc-toast')?.remove();
        var t = document.createElement('div');
        t.id = 'bpc-toast';
        t.textContent = icon + ' Analyse läuft...';
        document.body.appendChild(t);
        setTimeout(function() { t.remove(); }, 2800);
    }

    /* ── AUTO-OPEN ───────────────────────────────────────────── */
    function tryAutoOpen(ctx) {
        if (!ctx || !autoEnabled() || !isAdmin()) return;
        var key = 'bpc_' + location.pathname;
        if (sessionStorage.getItem(key)) return;
        sessionStorage.setItem(key, '1');

        showToast(ctx.icon);

        var tries = 0;
        var poll = setInterval(function() {
            tries++;
            if (tries > 30) { clearInterval(poll); return; }
            var panelMsgs = document.getElementById('ba-panel-msgs');
            if (!panelMsgs) return;
            clearInterval(poll);

            openPanel();
            setTimeout(function() {
                injectCard(ctx);
                directSend(ctx.autoMsg); // directSend statt BubbleAgent.send!
            }, 350);
        }, 250);
    }

    /* ── Seitenwechsel-Loop ──────────────────────────────────── */
    var _last = '';
    setInterval(function() {
        var cur = location.pathname;
        if (cur === _last) return;
        _last = cur;
        document.getElementById('bpc-card')?.remove();
        document.getElementById('bpc-toast')?.remove();
        if (!isAdmin()) { setBadge(false); return; }
        var ctx = getCtx();
        setBadge(!!ctx);
        if (ctx) setTimeout(function() { tryAutoOpen(ctx); }, 1600);
    }, 400);

    /* ── Badge ───────────────────────────────────────────────── */
    function setBadge(on) {
        setTimeout(function() {
            var circle = document.getElementById('ba-feat-circle');
            if (!circle) return;
            circle.querySelector('.bpc-badge')?.remove();
            if (!on) return;
            var b = document.createElement('div');
            b.className = 'bpc-badge';
            b.style.cssText =
                'position:absolute;top:-2px;right:-2px;width:12px;height:12px;' +
                'border-radius:50%;background:#6366f1;border:2px solid #0f1117;' +
                'animation:bpcPulse 2s ease-in-out infinite;pointer-events:none;z-index:20;';
            circle.style.position = 'relative';
            circle.appendChild(b);
        }, 1000);
    }

})();
