/**
 * glulando — Member Course Player v4.1
 *
 * v4.1: Tool-Karte unterstuetzt jetzt den Orderbump-Fall. Das Backend
 *       (MemberCourse v2.5) liefert das zugeordnete Tool auch, wenn der Member
 *       es (noch) nicht besitzt: tool.owned=false + is_paid + price_eur, url=null.
 *       - owned=true  -> Karte "Dein Tool zum Kurs" mit "Oeffnen" (wie v4.0).
 *       - owned=false -> Kauf-Karte "Fuer X freischalten"; Klick oeffnet die
 *         bestehende DS24-Paywall (window.GlToolPaywall aus
 *         member-tool-paywall-patch.js v1.1), inkl. "bereits gekauft"-Pruefung.
 *       Fail-safe: kein GlToolPaywall -> Karte oeffnet /tool/{id} als Fallback.
 *
 * v4.0: + Tool-Karte "Dein Tool zum Kurs". Wenn das Backend (getPlayer v2.4)
 *       ein zugeordnetes Tool mitliefert (res.tool = {id,title,url}), wird ganz
 *       oben im Hauptbereich eine prominente Karte mit direktem Link zum Tool
 *       angezeigt (oeffnet in neuem Tab). So findet der Member sein
 *       freigeschaltetes Tool direkt im Kurs — ohne Umweg ueber den Space.
 *       Additiv, fail-safe (kein Tool -> keine Karte).
 *
 * v3.9: + CTA-Buttons pro Lektion. Wenn eine Lektion `buttons` ([{label,url}])
 *       hat, werden sie unter der Lektions-Beschreibung als anklickbare
 *       Buttons gerendert (oeffnen in neuem Tab). Mobile-optimiert (Wrap).
 *
 * v3.8: Bunny-Stream Unterstuetzung erweitert. Bisher wurde nur die fertige
 *       Embed-URL (iframe.mediadelivery.net) erkannt. Jetzt wird auch die
 *       Share-/Vorschau-URL aus dem Bunny-Dashboard akzeptiert:
 *         https://player.mediadelivery.net/play/{libraryId}/{videoGuid}
 *       Sie wird automatisch in die korrekte Embed-URL umgewandelt:
 *         https://iframe.mediadelivery.net/embed/{libraryId}/{videoGuid}
 *       Admins koennen also den Link direkt aus Bunny einfuegen.
 *
 * v3.7: Begleitmaterial-Download nutzt jetzt resource_id (Lektion-Datei aus
 *       dem Resource-System) -> Link auf /resources/{id}. Vorher pruefte der
 *       Player l.pdf_url/l.pdf_path, die es nicht gibt -> Download erschien nie.
 *
 * v3.6: Bugfix Fortschrittsbalken erreicht 100% wenn alle Lektionen
 *       abgeschlossen sind. Bisher wurde progress_pct blind vom Backend
 *       uebernommen -- das Backend zaehlt aber offenbar anders (z.B. inkl.
 *       gesperrter Lektionen oder mit Rundungsfehler), wodurch der Balken
 *       bei UI-seitig 100% completed stehengeblieben ist bei z.B. 87%.
 *       Fix: progressPct wird jetzt lokal aus dem flat-Array berechnet
 *       (completed / unlocked-or-completed). So passt der Balken IMMER
 *       zum sichtbaren Lektionen-Status.
 *
 * v3.5: Scroll-Reset auch bei Navigation aus Space-Feed (mehrfach via rAF).
 * v3.4: Scroll-Reset beim Init.
 * v3.3: Zurueck-Button via data-link (echter Pfad statt #-Hash).
 * v3.2: Lock-Screen mit HTTP-Status-Debug.
 * v3.1: Route-Pattern :slug (Router-Syntax).
 *
 * Route: /courses/:slug/learn
 */

