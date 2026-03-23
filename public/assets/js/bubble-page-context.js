/**
 * bubble-page-context.js v2.1
 * v2.1: FIX — BubbleAgent.open() existiert nicht → togglePanel() nutzen
 *       FIX — isOpen prüft panelOpen, nicht eine open()-Methode
 *       FIX — warten bis renderFeature() #ba-panel-msgs im DOM hat
 * v2.0: Auto-Open + Auto-Analyse
 * v1.0: Kontextkarte manuell
 */
(function () {
    if (typeof BubbleAgent === 'undefined') return;

    var PAGE_CONTEXTS = {
        '/admin/members': {
            icon: '&#128101;',
            autoMsg: 'Analysiere kurz meine Member-Basis: Wie viele sind aktiv, wie viele inaktiv, gibt es Churn-Risiken?',
            chips: [
                { label: '🔴 Churn-Risiken',       msg: 'Welche Member sind churn-gefährdet? Zeig mir inaktive Mitglieder.' },
                { label: '📲 Push an Inaktive',     msg: 'Erstelle eine KI-Push-Nachricht für inaktive Member.' },
                { label: '🏆 Aktivste Member',      msg: 'Wer sind meine aktivsten Mitglieder der letzten 7 Tage?' },
            ],
        },
        '/admin/analytics': {
            icon: '&#128200;',
            autoMsg: 'Gib mir eine kurze Zusammenfassung der wichtigsten Zahlen heute: neue Member, Aktivität, Umsatz.',
            chips: [
                { label: '📈 Wachstum diese Woche', msg: 'Wie ist mein Wachstum diese Woche?' },
                { label: '🔥 Top-Content',          msg: 'Welcher Content performt am besten?' },
                { label: '📉 Schwachstellen',       msg: 'Was läuft schlecht? Zeig mir Schwachstellen.' },
            ],
        },
        '/admin/funnels': {
            icon: '&#127914;',
            autoMsg: 'Analysiere meine Funnels: Welcher performt am besten, wo verliere ich Leads?',
            chips: [
                { label: '⚠️ Schwache Steps',       msg: 'Wo verliere ich Leads in meinen Funnels?' },
                { label: '🤖 Funnel optimieren',    msg: 'Wie kann ich meinen besten Funnel optimieren?' },
            ],
        },
        '/admin/courses': {
            icon: '&#127979;',
            autoMsg: 'Analysiere meine Kurse kurz: Fortschrittsrate, stockende Member, welcher Kurs läuft am besten?',
            chips: [
                { label: '😴 Stockende Member',     msg: 'Welche Member stecken in Kursen fest?' },
                { label: '⭐ Top-Kurse',            msg: 'Welche Kurse werden am häufigsten abgeschlossen?' },
            ],
        },
        '/admin/community': {
            icon: '&#127963;',
            autoMsg: 'Kurze Community-Analyse: Wie aktiv ist meine Community, trending Posts, stille Member?',
            chips: [
                { label: '😶 Stille Member',        msg: 'Welche Member haben noch nie gepostet?' },
                { label: '✍️ Post verfassen',       msg: 'Hilf mir einen motivierenden Community-Beitrag zu schreiben.' },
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

    /* ── Panel öffnen (korrekte BubbleAgent-API) ─────────────── */
    function openPanel() {
        // BubbleAgent nutzt togglePanel() — nur öffnen wenn noch zu
        if (!BubbleAgent.panelOpen && BubbleAgent.togglePanel) {
            BubbleAgent.togglePanel();
        }
    }

    /* ── Kontext-Chips injizieren ────────────────────────────── */
    function injectCard(ctx) {
        if (!ctx || document.getElementById('bpc-card')) return;
        // Panel-Messages Container
        var msgs = document.getElementById('ba-panel-msgs');
        if (!msgs) return;
        // Nur wenn Chat fast leer ist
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
                BubbleAgent.send && BubbleAgent.send(btn.dataset.msg);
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

    /* ── AUTO-OPEN: warten bis #ba-panel-msgs im DOM ─────────── */
    function tryAutoOpen(ctx) {
        if (!ctx || !autoEnabled() || !isAdmin()) return;

        var key = 'bpc_' + location.pathname;
        if (sessionStorage.getItem(key)) return;
        sessionStorage.setItem(key, '1');

        showToast(ctx.icon);

        // Poll bis #ba-feature-wrap und renderFeature() fertig sind
        var tries = 0;
        var poll = setInterval(function() {
            tries++;
            if (tries > 30) { clearInterval(poll); return; }

            // renderFeature() muss #ba-panel-msgs gesetzt haben
            var panelMsgs = document.getElementById('ba-panel-msgs');
            if (!panelMsgs) return;

            clearInterval(poll);

            // Panel öffnen
            openPanel();

            // Kurz warten bis Panel-Animation fertig, dann senden
            setTimeout(function() {
                injectCard(ctx);
                if (BubbleAgent.send) BubbleAgent.send(ctx.autoMsg);
            }, 350);

        }, 250);
    }

    /* ── Seitenwechsel-Loop ──────────────────────────────────── */
    var _last = '';
    setInterval(function() {
        var cur = location.pathname;
        if (cur === _last) return;
        _last = cur;

        // Alte Karte entfernen
        document.getElementById('bpc-card')?.remove();
        document.getElementById('bpc-toast')?.remove();

        if (!isAdmin()) { setBadge(false); return; }

        var ctx = getCtx();
        setBadge(!!ctx);
        if (ctx) setTimeout(function() { tryAutoOpen(ctx); }, 1600);

    }, 400);

    /* ── Badge auf Bubble-Circle ─────────────────────────────── */
    function setBadge(on) {
        // Warten bis ba-feat-circle gerendert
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
