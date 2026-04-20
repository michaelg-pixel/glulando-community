/**
 * glulando — Admin Feature Gate Sidebar v1.2
 * v1.2: + ROUTE_MAP: /admin/courses, /admin/course, /admin/course-editor, /admin/quizzes
 *         (waren bisher nicht gemappt → video_courses Feature wurde nicht erzwungen)
 * v1.1: KRITISCHER HOTFIX - tryAgain-Loop mit Timeout, sonst rödelt die Seite
 *       ewig wenn AdminFeatures nie lädt (z.B. Cross-Subdomain Auth-Lücke).
 *       + robustere role-Checks (member/nicht-eingeloggt → Bypass)
 *
 * Modifiziert die Admin-Sidebar nachtraeglich:
 *  - Fuer jeden Menuepunkt der einem gesperrten Feature entspricht:
 *    - 🔒-Icon voranstellen
 *    - Onclick abfangen → Upgrade-Modal via AdminFeatures.showUpgrade()
 *
 * Zusaetzlich: Route-Interceptor - wenn User direkt auf eine gesperrte URL
 * navigiert (Tipp-Eingabe, Bookmark), zeigt Upgrade-Screen statt 404.
 */

(function() {
    'use strict';

    // ═══════════════════════════════════════════════════
    // ROUTE → FEATURE Mapping
    // ═══════════════════════════════════════════════════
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
        // v1.2: Video-Kurse
        '/admin/courses':         'video_courses',
        '/admin/course':          'video_courses',
        '/admin/course-editor':   'video_courses',
        '/admin/quizzes':         'video_courses',
    };

    function featureForHref(href) {
        if (!href) return null;
        let best = null, bestLen = 0;
        for (const prefix in ROUTE_MAP) {
            if (href === prefix || href.startsWith(prefix + '/')) {
                if (prefix.length > bestLen) {
                    best = ROUTE_MAP[prefix];
                    bestLen = prefix.length;
                }
            }
        }
        return best;
    }

    function _isSuperAdmin() {
        return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin';
    }

    function _isAdmin() {
        return typeof State !== 'undefined' && State.user
            && (State.user.role === 'admin' || State.user.role === 'superadmin');
    }

    // ═══════════════════════════════════════════════════
    // SIDEBAR PATCH
    // ═══════════════════════════════════════════════════

    function patchLink(link) {
        if (link.dataset.featGated === '1' || link.dataset.featGated === '0') return;
        const href = link.getAttribute('href');
        if (!href || !href.startsWith('/admin/')) return;

        const featureKey = featureForHref(href);
        if (!featureKey) return;

        if (!window.AdminFeatures || !window.AdminFeatures.isLoaded()) {
            link.dataset.featGatePending = featureKey;
            return;
        }

        // SuperAdmin + Lifetime sehen keine Locks
        if (_isSuperAdmin()) { link.dataset.featGated = '0'; return; }

        if (window.AdminFeatures.has(featureKey)) {
            link.dataset.featGated = '0';
            return;
        }

        // GESPERRT
        link.dataset.featGated = '1';
        link.dataset.featKey = featureKey;

        if (!link.querySelector('.feat-lock-icon')) {
            const lockSpan = document.createElement('span');
            lockSpan.className = 'feat-lock-icon';
            lockSpan.textContent = '🔒 ';
            lockSpan.style.cssText = 'font-size:11px;margin-right:2px;opacity:0.8;';
            link.insertBefore(lockSpan, link.firstChild);
        }
        link.style.opacity = '0.72';

        link.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (window.AdminFeatures && window.AdminFeatures.showUpgrade) {
                window.AdminFeatures.showUpgrade(featureKey);
            }
        }, true);
    }

    function scanSidebar() {
        document.querySelectorAll('.sidebar-nav a[data-link]').forEach(patchLink);
    }

    function rescanPending() {
        if (!window.AdminFeatures || !window.AdminFeatures.isLoaded()) return;
        document.querySelectorAll('[data-feat-gate-pending]').forEach(link => {
            delete link.dataset.featGatePending;
            delete link.dataset.featGated;
            patchLink(link);
        });
        scanSidebar();
    }

    // ═══════════════════════════════════════════════════
    // ROUTE-INTERCEPTOR — MIT TIMEOUT (v1.1 Hotfix!)
    // ═══════════════════════════════════════════════════

    const GATE_MAX_WAIT_MS = 2000; // Max 2 Sekunden auf AdminFeatures warten

    function patchRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(patchRouter, 300);
            return;
        }
        if (Router._featGatePatched) return;
        Router._featGatePatched = true;

        const origResolve = Router.resolve.bind(Router);
        Router.resolve = async function() {
            const path = location.pathname;

            // BYPASS 1: SuperAdmin sieht alles
            if (_isSuperAdmin()) return origResolve();

            // BYPASS 2: Nicht Admin-Route
            if (!path.startsWith('/admin/')) return origResolve();

            // BYPASS 3: Kein Feature-Mapping fuer diese Route
            const featureKey = featureForHref(path);
            if (!featureKey) return origResolve();

            // BYPASS 4: Nicht eingeloggt oder kein Admin (sollte Router selbst handhaben)
            if (!_isAdmin()) return origResolve();

            // AdminFeatures bereits geladen? → sofort entscheiden
            if (window.AdminFeatures && window.AdminFeatures.isLoaded()) {
                return _interceptOrPass(featureKey, origResolve);
            }

            // WARTEN mit HARTEM TIMEOUT (sonst rödelt die Seite endlos)
            return new Promise((resolve) => {
                const startTime = Date.now();
                const tryAgain = () => {
                    if (window.AdminFeatures && window.AdminFeatures.isLoaded()) {
                        _interceptOrPass(featureKey, origResolve).then(resolve);
                        return;
                    }
                    if (Date.now() - startTime >= GATE_MAX_WAIT_MS) {
                        // Timeout — einfach durchlassen statt ewig rödeln
                        console.warn('[feat-gate] Timeout beim Warten auf AdminFeatures, bypass:', featureKey);
                        origResolve().then(resolve).catch(resolve);
                        return;
                    }
                    setTimeout(tryAgain, 150);
                };
                tryAgain();
            });
        };
    }

    async function _interceptOrPass(featureKey, origResolve) {
        try {
            if (window.AdminFeatures.has(featureKey)) {
                return origResolve();
            }
            const app = document.getElementById('app');
            if (app && typeof Layout !== 'undefined' && Layout.shell) {
                app.innerHTML = Layout.shell();
                if (Layout.bindEvents) Layout.bindEvents();
            }
            window.AdminFeatures.showLockedPage(featureKey);
            setTimeout(scanSidebar, 100);
        } catch (e) {
            console.warn('[feat-gate] intercept fehler:', e);
            return origResolve();
        }
    }

    // ═══════════════════════════════════════════════════
    // BOOT
    // ═══════════════════════════════════════════════════

    function boot() {
        try {
            scanSidebar();

            if (typeof MutationObserver !== 'undefined') {
                const obs = new MutationObserver(() => scanSidebar());
                obs.observe(document.body, { childList: true, subtree: true });
            }

            document.addEventListener('adminFeaturesLoaded', () => {
                setTimeout(rescanPending, 50);
            });

            patchRouter();
        } catch (e) {
            console.warn('[feat-gate-sidebar] boot fehler:', e);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(boot, 500));
    } else {
        setTimeout(boot, 500);
    }
})();
