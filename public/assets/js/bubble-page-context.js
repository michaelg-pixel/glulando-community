/**
 * bubble-page-context.js v2.3
 * v2.3: AUTO-OPEN DEAKTIVIERT — verursachte togglePanel()-Konflikte
 *       Bubble öffnet sich jetzt nur manuell (Klick auf Kreis)
 *       Kontext-Chips erscheinen NACH manuellem Öffnen
 * v2.2: directSend() bypass IntentRouter
 */
(function () {
    if (typeof BubbleAgent === 'undefined') return;

    var PAGE_CONTEXTS = {
        '/admin/members': {
            icon: '&#128101;',
            chips: [
                { label: '📊 Plattform-Übersicht',  msg: 'Analysiere meine Plattform: Aktivitätsrate, inaktive Nutzer, Churn-Risiken.' },
                { label: '🔴 Churn-Risiken',        msg: 'Welche Nutzer sind churn-gefährdet?' },
                { label: '🏆 Aktivste Nutzer',       msg: 'Wer sind meine aktivsten Nutzer der letzten 7 Tage?' },
            ],
        },
        '/admin/analytics': {
            icon: '&#128200;',
            chips: [
                { label: '📈 Zahlen heute',          msg: 'Gib mir die wichtigsten Zahlen heute: Neuzugänge, Aktivität, Umsatz.' },
                { label: '🔥 Top-Content',           msg: 'Welcher Content performt am besten?' },
                { label: '📉 Schwachstellen',        msg: 'Was läuft schlecht? Zeig mir Schwachstellen.' },
            ],
        },
        '/admin/funnels': {
            icon: '&#127914;',
            chips: [
                { label: '📊 Funnel-Übersicht',      msg: 'Welcher Verkaufstrichter performt am besten, wo gehen Leads verloren?' },
                { label: '⚠️ Schwache Steps',        msg: 'Wo gehen Leads in meinen Trichtern verloren?' },
            ],
        },
        '/admin/courses': {
            icon: '&#127979;',
            chips: [
                { label: '📈 Kurs-Übersicht',        msg: 'Kurze Kurs-Übersicht: Fortschrittsrate, wer hat aufgehört, Top-Kurs?' },
                { label: '😴 Aufgehört',             msg: 'Wer hat aufgehört Kurse zu belegen?' },
            ],
        },
        '/admin/community': {
            icon: '&#127963;',
            chips: [
                { label: '📋 Community-Status',      msg: 'Kurze Community-Übersicht: Aktivität, trending Beiträge, stille Nutzer.' },
                { label: '✍️ Beitrag verfassen',     msg: 'Hilf mir einen motivierenden Community-Beitrag zu schreiben.' },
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
    function isAdmin() { return location.pathname.startsWith('/admin/') && location.pathname !== '/admin/home'; }
    function _esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    /* ── directSend ──────────────────────────────────────────── */
    async function directSend(text) {
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;
        msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
        msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="bpc-typing"><span></span><span></span><span></span></div>';
        BubbleAgent._scrollToBottom(msgs);
        BubbleAgent.setState('thinking');
        try {
            var ctx = { type: BubbleAgent._getPageType ? BubbleAgent._getPageType() : 'admin_dashboard', page: location.pathname, page_title: document.title || '', page_content: '' };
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

    /* ── Chips nach manuellem Öffnen injizieren ──────────────── */
    function tryInjectChips() {
        if (!isAdmin()) return;
        var ctx = getCtx();
        if (!ctx) return;
        if (document.getElementById('bpc-card')) return;
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;
        if (msgs.querySelectorAll('.ba-msg:not(.ba-typing)').length > 0) return; // Chat hat schon Inhalt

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

    /* ── Panel-Open patchen — Chips nach Klick auf Kreis ─────── */
    var _patchTries = 0;
    var _patchInterval = setInterval(function () {
        _patchTries++;
        if (_patchTries > 50) { clearInterval(_patchInterval); return; }
        if (!BubbleAgent.togglePanel || BubbleAgent._bpcPatched) {
            if (BubbleAgent._bpcPatched) clearInterval(_patchInterval);
            return;
        }
        var _origToggle = BubbleAgent.togglePanel.bind(BubbleAgent);
        BubbleAgent.togglePanel = function () {
            _origToggle();
            // Chips nur beim Öffnen (panelOpen = true nach toggle)
            if (BubbleAgent.panelOpen) setTimeout(tryInjectChips, 200);
        };
        BubbleAgent._bpcPatched = true;
        clearInterval(_patchInterval);
    }, 200);

    /* ── Badge auf Kreis ─────────────────────────────────────── */
    var _lastBadgePath = '';
    setInterval(function () {
        var cur = location.pathname;
        if (cur === _lastBadgePath) return;
        _lastBadgePath = cur;
        document.getElementById('bpc-card')?.remove();
        setBadge(isAdmin() && !!getCtx());
    }, 500);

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
