/**
 * bubble-page-context.js v2.0
 * v2.0: AUTO-OPEN + AUTO-ANALYSE — Bubble öffnet sich selbst nach Seitenlade
 *       und sendet automatisch die erste Analyse. Admin kann per localStorage
 *       "bpc_auto_off" die Auto-Funktion deaktivieren.
 * v1.0: Kontextkarte beim manuellen Öffnen
 */
(function () {
    if (typeof BubbleAgent === 'undefined') return;

    /* ── Seiten-Konfiguration ─────────────────────────────────── */
    var PAGE_CONTEXTS = {
        '/admin/members': {
            icon: '&#128101;',
            title: 'Mitglieder-Übersicht',
            autoMsg: 'Analysiere kurz meine Member-Basis: Wie viele sind aktiv, wie viele inaktiv, gibt es Churn-Risiken?',
            chips: [
                { label: '🔴 Churn-Risiken',          msg: 'Welche Member sind churn-gefährdet? Zeig mir inaktive Mitglieder.' },
                { label: '📲 Push an Inaktive',        msg: 'Erstelle eine KI-Push-Nachricht für inaktive Member.' },
                { label: '🏆 Aktivste Member',         msg: 'Wer sind meine aktivsten Mitglieder der letzten 7 Tage?' },
            ],
        },
        '/admin/analytics': {
            icon: '&#128200;',
            title: 'Analytics',
            autoMsg: 'Gib mir eine kurze Zusammenfassung meiner wichtigsten Zahlen heute: neue Member, Aktivität, Umsatz.',
            chips: [
                { label: '📈 Wachstum diese Woche',    msg: 'Wie ist mein Wachstum diese Woche?' },
                { label: '🔥 Top-Content',             msg: 'Welcher Content performt am besten?' },
                { label: '📉 Schwachstellen',          msg: 'Was läuft bei mir schlecht? Zeig mir Schwachstellen.' },
            ],
        },
        '/admin/funnels': {
            icon: '&#127914;',
            title: 'Funnels',
            autoMsg: 'Analysiere meine Funnels kurz: Welcher performt am besten, wo verliere ich Leads?',
            chips: [
                { label: '⚠️ Schwache Steps',          msg: 'Wo genau verliere ich Leads in meinen Funnels?' },
                { label: '🤖 Funnel optimieren',       msg: 'Wie kann ich meinen besten Funnel optimieren?' },
            ],
        },
        '/admin/courses': {
            icon: '&#127979;',
            title: 'Kurse',
            autoMsg: 'Analysiere meine Kurse kurz: Fortschrittsrate, stockende Member, welcher Kurs läuft am besten?',
            chips: [
                { label: '😴 Stockende Member',        msg: 'Welche Member stecken in Kursen fest oder haben aufgehört?' },
                { label: '⭐ Top-Kurse',               msg: 'Welche meiner Kurse werden am häufigsten abgeschlossen?' },
            ],
        },
        '/admin/community': {
            icon: '&#127963;',
            title: 'Community',
            autoMsg: 'Kurze Community-Analyse: Wie aktiv ist meine Community, trending Posts, stille Member?',
            chips: [
                { label: '😶 Stille Member',           msg: 'Welche Member haben noch nie gepostet?' },
                { label: '✍️ Post verfassen',          msg: 'Hilf mir einen motivierenden Community-Beitrag zu schreiben.' },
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
        '#bpc-head{display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;margin-bottom:6px;}' +
        '#bpc-chips{display:flex;flex-direction:column;gap:5px;margin-top:8px;}' +
        '.bpc-chip{padding:7px 12px;border-radius:9px;font-size:12px;font-weight:500;cursor:pointer;' +
        'border:none;text-align:left;transition:all .15s;touch-action:manipulation;}' +
        '.dark .bpc-chip{background:rgba(255,255,255,.07);color:#d1d5db;border:1px solid rgba(255,255,255,.1);}' +
        'body:not(.dark) .bpc-chip{background:#fff;color:#374151;border:1px solid #e2e8f0;}' +
        '.bpc-chip:hover,.bpc-chip:active{border-color:#6366f1;color:#6366f1;}' +
        '#bpc-dismiss{float:right;background:none;border:none;cursor:pointer;font-size:14px;' +
        'color:var(--text-muted,#94a3b8);padding:0;line-height:1;}' +
        /* Auto-open Toaster */
        '#bpc-toast{position:fixed;bottom:90px;right:80px;z-index:9998;border-radius:10px;' +
        'padding:8px 14px;font-size:12px;font-weight:600;pointer-events:none;' +
        'animation:bpcToastIn .3s ease,bpcToastOut .4s ease 1.8s forwards;}' +
        '.dark #bpc-toast{background:rgba(99,102,241,.9);color:#fff;}' +
        'body:not(.dark) #bpc-toast{background:#6366f1;color:#fff;}' +
        '@keyframes bpcToastIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}' +
        '@keyframes bpcToastOut{to{opacity:0;transform:translateY(-6px)}}' +
        '@keyframes bpcPulse{0%,100%{box-shadow:0 0 0 0 rgba(99,102,241,.55)}50%{box-shadow:0 0 0 7px rgba(99,102,241,0)}}' +
        '@media(max-width:640px){#bpc-toast{right:70px;bottom:80px;font-size:11px;}}';
    document.head.appendChild(s);

    /* ── Helpers ─────────────────────────────────────────────── */
    function getPageContext() {
        var path = location.pathname;
        if (PAGE_CONTEXTS[path]) return PAGE_CONTEXTS[path];
        for (var prefix in PAGE_CONTEXTS) {
            if (path.startsWith(prefix)) return PAGE_CONTEXTS[prefix];
        }
        return null;
    }

    function isAutoEnabled() {
        return localStorage.getItem('bpc_auto_off') !== '1';
    }

    /* ── Kontext-Chips in offene Bubble injizieren ───────────── */
    function injectContextCard(ctx) {
        if (!ctx) return;
        if (document.getElementById('bpc-card')) return;
        var msgs = BubbleAgent._getMsgs ? BubbleAgent._getMsgs() : null;
        if (!msgs) return;
        var existing = msgs.querySelectorAll('.ba-msg:not(.ba-typing)');
        if (existing.length > 2) return; // Nur wenn Chat noch frisch

        var card = document.createElement('div');
        card.id = 'bpc-card';
        card.innerHTML =
            '<button id="bpc-dismiss" title="Ausblenden">&#10005;</button>' +
            '<div id="bpc-head">' + ctx.icon + ' Weitere Aktionen</div>' +
            '<div id="bpc-chips">' +
            ctx.chips.map(function (c) {
                return '<button class="bpc-chip" data-msg="' + _esc(c.msg) + '">' + c.label + '</button>';
            }).join('') +
            '</div>';

        msgs.appendChild(card);
        card.querySelector('#bpc-dismiss').onclick = function () { card.remove(); };
        card.querySelectorAll('.bpc-chip').forEach(function (btn) {
            btn.onclick = function () {
                card.remove();
                BubbleAgent.send && BubbleAgent.send(btn.dataset.msg);
            };
        });
    }

    /* ── Kurzer Toast als visueller Hinweis ──────────────────── */
    function showToast(text) {
        document.getElementById('bpc-toast')?.remove();
        var t = document.createElement('div');
        t.id = 'bpc-toast';
        t.textContent = text;
        document.body.appendChild(t);
        setTimeout(function () { t.remove(); }, 2500);
    }

    /* ── AUTO-OPEN + AUTO-ANALYSE ────────────────────────────── */
    function tryAutoOpen(ctx) {
        if (!ctx || !isAutoEnabled()) return;
        if (location.pathname === '/admin/home') return;
        if (!location.pathname.startsWith('/admin/')) return;

        // Pro Seite nur 1x pro Session auto-öffnen
        var key = 'bpc_done_' + location.pathname;
        if (sessionStorage.getItem(key)) return;
        sessionStorage.setItem(key, '1');

        // Warten bis Bubble-Agent bereit und Seite geladen
        var attempts = 0;
        var waitReady = setInterval(function () {
            attempts++;
            if (attempts > 30) { clearInterval(waitReady); return; }

            var isOpen = BubbleAgent.isOpen && BubbleAgent.isOpen();
            var openFn = BubbleAgent.open;
            if (!openFn) return;

            clearInterval(waitReady);

            // Toast anzeigen
            showToast(ctx.icon + ' Analyse läuft...');

            // Bubble öffnen falls noch zu
            if (!isOpen) {
                openFn.call(BubbleAgent);
            }

            // Kurz warten damit Panel gerendert ist, dann auto-Analyse senden
            setTimeout(function () {
                injectContextCard(ctx);
                if (BubbleAgent.send) {
                    BubbleAgent.send(ctx.autoMsg);
                }
            }, 400);

        }, 300);
    }

    /* ── Bubble-Open patchen (für manuelles Öffnen) ──────────── */
    var _patchTries = 0;
    var _patchInterval = setInterval(function () {
        _patchTries++;
        if (_patchTries > 40) { clearInterval(_patchInterval); return; }
        if (!BubbleAgent.open || BubbleAgent._bpcPatched) {
            if (BubbleAgent._bpcPatched) clearInterval(_patchInterval);
            return;
        }
        var _origOpen = BubbleAgent.open.bind(BubbleAgent);
        BubbleAgent.open = function () {
            _origOpen();
            var ctx = getPageContext();
            setTimeout(function () { injectContextCard(ctx); }, 200);
        };
        BubbleAgent._bpcPatched = true;
        clearInterval(_patchInterval);
    }, 200);

    /* ── Seitenwechsel-Erkennung ─────────────────────────────── */
    var _lastPath = '';
    function onPathChange(path) {
        document.getElementById('bpc-card')?.remove();
        document.getElementById('bpc-toast')?.remove();
        var ctx = getPageContext();
        if (ctx) {
            // Badge auf Bubble-Button setzen
            setTimeout(function () { setBubbleBadge(true); }, 800);
            // Auto-Open nach kurzer Verzögerung (Seite soll erst rendern)
            setTimeout(function () { tryAutoOpen(ctx); }, 1800);
        } else {
            setBubbleBadge(false);
        }
    }

    setInterval(function () {
        var cur = location.pathname;
        if (cur !== _lastPath) {
            _lastPath = cur;
            onPathChange(cur);
        }
    }, 400);

    /* ── Badge auf Bubble-Button ─────────────────────────────── */
    function setBubbleBadge(on) {
        var toggle = document.querySelector('.ba-outer, .bubble-toggle, #ba-feature-wrap .ba-trigger');
        if (!toggle) return;
        var existing = toggle.querySelector('.bpc-badge');
        if (!on) { existing?.remove(); return; }
        if (existing) return;
        var badge = document.createElement('div');
        badge.className = 'bpc-badge';
        badge.style.cssText =
            'position:absolute;top:-3px;right:-3px;width:11px;height:11px;' +
            'border-radius:50%;background:#6366f1;border:2px solid var(--bg-base,#0f1117);' +
            'animation:bpcPulse 2s ease-in-out infinite;pointer-events:none;z-index:10;';
        toggle.style.position = 'relative';
        toggle.appendChild(badge);
        if (!document.getElementById('bpc-badge-css')) {
            var bs = document.createElement('style');
            bs.id = 'bpc-badge-css';
            bs.textContent = '@keyframes bpcPulse{0%,100%{box-shadow:0 0 0 0 rgba(99,102,241,.55)}50%{box-shadow:0 0 0 7px rgba(99,102,241,0)}}';
            document.head.appendChild(bs);
        }
        // Badge weg wenn Bubble manuell geöffnet wird
        document.addEventListener('click', function _rm(e) {
            if (e.target.closest('.ba-outer, .bubble-toggle, .ba-trigger, #ba-feature-wrap')) {
                badge.remove(); document.removeEventListener('click', _rm);
            }
        });
    }

    function _esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    console.log('[BubblePageContext] v2.0 — Auto-Open aktiv');
})();
