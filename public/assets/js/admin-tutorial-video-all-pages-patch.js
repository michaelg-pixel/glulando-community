/**
 * admin-tutorial-video-all-pages-patch.js v2.2
 * v2.2: FIX Banner fehlt manchmal bei Navigation (Refresh erforderlich).
 *       Ursache: MutationObserver war an altem #page-content gebunden,
 *       der bei Route-Wechsel ersetzt wurde -> Observer tot.
 *       + Router.resolve-Hook re-attached Observer + staffelt tryInject
 *         (50/300/800/1500ms) nach jedem Routing.
 *       + startObserver() ist idempotent ueber dataset-Flag.
 * v2.1: State-Watcher (wartet auf State.user statt nur Retry-Timeout),
 *       laengerer Retry-Loop (20x = 12s), route-change triggert Re-Inject
 *       wenn Banner beim Page-Re-Render verloren ging.
 * v2.0: MutationObserver statt Router-Hook
 * v1.1: Initial-Trigger
 *
 * Haengt `initAdminTutorialBanner()` an JEDEN Admin-Seitenaufruf ein.
 * Beobachtet #page-content per MutationObserver und injiziert Banner
 * wenn neuer Content geladen wurde.
 *
 * Locked-Pages werden NICHT beruehrt - dort greift
 * admin-feature-gate-tutorial-video-patch.js (mit Auto-Expand + Sales-CTA).
 */
(function () {
    'use strict';

    const LOG_PREFIX = '[tv-banner]';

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

    function featureForPath(path) {
        let best = null, bestLen = 0;
        for (const p in ROUTE_MAP) {
            if (path === p || path.startsWith(p + '/')) {
                if (p.length > bestLen) { best = ROUTE_MAP[p]; bestLen = p.length; }
            }
        }
        return best;
    }

    function isLocked(path) {
        const feat = featureForPath(path);
        if (!feat) return false;
        if (!window.AdminFeatures || !window.AdminFeatures.has) return false;
        if (window.AdminFeatures.isLoaded && !window.AdminFeatures.isLoaded()) return false;
        return !window.AdminFeatures.has(feat);
    }

    function isAdminContext() {
        return typeof State !== 'undefined' && State.user &&
               ['admin', 'superadmin'].includes(State.user.role);
    }

    let injectLock = false;

    async function tryInject(source) {
        if (injectLock) return;
        const path = location.pathname;
        if (!path.startsWith('/admin')) return;
        if (!isAdminContext()) return;
        if (isLocked(path)) return;

        const el = document.getElementById('page-content');
        if (!el) return;
        if (!el.children || el.children.length === 0) return; // leer -> warten
        if (el.querySelector('#tutorial-video-banner')) return;
        if (typeof initAdminTutorialBanner !== 'function') return;

        injectLock = true;
        try {
            await initAdminTutorialBanner(el);
        } catch (e) {
            console.warn(LOG_PREFIX, 'inject failed', e);
        } finally {
            injectLock = false;
        }
    }

    // Strategie 1: MutationObserver auf #page-content (feuert bei jedem Content-Change)
    // Idempotent ueber dataset-Flag - kann mehrfach aufgerufen werden,
    // attached aber nur einmal pro DOM-Element. Bei Re-Render mit neuem
    // #page-content wird auf dem neuen Element neu attached.
    function startObserver() {
        const target = document.getElementById('page-content');
        if (!target) {
            setTimeout(startObserver, 300);
            return;
        }
        if (target.dataset.tvObserverAttached === '1') return;
        target.dataset.tvObserverAttached = '1';

        const obs = new MutationObserver(() => {
            clearTimeout(target._tvDebounce);
            target._tvDebounce = setTimeout(() => tryInject('observer'), 250);
        });
        obs.observe(target, { childList: true, subtree: false });

        tryInject('initial');
    }

    // Strategie 2: popstate (Back-Button)
    function hookNavigation() {
        window.addEventListener('popstate', () => {
            triggerForRoute('popstate');
        });
    }

    // Strategie 3: Retry-Loop (12s - manche Pages rendern nach mehreren API-Calls)
    function retryLoop() {
        let tries = 0;
        const iv = setInterval(() => {
            tries++;
            tryInject('retry-' + tries);
            if (tries >= 20) clearInterval(iv);
        }, 600);
    }

    // Strategie 4: State-Watcher
    function waitForState() {
        if (isAdminContext()) {
            setTimeout(() => tryInject('state-ready'), 100);
            return;
        }
        let tries = 0;
        const iv = setInterval(() => {
            tries++;
            if (isAdminContext()) {
                clearInterval(iv);
                setTimeout(() => tryInject('state-ready'), 100);
                return;
            }
            if (tries >= 60) clearInterval(iv); // 30s max
        }, 500);
    }

    // v2.2: Nach jedem Routing -> Observer re-attachen + gestaffelt versuchen
    function triggerForRoute(source) {
        // Mehrere Versuche, falls Page asynchron rendert (API-Calls)
        [50, 300, 800, 1500].forEach(function (delay) {
            setTimeout(function () {
                startObserver();
                tryInject(source + '-' + delay);
            }, delay);
        });
    }

    // Strategie 5 (v2.2): Router.resolve-Hook
    function hookRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(hookRouter, 250);
            return;
        }
        if (Router._tvBannerHooked) return;
        Router._tvBannerHooked = true;

        const baseResolve = Router.resolve.bind(Router);
        Router.resolve = async function () {
            await baseResolve();
            triggerForRoute('router-resolve');
        };
    }

    function boot() {
        startObserver();
        hookNavigation();
        waitForState();
        retryLoop();
        // v2.2: Router-Hook mit kleiner Verzoegerung, damit andere Patches
        // (z.B. admin-feature-gate-fix) zuerst ihren Wrapper setzen koennen.
        setTimeout(hookRouter, 800);
        window.__tvBannerPatchLoaded = '2.2';
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