(function () {
'use strict';

const C = {
    bg:'#f9fafb', card:'#ffffff', text:'#111827', muted:'#6b7280',
    border:'#e5e7eb', primary:'#10b981', primaryBg:'rgba(16,185,129,.10)', accent:'#6366f1'
};

const AUTOPLAY_KEY = 'gl_course_autoplay';

function hardScrollTop() {
    try { window.scrollTo({ top: 0, left: 0, behavior: 'auto' }); } catch (e) {
        try { window.scrollTo(0, 0); } catch (e2) {}
    }
    try { if (document.documentElement) document.documentElement.scrollTop = 0; } catch (e) {}
    try { if (document.body) document.body.scrollTop = 0; } catch (e) {}
}

function bootRoute() {
    if (typeof Router === 'undefined' || !Router.add) return setTimeout(bootRoute, 100);
    Router.add('/courses/:slug/learn', PageCoursePlayer, { auth: true });
}
bootRoute();

function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

async function PageCoursePlayer(params, el) {
    try { Layout && Layout.setTitle && Layout.setTitle('Lernen'); } catch (e) {}
    hardScrollTop();
    el.innerHTML = '<div style="padding:40px;text-align:center;color:' + C.muted + '">Lade Kurs…</div>';

    const slug = encodeURIComponent(params.slug);

    let res = null;
    let debugStatus = '?';
    let debugMessage = '';
    let debugError = '';
    try {
        const apiBase = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
        const headers = { 'Accept': 'application/json' };
        if (typeof State !== 'undefined' && State.token) {
            headers['Authorization'] = 'Bearer ' + State.token;
        }
        const r = await fetch(apiBase + '/courses/' + slug + '/player', {
            method: 'GET', headers: headers, credentials: 'include'
        });
        debugStatus = String(r.status);
        let data = {};
        try { data = await r.json(); } catch (e) { debugError = 'JSON-Parse fehlgeschlagen'; }
        debugMessage = data.message || r.statusText || '';
        console.log('[Course-Player] GET /courses/' + slug + '/player ->', r.status, data);
        if (r.ok) {
            res = data.data || data;
        }
    } catch (e) {
        debugError = e && e.message ? e.message : String(e);
        console.error('[Course-Player] Fetch-Fehler:', e);
    }

    if (!res || !res.course) {
        const dbgLine = 'HTTP ' + debugStatus + (debugMessage ? ' · ' + debugMessage : '') + (debugError ? ' · ' + debugError : '');
        console.warn('[Course-Player] Kein Zugriff. Debug:', dbgLine);
        el.innerHTML = '<div style="padding:48px 16px;text-align:center;max-width:520px;margin:40px auto;background:' + C.card + ';border-radius:12px;color:' + C.text + '">'
            + '<div style="font-size:48px;margin-bottom:12px">🔒</div>'
            + '<h2 style="margin:0 0 8px;color:' + C.text + '">Kein Zugriff</h2>'
            + '<p style="color:' + C.muted + ';margin:0 0 16px">Du hast diesen Kurs noch nicht freigeschaltet.</p>'
            + '<div style="font-size:11px;color:#9ca3af;margin:0 0 20px;padding:8px 10px;background:#f3f4f6;border-radius:6px;font-family:monospace;word-break:break-all">Debug: ' + escapeHtml(dbgLine) + '</div>'
            + '<a href="/courses/' + slug + '" data-link style="display:inline-block;padding:10px 18px;background:' + C.primary + ';color:#fff;border-radius:8px;text-decoration:none;font-weight:600">Zur Kurs-Seite</a>'
            + '</div>';
        return;
    }

    const course = res.course;
    const modules = res.modules || [];
    const tool = res.tool || null; // v4.0/v4.1: zugeordnetes Tool (kann null sein)
    let autoplay = localStorage.getItem(AUTOPLAY_KEY) === '1';
    try { Layout.setTitle(course.title); } catch (e) {}

    const flat = [];
    modules.forEach(m => (m.lessons || []).forEach(l => flat.push({ lesson: l, module: m })));

    /* v3.6: Fortschritt lokal aus tatsaechlichem Lektionen-Status berechnen.
       Basis = freigeschaltete Lektionen (oder bereits abgeschlossene, falls
       der Status durch ein Backend-Detail noch "locked" zurueckkommt).
       So passt der Balken IMMER zur sichtbaren UI. */
    function computeProgress() {
        const counted = flat.filter(x => x.lesson.unlocked || x.lesson.completed);
        if (!counted.length) return 0;
        const done = counted.filter(x => x.lesson.completed).length;
        return Math.round((done / counted.length) * 100);
    }
    let progressPct = computeProgress();

    let active = flat.find(x => x.lesson.unlocked && !x.lesson.completed)
              || flat.find(x => x.lesson.unlocked)
              || flat[0];

    const isMobile = () => window.innerWidth < 1024;
    let drawerOpen = !isMobile();

    function escape(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s || '');
        return escapeHtml(s);
    }

    function fmtDuration(sec) {
        sec = parseInt(sec, 10) || 0;
        if (!sec) return '';
        const m = Math.floor(sec / 60), s = sec % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    function setActiveById(id) {
        const found = flat.find(x => x.lesson.id === id);
        if (!found) return;
        if (!found.lesson.unlocked) { Toast && Toast.error && Toast.error('Lektion noch nicht freigeschaltet'); return; }
        active = found;
        if (isMobile()) drawerOpen = false;
        render();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    const idx = () => flat.findIndex(x => x.lesson.id === (active && active.lesson.id));
    const prevLesson = () => { for (let k = idx() - 1; k >= 0; k--) if (flat[k].lesson.unlocked) return flat[k]; return null; };
    const nextLesson = () => { for (let k = idx() + 1; k < flat.length; k++) if (flat[k].lesson.unlocked) return flat[k]; return null; };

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
                /* v3.6: Nicht mehr blind vom Backend uebernehmen -- lokal berechnen */
                progressPct = computeProgress();
                Toast && Toast.success && Toast.success(wasDone ? 'Zurückgesetzt' : '✓ Abgeschlossen');
                if (!wasDone && autoplay) { const n = nextLesson(); if (n) active = n; }
                else if (!wasDone) { const n = nextLesson(); if (n) active = n; }
                render();
            }
        } catch (e) {}
        if (btn) btn.disabled = false;
    }

    /* v4.1: Klick auf die Orderbump-Kauf-Karte -> bestehende DS24-Paywall
       oeffnen (wiederverwendet aus member-tool-paywall-patch.js v1.1). */
    function openToolPaywall() {
        if (!tool || !tool.id) return;
        if (window.GlToolPaywall && typeof window.GlToolPaywall.openPaywall === 'function') {
            window.GlToolPaywall.openPaywall(tool.id, { price_eur: tool.price_eur, is_paid: tool.is_paid });
        } else {
            // Fallback: Tool-Seite direkt (zeigt selbst die Paywall).
            window.open(location.origin + '/tool/' + tool.id, '_blank');
        }
    }

    /* v3.8: Bunny Share-/Vorschau-URL in Embed-URL umwandeln.
       player.mediadelivery.net/play/{lib}/{guid} -> iframe.mediadelivery.net/embed/{lib}/{guid}
       Query-Parameter (falls vorhanden) bleiben erhalten. */
    function normalizeVideoUrl(url) {
        if (!url) return url;
        const m = url.match(/player\.mediadelivery\.net\/play\/(\d+)\/([0-9a-fA-F-]+)(\?[^#]*)?/);
        if (m) {
            return 'https://iframe.mediadelivery.net/embed/' + m[1] + '/' + m[2] + (m[3] || '');
        }
        return url;
    }

    function renderVideo(rawUrl) {
        const url = normalizeVideoUrl(rawUrl);
        const wrap = 'position:relative;width:100%;aspect-ratio:16/9;background:#000;border-radius:12px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.12)';
        if (!url) return '<div style="' + wrap + ';display:flex;align-items:center;justify-content:center;color:#9ca3af;font-size:14px">📺 Kein Video verfügbar</div>';
        const ap = autoplay ? '1' : '0';
        const iframe = src => '<div style="' + wrap + '"><iframe src="' + src + '" style="position:absolute;inset:0;width:100%;height:100%;border:0;display:block" allow="autoplay;encrypted-media;fullscreen;picture-in-picture" allowfullscreen></iframe></div>';
        if (/iframe\.mediadelivery\.net/.test(url)) {
            const sep = url.indexOf('?') >= 0 ? '&' : '?';
            return iframe(url + sep + 'autoplay=' + ap);
        }
        let m;
        if ((m = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/))) return iframe('https://www.youtube.com/embed/' + m[1] + '?autoplay=' + ap + '&rel=0&modestbranding=1');
        if ((m = url.match(/vimeo\.com\/(\d+)/))) return iframe('https://player.vimeo.com/video/' + m[1] + '?autoplay=' + ap);
        if ((m = url.match(/loom\.com\/share\/([\w-]+)/))) return iframe('https://www.loom.com/embed/' + m[1] + (autoplay ? '?autoplay=1' : ''));
        return '<div style="' + wrap + '"><video controls playsinline ' + (autoplay ? 'autoplay' : '') + ' style="position:absolute;inset:0;width:100%;height:100%;display:block;object-fit:cover"><source src="' + escape(url) + '"></video></div>';
    }

    /* v4.1: Tool-Karte. Zwei Zustaende:
       - owned=true (oder legacy: tool.url gesetzt): "Dein Tool zum Kurs" -> Oeffnen.
       - owned=false + is_paid: Orderbump-Kauf-Karte -> "Fuer X freischalten"
         (Klick -> openToolPaywall via id #cp-tool-buy, in render() gebunden).
       Fail-safe: kein tool -> ''. */
    function renderToolCard() {
        if (!tool || !tool.title) return '';
        const title = escape(tool.title);
        const owned = tool.owned !== false && (tool.owned === true || !!tool.url);

        if (owned) {
            if (!tool.url || !/^\/tool\//.test(String(tool.url))) return '';
            const href = escape(tool.url);
            return '<a href="' + href + '" target="_blank" rel="noopener noreferrer" '
                + 'style="display:flex;align-items:center;gap:14px;padding:16px 18px;margin-bottom:16px;text-decoration:none;'
                + 'background:linear-gradient(135deg,#0f172a,#1e1b4b);border:1px solid ' + C.accent + ';border-radius:14px;'
                + 'box-shadow:0 6px 20px rgba(99,102,241,.25)">'
                + '<div style="font-size:26px;line-height:1;flex-shrink:0">🛠️</div>'
                + '<div style="flex:1;min-width:0">'
                    + '<div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#a5b4fc;margin-bottom:3px">Dein Tool zum Kurs</div>'
                    + '<div style="font-size:15px;font-weight:700;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + title + '</div>'
                + '</div>'
                + '<div style="flex-shrink:0;background:' + C.accent + ';color:#fff;font-size:13px;font-weight:700;padding:10px 16px;border-radius:10px">Öffnen →</div>'
                + '</a>';
        }

        // Orderbump-Kauf-Karte (bezahltes, noch nicht gekauftes Tool).
        const price = (tool.price_eur != null && Number(tool.price_eur) > 0)
            ? Number(tool.price_eur).toFixed(2).replace('.', ',') + ' €' : '';
        const cta = price ? ('Für ' + price + ' freischalten') : 'Jetzt freischalten';
        return '<div id="cp-tool-buy" role="button" tabindex="0" '
            + 'style="display:flex;align-items:center;gap:14px;padding:16px 18px;margin-bottom:16px;cursor:pointer;'
            + 'background:linear-gradient(135deg,#0f172a,#1e1b4b);border:1px solid #f59e0b;border-radius:14px;'
            + 'box-shadow:0 6px 20px rgba(245,158,11,.25)">'
            + '<div style="font-size:26px;line-height:1;flex-shrink:0">🔓</div>'
            + '<div style="flex:1;min-width:0">'
                + '<div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#fcd34d;margin-bottom:3px">Passendes Tool zum Kurs</div>'
                + '<div style="font-size:15px;font-weight:700;color:#fff;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + title + '</div>'
            + '</div>'
            + '<div style="flex-shrink:0;background:linear-gradient(90deg,#059669,#10b981);color:#fff;font-size:13px;font-weight:700;padding:10px 16px;border-radius:10px;white-space:nowrap">' + escape(cta) + '</div>'
            + '</div>';
    }

    /* v3.9: CTA-Buttons einer Lektion rendern. Erwartet ein Array von
       {label,url}. Nur http(s)-Links werden angezeigt (fail-safe). */
    function renderLessonButtons(buttons) {
        if (!Array.isArray(buttons) || !buttons.length) return '';
        const valid = buttons.filter(b => b && b.label && b.url && /^https?:\/\//i.test(b.url));
        if (!valid.length) return '';
        const items = valid.map(b =>
            '<a href="' + escape(b.url) + '" target="_blank" rel="noopener noreferrer" '
            + 'style="display:inline-flex;align-items:center;gap:6px;padding:11px 18px;background:' + C.primary + ';color:#fff;text-decoration:none;border-radius:8px;font-size:14px;font-weight:600;line-height:1.2">'
            + escape(b.label) + ' →</a>'
        ).join('');
        return '<div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:14px">' + items + '</div>';
    }

    function lessonThumb(l, num) {
        const dur = fmtDuration(l.duration_seconds);
        const durBadge = dur ? '<span style="position:absolute;bottom:3px;right:3px;background:rgba(0,0,0,.75);color:#fff;font-size:10px;padding:1px 4px;border-radius:3px;font-weight:600">' + dur + '</span>' : '';
        if (l.thumbnail_url) {
            return '<div style="position:relative;flex-shrink:0;width:72px;height:44px;border-radius:6px;overflow:hidden;background:#000">'
                + '<img src="' + escape(l.thumbnail_url) + '" loading="lazy" style="width:100%;height:100%;object-fit:cover;display:block">'
                + durBadge + '</div>';
        }
        return '<div style="position:relative;flex-shrink:0;width:72px;height:44px;border-radius:6px;overflow:hidden;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:14px">'
            + num + durBadge + '</div>';
    }

    function renderSidebar() {
        const mob = isMobile();
        const base = mob
            ? 'position:fixed;top:0;right:0;bottom:0;width:88%;max-width:380px;background:' + C.card + ';color:' + C.text + ';z-index:10000;overflow-y:auto;box-shadow:-4px 0 24px rgba(0,0,0,.2);transform:translateX(' + (drawerOpen ? '0' : '100%') + ');transition:transform .25s'
            : 'position:sticky;top:12px;align-self:start;max-height:calc(100vh - 24px);overflow-y:auto;background:' + C.card + ';color:' + C.text + ';border:1px solid ' + C.border + ';border-radius:12px';

        const curIdx = idx();
        const totalCount = flat.length;
        const curNum = curIdx >= 0 ? curIdx + 1 : 1;

        let globalNum = 0;
        const lessonBtn = (l) => {
            globalNum++;
            const isAct = active && l.id === active.lesson.id;
            const bg = isAct ? C.primaryBg : 'transparent';
            const bord = isAct ? C.primary : 'transparent';
            const lock = !l.unlocked ? '<div style="position:absolute;inset:0;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center;color:#fff;font-size:14px">🔒</div>' : '';
            const check = l.completed ? '<span style="color:' + C.primary + ';font-size:13px;flex-shrink:0">✓</span>' : '';
            return '<button class="cp-lesson" data-id="' + l.id + '" ' + (l.unlocked ? '' : 'disabled') + ' style="display:flex;align-items:center;gap:10px;padding:8px 12px 8px 13px;width:100%;background:' + bg + ';border:0;border-left:3px solid ' + bord + ';color:' + (l.unlocked ? C.text : '#9ca3af') + ';text-align:left;cursor:' + (l.unlocked ? 'pointer' : 'not-allowed') + ';font-family:inherit">'
                + '<span style="font-size:11px;color:' + C.muted + ';width:18px;text-align:center;flex-shrink:0;font-weight:600">' + globalNum + '</span>'
                + '<div style="position:relative">' + lessonThumb(l, globalNum) + lock + '</div>'
                + '<div style="flex:1;min-width:0">'
                    + '<div style="font-size:13px;font-weight:' + (isAct ? '600' : '500') + ';line-height:1.3;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical">' + escape(l.title) + '</div>'
                + '</div>'
                + check
                + '</button>';
        };

        let blockNum = 0;
        const modBlocks = modules.map(m => {
            const lessons = m.lessons || [];
            const allDone = lessons.length && lessons.every(l => l.completed);
            const ico = !m.unlocked ? ' 🔒' : (allDone ? ' ✓' : '');
            const hint = !m.unlocked && m.unlock_at
                ? '<div style="font-size:11px;color:#9ca3af;padding:2px 16px 6px">Frei ab ' + new Date(m.unlock_at).toLocaleDateString('de-DE') + '</div>'
                : '';
            blockNum++;
            return '<div style="padding:6px 0;border-top:1px solid ' + C.border + '">'
                + '<div style="padding:10px 16px 6px;font-size:11px;font-weight:700;color:' + (m.unlocked ? C.text : '#9ca3af') + ';text-transform:uppercase;letter-spacing:.5px">Modul ' + blockNum + ' · ' + escape(m.title) + ico + '</div>'
                + hint
                + lessons.map(lessonBtn).join('')
                + '</div>';
        }).join('');

        return '<aside id="cp-sidebar" style="' + base + '">'
            + '<div style="padding:14px 16px 12px;border-bottom:1px solid ' + C.border + '">'
                + '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">'
                    + '<div style="font-weight:700;font-size:14px;color:' + C.text + '">Kapitel</div>'
                    + (mob ? '<button id="cp-close" style="border:0;background:transparent;font-size:22px;cursor:pointer;color:' + C.muted + ';line-height:1;padding:0 4px">×</button>' : '')
                + '</div>'
                + '<div style="font-size:12px;color:' + C.muted + ';margin-bottom:10px">Lektion ' + curNum + ' von ' + totalCount + '</div>'
                + '<label style="display:flex;align-items:center;gap:8px;font-size:13px;color:' + C.text + ';cursor:pointer;user-select:none">'
                    + '<input type="checkbox" id="cp-autoplay" ' + (autoplay ? 'checked' : '') + ' style="cursor:pointer;accent-color:' + C.primary + '">'
                    + '<span>Autoplay</span>'
                + '</label>'
            + '</div>'
            + modBlocks
            + '</aside>'
            + (mob && drawerOpen ? '<div id="cp-overlay" style="position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999"></div>' : '');
    }

    function renderMain() {
        if (!active) return renderToolCard() + '<div style="background:' + C.card + ';color:' + C.text + ';border-radius:12px;padding:60px 20px;text-align:center"><h3 style="margin:0 0 6px">Keine Lektion verfügbar</h3><p style="color:' + C.muted + ';margin:0">Module noch nicht freigeschaltet.</p></div>';
        const l = active.lesson;
        const mod = active.module;
        const prev = prevLesson();
        const nxt = nextLesson();
        // v3.7: Begleitmaterial = an die Lektion gehaengte Resource (resource_id)
        const hasFile = !!l.resource_id;
        const fileName = l.resource_name || 'PDF zur Lektion';
        const hasQuiz = !!l.quiz_id;

        return ''
            + renderToolCard() /* v4.0/v4.1: Tool-Karte ganz oben */
            + renderVideo(l.video_url)
            + '<div style="background:' + C.card + ';color:' + C.text + ';border-radius:12px;padding:20px;margin-top:16px;border:1px solid ' + C.border + '">'
                + '<div style="font-size:11px;color:' + C.muted + ';text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;font-weight:600">' + escape(mod.title) + '</div>'
                + '<h1 style="margin:0 0 12px;font-size:22px;line-height:1.3;color:' + C.text + '">' + escape(l.title) + '</h1>'
                + (l.description ? '<div style="line-height:1.65;white-space:pre-wrap;color:' + C.text + ';font-size:14px">' + escape(l.description) + '</div>' : '')
                + renderLessonButtons(l.buttons)
            + '</div>'
            + (hasFile ? '<a href="/resources/' + encodeURIComponent(l.resource_id) + '" target="_blank" rel="noopener" style="display:flex;align-items:center;gap:12px;padding:14px 18px;margin-top:12px;text-decoration:none;background:' + C.card + ';border:1px solid ' + C.border + ';border-radius:10px;color:' + C.text + '">'
                + '<div style="font-size:28px">📥</div>'
                + '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px;color:' + C.text + ';overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + escape(fileName) + '</div><div style="font-size:12px;color:' + C.muted + '">Begleitmaterial herunterladen</div></div>'
                + '<div style="color:' + C.primary + ';font-size:13px;font-weight:600;flex-shrink:0">Öffnen →</div>'
            + '</a>' : '')
            + (hasQuiz ? '<div style="display:flex;align-items:center;gap:12px;padding:14px 18px;margin-top:12px;background:' + C.card + ';border:1px solid ' + C.border + ';border-radius:10px;color:' + C.text + '">'
                + '<div style="font-size:28px">📝</div>'
                + '<div style="flex:1"><div style="font-weight:600;font-size:14px">Wissens-Check</div><div style="font-size:12px;color:' + C.muted + '">Quiz zur Lektion</div></div>'
                + '<button onclick="Router.go(\'/quiz/' + l.quiz_id + '\')" style="padding:8px 14px;background:' + C.accent + ';color:#fff;border:0;border-radius:8px;font-size:13px;cursor:pointer;font-weight:600">Starten</button>'
            + '</div>' : '')
            + '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:16px">'
                + '<button id="cp-prev" ' + (prev ? '' : 'disabled') + ' style="padding:11px 16px;font-size:13px;background:' + C.card + ';color:' + (prev ? C.text : '#9ca3af') + ';border:1px solid ' + C.border + ';border-radius:8px;cursor:' + (prev ? 'pointer' : 'not-allowed') + ';font-weight:600">← Zurück</button>'
                + '<button id="cp-complete" style="padding:11px 18px;font-size:13px;background:' + (l.completed ? C.card : C.primary) + ';color:' + (l.completed ? C.text : '#fff') + ';border:1px solid ' + (l.completed ? C.border : C.primary) + ';border-radius:8px;cursor:pointer;font-weight:600;flex:1;min-width:200px">' + (l.completed ? '✓ Abgeschlossen – zurücksetzen' : '✓ Als abgeschlossen markieren') + '</button>'
                + '<button id="cp-next" ' + (nxt ? '' : 'disabled') + ' style="padding:11px 16px;font-size:13px;background:' + (nxt ? C.primary : C.card) + ';color:' + (nxt ? '#fff' : '#9ca3af') + ';border:1px solid ' + (nxt ? C.primary : C.border) + ';border-radius:8px;cursor:' + (nxt ? 'pointer' : 'not-allowed') + ';font-weight:600">Weiter →</button>'
            + '</div>';
    }

    function render() {
        const mob = isMobile();
        el.innerHTML =
            '<div style="background:' + C.bg + ';min-height:100vh;color:' + C.text + '"><div style="max-width:1320px;margin:0 auto;padding:12px 14px 40px">'
                + '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">'
                    + '<a href="/courses/' + slug + '" data-link style="padding:7px 12px;font-size:13px;text-decoration:none;background:' + C.card + ';color:' + C.text + ';border:1px solid ' + C.border + ';border-radius:8px;font-weight:500">← Kurs</a>'
                    + (mob ? '<button id="cp-menu" style="padding:7px 12px;font-size:13px;background:' + C.card + ';color:' + C.text + ';border:1px solid ' + C.border + ';border-radius:8px;cursor:pointer;font-weight:500">📚 Kapitel</button>' : '')
                    + '<div style="flex:1;min-width:160px">'
                        + '<div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:4px;color:' + C.muted + '"><span>Fortschritt</span><span style="color:' + C.text + '"><strong>' + progressPct + '%</strong></span></div>'
                        + '<div style="height:7px;background:' + C.border + ';border-radius:4px;overflow:hidden"><div style="width:' + progressPct + '%;height:100%;background:' + C.primary + ';transition:width .3s"></div></div>'
                    + '</div>'
                + '</div>'
                + '<div style="display:grid;grid-template-columns:' + (mob ? '1fr' : 'minmax(0,1fr) 360px') + ';gap:20px;align-items:start">'
                    + '<main style="min-width:0">' + renderMain() + '</main>'
                    + renderSidebar()
                + '</div>'
            + '</div></div>';

        el.querySelectorAll('.cp-lesson').forEach(b => b.addEventListener('click', e => setActiveById(parseInt(e.currentTarget.dataset.id, 10))));
        const menu = document.getElementById('cp-menu'); if (menu) menu.onclick = () => { drawerOpen = true; render(); };
        const close = document.getElementById('cp-close'); if (close) close.onclick = () => { drawerOpen = false; render(); };
        const ov = document.getElementById('cp-overlay'); if (ov) ov.onclick = () => { drawerOpen = false; render(); };
        const cb = document.getElementById('cp-complete'); if (cb) cb.onclick = toggleComplete;
        const pb = document.getElementById('cp-prev'); if (pb) pb.onclick = () => { const p = prevLesson(); if (p) { active = p; render(); window.scrollTo({ top: 0, behavior: 'smooth' }); } };
        const nb = document.getElementById('cp-next'); if (nb) nb.onclick = () => { const n = nextLesson(); if (n) { active = n; render(); window.scrollTo({ top: 0, behavior: 'smooth' }); } };
        const ap = document.getElementById('cp-autoplay'); if (ap) ap.onchange = e => { autoplay = !!e.target.checked; localStorage.setItem(AUTOPLAY_KEY, autoplay ? '1' : '0'); };
        /* v4.1: Orderbump-Kauf-Karte -> Paywall */
        const tbuy = document.getElementById('cp-tool-buy');
        if (tbuy) {
            tbuy.onclick = openToolPaywall;
            tbuy.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openToolPaywall(); } };
        }
    }

    let rt;
    window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(() => { drawerOpen = !isMobile(); render(); }, 180); });

    render();

    hardScrollTop();
    if (typeof requestAnimationFrame === 'function') {
        requestAnimationFrame(function(){ hardScrollTop(); });
    }
    setTimeout(hardScrollTop, 0);
    setTimeout(hardScrollTop, 120);
}

})();
