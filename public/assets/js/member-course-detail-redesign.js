/**
 * member-course-detail-redesign.js v1.6
 *
 * v1.6: BUGFIX Punkte-Kurs galt als gratis. Ein Kurs mit points_unlock_cost>0
 *   ist NICHT kostenlos: isFree schliesst jetzt Punkte-Kurse aus, der grüne
 *   "kostenlos starten"-Button wird unterdrückt, Preis-Label zeigt "Mit Punkten"
 *   statt "Kostenlos", und der Punkte-Block ist der primäre CTA wenn kein Preis
 *   existiert. Verhindert, dass Member den Kurs ohne Einlösen mitnehmen.
 * v1.5: + Punkte-Freischaltung (points_unlock_cost). Wenn gesetzt, zeigt die
 *   Sales-View zusaetzlich zum Kauf-Button einen "Mit X Punkten freischalten"-
 *   Button (Alternative zum Kauf). Genug Punkte -> POST /courses/{slug}/redeem-points,
 *   danach Reload in den Player. Zu wenig Punkte -> Button disabled + Hinweis.
 * v1.4: Sales-View Fixes
 *   - Cover-Hintergrund transparent (statt schwarz)
 *   - "Zurück"-Button leitet immer auf /courses
 * v1.3: Sales-View Layout-Refinement
 *   - Body-Class + injected CSS (zuverlaessig alle Sidebar/Topbar-Varianten ausblenden)
 *   - Cover ohne Crop (object-fit: contain)
 *   - CTA direkt nach Stats (above-the-fold), nicht starr unten
 *   - Beschreibung als saubere Absaetze (\n\n -> <p>)
 *   - Footer mit Legal-Links zentriert
 * v1.2: Fullscreen-Redesign
 * v1.1: Sales-View ueberarbeitet
 * v1.0: Player-Redesign
 */
