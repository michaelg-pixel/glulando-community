/**
 * glulando — Admin Feature Gate Sidebar v1.0
 *
 * Modifiziert die Admin-Sidebar nachtraeglich:
 *  - Fuer jeden Menuepunkt der einem gesperrten Feature entspricht:
 *    - 🔒-Icon voranstellen
 *    - Onclick abfangen → Upgrade-Modal via AdminFeatures.showUpgrade()
 *    - Link-Ziel auf # aendern (verhindert Navigation)
 *
 * Zusaetzlich: Route-Interceptor - wenn User direkt auf eine gesperrte URL
 * navigiert (Tipp-Eingabe, Bookmark), zeigt Upgrade-Screen statt 404.
 *
 * Route-Feature-Mapping: unten im ROUTE_MAP Objekt.
 */

(function() {
    'use strict';

    // ═══════════════════════════════════════════════════
    // ROUTE → FEATURE Mapping
    // ═══════════════════════════════════════════════════
    // Alles was hier NICHT gelistet ist, gilt als "immer frei".
    // Prefixe zuerst - wird mit startsWith geprueft.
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
        // Longest-prefix-match - laengster Prefix gewinnt
        let best = null;
        let bestLen = 0;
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

    function patchLink(link) {
        if (link.dataset.featGated === '1') return;
        const href = link.getAttribute('href');
        if (!href || !href.startsWith('/admin/')) return;

        const featureKey = featureForHref(href);
        if (!featureKey) return;

        // AdminFeatures noch nicht geladen? Markieren & spaeter erneut
        if (!window.AdminFeatures || !window.AdminFeatures.isLoaded()) {
            link.dataset.featGatePending = featureKey;
            return;
        }

        if (window.AdminFeatures.has(featureKey)) {
            // Freigeschaltet - nichts tun, aber markieren dass geprueft
            link.dataset.featGated = '0';
            return;
        }

        // GESPERRT
        link.dataset.featGated = '1';
        link.dataset.featKey = featureKey;

        // Lock-Icon vor dem Label einfuegen (wenn nicht schon da)
        if (!link.querySelector('.feat-lock-icon')) {
            const lockSpan = document.createElement('span');
            lockSpan.className = 'feat-lock-icon';
            lockSpan.textContent = '🔒 ';
            lockSpan.style.cssText = 'font-size:11px;margin-right:2px;opacity:0.8;';
            link.insertBefore(lockSpan, link.firstChild);
        }

        // Opacity leicht reduzieren
        link.style.opacity = '0.72';

        // Click intercepten
        link.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (window.AdminFeatures && window.AdminFeatures.showUpgrade) {
                window.AdminFeatures.showUpgrade(featureKey);
            }
        }, true);
    }

    function scanSidebar() {
        const links = document.querySelectorAll('.sidebar-nav a[data-link]');
        links.forEach(patchLink);
    }

    function rescanPending() {
        if (!window.AdminFeatures || !window.AdminFeatures.isLoaded()) return;
        document.querySelectorAll('[data-feat-gate-pending]').forEach(link => {
            delete link.dataset.featGatePending;
            delete link.dataset.featGated; // re-evaluate
            patchLink(link);
        });
        scanSidebar();
    }

    // ═══════════════════════════════════════════════════
    // ROUTE-INTERCEPTOR — wenn Admin per URL direkt auf gesperrte Route
    // ═══════════════════════════════════════════════════

    function patchRouter() {
        if (typeof Router === 'undefined' || !Router.resolve || Router._featGatePatched) {
            if (typeof Router !== 'undefined' && !Router._featGatePatched) return;
            setTimeout(patchRouter, 300);
            return;
        }

        const origResolve = Router.resolve.bind(Router);
        Router._featGatePatched = true;
        Router.resolve = async function() {
            const path = location.pathname;
            // SuperAdmin bypasst alles
            if (typeof State !== 'undefined' && State.user && State.user.role === 'superadmin') {
                return origResolve();
            }
            // Nur Admin-Routes gaten
            if (!path.startsWith('/admin/')) return origResolve();

            const featureKey = featureForHref(path);
            if (!featureKey) return origResolve();

            // Warten bis AdminFeatures geladen
            if (!window.AdminFeatures || !window.AdminFeatures.isLoaded()) {
                return new Promise((resolve) => {
                    const tryAgain = () => {
                        if (window.AdminFeatures && window.AdminFeatures.isLoaded()) {
                            _interceptOrPass(featureKey, origResolve).then(resolve);
                        } else setTimeout(tryAgain, 200);
                    };
                    tryAgain();
                });
            }

            return _interceptOrPass(featureKey, origResolve);
        };
    }

    async function _interceptOrPass(featureKey, origResolve) {
        if (window.AdminFeatures.has(featureKey)) {
            return origResolve();
        }
        // Gesperrt - Shell rendern + Locked-Page anzeigen
        const app = document.getElementById('app');
        if (app && typeof Layout !== 'undefined' && Layout.shell) {
            app.innerHTML = Layout.shell();
            if (Layout.bindEvents) Layout.bindEvents();
        }
        window.AdminFeatures.showLockedPage(featureKey);
        // Re-scan sidebar after shell render
        setTimeout(scanSidebar, 100);
    }

    // ═══════════════════════════════════════════════════
    // BOOT
    // ═══════════════════════════════════════════════════

    function boot() {
        scanSidebar();

        // Re-scan bei DOM-Aenderungen (neue Sidebar-Render durch Navigation)
        if (typeof MutationObserver !== 'undefined') {
            const obs = new MutationObserver(() => scanSidebar());
            obs.observe(document.body, { childList: true, subtree: true });
        }

        // AdminFeatures geladen? Pending Links erneut patchen
        document.addEventListener('adminFeaturesLoaded', () => {
            setTimeout(rescanPending, 50);
        });

        // Router patchen
        patchRouter();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(boot, 500));
    } else {
        setTimeout(boot, 500);
    }
})();
