/**
 * admin-course-render-progress.js v1.0
 * Zeigt Render-Fortschritt in der Admin-Kursliste.
 * Pollt aktive Render-Jobs und zeigt Progress-Bar pro Kurs-Card.
 * Laedt NACH admin-pages.js
 */
(function() {
    var _origPage = window.PageAdminCourses;
    if (!_origPage) return;

    var _pollTimer = null;
    var _tok = function() { return localStorage.getItem('gl_token') || ''; };

    window.PageAdminCourses = async function(params, el) {
        if (_pollTimer) { clearInterval(_pollTimer); _pollTimer = null; }
        await _origPage(params, el);
        setTimeout(checkAllCourses, 500);
    };

    async function checkAllCourses() {
        var cards = document.querySelectorAll('.edit-course');
        if (!cards.length) return;
        var hasActive = false;
        for (var i = 0; i < cards.length; i++) {
            var id = cards[i].dataset.id;
            if (!id) continue;
            var active = await checkCourse(id);
            if (active) hasActive = true;
        }
        if (hasActive && !_pollTimer) {
            _pollTimer = setInterval(function() { checkAllCourses(); }, 8000);
        } else if (!hasActive && _pollTimer) {
            clearInterval(_pollTimer); _pollTimer = null;
        }
    }

    async function checkCourse(courseId) {
        try {
            var r = await fetch('/api/v1/admin/courses/' + courseId + '/render-status', {
                headers: { 'Authorization': 'Bearer ' + _tok() }
            });
            var j = await r.json();
            if (!j.success) return false;
            var d = j.data;
            var card = findCard(courseId);
            if (!card) return false;

            // Entferne alte Badge
            var old = card.querySelector('.crp-badge');
            if (old) old.remove();

            if (d.active_job) {
                injectProgress(card, courseId, d);
                return true;
            } else if (d.can_render) {
                injectNeedsRender(card, d);
                return false;
            }
            return false;
        } catch (e) { return false; }
    }

    function findCard(courseId) {
        var btn = document.querySelector('.edit-course[data-id="' + courseId + '"]');
        return btn ? btn.closest('.card') : null;
    }

    function injectProgress(card, courseId, data) {
        var jobId = data.active_job.id;
        var badge = document.createElement('div');
        badge.className = 'crp-badge';
        badge.style.cssText = 'margin-top:8px;';
        badge.innerHTML =
            '<div style="display:flex;align-items:center;gap:8px;padding:8px 12px;background:linear-gradient(135deg,#3b82f611,#10b98111);border:1px solid #3b82f633;border-radius:8px;">' +
                '<div style="font-size:16px;animation:crp-spin 2s linear infinite;">&#9881;</div>' +
                '<div style="flex:1;min-width:0;">' +
                    '<div style="font-size:12px;font-weight:600;color:var(--text);">Videos werden gerendert...</div>' +
                    '<div style="background:var(--bg-input);border-radius:4px;height:6px;margin-top:4px;overflow:hidden;">' +
                        '<div class="crp-fill" style="height:100%;background:linear-gradient(90deg,#3b82f6,#10b981);width:0%;transition:width .5s;border-radius:4px;"></div>' +
                    '</div>' +
                    '<div class="crp-detail" style="font-size:10px;color:var(--text-secondary);margin-top:2px;"></div>' +
                '</div>' +
            '</div>';
        var body = card.querySelector('.card-body');
        if (body) body.appendChild(badge);

        // Sofort Progress laden
        pollJobProgress(badge, jobId);
    }

    async function pollJobProgress(badge, jobId) {
        try {
            var r = await fetch('/api/v1/admin/pptx-course/render-progress/' + jobId, {
                headers: { 'Authorization': 'Bearer ' + _tok() }
            });
            var j = await r.json();
            if (!j.success) return;
            var d = j.data;
            var fill = badge.querySelector('.crp-fill');
            var detail = badge.querySelector('.crp-detail');
            if (fill) fill.style.width = d.percent + '%';
            if (detail) detail.textContent = d.done + '/' + d.total + ' fertig' + (d.failed > 0 ? ' \u00b7 ' + d.failed + ' fehlgeschlagen' : '');
            if (d.status === 'completed') {
                badge.innerHTML =
                    '<div style="padding:8px 12px;background:#10b98111;border:1px solid #10b98133;border-radius:8px;display:flex;align-items:center;gap:8px;">' +
                        '<span style="font-size:16px;">&#9989;</span>' +
                        '<span style="font-size:12px;font-weight:600;color:#10b981;">Alle Videos fertig gerendert!</span>' +
                    '</div>';
                setTimeout(function() { badge.remove(); }, 5000);
            }
        } catch (e) {}
    }

    function injectNeedsRender(card, data) {
        var badge = document.createElement('div');
        badge.className = 'crp-badge';
        badge.style.cssText = 'margin-top:8px;';
        badge.innerHTML =
            '<div style="padding:8px 12px;background:#f59e0b11;border:1px solid #f59e0b33;border-radius:8px;display:flex;align-items:center;gap:8px;">' +
                '<span style="font-size:14px;">&#9888;&#65039;</span>' +
                '<span style="font-size:12px;color:#f59e0b;">' + data.empty_videos + '/' + data.total_videos + ' Videos fehlen &mdash; im Editor rendern</span>' +
            '</div>';
        var body = card.querySelector('.card-body');
        if (body) body.appendChild(badge);
    }

    // Spin-Animation
    if (!document.getElementById('crp-spin-css')) {
        var s = document.createElement('style');
        s.id = 'crp-spin-css';
        s.textContent = '@keyframes crp-spin{from{transform:rotate(0)}to{transform:rotate(360deg)}}';
        document.head.appendChild(s);
    }
})();
