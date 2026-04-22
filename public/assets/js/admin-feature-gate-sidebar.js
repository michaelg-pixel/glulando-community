/**
 * glulando — Admin Feature Gate Sidebar v1.3
 * v1.3: FIX sidebar wird ausgeblendet wenn Feature gesperrt ist.
 *       _interceptOrPass baut Shell nur neu wenn #page-content fehlt.
 * v1.2: + ROUTE_MAP: /admin/courses, /admin/course, /admin/course-editor, /admin/quizzes
 * v1.1: KRITISCHER HOTFIX - tryAgain-Loop mit Timeout
 */

(function() {
    'use strict';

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
    // ROUTE-INTERCEPTOR
    // ═══════════════════════════════════════════════════

    const GATE_MAX_WAIT_MS = 2000;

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

            if (_isSuperAdmin()) return origResolve();
            if (!path.startsWith('/admin/')) return origResolve();

            const featureKey = featureForHref(path);
            if (!featureKey) return origResolve();

            if (!_isAdmin()) return origResolve();

            if (window.AdminFeatures && window.AdminFeatures.isLoaded()) {
                return _interceptOrPass(featureKey, origResolve);
            }

            return new Promise((resolve) => {
                const startTime = Date.now();
                const tryAgain = () => {
                    if (window.AdminFeatures && window.AdminFeatures.isLoaded()) {
                        _interceptOrPass(featureKey, origResolve).then(resolve);
                        return;
                    }
                    if (Date.now() - startTime >= GATE_MAX_WAIT_MS) {
                        console.warn('[feat-gate] Timeout, bypass:', featureKey);
                        origResolve().then(resolve).catch(resolve);
                        return;
                    }
                    setTimeout(tryAgain, 150);
                };
                tryAgain();
            });
        };
    }

    // v1.3: Shell nur neu aufbauen wenn #page-content nicht existiert
    async function _interceptOrPass(featureKey, origResolve) {
        try {
            if (window.AdminFeatures.has(featureKey)) {
                return origResolve();
            }

            // Sidebar bleibt erhalten wenn #page-content schon da ist
            if (!document.getElementById('page-content')) {
                const app = document.getElementById('app');
                if (app && typeof Layout !== 'undefined' && Layout.shell) {
                    app.innerHTML = Layout.shell();
                    if (Layout.bindEvents) Layout.bindEvents();
                }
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