(function () {
    'use strict';

    function boot() {
        if (typeof Router === 'undefined' || !Router.add) return setTimeout(boot, 120);
        Router.add('/courses/:id', PageCourseRedesign, { auth: true });
    }
    boot();

    const C = {
        bg:'#f9fafb', card:'#ffffff', text:'#111827', muted:'#6b7280',
        border:'#e5e7eb', primary:'#10b981', primaryBg:'rgba(16,185,129,.10)',
        points:'#7c3aed'
    };
    const AP_KEY = 'gl_course_autoplay';
    const SALES_STYLE_ID = 'cr-sales-style';
    const SALES_BODY_CLS = 'gl-course-sales';

    function esc(s) { return (typeof H!=='undefined'&&H.esc) ? H.esc(s||'') : String(s||'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
    function fmtDur(s){ s=parseInt(s,10)||0; if(!s)return ''; const m=Math.floor(s/60),sec=s%60; return m+':'+(sec<10?'0':'')+sec; }

    function applySalesShell() {
        document.body.classList.add(SALES_BODY_CLS);
        if (document.getElementById(SALES_STYLE_ID)) return;
        const st = document.createElement('style');
        st.id = SALES_STYLE_ID;
        st.textContent =
            'body.'+SALES_BODY_CLS+' .topbar,'+
            'body.'+SALES_BODY_CLS+' .sidebar,'+
            'body.'+SALES_BODY_CLS+' .sidebar-backdrop,'+
            'body.'+SALES_BODY_CLS+' .sidebar-nav,'+
            'body.'+SALES_BODY_CLS+' .member-sidebar,'+
            'body.'+SALES_BODY_CLS+' .gl-sidebar-min,'+
            'body.'+SALES_BODY_CLS+' .layout-rail,'+
            'body.'+SALES_BODY_CLS+' .admin-layout-rail,'+
            'body.'+SALES_BODY_CLS+' .bubble-toggle,'+
            'body.'+SALES_BODY_CLS+' #ba-back-btn,'+
            'body.'+SALES_BODY_CLS+' #ah-back-btn{display:none!important}'+
            'body.'+SALES_BODY_CLS+' .main-content,'+
            'body.'+SALES_BODY_CLS+' .page-content,'+
            'body.'+SALES_BODY_CLS+' #page-content{margin:0!important;padding:0!important;max-width:none!important;width:100%!important}';
        document.head.appendChild(st);
    }

    function removeSalesShell() {
        document.body.classList.remove(SALES_BODY_CLS);
        const st = document.getElementById(SALES_STYLE_ID);
        if (st) st.remove();
        try { Layout.showShell(); } catch(e){}
    }

    function ensureShellGuard() {
        if (window.__crShellGuard) return;
        window.__crShellGuard = true;
        window.addEventListener('popstate', () => {
            const p = location.pathname || '';
            if (!/^\/courses\/[^\/]+/.test(p) || /^\/courses\/?$/.test(p)) {
                removeSalesShell();
            }
        });
    }

    async function PageCourseRedesign(params, el) {
        try { Layout && Layout.setTitle && Layout.setTitle('Lernen'); } catch(e){}
        document.body.classList.remove('gl-immersive');
        removeSalesShell();
        try { Layout && Layout.showShell && Layout.showShell(); } catch(e){}
        el.innerHTML = '<div style="padding:40px;text-align:center;color:'+C.muted+'">Lade Kurs…</div>';

        const slug = encodeURIComponent(params.id || params.slug || '');
        let res = null;
        try { res = await API.get('/courses/' + slug + '/player'); } catch(e){}

        if (!res || !res.course) {
            return renderSales(slug, el);
        }

        const course = res.course;
        const modules = res.modules || [];
        let progressPct = res.progress_pct || 0;
        let autoplay = localStorage.getItem(AP_KEY) === '1';

        const flat = [];
        modules.forEach(m => (m.lessons || []).forEach(l => flat.push({ lesson: l, module: m })));

        let active = flat.find(x => x.lesson.unlocked && !x.lesson.completed)
                  || flat.find(x => x.lesson.unlocked) || flat[0];

        const mob = () => window.innerWidth < 1024;
        let drawer = !mob();

        function bunnyThumb(url) {
            const m = url && url.match(/iframe\.mediadelivery\.net\/embed\/(\d+)\/([a-f0-9-]+)/i);
            if (!m) return null;
            return 'https://vz-'+m[1]+'.b-cdn.net/'+m[2]+'/thumbnail.jpg';
        }

        function renderVideo(url) {
            const wrap = 'position:relative;width:100%;aspect-ratio:16/9;background:#000;border-radius:12px;overflow:hidden;box-shadow:0 6px 24px rgba(0,0,0,.12)';
            if (!url) return '<div style="'+wrap+';display:flex;align-items:center;justify-content:center;color:#9ca3af;font-size:14px">📺 Kein Video</div>';
            const ap = autoplay ? '1' : '0';
            const iframe = src => '<div style="'+wrap+'"><iframe src="'+src+'" style="position:absolute;inset:0;width:100%;height:100%;border:0;display:block" allow="autoplay;encrypted-media;fullscreen;picture-in-picture" allowfullscreen></iframe></div>';
            if (/iframe\.mediadelivery\.net/.test(url)) { const sep = url.indexOf('?')>=0?'&':'?'; return iframe(url+sep+'autoplay='+ap); }
            let m;
            if ((m = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/))) return iframe('https://www.youtube.com/embed/'+m[1]+'?autoplay='+ap+'&rel=0&modestbranding=1');
            if ((m = url.match(/vimeo\.com\/(\d+)/))) return iframe('https://player.vimeo.com/video/'+m[1]+'?autoplay='+ap);
            if ((m = url.match(/loom\.com\/share\/([\w-]+)/))) return iframe('https://www.loom.com/embed/'+m[1]+(autoplay?'?autoplay=1':''));
            return '<div style="'+wrap+'"><video controls playsinline '+(autoplay?'autoplay':'')+' style="position:absolute;inset:0;width:100%;height:100%;display:block;object-fit:contain"><source src="'+esc(url)+'"></video></div>';
        }

        function thumb(l, n) {
            const dur = fmtDur(l.duration_seconds);
            const durB = dur ? '<span style="position:absolute;bottom:3px;right:3px;background:rgba(0,0,0,.78);color:#fff;font-size:10px;padding:1px 5px;border-radius:3px;font-weight:600">'+dur+'</span>' : '';
            const src = l.thumbnail_url || bunnyThumb(l.video_url);
            if (src) {
                return '<div style="position:relative;flex-shrink:0;width:84px;height:50px;border-radius:6px;overflow:hidden;background:#000">'
                    + '<img src="'+esc(src)+'" loading="lazy" onerror="this.style.display=\'none\'" style="width:100%;height:100%;object-fit:cover;display:block">'
                    + durB + '</div>';
            }
            return '<div style="position:relative;flex-shrink:0;width:84px;height:50px;border-radius:6px;overflow:hidden;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:15px">'+n+durB+'</div>';
        }

        function setActive(id) {
            const f = flat.find(x => x.lesson.id === id);
            if (!f) return;
            if (!f.lesson.unlocked) { try{Toast.error('Lektion noch nicht freigeschaltet');}catch(e){} return; }
            active = f;
            if (mob()) drawer = false;
            render(); window.scrollTo({top:0,behavior:'smooth'});
        }

        const idx = () => flat.findIndex(x => x.lesson.id === (active && active.lesson.id));
        const nextL = () => { for (let k = idx()+1; k < flat.length; k++) if (flat[k].lesson.unlocked) return flat[k]; return null; };
        const prevL = () => { for (let k = idx()-1; k >= 0; k--) if (flat[k].lesson.unlocked) return flat[k]; return null; };

        async function toggleDone() {
            if (!active) return;
            const l = active.lesson;
            const was = !!l.completed;
            const btn = document.getElementById('cr-done');
            if (btn) btn.disabled = true;
            try {
                const r = was ? await API.post('/courses/lessons/'+l.id+'/uncomplete')
                              : await API.post('/courses/lessons/'+l.id+'/complete');
                if (r) {
                    l.completed = !was;
                    if (typeof r.progress_pct === 'number') progressPct = r.progress_pct;
                    try{Toast.success(was?'Zurückgesetzt':'✓ Abgeschlossen');}catch(e){}
                    if (!was) { const n = nextL(); if (n) active = n; }
                    render();
                }
            } catch(e){}
            if (btn) btn.disabled = false;
        }

        function renderSidebar() {
            const m_ = mob();
            const base = m_
                ? 'position:fixed;top:0;right:0;bottom:0;width:88%;max-width:380px;background:'+C.card+';z-index:10000;overflow-y:auto;box-shadow:-4px 0 24px rgba(0,0,0,.2);transform:translateX('+(drawer?'0':'100%')+');transition:transform .25s'
                : 'position:sticky;top:12px;align-self:start;max-height:calc(100vh - 24px);overflow-y:auto;background:'+C.card+';border:1px solid '+C.border+';border-radius:12px';

            const cur = idx();
            const total = flat.length;
            const curN = cur >= 0 ? cur+1 : 1;
            let n = 0, bn = 0;

            const lessonBtn = (l) => {
                n++;
                const isA = active && l.id === active.lesson.id;
                const bg = isA ? C.primaryBg : 'transparent';
                const bd = isA ? C.primary : 'transparent';
                const lock = !l.unlocked ? '<div style="position:absolute;inset:0;background:rgba(0,0,0,.55);display:flex;align-items:center;justify-content:center;color:#fff;font-size:14px">🔒</div>' : '';
                const chk = l.completed ? '<span style="color:'+C.primary+';font-size:14px;flex-shrink:0">✓</span>' : '';
                return '<button class="cr-l" data-id="'+l.id+'" '+(l.unlocked?'':'disabled')+' style="display:flex;align-items:center;gap:10px;padding:9px 12px 9px 13px;width:100%;background:'+bg+';border:0;border-left:3px solid '+bd+';color:'+(l.unlocked?C.text:'#9ca3af')+';text-align:left;cursor:'+(l.unlocked?'pointer':'not-allowed')+';font-family:inherit">'
                    + '<span style="font-size:11px;color:'+C.muted+';width:18px;text-align:center;flex-shrink:0;font-weight:600">'+n+'</span>'
                    + '<div style="position:relative">'+thumb(l,n)+lock+'</div>'
                    + '<div style="flex:1;min-width:0"><div style="font-size:13px;font-weight:'+(isA?'600':'500')+';line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">'+esc(l.title)+'</div></div>'
                    + chk + '</button>';
            };

            const mods = modules.map(m => {
                bn++;
                const ls = m.lessons || [];
                const all = ls.length && ls.every(l => l.completed);
                const ic = !m.unlocked ? ' 🔒' : (all ? ' ✓' : '');
                const hint = (!m.unlocked && m.unlock_at) ? '<div style="font-size:11px;color:#9ca3af;padding:2px 16px 6px">Frei ab '+new Date(m.unlock_at).toLocaleDateString('de-DE')+'</div>' : '';
                return '<div style="padding:6px 0;border-top:1px solid '+C.border+'">'
                    + '<div style="padding:10px 16px 6px;font-size:11px;font-weight:700;color:'+(m.unlocked?C.text:'#9ca3af')+';text-transform:uppercase;letter-spacing:.5px">Modul '+bn+' · '+esc(m.title)+ic+'</div>'
                    + hint + ls.map(lessonBtn).join('') + '</div>';
            }).join('');

            return '<aside id="cr-side" style="'+base+'">'
                + '<div style="padding:14px 16px 12px;border-bottom:1px solid '+C.border+'">'
                    + '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">'
                        + '<div style="font-weight:700;font-size:14px;color:'+C.text+'">Kapitel</div>'
                        + (m_ ? '<button id="cr-close" style="border:0;background:transparent;font-size:22px;cursor:pointer;color:'+C.muted+';padding:0 4px">×</button>' : '')
                    + '</div>'
                    + '<div style="font-size:12px;color:'+C.muted+';margin-bottom:10px">Lektion '+curN+' von '+total+'</div>'
                    + '<label style="display:flex;align-items:center;gap:8px;font-size:13px;color:'+C.text+';cursor:pointer;user-select:none">'
                        + '<input type="checkbox" id="cr-ap" '+(autoplay?'checked':'')+' style="cursor:pointer;accent-color:'+C.primary+'"><span>Autoplay</span></label>'
                + '</div>'
                + mods + '</aside>'
                + (m_ && drawer ? '<div id="cr-ov" style="position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:9999"></div>' : '');
        }

        function renderMain() {
            if (!active) return '<div style="background:'+C.card+';border:1px solid '+C.border+';border-radius:12px;padding:60px 20px;text-align:center"><h3 style="margin:0 0 6px">Keine Lektion verfügbar</h3><p style="color:'+C.muted+';margin:0">Module noch nicht freigeschaltet.</p></div>';
            const l = active.lesson, m = active.module;
            const p = prevL(), nx = nextL();
            return ''
                + renderVideo(l.video_url)
                + '<div style="background:'+C.card+';border:1px solid '+C.border+';border-radius:12px;padding:20px;margin-top:16px">'
                    + '<div style="font-size:11px;color:'+C.muted+';text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;font-weight:600">'+esc(m.title)+'</div>'
                    + '<h1 style="margin:0 0 12px;font-size:22px;line-height:1.3;color:'+C.text+'">'+esc(l.title)+'</h1>'
                    + (l.description ? '<div style="line-height:1.65;white-space:pre-wrap;color:'+C.text+';font-size:14px">'+esc(l.description)+'</div>' : '')
                + '</div>'
                + '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:16px">'
                    + '<button id="cr-prev" '+(p?'':'disabled')+' style="padding:11px 16px;font-size:13px;background:'+C.card+';color:'+(p?C.text:'#9ca3af')+';border:1px solid '+C.border+';border-radius:8px;cursor:'+(p?'pointer':'not-allowed')+';font-weight:600">← Zurück</button>'
                    + '<button id="cr-done" style="padding:11px 18px;font-size:13px;background:'+(l.completed?C.card:C.primary)+';color:'+(l.completed?C.text:'#fff')+';border:1px solid '+(l.completed?C.border:C.primary)+';border-radius:8px;cursor:pointer;font-weight:600;flex:1;min-width:200px">'+(l.completed?'✓ Abgeschlossen – zurücksetzen':'✓ Als abgeschlossen markieren')+'</button>'
                    + '<button id="cr-next" '+(nx?'':'disabled')+' style="padding:11px 16px;font-size:13px;background:'+(nx?C.primary:C.card)+';color:'+(nx?'#fff':'#9ca3af')+';border:1px solid '+(nx?C.primary:C.border)+';border-radius:8px;cursor:'+(nx?'pointer':'not-allowed')+';font-weight:600">Weiter →</button>'
                + '</div>';
        }

        function render() {
            const m_ = mob();
            try { Layout.setTitle(course.title); } catch(e){}
            el.innerHTML =
                '<div style="background:'+C.bg+';min-height:100vh;color:'+C.text+'"><div style="max-width:1320px;margin:0 auto;padding:12px 14px 40px">'
                    + '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px">'
                        + '<a href="/courses" data-link style="padding:7px 12px;font-size:13px;text-decoration:none;background:'+C.card+';color:'+C.text+';border:1px solid '+C.border+';border-radius:8px;font-weight:500">← Kurse</a>'
                        + (m_ ? '<button id="cr-menu" style="padding:7px 12px;font-size:13px;background:'+C.card+';color:'+C.text+';border:1px solid '+C.border+';border-radius:8px;cursor:pointer;font-weight:500">📚 Kapitel</button>' : '')
                        + '<div style="flex:1;min-width:160px">'
                            + '<div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:4px;color:'+C.muted+'"><span>Fortschritt</span><span style="color:'+C.text+'"><strong>'+progressPct+'%</strong></span></div>'
                            + '<div style="height:7px;background:'+C.border+';border-radius:4px;overflow:hidden"><div style="width:'+progressPct+'%;height:100%;background:'+C.primary+';transition:width .3s"></div></div>'
                        + '</div>'
                    + '</div>'
                    + '<div style="display:grid;grid-template-columns:'+(m_?'1fr':'minmax(0,1fr) 380px')+';gap:20px;align-items:start">'
                        + '<main style="min-width:0">'+renderMain()+'</main>' + renderSidebar()
                    + '</div>'
                + '</div></div>';

            el.querySelectorAll('.cr-l').forEach(b => b.addEventListener('click', e => setActive(parseInt(e.currentTarget.dataset.id,10))));
            const $ = id => document.getElementById(id);
            $('cr-menu') && ($('cr-menu').onclick = () => { drawer = true; render(); });
            $('cr-close') && ($('cr-close').onclick = () => { drawer = false; render(); });
            $('cr-ov') && ($('cr-ov').onclick = () => { drawer = false; render(); });
            $('cr-done') && ($('cr-done').onclick = toggleDone);
            $('cr-prev') && ($('cr-prev').onclick = () => { const p = prevL(); if (p) { active = p; render(); window.scrollTo({top:0,behavior:'smooth'}); } });
            $('cr-next') && ($('cr-next').onclick = () => { const n = nextL(); if (n) { active = n; render(); window.scrollTo({top:0,behavior:'smooth'}); } });
            $('cr-ap') && ($('cr-ap').onchange = e => { autoplay = !!e.target.checked; localStorage.setItem(AP_KEY, autoplay?'1':'0'); });
        }

        let rt;
        window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(() => { drawer = !mob(); render(); }, 180); });
        render();
    }

    async function renderSales(slug, el) {
        let data = null;
        try { data = await API.get('/courses/' + slug); } catch(e){}

        if (!data || !data.course) {
            removeSalesShell();
            el.innerHTML = '<div style="padding:48px;text-align:center;max-width:480px;margin:40px auto;color:'+C.text+'"><h2 style="margin:0 0 12px">Kurs nicht gefunden</h2><a href="/courses" data-link style="display:inline-block;padding:10px 18px;background:'+C.primary+';color:#fff;border-radius:8px;text-decoration:none;font-weight:600">← Übersicht</a></div>';
            return;
        }

        applySalesShell();
        ensureShellGuard();

        const c = data.course;
        const mods = data.modules || [];
        const lessonTotal = mods.reduce((s,m)=>s+(parseInt(m.lesson_count,10)||0),0);
        const price = parseFloat(c.price) || 0;
        const hasDs24 = !!(c.digistore_product_id && String(c.digistore_product_id).trim() !== '');

        // Punkte-Freischaltung (vor isFree, da isFree davon abhaengt)
        const pointsCost = parseInt(c.points_unlock_cost, 10) || 0;
        const userPoints = parseInt(c.user_points, 10) || 0;
        const pointsEnabled = pointsCost > 0;
        const canAfford = pointsEnabled && userPoints >= pointsCost;

        // v1.6: Ein Punkte-Kurs ist NICHT gratis. Nur ohne Preis, ohne DS24 UND
        // ohne Punkte-Kosten ist ein Kurs wirklich kostenlos.
        const isFree = price <= 0 && !hasDs24 && !pointsEnabled;
        const checkoutUrl = hasDs24 ? 'https://www.digistore24.com/product/'+encodeURIComponent(c.digistore_product_id) : null;
        const priceTxt = price > 0
            ? price.toLocaleString('de-DE',{style:'currency',currency:'EUR'})
            : (pointsEnabled ? '⭐ Mit Punkten' : 'Kostenlos');

        try { Layout.setTitle(c.title); } catch(e){}

        // Cover: transparenter Hintergrund, object-fit:contain (kein Crop)
        const cover = c.thumbnail_url
            ? '<div style="background:transparent;display:flex;align-items:center;justify-content:center;max-height:420px;overflow:hidden"><img src="'+esc(c.thumbnail_url)+'" style="max-width:100%;max-height:420px;width:auto;height:auto;object-fit:contain;display:block"></div>'
            : '<div style="aspect-ratio:16/9;background:linear-gradient(135deg,#6366f1,#8b5cf6);display:flex;align-items:center;justify-content:center;color:#fff;font-size:56px">🎓</div>';

        const stats = (mods.length || lessonTotal)
            ? '<div style="display:flex;gap:20px;justify-content:center;font-size:13px;color:'+C.muted+';margin:16px 0 4px;flex-wrap:wrap">'
                + (mods.length ? '<span>📚 <strong style="color:'+C.text+'">'+mods.length+'</strong> Module</span>' : '')
                + (lessonTotal ? '<span>🎬 <strong style="color:'+C.text+'">'+lessonTotal+'</strong> Lektionen</span>' : '')
                + '</div>'
            : '';

        // Haupt-CTA (Kauf bzw. Gratis-Start)
        let ctaBtn = '';
        if (isFree) {
            ctaBtn = '<button id="cr-enroll" style="display:block;width:100%;padding:16px;background:'+C.primary+';color:#fff;border:0;border-radius:12px;font-weight:700;font-size:16px;cursor:pointer;box-shadow:0 4px 16px rgba(16,185,129,.35);font-family:inherit">🚀 Jetzt kostenlos starten</button>'
                + '<p style="font-size:12px;color:'+C.muted+';margin:10px 0 0;text-align:center">Sofortiger Zugriff · Keine Zahlung</p>';
        } else if (checkoutUrl) {
            ctaBtn = '<a href="'+esc(checkoutUrl)+'" target="_blank" rel="noopener" style="display:block;padding:16px;background:'+C.primary+';color:#fff;border-radius:12px;text-decoration:none;font-weight:700;font-size:16px;text-align:center;box-shadow:0 4px 16px rgba(16,185,129,.35)">🎁 Jetzt kaufen →</a>'
                + '<p style="font-size:12px;color:'+C.muted+';margin:10px 0 0;text-align:center">Sicheres Bezahlen über Digistore24</p>';
        } else if (!pointsEnabled) {
            // v1.6: Nur wenn es auch keinen Punkte-Weg gibt -> "nicht buchbar".
            ctaBtn = '<p style="color:'+C.muted+';margin:0;text-align:center;font-size:14px">Kurs derzeit nicht buchbar</p>';
        }
        // Bei reinem Punkte-Kurs bleibt ctaBtn leer -> der Punkte-Block ist der CTA.

        // v1.6: Punkte-Block. Bei Kauf-Kurs = Alternative ("oder mit Punkten"),
        // bei reinem Punkte-Kurs = primaerer CTA (ohne Trennlinie/Vorspann).
        let pointsBlock = '';
        if (pointsEnabled) {
            const hasMainCta = !!ctaBtn;
            const btnStyle = 'display:block;width:100%;padding:15px;border-radius:12px;font-weight:700;font-size:15px;font-family:inherit;text-align:center;border:2px solid '+C.points+';';
            let pBtn, pHint;
            if (canAfford) {
                pBtn = '<button id="cr-redeem" style="'+btnStyle+'background:'+C.points+';color:#fff;cursor:pointer;box-shadow:0 4px 16px rgba(124,58,237,.3)">⭐ Mit '+pointsCost+' Punkten freischalten</button>';
                pHint = 'Dein Punktestand: <strong style="color:'+C.text+'">'+userPoints+'</strong> Punkte · Zugang dauerhaft';
            } else {
                const miss = pointsCost - userPoints;
                pBtn = '<button disabled style="'+btnStyle+'background:#f3f0ff;color:'+C.points+';opacity:.7;cursor:not-allowed">⭐ Dir fehlen noch '+miss+' Punkte</button>';
                pHint = 'Dein Punktestand: <strong style="color:'+C.text+'">'+userPoints+'</strong> / '+pointsCost+' Punkte';
            }
            const lead = hasMainCta
                ? '<div style="margin-top:14px;padding-top:14px;border-top:1px dashed '+C.border+'"><div style="text-align:center;font-size:11px;color:'+C.muted+';text-transform:uppercase;letter-spacing:.5px;font-weight:600;margin-bottom:10px">oder mit Punkten</div>'
                : '<div>';
            pointsBlock = lead
                + pBtn
                + '<p style="font-size:12px;color:'+C.muted+';margin:10px 0 0;text-align:center">'+pHint+'</p>'
                + '</div>';
        }

        const ctaBox = '<div style="padding:18px 22px;background:linear-gradient(180deg,'+C.bg+' 0%,#fff 100%);border-top:1px solid '+C.border+'">'
            + '<div style="font-size:28px;font-weight:800;color:'+C.text+';text-align:center;margin-bottom:12px;letter-spacing:-0.5px">'+esc(priceTxt)+'</div>'
            + ctaBtn
            + pointsBlock
            + '</div>';

        const descHtml = c.description
            ? c.description.split(/\n\n+/).map(p => '<p style="margin:0 0 14px;line-height:1.7;color:'+C.text+';font-size:15px">'+esc(p.trim())+'</p>').join('')
            : '';

        el.innerHTML =
            '<div style="background:'+C.bg+';min-height:100vh;padding:18px 14px 24px">'
            + '<div style="max-width:680px;margin:0 auto">'
                + '<button id="cr-back" style="background:transparent;border:0;color:'+C.muted+';font-size:13px;cursor:pointer;padding:6px 4px;margin-bottom:10px;font-family:inherit;display:inline-flex;align-items:center;gap:4px">← Zurück</button>'
                + '<div style="background:'+C.card+';border:1px solid '+C.border+';border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,.06)">'
                    + cover
                    + '<div style="padding:24px 22px 18px">'
                        + '<h1 style="margin:0 0 8px;font-size:24px;line-height:1.25;color:'+C.text+';text-align:center;font-weight:800;letter-spacing:-0.3px">'+esc(c.title)+'</h1>'
                        + (c.sales_headline ? '<p style="margin:0;color:'+C.muted+';font-size:15px;line-height:1.5;text-align:center">'+esc(c.sales_headline)+'</p>' : '')
                        + stats
                    + '</div>'
                    + ctaBox
                    + (descHtml ? '<div style="padding:22px 22px 24px;border-top:1px solid '+C.border+'">'+descHtml+'</div>' : '')
                + '</div>'
                + '<div style="margin-top:22px;display:flex;justify-content:center;gap:18px;flex-wrap:wrap;font-size:12px;color:'+C.muted+'">'
                    + '<a href="/impressum" data-link style="color:'+C.muted+';text-decoration:none">Impressum</a>'
                    + '<a href="/datenschutz" data-link style="color:'+C.muted+';text-decoration:none">Datenschutz</a>'
                    + '<a href="/agb" data-link style="color:'+C.muted+';text-decoration:none">AGB</a>'
                + '</div>'
            + '</div></div>';

        const back = document.getElementById('cr-back');
        if (back) back.onclick = () => {
            removeSalesShell();
            if (typeof Router !== 'undefined' && Router.go) { Router.go('/courses'); return; }
            window.location.href = '/courses';
        };

        const enrollBtn = document.getElementById('cr-enroll');
        if (enrollBtn) enrollBtn.onclick = async () => {
            enrollBtn.disabled = true;
            enrollBtn.textContent = '⏳ Wird freigeschaltet…';
            try {
                const r = await API.post('/courses/' + slug + '/enroll');
                if (r) {
                    try { Toast.success('✓ Kurs freigeschaltet'); } catch(e){}
                    removeSalesShell();
                    setTimeout(() => window.location.reload(), 400);
                    return;
                }
            } catch(e){}
            enrollBtn.disabled = false;
            enrollBtn.textContent = '🚀 Jetzt kostenlos starten';
            try { Toast.error('Konnte nicht freischalten. Bitte erneut versuchen.'); } catch(e){}
        };

        // v1.5: Punkte-Freischaltung
        const redeemBtn = document.getElementById('cr-redeem');
        if (redeemBtn) redeemBtn.onclick = async () => {
            if (!confirm('Kurs für ' + pointsCost + ' Punkte dauerhaft freischalten?')) return;
            redeemBtn.disabled = true;
            const orig = redeemBtn.textContent;
            redeemBtn.textContent = '⏳ Wird freigeschaltet…';
            try {
                const r = await API.post('/courses/' + slug + '/redeem-points');
                if (r) {
                    try { Toast.success('⭐ Kurs freigeschaltet!'); } catch(e){}
                    try { window.dispatchEvent(new Event('gulu:points-changed')); } catch(e){}
                    removeSalesShell();
                    setTimeout(() => window.location.reload(), 400);
                    return;
                }
            } catch(e){}
            redeemBtn.disabled = false;
            redeemBtn.textContent = orig;
            try { Toast.error('Freischalten nicht möglich. Bitte erneut versuchen.'); } catch(e){}
        };
    }
})();
