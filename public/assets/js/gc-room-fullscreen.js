/**
 * gc-room-fullscreen.js v1.2
 *
 * Coaching-Raum (/group-coaching/{id}) nutzt volle Breite + versteckt alle
 * Sidebars, Bubbles, KI-Hinweis-Pillen.
 *
 * v1.2: + #gl-ai-footer-link (KI-Hinweis-Pille von member-ai-disclaimer.js)
 *       + .ai-footer-link-floating + .ai-notice-banner
 * v1.1: + BubbleAgent.checkRoute Override
 */
(function() {
    'use strict';

    const CSS_ID = 'gc-room-fullscreen-css';
    const BODY_CLASS = 'gc-room-active';

    function injectCss() {
        if (document.getElementById(CSS_ID)) return;
        const s = document.createElement('style');
        s.id = CSS_ID;
        s.textContent = `
        body.${BODY_CLASS} .sidebar,
        body.${BODY_CLASS} .sidebar-backdrop,
        body.${BODY_CLASS} .topbar,
        body.${BODY_CLASS} #sidebar,
        body.${BODY_CLASS} #sidebar-backdrop {
            display: none !important;
        }

        body.${BODY_CLASS} .main-content {
            margin-left: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
        }
        body.${BODY_CLASS} .layout {
            grid-template-columns: 1fr !important;
        }
        body.${BODY_CLASS} .page-content,
        body.${BODY_CLASS} #page-content,
        body.${BODY_CLASS} #app-content {
            padding: 0 !important;
            margin: 0 !important;
            max-width: 100% !important;
            width: 100% !important;
            height: 100vh !important;
            overflow: hidden !important;
        }

        body.${BODY_CLASS} .gc-video-layout {
            height: 100vh !important;
        }

        /* Bubbles + Pillen */
        body.${BODY_CLASS} #gl-agent-bubble-wrap,
        body.${BODY_CLASS} .gl-bubble-btn,
        body.${BODY_CLASS} .gl-bubble-panel,
        body.${BODY_CLASS} #ba-feature-wrap,
        body.${BODY_CLASS} #ba-back-btn,
        body.${BODY_CLASS} .ba-circle-feat,
        body.${BODY_CLASS} .ba-panel,
        body.${BODY_CLASS} .ba-home,
        body.${BODY_CLASS} #ba-home-messages,
        body.${BODY_CLASS} #ba-feat-circle,
        body.${BODY_CLASS} .gl-bubble,
        body.${BODY_CLASS} .gl-bubble-fab,
        body.${BODY_CLASS} .gl-bubble-launcher,
        body.${BODY_CLASS} .agent-bubble,
        body.${BODY_CLASS} .member-agent-bubble,
        body.${BODY_CLASS} #member-agent-bubble,
        body.${BODY_CLASS} #agent-bubble,
        body.${BODY_CLASS} .bubble-fab,
        body.${BODY_CLASS} .bubble-pill,
        body.${BODY_CLASS} [class*="bubble-launch"],
        body.${BODY_CLASS} [id*="bubble-launch"],
        body.${BODY_CLASS} #gl-ai-footer-link,
        body.${BODY_CLASS} .ai-footer-link,
        body.${BODY_CLASS} .ai-footer-link-floating,
        body.${BODY_CLASS} .ai-notice-banner,
        body.${BODY_CLASS} .ai-notice,
        body.${BODY_CLASS} .ki-hinweis-pill,
        body.${BODY_CLASS} [class*="ki-hinweis"],
        body.${BODY_CLASS} [class*="zur-bubble"] {
            display: none !important;
            visibility: hidden !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }

        body.${BODY_CLASS} { overflow: hidden !important; }
        `;
        document.head.appendChild(s);
    }

    function isCoachingRoom() {
        return /^\/group-coaching\/\d+/.test(location.pathname);
    }

    function patchBubbleAgent() {
        if (typeof BubbleAgent === 'undefined' || BubbleAgent._gcRoomPatched) return;
        BubbleAgent._gcRoomPatched = true;
        const _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);
        BubbleAgent.checkRoute = async function() {
            if (isCoachingRoom()) { this.destroy(); return; }
            return _origCheckRoute();
        };
    }

    function killBubbles() {
        const ids = [
            'gl-agent-bubble-wrap',
            'ba-feature-wrap',
            'ba-back-btn',
            'ba-feat-circle',
            'gl-ai-footer-link',
            'member-agent-bubble',
            'agent-bubble',
        ];
        ids.forEach(id => document.getElementById(id)?.remove());

        // Klassen-basierte Cleanup
        document.querySelectorAll('.ai-footer-link-floating, .ai-notice-banner').forEach(el => el.remove());

        if (typeof BubbleAgent !== 'undefined') { try { BubbleAgent.destroy(); } catch(_) {} }
        if (typeof AgentBubble !== 'undefined') { try { AgentBubble.destroy(); } catch(_) {} }
    }

    function applyState() {
        if (isCoachingRoom()) {
            document.body.classList.add(BODY_CLASS);
            killBubbles();
        } else {
            document.body.classList.remove(BODY_CLASS);
        }
    }

    injectCss();
    applyState();
    patchBubbleAgent();

    [50, 200, 600, 1500, 3000].forEach(t => setTimeout(patchBubbleAgent, t));

    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(applyState);
    }
    window.addEventListener('popstate', applyState);

    // member-ai-disclaimer.js läuft alle 2.5s und re-injected die Pille → wir killen alle 1s
    setInterval(() => { if (isCoachingRoom()) killBubbles(); }, 1000);

    let lastPath = location.pathname;
    setInterval(() => {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            applyState();
        }
    }, 500);

    console.log('[gc-room-fullscreen] v1.2 ready');
})();
