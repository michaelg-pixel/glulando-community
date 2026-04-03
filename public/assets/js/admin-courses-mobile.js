/**
 * glulando — Admin Courses Mobile Patch v1.1
 * v1.1: + "100 Kurse" Button → Nischen-Finder fuer Massen-Kursproduktion
 * Mobile-optimierte Kursübersicht nach LP-Vorlage
 */

function _courseCard(c) {
    var statusColor = c.status === 'published' ? '#10B981' : '#9CA3AF';
    var accessBadge = c.access_level === 'premium' ? ['#F59E0B','Premium'] : c.access_level === 'free' ? ['#10B981','Kostenlos'] : ['#3B82F6','Member'];
    return '<div style="border-left:4px solid ' + statusColor + ';background:#fff;border-radius:12px;margin-bottom:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);overflow:hidden">'
    + '<div style="padding:14px 16px">'
    + '<div style="display:flex;align-items:center;gap:12px;margin-bottom:10px">'
    + (c.thumbnail_url
        ? '<img src="' + H.esc(c.thumbnail_url) + '" style="width:56px;height:56px;border-radius:10px;object-fit:cover;flex-shrink:0">'
        : '<div style="width:56px;height:56px;border-radius:10px;background:#F3F4F6;display:flex;align-items:center;justify-content:center;font-size:24px;flex-shrink:0">\uD83D\uDCDA</div>')
    + '<div style="min-width:0;flex:1">'
    + '<div class="font-semibold" style="font-size:15px;line-height:1.3;margin-bottom:4px">' + H.esc(c.title) + '</div>'
    + (c.description ? '<div style="font-size:12px;color:#888;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + H.esc(c.description).substring(0,50) + '</div>' : '')
    + '</div></div>'
    + '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px">'
    + '<span class="badge badge-' + (c.status === 'published' ? 'success' : 'neutral') + '">' + (c.status === 'published' ? 'Live' : 'Entwurf') + '</span>'
    + '<span class="badge" style="background:' + accessBadge[0] + '15;color:' + accessBadge[0] + ';border:1px solid ' + accessBadge[0] + '30">' + accessBadge[1] + '</span>'
    + '<span class="badge badge-neutral">' + (c.video_count || 0) + ' Videos</span>'
    + (c.category ? '<span class="badge badge-neutral">' + H.esc(c.category) + '</span>' : '')
    + '</div>'
    + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">'
    + '<button class="btn btn-primary btn-sm edit-course" data-id="' + c.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%">\u270F\uFE0F Bearbeiten</button>'
    + '<a href="/courses/' + c.id + '" target="_blank" class="btn btn-ghost btn-sm" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;text-align:center;border:1px solid #e5e7eb">\uD83D\uDC41 Vorschau</a>'
    + '<button class="btn btn-ghost btn-sm toggle-course" data-id="' + c.id + '" data-status="' + c.status + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;border:1px solid #e5e7eb">' + (c.status === 'published' ? '\u23F8 Deaktivieren' : '\u25B6 Aktivieren') + '</button>'
    + '<button class="btn btn-sm del-course" data-id="' + c.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;background:#FEE2E2;color:#DC2626;border:1px solid #FECACA">\uD83D\uDDD1 L\u00f6schen</button>'
    + '</div>'
    + '</div></div>';
}

function _courseKpi(courses) {
    var live = courses.filter(function(c){return c.status==='published';}).length;
    var vids = courses.reduce(function(s,c){return s+(c.video_count||0);},0);
    var free = courses.filter(function(c){return c.access_level==='free';}).length;
    return '<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:16px">'
        + [['Kurse',courses.length,''],['Live',live,'var(--success)'],['Videos',vids,''],['Gratis',free,'#3B82F6']].map(function(x) {
            return '<div style="text-align:center;padding:10px 4px;background:#fff;border-radius:10px;box-shadow:0 1px 3px rgba(0,0,0,.06)"><div style="font-size:11px;color:#888">' + x[0] + '</div><div class="font-semibold" style="font-size:18px' + (x[2]?';color:'+x[2]:'') + '">' + x[1] + '</div></div>';
        }).join('') + '</div>';
}

async function PageAdminCoursesMobile(_, el) {
    Layout.setTitle('Kurse verwalten');
    el.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px">'
        + '<h1 class="page-title" style="margin:0;font-size:20px">\uD83D\uDCDA Kurse verwalten</h1>'
        + '<div style="display:flex;gap:8px;flex-wrap:wrap">'
        + '<button id="cw-btn-ki2" style="display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#10B981,#059669);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer">'
        + '\uD83E\uDD16 Mit KI</button>'
        + '<button id="cw-btn-mass" style="display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#8B5CF6,#6366F1);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer">'
        + '\uD83D\uDD25 100 Kurse</button>'
        + '<button id="cw-btn-manual2" style="display:flex;align-items:center;gap:6px;padding:10px 16px;background:#EFF6FF;color:#3B82F6;border:1px solid #BFDBFE;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer">'
        + '\u270F\uFE0F Manuell</button>'
        + '</div></div>'
        + '<div id="admin-courses"><div class="skeleton" style="height:300px;border-radius:12px"></div></div>';

    async function loadCourses() {
        var data = await API.get('/admin/courses');
        var area = document.getElementById('admin-courses');
        var courses = data?.courses || [];
        if (!courses.length) {
            area.innerHTML = '<div style="text-align:center;padding:48px 20px">'
                + '<div style="font-size:56px;margin-bottom:12px">\uD83D\uDCDA</div>'
                + '<h3 style="font-size:20px;margin-bottom:8px">Erstelle deinen ersten Kurs</h3>'
                + '<p style="color:#888;max-width:400px;margin:0 auto 24px">Der KI-Coach f\u00fchrt dich Schritt f\u00fcr Schritt.</p>'
                + '<div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">'
                + '<button class="btn btn-primary btn-lg" id="cw-empty-ki" style="font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#10B981,#059669);border:none">\uD83E\uDD16 Einzelnen Kurs erstellen</button>'
                + '<button class="btn btn-lg" id="cw-empty-mass" style="font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#8B5CF6,#6366F1);color:#fff;border:none">\uD83D\uDD25 100 Kurse auf einmal</button>'
                + '</div></div>';
            document.getElementById('cw-empty-ki')?.addEventListener('click', function() {
                if (window.CourseWizard) CourseWizard.open(); else Toast.error('KI-Wizard nicht geladen');
            });
            document.getElementById('cw-empty-mass')?.addEventListener('click', function() {
                Router.navigate('/admin/course-niche-finder');
            });
            return;
        }
        area.innerHTML = _courseKpi(courses) + '<div id="course-list">' + courses.map(_courseCard).join('') + '</div>';
        var list = document.getElementById('course-list');
        list.querySelectorAll('.edit-course').forEach(function(b) {
            b.addEventListener('click', function() {
                var course = courses.find(function(c){return c.id == b.dataset.id;});
                openCourseEditor(b.dataset.id, course, loadCourses);
            });
        });
        list.querySelectorAll('.toggle-course').forEach(function(b) {
            b.addEventListener('click', async function() {
                var ns = b.dataset.status === 'published' ? 'draft' : 'published';
                await API.patch('/admin/courses/' + b.dataset.id, { status: ns });
                Toast.success(ns === 'published' ? 'Kurs ver\u00f6ffentlicht!' : 'Kurs deaktiviert');
                loadCourses();
            });
        });
        list.querySelectorAll('.del-course').forEach(function(b) {
            b.addEventListener('click', async function() {
                if (!confirm('Kurs wirklich l\u00f6schen?')) return;
                await API.del('/admin/courses/' + b.dataset.id);
                Toast.success('Gel\u00f6scht!');
                loadCourses();
            });
        });
    }

    document.getElementById('cw-btn-ki2').addEventListener('click', function() {
        if (window.CourseWizard) CourseWizard.open(); else Toast.error('KI-Wizard nicht geladen');
    });
    document.getElementById('cw-btn-mass').addEventListener('click', function() {
        Router.navigate('/admin/course-niche-finder');
    });
    document.getElementById('cw-btn-manual2').addEventListener('click', function() {
        openCourseEditor(null, null, loadCourses);
    });
    loadCourses();
}

Router.add('/admin/courses', PageAdminCoursesMobile, { auth: true, admin: true });
