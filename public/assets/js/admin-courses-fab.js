/**
 * glulando — Admin Courses FAB v2.0 (DISABLED)
 *
 * Seit v4.0 von admin-layout-rail.js ist "Videokurse" als regulaeres
 * Sidebar-Icon nach "Push-Nachrichten" verfuegbar. Der freischwebende
 * Button entfaellt komplett.
 *
 * No-Op + defensives Aufraeumen evtl. bestehender DOM-Reste.
 */
(function () {
    'use strict';
    if (window.__glAdminCoursesFab) return;
    window.__glAdminCoursesFab = true;
    function cleanup(){
        var b = document.getElementById('gl-courses-fab');
        if (b && b.parentNode) b.parentNode.removeChild(b);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', cleanup);
    } else {
        cleanup();
    }
    // 3 defensive Re-Checks (Routerwechsel etc.)
    setTimeout(cleanup, 500);
    setTimeout(cleanup, 1500);
    setTimeout(cleanup, 3000);
})();
