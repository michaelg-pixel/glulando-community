/**
 * glulando — Feature Gate Fix v1.1 (28.04.2026)
 *
 * v1.1: FIX Sidebar/Rail fehlt bei direktem Aufruf von gesperrten Routes
 *       Trigger window.AdminRail.inject() explizit nach renderShellAndLock,
 *       weil Router.resolve fuer Locked-Pages NICHT zu baseResolve() fuehrt
 *       und damit der Rail-Hook (admin-layout-rail.js) nie ausgefuehrt wird.
 *
 * Behebt zwei Bugs im Zusammenspiel mit admin-feature-gate-sidebar.js:
 *
 * Bug A: Seitentimeout-Bypass
 *   Wenn /features/my > 2s braucht, wurde die gated Route bypassed und
 *   der echte Seiteninhalt gerendert. Damit war die Sperre faktisch
 *   aushebelbar (z.B. via popstate/Back-Button beim ersten Load).
 *
 * Bug B: Sidebar-/Layout-Verlust auf Locked-Page
 *   Bei Locked-Page wurde Router.current nicht gesetzt und bindEvents()
 *   ohne setTitle() → Mobile-Topbar-Titel leer, State.sidebarOpen
 *   wurde nicht zurueckgesetzt, scanSidebar verpasste Re-Renders.
 *
 * Strategie:
 *   - Timeout wird auf 8s erhoeht + ein forcierter Refresh-Versuch
 *   - Faellt Refresh fehl -> Locked-Page zeigen (NICHT mehr bypass!)
 *   - Router.current + Layout.setTitle korrekt setzen
 *   - Nach Locked-Render: Sidebar + Topbar zwangsweise neu scannen
 *   - v1.1: Icon-Rail (admin-layout-rail.js) explizit triggern
 *
 * Dieses Patch laeuft NACH admin-feature-gate-sidebar.js und
 * ueberschreibt dort den Router.resolve-Wrapper erneut.
 */

