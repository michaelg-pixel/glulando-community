/**
 * admin-tutorial-video-all-pages-patch.js v1.0
 *
 * Haengt `initAdminTutorialBanner()` an JEDEN Admin-Seitenaufruf ein.
 * Zeigt das Tutorial-Video oben als ausklappbares Banner (Standard: zugeklappt).
 *
 * Locked-Pages werden NICHT beruehrt - dort greift
 * admin-feature-gate-tutorial-video-patch.js (mit Auto-Expand + Sales-CTA).
 *
 * Hook: Router.resolve (wrap nach feature-gate-fix).
 */
(function () {
    'use strict';

    // Spiegel zu admin-feature-gate-fix.js damit wir Locked-Pages erkennen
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

    async function injectBannerIfNeeded() {
        const path = location.pathname;
        // Nur fuer Admin-Routen (weder /member noch /superadmin)
        if (!path.startsWith('/admin')) return;
        if (!isAdminContext()) return;
        // Locked-Pages haben eigenen Patch mit Sales-Preview
        if (isLocked(path)) return;

        const el = document.getElementById('page-content');
        if (!el) return;
        // Schon eingefuegt oder Injection laeuft? -> Skip
        if (el.querySelector('#tutorial-video-banner')) return;
        if (el.dataset.tvInjecting === '1') return;

        if (typeof initAdminTutorialBanner !== 'function') return;

        el.dataset.tvInjecting = '1';
        try {
            await initAdminTutorialBanner(el);
        } catch (e) {
            // Silent fail - kein Video konfiguriert oder API-Fehler
        } finally {
            delete el.dataset.tvInjecting;
        }
    }

    function patchRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(patchRouter, 250);
            return;
        }
        if (Router._tutorialVideoAllPagesPatched) return;
        Router._tutorialVideoAllPagesPatched = true;

        const base = Router.resolve.bind(Router);
        Router.resolve = async function () {
            const r = await base();
            // Kurze Verzoegerung bis DOM stabil ist (manche Seiten rendern async nach)
            setTimeout(injectBannerIfNeeded, 150);
            return r;
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(patchRouter, 800));
    } else {
        setTimeout(patchRouter, 800);
    }
})();
