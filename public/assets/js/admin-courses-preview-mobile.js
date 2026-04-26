/**
 * admin-courses-preview-mobile.js v1.0
 * Mobile UX: Vorschau-Button (Auge) auf Admin-Listen navigiert
 * im selben Tab statt einen neuen Tab zu oeffnen.
 * Desktop: Standard-Verhalten (target="_blank") bleibt erhalten.
 *
 * Wirkt auf:
 *  - /admin/courses   (#admin-courses)
 *  - /admin/webinars  (#admin-webinars)
 *  - /admin/vsls      (#admin-vsls)
 */
(function(){
'use strict';

var MOBILE_BREAK = 768;
var SELECTORS = [
    '#admin-courses  a[target="_blank"][href^="/courses/"]',
    '#admin-webinars a[target="_blank"][href^="/webinars/"]',
    '#admin-vsls     a[target="_blank"][href^="/vsl/"]'
].join(',');

function isMobile(){ return window.innerWidth <= MOBILE_BREAK; }

document.addEventListener('click', function(e){
    if (!isMobile()) return;
    var a = e.target.closest(SELECTORS);
    if (!a) return;

    // Modifier-Keys respektieren (Cmd/Ctrl/Middle-Click oeffnen weiterhin neuen Tab)
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return;

    e.preventDefault();
    e.stopPropagation();

    var href = a.getAttribute('href');
    if (window.Router && typeof Router.navigate === 'function') {
        Router.navigate(href);
    } else {
        window.location.href = href;
    }
}, true);

console.log('[AdminCoursesPreviewMobile] v1.0 active');
})();
