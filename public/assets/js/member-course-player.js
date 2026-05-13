/**
 * glulando — Member Course Player v2.0
 *
 * Layout:
 *   Desktop: Sidebar Module/Lektionen links | Video + Inhalt rechts
 *   Mobile:  Drawer slidet von links, Video oben
 *
 * Features:
 *   - 16:9 Videoplayer (Bunny iframe, YouTube, Vimeo, Loom, mp4)
 *   - Fortschrittsbalken oben
 *   - Module + Lektionen klar erkennbar (Akkordeon mit Status-Icons)
 *   - PDF-Download-Bereich (wenn lesson.pdf_url gesetzt)
 *   - Quiz-Bereich (Platzhalter wenn lesson.quiz_id)
 *   - Prev/Next-Navigation zwischen Lektionen
 *   - Kein Chat
 *
 * Route: /courses/{slug}/learn
 */

(function () {
'use strict';

function bootRoute() {
    if (typeof Router === 'undefined' || !Router.add) {
        return setTimeout(bootRoute, 100);
    }
    Router.add('/courses/{slug}/learn', PageCoursePlayer, { auth: true });
}
bootRoute();

async function PageCoursePlayer(params, el) {
    try { Layout && Layout.setTitle && Layout.setTitle('Lernen'); } catch (e) {}
    el.innerHTML = '<div class="skeleton" style="height:60vh;margin:20px"></div>';

    const slug = encodeURIComponent(params.slug);
    let res;
    try { res = await API.get('/courses/' + slug + '/player'); }
    catch (e) { res = null; }

    if (!res || !res.course) {
        el.innerHTML = '<div style="padding:48px 16px;text-align:center;max-width:480px;margin:0 auto">'
            + '<div style="font-size:48px;margin-bottom:12px">🔒</div>'
            + '<h2 style="margin:0 0 8px">Kein Zugriff</h2>'
            + '<p style="color:var(--text-muted);margin:0 0 20px">Du hast diesen Kurs noch nicht freigeschaltet.</p>'
            + '<a href="#/courses/' + slug + '" class="btn btn-primary">Zur Kurs-Seite</a>'
            + '</div>';
        return;
    }

    const course = res.course;
    const modules = res.modules || [];
    let progressPct = res.progress_pct || 0;
    try { Layout.setTitle(course.title); } catch (e) {}

    // Alle Lektionen flach (für Prev/Next + Active-Resolve)
    const flat = [];
    modules.forEach(m => (m.lessons || []).forEach(l => flat.push({ lesson: l, module: m })));

    // Aktive Lektion: erste unlocked + uncompleted, sonst erste unlocked
    let active = flat.find(x => x.lesson.unlocked && !x.lesson.completed)
              || flat.find(x => x.lesson.unlocked)
              || flat[0];

    let drawerOpen = window.innerWidth >= 900;

    function isMobile() { return window.innerWidth < 900; }

    function setActiveById(id) {
        const found = flat.find(x => x.lesson.id === id);
        if (!found || !found.lesson.unlocked) {
            Toast && Toast.error && Toast.error('Lektion noch nicht freigeschaltet');
            return;
        }
        active = found;
        if (isMobile()) drawerOpen = false;
        render();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function findIndex() { return flat.findIndex(x => x.lesson.id === (active && active.lesson.id)); }
    function prevLesson() {
        const i = findIndex();
        for (let k = i - 1; k >= 0; k--) if (flat[k].lesson.unlocked) return flat[k];
        return null;
    }
    function nextLesson() {
        const i = findIndex();
        for (let k = i + 1; k < flat.length; k++) if (flat[k].lesson.unlocked) return flat[k];
        return null;
    }

    async function toggleComplete() {
        if (!active) return;
        const l = active.lesson;
        const wasDone = !!l.completed;
        const btn = document.getElementById('cp-complete');
        if (btn) btn.disabled = true;
        try {
            const r = wasDone
                ? await API.post('/courses/lessons/' + l.id + '/uncomplete')
                : await API.post('/courses/lessons/' + l.id + '/complete');
            if (r) {
                l.completed = !wasDone;
                if (r && typeof r.progress_pct === 'number') progressPct = r.progress_pct;
                Toast && Toast.success && Toast.success(wasDone ? 'Zurückgesetzt' : '✓ Abgeschlossen');
                // Auto-Next bei Abschluss
                if (!wasDone) {
                    const nxt = nextLesson();
                    if (nxt) active = nxt;
                }
                render();
            }
        } catch (e) {}
        if (btn) btn.disabled = false;
    }

    function renderVideo(url) {
        const wrap = 'position:relative;width:100%;aspect-ratio:16/9;background:#000;border-radius:12px;overflow:hidden';
        if (!url) return '<div style="' + wrap + ';display:flex;align-items:center;justify-content:center;color:#9ca3af;font-size:14px">Kein Video hinterlegt</div>';
        const iframe = (src) => '<div style="' + wrap + '"><iframe src="' + src + '" style="position:absolute;inset:0;width:100%;height:100%;border:0" allow="autoplay;encrypted-media;fullscreen;picture-in-picture" allowfullscreen></iframe></div>';
        if (/iframe\.mediadelivery\.net/.test(url)) return iframe(url);
        let m;
        if ((m = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/))) return iframe('https://www.youtube.com/embed/' + m[1]);
        if ((m = url.match(/vimeo\.com\/(\d+)/))) return iframe('https://player.vimeo.com/video/' + m[1]);
        if ((m = url.match(/loom\.com\/share\/([\w-]+)/))) return iframe('https://www.loom.com/embed/' + m[1]);
        return '<div style="' + wrap + '"><video controls playsinline style="position:absolute;inset:0;width:100%;height:100%"><source src="' + H.esc(url) + '"></video></div>';
    }

    function renderSidebar() {
        const mob = isMobile();
        const base = mob
            ? 'position:fixed;top:0;left:0;bottom:0;width:86%;max-width:340px;background:var(--bg,#fff);z-index:1000;overflow-y:auto;box-shadow:4px 0 24px rgba(0,0,0,.2);transform:translateX(' + (drawerOpen ? '0' : '-100%') + ');transition:transform .25s'
            : 'position:sticky;top:12px;align-self:start;max-height:calc(100vh - 24px);overflow-y:auto;background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px';

        const lessons = (m) => (m.lessons || []).map(l => {
            const isAct = active && l.id === active.lesson.id;
            const icon = !l.unlocked ? '🔒' : (l.completed ? '✓' : '▶');
            const color = !l.unlocked ? '#9ca3af' : (l.completed ? '#10b981' : (isAct ? 'var(--primary,#6366f1)' : 'inherit'));
            const bg = isAct ? 'rgba(99,102,241,.08)' : 'transparent';
            const weight = isAct ? '600' : '400';
            return '<button class="cp-lesson" data-id="' + l.id + '" style="display:flex;align-items:center;gap:10px;padding:9px 12px 9px 28px;width:100%;background:' + bg + ';border:0;border-left:3px solid ' + (isAct ? 'var(--primary,#6366f1)' : 'transparent') + ';color:' + color + ';font-weight:' + weight + ';text-align:left;cursor:' + (l.unlocked ? 'pointer' : 'not-allowed') + ';font-size:13px;line-height:1.35;font-family:inherit">'
                + '<span style="flex-shrink:0;width:16px;text-align:center;font-size:12px">' + icon + '</span>'
                + '<span style="flex:1;overflow:hidden;text-overflow:ellipsis">' + H.esc(l.title || '') + '</span>'
                + '</button>';
        }).join('');

        return '<aside id="cp-sidebar" style="' + base + '">'
            + '<div style="padding:14px 16px;border-bottom:1px solid var(--border,#e5e7eb);font-weight:700;font-size:14px;display:flex;align-items:center;justify-content:space-between">'
                + '<span>📚 Kursinhalt</span>'
                + (mob ? '<button id="cp-close" style="border:0;background:transparent;font-size:22px;cursor:pointer;color:inherit;line-height:1">×</button>' : '')
            + '</div>'
            + modules.map(m => {
                const allDone = (m.lessons || []).length && (m.lessons || []).every(l => l.completed);
                const ico = !m.unlocked ? ' 🔒' : (allDone ? ' ✓' : '');
                const hint = !m.unlocked && m.unlock_at
                    ? '<div style="font-size:11px;color:#9ca3af;padding:2px 16px 6px 16px">Frei ab ' + new Date(m.unlock_at).toLocaleDateString('de-DE') + '</div>'
                    : '';
                return '<div style="padding:10px 0">'
                    + '<div style="padding:6px 16px;font-size:12px;font-weight:700;color:' + (m.unlocked ? 'inherit' : '#9ca3af') + ';text-transform:uppercase;letter-spacing:.3px">' + H.esc(m.title || '') + ico + '</div>'
                    + hint
                    + lessons(m)
                    + '</div>';
            }).join('')
            + '</aside>'
            + (mob && drawerOpen ? '<div id="cp-overlay" style="position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:999"></div>' : '');
    }

    function renderMain() {
        if (!active) return '<div class="card"><div class="card-body" style="text-align:center;padding:60px 20px"><h3>Noch keine Lektion verfügbar</h3><p style="color:var(--text-muted)">Module sind noch nicht freigeschaltet.</p></div></div>';
        const l = active.lesson;
        const mod = active.module;
        const prev = prevLesson();
        const nxt = nextLesson();
        const hasPdf = !!(l.pdf_url || l.pdf_path);
        const hasQuiz = !!l.quiz_id;

        return '<div style="display:flex;flex-direction:column;gap:16px;min-width:0">'
            // Video
            + renderVideo(l.video_url)
            // Titel + Modul-Badge
            + '<div>'
                + '<div style="font-size:12px;color:var(--text-muted);text-transform:uppercase;letter-spacing:.4px;margin-bottom:4px">' + H.esc(mod.title || '') + '</div>'
                + '<h1 style="margin:0;font-size:22px;line-height:1.3">' + H.esc(l.title || '') + '</h1>'
            + '</div>'
            // Beschreibung
            + (l.description ? '<div style="line-height:1.65;white-space:pre-wrap;color:var(--text)">' + H.esc(l.description) + '</div>' : '')
            // PDF-Download (nur wenn vorhanden)
            + (hasPdf ? '<a href="' + H.esc(l.pdf_url || l.pdf_path) + '" target="_blank" rel="noopener" class="card" style="display:flex;align-items:center;gap:12px;padding:14px 16px;text-decoration:none;color:inherit;border:1px solid var(--border,#e5e7eb);border-radius:10px;background:var(--bg-card,#fff)">'
                + '<div style="font-size:28px">📥</div>'
                + '<div style="flex:1"><div style="font-weight:600;font-size:14px">Begleitmaterial herunterladen</div><div style="font-size:12px;color:var(--text-muted)">PDF zur Lektion</div></div>'
                + '<div style="color:var(--primary,#6366f1);font-size:13px;font-weight:600">Öffnen →</div>'
            + '</a>' : '')
            // Quiz-Platzhalter
            + (hasQuiz ? '<div class="card" style="padding:14px 16px;border:1px solid var(--border,#e5e7eb);border-radius:10px;background:var(--bg-card,#fff);display:flex;align-items:center;gap:12px">'
                + '<div style="font-size:28px">📝</div>'
                + '<div style="flex:1"><div style="font-weight:600;font-size:14px">Wissens-Check</div><div style="font-size:12px;color:var(--text-muted)">Quiz zur Lektion</div></div>'
                + '<button class="btn btn-secondary" style="padding:8px 14px;font-size:13px" onclick="Router.go(\'/quiz/' + l.quiz_id + '\')">Starten</button>'
            + '</div>' : '')
            // Nav-Buttons
            + '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding-top:8px;border-top:1px solid var(--border,#e5e7eb);margin-top:4px">'
                + '<button class="btn btn-ghost" id="cp-prev" ' + (prev ? '' : 'disabled') + ' style="padding:10px 14px;font-size:13px">← Zurück</button>'
                + '<button class="btn ' + (l.completed ? 'btn-ghost' : 'btn-primary') + '" id="cp-complete" style="padding:10px 16px;font-size:13px;flex:1;min-width:200px">' + (l.completed ? '✓ Abgeschlossen — zurücksetzen' : '✓ Als abgeschlossen markieren') + '</button>'
                + '<button class="btn btn-primary" id="cp-next" ' + (nxt ? '' : 'disabled') + ' style="padding:10px 14px;font-size:13px">Weiter →</button>'
            + '</div>'
        + '</div>';
    }

    function render() {
        const mob = isMobile();
        el.innerHTML =
            '<div style="max-width:1200px;margin:0 auto;padding:12px 12px 32px">'
                // Top-Bar mit Fortschritt
                + '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px">'
                    + '<a href="#/courses/' + slug + '" class="btn btn-ghost" style="padding:6px 10px;font-size:13px;text-decoration:none">← Kurs</a>'
                    + (mob ? '<button id="cp-menu" class="btn btn-ghost" style="padding:6px 10px;font-size:13px">📚 Module</button>' : '')
                    + '<div style="flex:1;min-width:140px">'
                        + '<div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px;color:var(--text-muted)"><span>Fortschritt</span><span><strong>' + progressPct + '%</strong></span></div>'
                        + '<div style="height:6px;background:var(--bg-secondary,#f0f2f5);border-radius:3px;overflow:hidden"><div style="width:' + progressPct + '%;height:100%;background:#10b981;transition:width .3s"></div></div>'
                    + '</div>'
                + '</div>'
                // Body Grid
                + '<div style="display:grid;grid-template-columns:' + (mob ? '1fr' : '300px 1fr') + ';gap:18px">'
                    + renderSidebar()
                    + '<main style="min-width:0">' + renderMain() + '</main>'
                + '</div>'
            + '</div>';

        // Events
        el.querySelectorAll('.cp-lesson').forEach(b => b.addEventListener('click', e => {
            setActiveById(parseInt(e.currentTarget.dataset.id, 10));
        }));
        const menu = document.getElementById('cp-menu');
        if (menu) menu.onclick = () => { drawerOpen = true; render(); };
        const close = document.getElementById('cp-close');
        if (close) close.onclick = () => { drawerOpen = false; render(); };
        const ov = document.getElementById('cp-overlay');
        if (ov) ov.onclick = () => { drawerOpen = false; render(); };
        const cb = document.getElementById('cp-complete');
        if (cb) cb.onclick = toggleComplete;
        const pb = document.getElementById('cp-prev');
        if (pb) pb.onclick = () => { const p = prevLesson(); if (p) { active = p; render(); window.scrollTo({ top: 0, behavior: 'smooth' }); } };
        const nb = document.getElementById('cp-next');
        if (nb) nb.onclick = () => { const n = nextLesson(); if (n) { active = n; render(); window.scrollTo({ top: 0, behavior: 'smooth' }); } };
    }

    // Resize-Handler (Drawer-Status anpassen)
    let rt;
    const onResize = () => {
        clearTimeout(rt);
        rt = setTimeout(() => { drawerOpen = !isMobile(); render(); }, 180);
    };
    window.addEventListener('resize', onResize);

    render();
}

})();
