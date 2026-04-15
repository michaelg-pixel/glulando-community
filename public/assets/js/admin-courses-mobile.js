/**
 * admin-courses-mobile.js v1.1
 * v1.1: FIX — Guard fuer fehlende list-Variable, korrekte IIFE
 * v1.0: Cover-Generierung + Delete Bindings fuer Admin Courses
 */
(function(){
'use strict';
// Wird von PageAdminCourses aufgerufen — bindet Cover + Delete Events
// Falls list nicht im DOM existiert, wird nichts gemacht
var list = document.getElementById('admin-courses');
if (!list) return;

list.querySelectorAll('.gen-cover').forEach(function(b) {
    b.addEventListener('click', async function() {
        if (typeof _generateCover !== 'function') return;
        var url = await _generateCover(b.dataset.id, b);
        if (url && typeof loadCourses === 'function') loadCourses();
    });
});

list.querySelectorAll('.course-no-cover').forEach(function(d) {
    d.addEventListener('click', async function() {
        if (typeof _generateCover !== 'function') return;
        var url = await _generateCover(d.dataset.id, null);
        if (url && typeof loadCourses === 'function') loadCourses();
    });
});

list.querySelectorAll('.del-course').forEach(function(b) {
    b.addEventListener('click', async function() {
        if (!confirm('Kurs wirklich l\u00f6schen?')) return;
        await API.del('/admin/courses/' + b.dataset.id);
        Toast.success('Gel\u00f6scht!');
        if (typeof loadCourses === 'function') loadCourses();
    });
});
})();
