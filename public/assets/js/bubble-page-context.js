/**
 * bubble-page-context.js v1.0
 * Die Bubble erkennt die aktuelle Admin-Seite und bietet beim Öffnen
 * sofort passende Analysen + Aktionen an — kein Tippen nötig.
 *
 * Unterstützte Seiten:
 * /admin/members    → Member-Übersicht, Churn-Risiken, Push an Inaktive
 * /admin/analytics  → Schnell-Analyse anbieten
 * /admin/funnels    → Funnel-Performance
 * /admin/courses    → Kurs-Fortschritt
 * /admin/home       → bereits abgedeckt (Greeting)
 */
(function () {
    if (typeof BubbleAgent === 'undefined') return;

    /* ── Seiten-Konfiguration ─────────────────────────────────── */
    var PAGE_CONTEXTS = {
        '/admin/members': {
            icon: '&#128101;',
            title: 'Mitglieder-Übersicht',
            hint: 'Ich kann die aktuelle Member-Liste analysieren:',
            chips: [
                { label: '🔴 Churn-Risiken zeigen',    msg: 'Welche Member sind churn-gefährdet? Zeig mir inaktive Mitglieder.' },
                { label: '📊 Member analysieren',       msg: 'Analysiere meine gesamte Member-Basis und gib mir einen Überblick.' },
                { label: '📲 Push an Inaktive senden',  msg: 'Sende eine KI-Push-Nachricht an alle inaktiven Member.' },
                { label: '🏆 Aktivste Member',          msg: 'Wer sind meine aktivsten Mitglieder der letzten 7 Tage?' },
            ],
        },
        '/admin/analytics': {
            icon: '&#128200;',
            title: 'Analytics',
            hint: 'Was soll ich analysieren?',
            chips: [
                { label: '📈 Wachstum heute',      msg: 'Wie ist mein Wachstum heute? Neue Member, Aktivität.' },
                { label: '💰 Umsatz-Übersicht',    msg: 'Zeig mir eine Umsatz-Zusammenfassung.' },
                { label: '🔥 Top-Content',         msg: 'Welcher Content performt am besten?' },
                { label: '📉 Was läuft schlecht?', msg: 'Was läuft bei mir schlecht? Zeig mir Schwachstellen.' },
            ],
        },
        '/admin/funnels': {
            icon: '&#127914;',
            title: 'Funnels',
            hint: 'Funnel-Analyse gefällig?',
            chips: [
                { label: '📊 Funnel-Performance',  msg: 'Analysiere meine Funnels. Welcher performt am besten?' },
                { label: '⚠️ Schwache Steps',      msg: 'Wo verliere ich Leads in meinen Funnels?' },
                { label: '🤖 Funnel optimieren',   msg: 'Wie kann ich meinen besten Funnel optimieren?' },
            ],
        },
        '/admin/courses': {
            icon: '&#127979;',
            title: 'Kurse',
            hint: 'Was kann ich für deine Kurse tun?',
            chips: [
                { label: '📈 Kurs-Fortschritte',   msg: 'Zeig mir den Fortschritt meiner Member in den Kursen.' },
                { label: '😴 Stockende Member',    msg: 'Welche Member stecken in Kursen fest oder haben aufgehört?' },
                { label: '⭐ Top-Kurse',           msg: 'Welche meiner Kurse werden am häufigsten abgeschlossen?' },
            ],
        },
        '/admin/community': {
            icon: '&#127963;',
            title: 'Community',
            hint: 'Community-Analyse:',
            chips: [
                { label: '🔥 Trending Posts',      msg: 'Welche Posts sind gerade am beliebtesten?' },
                { label: '😶 Stille Member',       msg: 'Welche Member haben noch nie gepostet?' },
                { label: '✍️ Post verfassen',      msg: 'Hilf mir einen motivierenden Community-Beitrag zu schreiben.' },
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
        '#bpc-head{display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;margin-bottom:8px;}' +
        '#bpc-hint{font-size:12px;color:var(--text-muted,#94a3b8);margin-bottom:8px;}' +
        '#bpc-chips{display:flex;flex-direction:column;gap:6px;}' +
        '.bpc-chip{padding:7px 12px;border-radius:9px;font-size:12px;font-weight:500;cursor:pointer;' +
        'border:none;text-align:left;transition:all .15s;touch-action:manipulation;}' +
        '.dark .bpc-chip{background:rgba(255,255,255,.07);color:#d1d5db;border:1px solid rgba(255,255,255,.1);}' +
        'body:not(.dark) .bpc-chip{background:#fff;color:#374151;border:1px solid #e2e8f0;}' +
        '.bpc-chip:hover,.bpc-chip:active{border-color:#6366f1;color:#6366f1;transform:translateX(2px);}' +
        '#bpc-dismiss{float:right;background:none;border:none;cursor:pointer;font-size:14px;' +
        'color:var(--text-muted,#94a3b8);padding:0;line-height:1;}';
    document.head.appendChild(s);

    /* ── Kontext für aktuelle Seite ermitteln ────────────────── */
    function getPageContext() {
        var path = location.pathname;
        // Exakter Match zuerst, dann Prefix
        if (PAGE_CONTEXTS[path]) return PAGE_CONTEXTS[path];
        for (var prefix in PAGE_CONTEXTS) {
            if (path.startsWith(prefix)) return PAGE_CONTEXTS[prefix];
        }
        return null;
    }

    /* ── Karte in Bubble-Panel injizieren ────────────────────── */
    function injectContextCard() {
        // Nur auf Admin-Seiten, nicht auf /admin/home (hat eigene KI)
        if (location.pathname === '/admin/home') return;
        if (!location.pathname.startsWith('/admin/')) return;

        var ctx = getPageContext();
        if (!ctx) return;

        // Nicht doppelt injizieren
        if (document.getElementById('bpc-card')) return;

        // Bubble-Nachrichtenbereich finden
        var msgs = BubbleAgent._getMsgs ? BubbleAgent._getMsgs() : null;
        if (!msgs) return;

        // Nur anzeigen wenn Chat leer ist (keine bisherigen Nachrichten)
        var existing = msgs.querySelectorAll('.ba-msg:not(.ba-typing)');
        if (existing.length > 0) return;

        var card = document.createElement('div');
        card.id = 'bpc-card';
        card.innerHTML =
            '<button id="bpc-dismiss" title="Ausblenden">&#10005;</button>' +
            '<div id="bpc-head">' + ctx.icon + ' ' + ctx.title + '</div>' +
            '<div id="bpc-hint">' + ctx.hint + '</div>' +
            '<div id="bpc-chips">' +
            ctx.chips.map(function (c) {
                return '<button class="bpc-chip" data-msg="' + _esc(c.msg) + '">' + c.label + '</button>';
            }).join('') +
            '</div>';

        // Vor dem ersten Child einfügen
        msgs.insertBefore(card, msgs.firstChild);

        // Events
        card.querySelector('#bpc-dismiss').onclick = function () { card.remove(); };
        card.querySelectorAll('.bpc-chip').forEach(function (btn) {
            btn.onclick = function () {
                var msg = btn.dataset.msg;
                card.remove();
                // Direkt in Bubble senden
                if (BubbleAgent.send) {
                    BubbleAgent.send(msg);
                } else {
                    // Fallback: ins Input eintragen
                    var inp = document.querySelector('#ba-input, .ba-input-field, input[placeholder*="tun"]');
                    if (inp) { inp.value = msg; inp.dispatchEvent(new Event('input')); }
                }
            };
        });
    }

    /* ── Bubble-Open patchen ─────────────────────────────────── */
    // Warten bis BubbleAgent.open verfügbar ist
    var _patchTries = 0;
    var _patchInterval = setInterval(function () {
        _patchTries++;
        if (_patchTries > 40) { clearInterval(_patchInterval); return; }

        if (typeof BubbleAgent === 'undefined' || !BubbleAgent.open) return;
        if (BubbleAgent._bpcPatched) { clearInterval(_patchInterval); return; }

        var _origOpen = BubbleAgent.open.bind(BubbleAgent);
        BubbleAgent.open = function () {
            _origOpen();
            // Kurz warten bis Panel im DOM
            setTimeout(injectContextCard, 150);
        };
        BubbleAgent._bpcPatched = true;
        clearInterval(_patchInterval);
    }, 200);

    /* ── Bei Seitenwechsel Karte entfernen ───────────────────── */
    var _lastPath = location.pathname;
    setInterval(function () {
        if (location.pathname !== _lastPath) {
            _lastPath = location.pathname;
            document.getElementById('bpc-card')?.remove();
        }
    }, 500);

    /* ── Proaktiver Hinweis: Badge auf Bubble-Button ─────────── */
    function updateBubbleBadge() {
        if (!location.pathname.startsWith('/admin/') || location.pathname === '/admin/home') return;
        var ctx = getPageContext();
        if (!ctx) return;

        // Kleinen Indikator auf dem Bubble-Toggle anzeigen
        var toggle = document.querySelector('.bubble-toggle, #ba-feature-wrap .ba-trigger, .ba-outer');
        if (!toggle || toggle.querySelector('.bpc-badge')) return;

        var badge = document.createElement('div');
        badge.className = 'bpc-badge';
        badge.style.cssText =
            'position:absolute;top:-4px;right:-4px;width:12px;height:12px;' +
            'border-radius:50%;background:#6366f1;border:2px solid var(--bg-base,#0f1117);' +
            'animation:bpcPulse 2s ease-in-out infinite;pointer-events:none;z-index:10;';
        toggle.style.position = 'relative';
        toggle.appendChild(badge);

        if (!document.getElementById('bpc-badge-css')) {
            var bs = document.createElement('style');
            bs.id = 'bpc-badge-css';
            bs.textContent = '@keyframes bpcPulse{0%,100%{box-shadow:0 0 0 0 rgba(99,102,241,.5)}50%{box-shadow:0 0 0 5px rgba(99,102,241,0)}}';
            document.head.appendChild(bs);
        }

        // Badge verschwindet wenn Bubble geöffnet wird
        var removeOnOpen = function () { badge.remove(); };
        document.addEventListener('click', function onBubbleClick(e) {
            if (e.target.closest('.bubble-toggle, .ba-trigger, .ba-outer, #ba-feature-wrap')) {
                removeOnOpen();
                document.removeEventListener('click', onBubbleClick);
            }
        });
    }

    // Badge kurz nach Seitenlade zeigen
    setTimeout(updateBubbleBadge, 1500);
    setInterval(function () {
        if (location.pathname !== _lastPath) updateBubbleBadge();
    }, 600);

    function _esc(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    console.log('[BubblePageContext] v1.0 geladen');
})();
