/**
 * agent-proactive-poll.js v1.1
 * v1.1: FIX — API paths without /api/v1 prefix (API.get adds it)
 */
(function () {
    let pollTimer = null;
    let lastCheck = 0;
    const POLL_INTERVAL = 60000; // 60 Sekunden (weniger aggressiv)
    const BADGE_CLASS = 'gl-bubble-badge';

    function startPolling() {
        if (pollTimer) return;
        // Erster Check nach 5s delay (nicht sofort beim Laden)
        setTimeout(checkProactive, 5000);
        pollTimer = setInterval(checkProactive, POLL_INTERVAL);
    }

    function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    async function checkProactive() {
        if (!State?.token) return;
        const now = Date.now();
        if (now - lastCheck < 15000) return;
        lastCheck = now;

        try {
            const res = await API.get('/agent/proactive/pending');
            const msgs = res?.messages || res?.data?.messages || [];
            if (!msgs.length) { removeBadge(); return; }

            showBadge(msgs.length);
            const top = msgs[0];
            if (top && !top._delivered) {
                top._delivered = true;
                deliverMessage(top);
            }
        } catch (e) { /* silent — dont show toast */ }
    }

    function deliverMessage(msg) {
        if (typeof AgentBubble !== 'undefined' && AgentBubble.initialized && AgentBubble.addMessage) {
            if (msg.context?.priority >= 7 && !AgentBubble.isOpen) {
                AgentBubble.toggle();
            }
            const prefix = '<span style="display:block;font-size:10px;color:rgba(255,255,255,.5);margin-bottom:4px">&#x1F4A1; Proaktiver Tipp</span>';
            AgentBubble.addMessage(prefix + formatMessage(msg.message), 'ai');
            const bubble = document.getElementById('gl-bubble-toggle');
            if (bubble && !AgentBubble.isOpen) {
                bubble.classList.add('gl-bubble-nudge');
                setTimeout(() => bubble.classList.remove('gl-bubble-nudge'), 2000);
            }
            markDelivered(msg.id);
        }
    }

    function formatMessage(text) {
        return (text || '').replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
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
        try { await API.post('/agent/proactive/' + id + '/delivered'); }
        catch (e) { /* silent */ }
    }

    // CSS
    if (!document.getElementById('gl-proactive-css')) {
        const s = document.createElement('style');
        s.id = 'gl-proactive-css';
        s.textContent = `.${BADGE_CLASS}{position:absolute;top:-4px;right:-4px;background:#ef4444;color:#fff;font-size:10px;font-weight:700;min-width:18px;height:18px;border-radius:9px;display:flex;align-items:center;justify-content:center;padding:0 4px;border:2px solid #fff;z-index:10;pointer-events:none}
.gl-bubble-nudge{animation:gl-nudge .5s ease 3}
@keyframes gl-nudge{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}`;
        document.head.appendChild(s);
    }

    // Start: nur wenn eingeloggt, kein aggressives Router-Wrapping
    if (State?.token) {
        startPolling();
    } else {
        const iv = setInterval(() => {
            if (State?.token) { clearInterval(iv); startPolling(); }
        }, 3000);
        setTimeout(() => clearInterval(iv), 30000);
    }
})();
