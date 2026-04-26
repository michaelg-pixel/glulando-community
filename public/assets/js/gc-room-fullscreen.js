/**
 * gc-room-fullscreen.js v1.1
 *
 * Coaching-Raum (/group-coaching/{id}) nutzt volle Breite + versteckt alle
 * Sidebars, Bubbles und Hinweis-Pills. Der Raum braucht den ganzen Bildschirm.
 *
 * v1.1: + BubbleAgent.checkRoute Override + member-agent-bubble-v2 IDs
 *       (#ba-feature-wrap, #ba-back-btn) + AgentBubble.destroy()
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
        /* Sidebar + Topbar weg */
        body.${BODY_CLASS} .sidebar,
        body.${BODY_CLASS} .sidebar-backdrop,
        body.${BODY_CLASS} .topbar,
        body.${BODY_CLASS} #sidebar,
        body.${BODY_CLASS} #sidebar-backdrop {
            display: none !important;
        }

        /* Layout-Container voll ausdehnen */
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

        /* === ALLE Bubble-Elemente verstecken === */
        /* member-agent-bubble.js v1.9 (alte API) */
        body.${BODY_CLASS} #gl-agent-bubble-wrap,
        body.${BODY_CLASS} .gl-bubble-btn,
        body.${BODY_CLASS} .gl-bubble-panel,
        /* member-agent-bubble-v2.js v4.5 (neue API) */
        body.${BODY_CLASS} #ba-feature-wrap,
        body.${BODY_CLASS} #ba-back-btn,
        body.${BODY_CLASS} .ba-circle-feat,
        body.${BODY_CLASS} .ba-panel,
        body.${BODY_CLASS} .ba-home,
        body.${BODY_CLASS} #ba-home-messages,
        body.${BODY_CLASS} #ba-feat-circle,
        /* generic Bubble-Klassen */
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

    /**
     * BubbleAgent.checkRoute aktiv überschreiben — die /group-coaching/{id}
     * Route soll als "isHidden" gelten, sodass die Bubble destroyed wird.
     */
    function patchBubbleAgent() {
        if (typeof BubbleAgent === 'undefined' || BubbleAgent._gcRoomPatched) return;
        BubbleAgent._gcRoomPatched = true;

        const _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);
        BubbleAgent.checkRoute = async function() {
            if (isCoachingRoom()) {
                this.destroy();
                return;
            }
            return _origCheckRoute();
        };
    }

    /**
     * AgentBubble (v1.x von member-agent-bubble.js) auch patchen
     */
    function patchAgentBubble() {
        if (typeof AgentBubble === 'undefined' || AgentBubble._gcRoomPatched) return;
        AgentBubble._gcRoomPatched = true;
    }

    /**
     * Beim Betreten der Coaching-Raum-Seite alle existierenden Bubble-DOM-Nodes
     * sofort entfernen (für den Fall dass sie schon existieren).
     */
    function killBubbles() {
        const ids = [
            'gl-agent-bubble-wrap',
            'ba-feature-wrap',
            'ba-back-btn',
            'ba-feat-circle',
            'member-agent-bubble',
            'agent-bubble',
        ];
        ids.forEach(id => document.getElementById(id)?.remove());

        if (typeof BubbleAgent !== 'undefined') {
            try { BubbleAgent.destroy(); } catch(_) {}
        }
        if (typeof AgentBubble !== 'undefined') {
            try { AgentBubble.destroy(); } catch(_) {}
        }
    }

    function applyState() {
        if (isCoachingRoom()) {
            document.body.classList.add(BODY_CLASS);
            killBubbles();
        } else {
            document.body.classList.remove(BODY_CLASS);
        }
    }

    function tryPatchAgents() {
        patchBubbleAgent();
        patchAgentBubble();
    }

    injectCss();
    applyState();
    tryPatchAgents();

    // BubbleAgent kann später geladen werden — mehrfach versuchen
    [50, 200, 600, 1500, 3000].forEach(t => setTimeout(tryPatchAgents, t));

    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(applyState);
    }
    window.addEventListener('popstate', applyState);

    // Periodischer Bubble-Killer auf Coaching-Page (falls trotzdem rendert)
    setInterval(() => {
        if (isCoachingRoom()) killBubbles();
    }, 1000);

    // Pfad-Polling
    let lastPath = location.pathname;
    setInterval(() => {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            applyState();
        }
    }, 500);

    console.log('[gc-room-fullscreen] v1.1 ready');
})();
