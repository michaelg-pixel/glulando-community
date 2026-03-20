/**
 * agent-proactive-poll.js v1.0
 * Pollt proaktive Agent-Nachrichten und zeigt sie in der Bubble an.
 * Badge-Counter + Auto-Open bei wichtigen Nachrichten.
 */
(function () {
    let pollTimer = null;
    let lastCheck = 0;
    const POLL_INTERVAL = 30000; // 30 Sekunden
    const BADGE_CLASS = 'gl-bubble-badge';

    // Warte bis AgentBubble existiert
    function waitForBubble(cb) {
        const iv = setInterval(() => {
            if (typeof AgentBubble !== 'undefined' && AgentBubble.initialized) {
                clearInterval(iv);
                cb();
            }
        }, 2000);
        // Auch auf Admin-Seiten aktiv (ohne Bubble, nur Push)
        setTimeout(() => clearInterval(iv), 60000);
    }

    function startPolling() {
        if (pollTimer) return;
        checkProactive();
        pollTimer = setInterval(checkProactive, POLL_INTERVAL);
    }

    function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    async function checkProactive() {
        if (!State?.token) return;
        const now = Date.now();
        if (now - lastCheck < 10000) return; // Min 10s zwischen Checks
        lastCheck = now;

        try {
            const res = await API.get('/api/v1/agent/proactive/pending');
            const msgs = res?.data?.messages || [];
            if (!msgs.length) { removeBadge(); return; }

            showBadge(msgs.length);

            // Hoechste Prioritaet zuerst anzeigen (wenn Bubble offen oder Prio >= 7)
            const top = msgs[0];
            if (top && !top._shown) {
                top._shown = true;
                deliverMessage(top);
            }
        } catch (e) { /* silent */ }
    }

    function deliverMessage(msg) {
        // Bubble vorhanden? → Nachricht direkt einblenden
        if (typeof AgentBubble !== 'undefined' && AgentBubble.initialized) {
            const bubble = document.getElementById('gl-bubble-toggle');
            const panel = document.getElementById('gl-bubble-panel');

            // Nachricht in die Chat-History
            if (AgentBubble.addMessage) {
                // Auto-Open bei hoher Prioritaet
                if (msg.context?.priority >= 7 && !AgentBubble.isOpen) {
                    AgentBubble.toggle();
                }

                const prefix = '<span style="display:block;font-size:10px;color:rgba(255,255,255,.5);margin-bottom:4px">&#x1F4A1; Proaktiver Tipp</span>';
                AgentBubble.addMessage(prefix + formatMessage(msg.message), 'ai');
            }

            // Bubble kurz animieren
            if (bubble && !AgentBubble.isOpen) {
                bubble.classList.add('gl-bubble-nudge');
                setTimeout(() => bubble.classList.remove('gl-bubble-nudge'), 2000);
            }

            markDelivered(msg.id);
        }
    }

    function formatMessage(text) {
        return (text || '')
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/\n/g, '<br>');
    }

    function showBadge(count) {
        const bubble = document.getElementById('gl-bubble-toggle');
        if (!bubble) return;
        let badge = bubble.querySelector('.' + BADGE_CLASS);
        if (!badge) {
            badge = document.createElement('span');
            badge.className = BADGE_CLASS;
            bubble.appendChild(badge);
        }
        badge.textContent = count;
    }

    function removeBadge() {
        document.querySelector('.' + BADGE_CLASS)?.remove();
    }

    async function markDelivered(id) {
        try { await API.post('/api/v1/agent/proactive/' + id + '/delivered'); }
        catch (e) { /* silent */ }
    }

    // CSS fuer Badge + Nudge
    function injectStyles() {
        if (document.getElementById('gl-proactive-css')) return;
        const s = document.createElement('style');
        s.id = 'gl-proactive-css';
        s.textContent = `
.${BADGE_CLASS}{position:absolute;top:-4px;right:-4px;background:#ef4444;color:#fff;font-size:10px;font-weight:700;min-width:18px;height:18px;border-radius:9px;display:flex;align-items:center;justify-content:center;padding:0 4px;border:2px solid #fff;z-index:10;pointer-events:none}
.gl-bubble-nudge{animation:gl-nudge .5s ease 3}
@keyframes gl-nudge{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}
`;
        document.head.appendChild(s);
    }

    // Init
    injectStyles();

    // Starte Polling wenn User eingeloggt ist
    const origResolve = Router?.resolve;
    if (origResolve) {
        const _superResolve = Router.resolve.bind(Router);
        Router.resolve = async function () {
            await _superResolve();
            if (State?.token) { startPolling(); }
            else { stopPolling(); }
        };
    } else {
        // Fallback: einfach starten
        setTimeout(() => { if (State?.token) startPolling(); }, 3000);
    }
})();
