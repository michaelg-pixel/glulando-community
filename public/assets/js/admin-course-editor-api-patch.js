/**
 * admin-course-editor-api-patch.js v1.0
 * FIX: Alter Kurs-Editor laedt Lektionen aus API (course_modules/course_videos)
 * statt nur aus video_ids. Behebt leere Lektionen bei PPTX-Kursen.
 * Laedt NACH admin-editors.js, VOR admin-course-editor-v2.js
 */
(function() {
    const _orig = window.openCourseEditor;
    if (!_orig) return;

    window.openCourseEditor = async function(courseId, courseData, onSave) {
        // Bei Bearbeitung: Lektionen aus API laden falls video_ids leer
        if (courseId && courseData) {
            const vids = courseData.videos || courseData.video_ids;
            const hasVideos = Array.isArray(vids) && vids.length > 0;

            if (!hasVideos && !courseData._apiLoaded) {
                try {
                    const token = localStorage.getItem('gl_token');
                    const resp = await fetch('/api/v1/admin/courses/' + courseId, {
                        headers: { 'Authorization': 'Bearer ' + token }
                    });
                    const json = await resp.json();
                    const data = json.data || json;
                    const modules = data.modules || [];

                    // Module → flache Lektionsliste
                    if (modules.length > 0) {
                        const flat = [];
                        modules.forEach(function(m) {
                            (m.lessons || []).forEach(function(l) {
                                flat.push({
                                    title: l.title || 'Lektion',
                                    video_url: l.video_url || '',
                                    is_free_preview: !!l.is_free_preview,
                                    summary: l.summary || '',
                                    transcript: l.transcript || '',
                                    module_title: m.title || 'Modul'
                                });
                            });
                        });
                        if (flat.length > 0) {
                            courseData.video_ids = flat;
                            courseData.videos = flat;
                        }
                    }
                    // Auch Kurs-Daten uebernehmen
                    if (data.course) {
                        courseData.title = courseData.title || data.course.title;
                        courseData.description = courseData.description || data.course.description;
                        courseData.thumbnail_url = courseData.thumbnail_url || data.course.thumbnail_url;
                        courseData.modules = modules;
                    }
                    courseData._apiLoaded = true;
                } catch (e) {
                    console.warn('Course API load failed:', e);
                }
            }
        }

        return _orig(courseId, courseData, onSave);
    };
})();
