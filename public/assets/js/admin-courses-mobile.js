/**
 * glulando — Admin Courses Mobile Patch v2.1
 * v2.1: + Cover-Button pro Karte + Bulk "Alle Cover generieren"
 * v2.0: Removed 100-Kurse/Niche-Finder — replaced by PPTX Upload Wizard
 */

function _courseCard(c) {
    var statusColor = c.status === 'published' ? '#10B981' : '#9CA3AF';
    var accessBadge = c.access_level === 'premium' ? ['#F59E0B','Premium'] : c.access_level === 'free' ? ['#10B981','Kostenlos'] : ['#3B82F6','Member'];
    var thumb = c.thumbnail_url
        ? '<img src="' + H.esc(c.thumbnail_url) + '" style="width:56px;height:56px;border-radius:10px;object-fit:cover;flex-shrink:0">'
        : '<div class="course-no-cover" data-id="' + c.id + '" title="Cover generieren" style="width:56px;height:56px;border-radius:10px;background:linear-gradient(135deg,#8b5cf6,#3b82f6);display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0;cursor:pointer;">🎨</div>';
    var coverBtn = !c.thumbnail_url
        ? '<button class="btn btn-sm gen-cover" data-id="' + c.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;background:linear-gradient(135deg,#8b5cf622,#3b82f622);color:#8b5cf6;border:1px solid #8b5cf633">🎨 Cover</button>'
        : '<button class="btn btn-ghost btn-sm gen-cover" data-id="' + c.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;border:1px solid #e5e7eb">🎨 Cover</button>';
    return '<div style="border-left:4px solid ' + statusColor + ';background:#fff;border-radius:12px;margin-bottom:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);overflow:hidden">'
    + '<div style="padding:14px 16px">'
    + '<div style="display:flex;align-items:center;gap:12px;margin-bottom:10px">'
    + thumb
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
    + '<button class="btn btn-primary btn-sm edit-course" data-id="' + c.id + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%">✏️ Bearbeiten</button>'
    + '<a href="/courses/' + c.id + '" target="_blank" class="btn btn-ghost btn-sm" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;text-align:center;border:1px solid #e5e7eb">👁 Vorschau</a>'
    + '<button class="btn btn-ghost btn-sm toggle-course" data-id="' + c.id + '" data-status="' + c.status + '" style="font-size:13px;padding:8px 0;border-radius:8px;width:100%;border:1px solid #e5e7eb">' + (c.status === 'published' ? '⏸ Deaktivieren' : '▶ Aktivieren') + '</button>'
    + coverBtn
    + '</div>'
    + '</div></div>';
}

function _courseKpi(courses) {
    var live = courses.filter(function(c){return c.status==='published';}).length;
    var vids = courses.reduce(function(s,c){return s+(c.video_count||0);},0);
    var noCover = courses.filter(function(c){return !c.thumbnail_url;}).length;
    return '<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:16px">'
        + [['Kurse',courses.length,''],['Live',live,'var(--success)'],['Videos',vids,''],['Ohne Cover',noCover,noCover>0?'#8b5cf6':'']].map(function(x) {
            return '<div style="text-align:center;padding:10px 4px;background:#fff;border-radius:10px;box-shadow:0 1px 3px rgba(0,0,0,.06)"><div style="font-size:11px;color:#888">' + x[0] + '</div><div class="font-semibold" style="font-size:18px' + (x[2]?';color:'+x[2]:'') + '">' + x[1] + '</div></div>';
        }).join('') + '</div>';
}

async function _generateCover(courseId, btn) {
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>'; }
    var token = localStorage.getItem('gl_token');
    try {
        var res = await fetch('/api/v1/admin/courses/' + courseId + '/generate-cover', {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' }
        }).then(function(r){ return r.json(); });
        if (res.success) {
            Toast.success('Cover erstellt!');
            return res.data && res.data.thumbnail_url;
        } else {
            Toast.error(res.message || 'Cover-Fehler');
        }
    } catch(e) { Toast.error('Netzwerkfehler'); }
    if (btn) { btn.disabled = false; btn.innerHTML = '🎨 Cover'; }
    return null;
}

async function PageAdminCoursesMobile(_, el) {
    Layout.setTitle('Kurse verwalten');
    el.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px">'
        + '<h1 class="page-title" style="margin:0;font-size:20px">📚 Kurse verwalten</h1>'
        + '<div style="display:flex;gap:8px;flex-wrap:wrap">'
        + '<button id="cw-btn-ki2" style="display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#10B981,#059669);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer">🤖 Mit KI</button>'
        + '<button id="cw-btn-manual2" style="display:flex;align-items:center;gap:6px;padding:10px 16px;background:#EFF6FF;color:#3B82F6;border:1px solid #BFDBFE;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer">✏️ Manuell</button>'
        + '</div></div>'
        + '<div id="admin-courses"><div class="skeleton" style="height:300px;border-radius:12px"></div></div>';

    var _allCourses = [];

    async function loadCourses() {
        var data = await API.get('/admin/courses');
        var area = document.getElementById('admin-courses');
        _allCourses = data && data.courses ? data.courses : [];
        if (!_allCourses.length) {
            area.innerHTML = '<div style="text-align:center;padding:48px 20px">'
                + '<div style="font-size:56px;margin-bottom:12px">📚</div>'
                + '<h3 style="font-size:20px;margin-bottom:8px">Erstelle deinen ersten Kurs</h3>'
                + '<p style="color:#888;max-width:400px;margin:0 auto 24px">Lade eine PowerPoint hoch oder erstelle einen Kurs mit KI.</p>'
                + '<button class="btn btn-primary btn-lg" id="cw-empty-ki" style="font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#10B981,#059669);border:none">🤖 Kurs mit KI erstellen</button>'
                + '</div>';
            document.getElementById('cw-empty-ki').addEventListener('click', function() {
                if (window.CourseWizard) CourseWizard.open(); else Toast.error('KI-Wizard nicht geladen');
            });
            return;
        }
        var noCover = _allCourses.filter(function(c){return !c.thumbnail_url;});
        var bulkBtn = noCover.length > 1
            ? '<button id="bulk-covers" style="width:100%;padding:12px;margin-bottom:12px;background:linear-gradient(135deg,#8b5cf6,#3b82f6);color:#fff;border:none;border-radius:12px;font-size:14px;font-weight:600;cursor:pointer">🎨 Alle ' + noCover.length + ' fehlenden Cover generieren</button>'
            : '';
        area.innerHTML = _courseKpi(_allCourses) + bulkBtn + '<div id="course-list">' + _allCourses.map(_courseCard).join('') + '</div>';

        var list = document.getElementById('course-list');

        // Edit
        list.querySelectorAll('.edit-course').forEach(function(b) {
            b.addEventListener('click', function() {
                var course = _allCourses.find(function(c){return c.id == b.dataset.id;});
                openCourseEditor(b.dataset.id, course, loadCourses);
            });
        });
        // Publish toggle
        list.querySelectorAll('.toggle-course').forEach(function(b) {
            b.addEventListener('click', async function() {
                var ns = b.dataset.status === 'published' ? 'draft' : 'published';
                await API.patch('/admin/courses/' + b.dataset.id, { status: ns });
                Toast.success(ns === 'published' ? 'Kurs veröffentlicht!' : 'Kurs deaktiviert');
                loadCourses();
            });
        });
        // Cover button
        list.querySelectorAll('.gen-cover').forEach(function(b) {
            b.addEventListener('click', async function() {
                var url = await _generateCover(b.dataset.id, b);
                if (url) loadCourses();
            });
        });
        // Cover placeholder click
        list.querySelectorAll('.course-no-cover').forEach(function(d) {
            d.addEventListener('click', async function() {
                var url = await _generateCover(d.dataset.id, null);
                if (url) loadCourses();
            });
        });
        // Bulk covers
        var bulkEl = document.getElementById('bulk-covers');
        if (bulkEl) bulkEl.addEventListener('click', async function() {
            bulkEl.disabled = true;
            bulkEl.innerHTML = '<span class="spinner-sm"></span> Generiere Cover...';
            var ids = _allCourses.filter(function(c){return !c.thumbnail_url;}).map(function(c){return c.id;});
            for (var i = 0; i < ids.length; i++) {
                bulkEl.innerHTML = '<span class="spinner-sm"></span> ' + (i+1) + '/' + ids.length + ' Cover...';
                await _generateCover(ids[i], null);
            }
            Toast.success('Alle Cover generiert!');
            loadCourses();
        });
    }

    document.getElementById('cw-btn-ki2').addEventListener('click', function() {
        if (window.CourseWizard) CourseWizard.open(); else Toast.error('KI-Wizard nicht geladen');
    });
    document.getElementById('cw-btn-manual2').addEventListener('click', function() {
        openCourseEditor(null, null, loadCourses);
    });
    loadCourses();
}

Router.add('/admin/courses', PageAdminCoursesMobile, { auth: true, admin: true });
