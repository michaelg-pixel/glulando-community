/**
 * gc-room-fullscreen.js v1.0
 *
 * Coaching-Raum (/group-coaching/{id}) nutzt volle Breite + versteckt alle
 * Sidebars, Bubbles und Hinweis-Pills. Der Raum braucht den ganzen Bildschirm.
 *
 * Setzt body.gc-room-active wenn URL passt, removed beim Verlassen.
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
            height: calc(100vh) !important;
            overflow: hidden !important;
        }

        /* Stage-Höhe an Vollbild anpassen (kein Topbar mehr) */
        body.${BODY_CLASS} .gc-video-layout {
            height: 100vh !important;
        }

        /* Alle KI-Bubbles + Hinweis-Pills auf dieser Seite verstecken */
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
        body.${BODY_CLASS} [class*="zur-bubble"],
        body.${BODY_CLASS} a[href*="bubble"],
        body.${BODY_CLASS} button[onclick*="bubble"] {
            display: none !important;
        }

        /* Body-Scroll lock */
        body.${BODY_CLASS} { overflow: hidden !important; }
        `;
        document.head.appendChild(s);
    }

    function isCoachingRoom() {
        return /^\/group-coaching\/\d+/.test(location.pathname);
    }

    function applyState() {
        if (isCoachingRoom()) {
            document.body.classList.add(BODY_CLASS);
        } else {
            document.body.classList.remove(BODY_CLASS);
        }
    }

    injectCss();
    applyState();

    // Bei Route-Wechsel (SPA)
    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(applyState);
    }
    window.addEventListener('popstate', applyState);

    // Fallback: Pfad-Polling (für initial-load oder Edge-Cases)
    let lastPath = location.pathname;
    setInterval(() => {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            applyState();
        }
    }, 500);

    console.log('[gc-room-fullscreen] v1.0 ready');
})();
