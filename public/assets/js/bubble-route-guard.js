/**
 * glulando — Bubble Route Guard v1.0
 * Verhindert 404 wenn KI Action-Chips mit halluzinierten Routen generiert.
 * Mappe bekannte KI-Muster auf echte SPA-Routen.
 */
(function(){

var ROUTE_MAP = {
    // Kurs
    '/admin/courses/create':      '/admin/courses',
    '/admin/courses/new':         '/admin/courses',
    '/admin/course/new':          '/admin/courses',
    '/admin/courses/add':         '/admin/courses',
    // Webinar
    '/admin/webinars/create':     '/admin/webinars',
    '/admin/webinars/new':        '/admin/webinars',
    '/admin/webinar/new':         '/admin/webinars',
    // VSL
    '/admin/vsls/create':         '/admin/vsls',
    '/admin/vsls/new':            '/admin/vsls',
    '/admin/vsl/new':             '/admin/vsls',
    // Landing Pages
    '/admin/landing-pages/create':'/admin/landing-pages',
    '/admin/landing-pages/new':   '/admin/landing-pages',
    '/admin/landing/new':         '/admin/landing-pages',
    // Funnel
    '/admin/funnels/create':      '/admin/funnels',
    '/admin/funnels/new':         '/admin/funnels',
    '/admin/funnel/new':          '/admin/funnels',
    // Members
    '/admin/members/invite':      '/admin/members',
    '/admin/members/new':         '/admin/members',
    '/admin/member/new':          '/admin/members',
    '/admin/members/add':         '/admin/members',
    // Credits
    '/admin/credits/buy':         '/admin/credits',
    '/admin/credits/purchase':    '/admin/credits',
    '/credits/buy':               '/credits',
    '/credits/purchase':          '/credits',
    // Settings
    '/admin/settings/general':    '/admin/settings',
    '/admin/settings/profile':    '/admin/settings',
    // Bubble
    '/admin/bubble':              '/admin/bubble-settings',
    '/admin/bubble/settings':     '/admin/bubble-settings',
    // Analytics
    '/admin/analytics/overview':  '/admin/analytics',
    '/admin/stats':               '/admin/analytics',
    // Support
    '/admin/support/tickets':     '/admin/support',
    // Content
    '/admin/content-flow':        '/admin/content',
    '/admin/contentflow':         '/admin/content',
};

/**
 * Route bereinigen — unbekannte KI-Pfade auf echte Routen mappen.
 * Gibt die bereinigte Route zurueck.
 */
window.sanitizeBubbleRoute = function(target) {
    if (!target) return target;
    // 1. Exakter Match
    if (ROUTE_MAP[target]) return ROUTE_MAP[target];
    // 2. Prefix-Match (z.B. /admin/courses/123/edit → /admin/courses)
    var prefixes = Object.keys(ROUTE_MAP);
    for (var i = 0; i < prefixes.length; i++) {
        if (target.startsWith(prefixes[i] + '/')) return ROUTE_MAP[prefixes[i]];
    }
    return target;
};

// ══════════════════════════════════════════
// Patche bubble-actions-global.js Click-Handler
// Warte bis bubble-actions-global.js geladen ist, dann patch.
// ══════════════════════════════════════════
document.addEventListener('click', function(e) {
    var chip = e.target.closest('.ba-action-chip');
    if (!chip) return;
    var action = chip.dataset.action;
    var target = chip.dataset.target;
    if (action === 'navigate' && target) {
        var safe = window.sanitizeBubbleRoute(target);
        if (safe !== target) {
            console.log('[RouteGuard] Korrigiert:', target, '->', safe);
            chip.dataset.target = safe;
        }
    }
}, true); // capture phase — vor bubble-actions-global.js

console.log('[RouteGuard] v1.0 geladen — ' + Object.keys(ROUTE_MAP).length + ' Routen-Mappings');
})();