(function () {
    'use strict';

    const WAIT_MAX_MS = 8000;  // 8s statt 2s
    const POLL_MS     = 120;

    const ROUTE_MAP = {
        '/admin/funnels':         'funnel_builder',
        '/admin/funnel':          'funnel_builder',
        '/admin/landing-pages':   'page_builder',
        '/admin/landing-editor':  'page_builder',
        '/admin/lp-builder':      'page_builder',
        '/admin/vsls':            'vsl',
        '/admin/vsl':             'vsl',
        '/admin/webinars':        'webinars',
        '/admin/webinar':         'webinars',
        '/admin/booking':         'smart_booking',
        '/admin/coaching':        'coaching_1on1',
        '/admin/group-coaching':  'group_coaching',
        '/admin/analytics':       'analytics',
        '/admin/contentflow':     'contentflow',
        '/admin/content':         'contentflow',
        '/admin/content-calendar':'contentflow',
        '/admin/rag':             'rag_knowledge',
        '/admin/gamification':    'gamification',
        '/admin/push':            'push_notifications',
        '/admin/telephony':       'telephony',
        '/admin/autopilot':       'auto_pilot',
        '/admin/affiliate':       'affiliate_system',
        '/admin/launch-content':  'launch_content',
        '/admin/launch':          'launch_content',
        '/admin/coach-profile':   'premium_coach_profile',
        '/admin/coach-avatar':    'premium_coach_profile',
        '/admin/avatar':          'premium_coach_profile',
    };

    function featureForHref(href) {
        if (!href) return null;
        let best = null, bestLen = 0;
        for (const p in ROUTE_MAP) {
            if (href === p || href.startsWith(p + '/')) {
                if (p.length > bestLen) { best = ROUTE_MAP[p]; bestLen = p.length; }
            }
        }
        return best;
    }

    function isSuperAdmin() {
        return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin';
    }
    function isAdmin() {
        return typeof State !== 'undefined' && State.user &&
            (State.user.role === 'admin' || State.user.role === 'superadmin');
    }

    function waitForFeatures() {
        return new Promise((resolve) => {
            if (window.AdminFeatures && window.AdminFeatures.isLoaded()) {
                return resolve(true);
            }
            // Einmal forciert refreshen falls noch nicht geladen
            try { if (window.AdminFeatures && window.AdminFeatures.refresh) window.AdminFeatures.refresh(); } catch (e) {}

            const start = Date.now();
            const iv = setInterval(() => {
                if (window.AdminFeatures && window.AdminFeatures.isLoaded()) {
                    clearInterval(iv); resolve(true); return;
                }
                if (Date.now() - start >= WAIT_MAX_MS) {
                    clearInterval(iv); resolve(false); // nichts mehr bypassen!
                }
            }, POLL_MS);
        });
    }

    function renderShellAndLock(featureKey) {
        try {
            const app = document.getElementById('app');
            if (app && typeof Layout !== 'undefined' && Layout.shell) {
                app.innerHTML = Layout.shell();
                if (Layout.bindEvents) Layout.bindEvents();
            }
            if (typeof Layout !== 'undefined' && Layout.setTitle) {
                Layout.setTitle('Feature gesperrt');
            }
            if (typeof State !== 'undefined') State.sidebarOpen = false;
            if (window.AdminFeatures && window.AdminFeatures.showLockedPage) {
                window.AdminFeatures.showLockedPage(featureKey);
            }
            // Router.current synchronisieren, damit active-Highlight korrekt ist
            if (typeof Router !== 'undefined') Router.current = location.pathname;
            // Sidebar-Links erneut scannen, damit Schloss-Icons sitzen
            setTimeout(() => {
                document.querySelectorAll('.sidebar-nav a[data-link]').forEach(a => {
                    // Flags entfernen damit der Scanner neu ansetzt
                    delete a.dataset.featGated;
                    delete a.dataset.featGatePending;
                });
                document.dispatchEvent(new CustomEvent('adminFeaturesLoaded'));
            }, 60);
            // v1.1: Icon-Rail explizit triggern (Rail-Hook laeuft sonst nicht,
            // weil baseResolve() bei Locked-Pages NICHT aufgerufen wird).
            // Doppel-Trigger fuer Robustheit (Rail patched evtl. spaeter als wir).
            const triggerRail = () => {
                if (window.AdminRail && window.AdminRail.inject) {
                    try { window.AdminRail.inject(); } catch (e) {}
                }
            };
            setTimeout(triggerRail, 30);
            setTimeout(triggerRail, 250);
            setTimeout(triggerRail, 700);
        } catch (e) {
            console.warn('[feat-gate-fix] render lock error:', e);
        }
    }

    function patchRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(patchRouter, 250);
            return;
        }
        if (Router._featGateFixPatched) return;
        Router._featGateFixPatched = true;

        // Aktuellen (evtl. bereits gepatchten) resolve als Basis verwenden
        const baseResolve = Router.resolve.bind(Router);

        Router.resolve = async function () {
            const path = location.pathname;

            if (isSuperAdmin())            return baseResolve();
            if (!path.startsWith('/admin/')) return baseResolve();
            if (!isAdmin())                return baseResolve();

            const featureKey = featureForHref(path);
            if (!featureKey)               return baseResolve();

            const loaded = await waitForFeatures();

            // Kein Bypass: wenn Features nicht geladen, sicher sperren
            if (!loaded) {
                renderShellAndLock(featureKey);
                return;
            }

            if (window.AdminFeatures.has(featureKey)) {
                return baseResolve();
            }
            renderShellAndLock(featureKey);
        };
    }

    // popstate (Browser zurueck/vor) geht ueber Router.resolve -> bereits abgedeckt,
    // aber wir fangen trotzdem an, sobald Router da ist.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(patchRouter, 600));
    } else {
        setTimeout(patchRouter, 600);
    }
})();
