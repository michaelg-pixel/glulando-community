/**
 * glulando — Member Course Player v1.0
 *
 * 3-Spalten-Player: Module/Lektionen links, Video Mitte, (Sidebar rechts via Layout).
 * Mobile: Akkordeon-Drawer von links.
 *
 * Route: /courses/{slug}/learn
 */

Router.add('/courses/{slug}/learn', async function PageCoursePlayer(params, el) {
    Layout.setTitle('Lernen');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const slug = encodeURIComponent(params.slug);
    const res = await API.get(`/courses/${slug}/player`);
    if (!res?.course) {
        el.innerHTML = `<div style="padding:48px;text-align:center">
            <h2>Kein Zugriff</h2>
            <p class="text-muted">Du hast diesen Kurs noch nicht gekauft.</p>
            <a href="#/courses/${slug}" class="btn btn-primary">Zur Kurs-Seite</a>
        </div>`;
        return;
    }

    const { course, modules, progress_pct } = res;
    Layout.setTitle(course.title);

    // Aktive Lektion: erste freigeschaltete + nicht abgeschlossene, sonst erste freigeschaltete
    let activeLesson = null;
    outer: for (const m of modules) {
        if (!m.unlocked) continue;
        for (const l of (m.lessons || [])) {
            if (l.unlocked && !l.completed) { activeLesson = l; break outer; }
        }
    }
    if (!activeLesson) {
        for (const m of modules) {
            for (const l of (m.lessons || [])) {
                if (l.unlocked) { activeLesson = l; break; }
            }
            if (activeLesson) break;
        }
    }

    const isMobile = window.innerWidth < 768;
    let drawerOpen = !isMobile;

    const render = () => {
        el.innerHTML = `
        <div style="max-width:1200px;margin:0 auto;padding:0 12px">
            <div style="margin-bottom:12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <a href="#/courses/${slug}" class="btn btn-ghost" style="padding:6px 10px;font-size:13px">← Zur Kurs-Seite</a>
                <button class="btn btn-ghost cp-drawer-toggle" style="padding:6px 10px;font-size:13px;display:${isMobile ? 'inline-block' : 'none'}">📚 Module</button>
                <div style="margin-left:auto;font-size:12px;color:var(--text-muted)">Fortschritt: <strong>${progress_pct}%</strong></div>
            </div>

            <div style="display:grid;grid-template-columns:${isMobile ? '1fr' : '280px 1fr'};gap:16px">
                ${renderSidebar()}
                ${renderMain()}
            </div>
        </div>`;

        const toggle = el.querySelector('.cp-drawer-toggle');
        if (toggle) toggle.onclick = () => { drawerOpen = !drawerOpen; render(); };

        // Lektion-Klick
        el.querySelectorAll('.cp-lesson-btn').forEach(b => b.onclick = e => {
            const id = parseInt(e.currentTarget.dataset.id);
            const lesson = findLesson(id);
            if (!lesson || !lesson.unlocked) {
                Toast.error('Diese Lektion ist noch nicht freigeschaltet');
                return;
            }
            activeLesson = lesson;
            if (isMobile) drawerOpen = false;
            render();
        });

        // Complete-Button
        const compBtn = el.querySelector('#cp-complete');
        if (compBtn) compBtn.onclick = async () => {
            if (!activeLesson) return;
            compBtn.disabled = true;
            const wasDone = activeLesson.completed;
            const r = wasDone
                ? await API.post(`/courses/lessons/${activeLesson.id}/uncomplete`)
                : await API.post(`/courses/lessons/${activeLesson.id}/complete`);
            if (r) {
                activeLesson.completed = !wasDone;
                Toast.success(wasDone ? 'Zurückgesetzt' : '✓ Abgeschlossen');
                // Neu laden für Fortschritt
                Router.go(`/courses/${slug}/learn`);
            } else {
                compBtn.disabled = false;
            }
        };
    };

    function renderSidebar() {
        if (isMobile && !drawerOpen) return '';
        return `
        <div style="${isMobile ? 'position:fixed;top:60px;left:0;bottom:0;width:88%;max-width:340px;background:var(--bg);z-index:100;overflow-y:auto;box-shadow:4px 0 20px rgba(0,0,0,.15);padding:12px' : 'position:sticky;top:80px;align-self:flex-start;max-height:calc(100vh - 100px);overflow-y:auto'}">
            <div style="margin-bottom:12px">
                <div style="height:6px;background:var(--bg-secondary);border-radius:3px;overflow:hidden;margin-bottom:6px">
                    <div style="width:${progress_pct}%;height:100%;background:var(--success);transition:width .3s"></div>
                </div>
                <div style="font-size:11px;color:var(--text-muted);text-align:center">${progress_pct}% abgeschlossen</div>
            </div>
            ${modules.map(renderModuleNav).join('')}
        </div>`;
    }

    function renderModuleNav(m) {
        const lessons = m.lessons || [];
        const allDone = lessons.length > 0 && lessons.every(l => l.completed);
        const lockedIcon = !m.unlocked ? ' 🔒' : (allDone ? ' ✓' : '');
        const unlockHint = !m.unlocked && m.unlock_at ? `<div class="text-xs text-muted" style="padding:4px 0 0 12px">Frei ab ${formatDate(m.unlock_at)}</div>` : '';

        return `<div style="margin-bottom:14px">
            <div style="font-size:13px;font-weight:600;padding:6px 8px;color:${m.unlocked ? 'var(--text)' : 'var(--text-muted)'}">
                ${H.esc(m.title)}${lockedIcon}
            </div>
            ${unlockHint}
            <div style="display:flex;flex-direction:column;gap:2px">
                ${lessons.map(l => renderLessonNav(l, m.unlocked)).join('')}
            </div>
        </div>`;
    }

    function renderLessonNav(l, moduleUnlocked) {
        const isActive = activeLesson && l.id === activeLesson.id;
        const icon = !l.unlocked ? '🔒' : (l.completed ? '✓' : '▶');
        const color = !l.unlocked ? 'var(--text-muted)' : (l.completed ? 'var(--success)' : (isActive ? 'var(--primary)' : 'var(--text)'));
        const bg = isActive ? 'var(--primary-bg, rgba(99,102,241,.08))' : 'transparent';

        return `<button class="cp-lesson-btn" data-id="${l.id}" style="display:flex;align-items:center;gap:8px;padding:8px 10px;background:${bg};border:0;border-radius:6px;cursor:${l.unlocked ? 'pointer' : 'not-allowed'};text-align:left;color:${color};font-size:12px;line-height:1.3;width:100%">
            <span style="flex-shrink:0;width:18px;text-align:center">${icon}</span>
            <span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${H.esc(l.title)}</span>
        </button>`;
    }

    function renderMain() {
        if (!activeLesson) return `<div class="card"><div class="card-body" style="text-align:center;padding:48px 20px">
            <h3>Noch keine Lektion verfügbar</h3>
            <p class="text-muted">Schau später wieder vorbei.</p>
        </div></div>`;

        return `<div>
            <div style="background:#000;border-radius:12px;overflow:hidden;margin-bottom:16px">
                ${renderVideo(activeLesson.video_url)}
            </div>
            <h2 style="margin:0 0 8px;font-size:20px">${H.esc(activeLesson.title)}</h2>
            ${activeLesson.description ? `<div style="margin-bottom:16px;line-height:1.6;white-space:pre-wrap">${H.esc(activeLesson.description)}</div>` : ''}
            <button class="btn ${activeLesson.completed ? 'btn-ghost' : 'btn-primary'}" id="cp-complete" style="padding:10px 16px">
                ${activeLesson.completed ? '✓ Abgeschlossen — zurücksetzen' : '✓ Als abgeschlossen markieren'}
            </button>
        </div>`;
    }

    function renderVideo(url) {
        if (!url) return '<div style="aspect-ratio:16/9;display:flex;align-items:center;justify-content:center;color:#fff;font-size:14px">Kein Video hinterlegt</div>';
        const yt = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/);
        if (yt) return `<div style="position:relative;padding-bottom:56.25%"><iframe src="https://www.youtube.com/embed/${yt[1]}" style="position:absolute;inset:0;width:100%;height:100%;border:0" allowfullscreen></iframe></div>`;
        const vm = url.match(/vimeo\.com\/(\d+)/);
        if (vm) return `<div style="position:relative;padding-bottom:56.25%"><iframe src="https://player.vimeo.com/video/${vm[1]}" style="position:absolute;inset:0;width:100%;height:100%;border:0" allowfullscreen></iframe></div>`;
        const loom = url.match(/loom\.com\/share\/([\w-]+)/);
        if (loom) return `<div style="position:relative;padding-bottom:56.25%"><iframe src="https://www.loom.com/embed/${loom[1]}" style="position:absolute;inset:0;width:100%;height:100%;border:0" allowfullscreen></iframe></div>`;
        return `<div style="position:relative;padding-bottom:56.25%"><video controls style="position:absolute;inset:0;width:100%;height:100%"><source src="${H.esc(url)}"></video></div>`;
    }

    function findLesson(id) {
        for (const m of modules) {
            for (const l of (m.lessons || [])) {
                if (l.id === id) return l;
            }
        }
        return null;
    }

    function formatDate(iso) {
        try {
            return new Date(iso).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
        } catch { return ''; }
    }

    render();

    // Re-Render bei Resize (Desktop/Mobile Wechsel)
    let resizeTimer;
    const onResize = () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            const newMobile = window.innerWidth < 768;
            if (newMobile !== isMobile) Router.go(`/courses/${slug}/learn`);
        }, 200);
    };
    window.addEventListener('resize', onResize);
}, { auth: true });
