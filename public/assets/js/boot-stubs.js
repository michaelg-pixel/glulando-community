/**
 * boot-stubs.js v1.1
 * v1.1: Placeholder-Routen fuer spaet ladende Scripts (verhindert 404-Flash)
 * v1.0: Sichere No-Op Stubs fuer Funktionen aus spaet ladenden Scripts.
 * Verhindert ReferenceError wenn Boot-IIFE vor allen Scripts resolved.
 */
if (typeof initAdminTutorialBanner === 'undefined') {
    window.initAdminTutorialBanner = async function() {};
}

/* Placeholder-Routen: Zeigen Lade-Spinner statt 404-Flash.
   Die echten Handler ueberschreiben diese automatisch via Router.add(). */
(function(){
    var placeholders = [
        '/admin/funnels/:id',
        '/admin/page-builder/:id'
    ];

    function showLoader(params, el) {
        if (!el) el = document.getElementById('page-content');
        if (el) {
            el.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;'
                + 'min-height:200px;color:#94a3b8;font-size:14px;gap:8px">'
                + '<span class="spinner-sm"></span> Laden\u2026</div>';
        }
        /* Re-resolve nach 300ms wenn echter Handler geladen ist */
        setTimeout(function(){
            Router.resolve();
        }, 400);
    }

    placeholders.forEach(function(p){
        if (!Router.routes[p]) {
            Router.add(p, showLoader, { auth: true, admin: true });
        }
    });
})();
