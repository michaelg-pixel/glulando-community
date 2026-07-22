/**
 * glulando — Member Courses v1.3
 *
 * v1.3: FIX "← Übersicht"-Zurück-Link auf der Bundle- und Kurs-Detailseite
 *       reagierte mobil nicht. Ursache: href="#/courses" wird vom SPA-Router
 *       (echte Pfade ohne #) nicht aufgeloest -> Klick tat nichts. Jetzt echter
 *       Klick-Handler mit history.back() (Fallback Router.go('/courses')), damit
 *       der Nutzer dorthin zurueckkommt, wo er herkam (z.B. Kurse-Space).
 * v1.2: Kurskarten zeigen "⭐ N Punkte" statt "Kostenlos", wenn der Kurs per
 *       Gamification-Punkten freischaltbar ist (points_unlock_cost > 0).
 * v1.1: Route-Pattern :slug statt {slug} (Router-Regex versteht nur :name).
 *
 * Routen:
 *   /courses           → Grid-Uebersicht aller Kurse + Bundles
 *   /courses/:slug     → (Detail wird von member-course-detail-redesign.js geliefert)
 *   /bundles/:slug     → Bundle-Detailseite (alle enthaltenen Kurse)
 *
 * Player ist in member-course-player.js (eigene Route /courses/:slug/learn).
 * Mobile-optimiert
 */

// v1.3: Gemeinsamer Zurueck-Handler. Bevorzugt history.back() (bringt den
// Nutzer exakt dorthin zurueck, wo er herkam — z.B. der geoeffnete Kurse-Space),
// sonst Fallback auf die /courses-Uebersicht.
function glCoursesBack() {
    try {
        if (window.history.length > 1) { window.history.back(); return; }
    } catch (e) {}
    try { Router.go('/courses'); } catch (e) { location.href = '/courses'; }
}

// ═══════════════════════════════════════════════════════════════
// Route: /courses  →  Grid-Uebersicht
// ═══════════════════════════════════════════════════════════════
Router.add('/courses', async function PageMemberCourses(_, el) {
    Layout.setTitle('Kurse');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const res = await API.get('/courses');
    const courses = res?.courses || [];
    const bundles = res?.bundles || [];
    let filter = 'all';

    const renderTab = (key, label, count) => `
        <button class="c-tab" data-tab="${key}" style="padding:8px 14px;border-radius:8px;border:1px solid var(--border);background:${filter === key ? 'var(--primary)' : 'transparent'};color:${filter === key ? '#fff' : 'var(--text)'};cursor:pointer;font-size:13px">
            ${label}${count !== undefined ? ` <span style="opacity:.7">(${count})</span>` : ''}
        </button>`;

    const draw = () => {
        const mine = courses.filter(c => c.has_access);
        const list = filter === 'mine' ? mine
                   : filter === 'bundles' ? bundles
                   : [...courses, ...bundles.map(b => ({ ...b, _bundle: true }))];

        el.innerHTML = `
        <div style="max-width:1080px;margin:0 auto;padding:0 16px;">
            <div style="margin-bottom:16px">
                <h1 class="page-title" style="margin:0 0 4px">🎓 Kurse</h1>
                <p class="text-sm text-muted" style="margin:0">Entdecke alle Kurse und verfolge deinen Fortschritt</p>
            </div>

            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px">
                ${renderTab('all', 'Alle', courses.length + bundles.length)}
                ${renderTab('mine', 'Meine Kurse', mine.length)}
                ${renderTab('bundles', '📦 Bundles', bundles.length)}
            </div>

            ${list.length === 0 ? `
                <div class="card"><div class="card-body" style="text-align:center;padding:48px 20px">
                    <div style="font-size:48px;margin-bottom:12px">🎓</div>
                    <h3 style="margin:0 0 6px">${filter === 'mine' ? 'Du hast noch keine Kurse gekauft' : 'Noch keine Kurse verfügbar'}</h3>
                    <p class="text-sm text-muted" style="margin:0">${filter === 'mine' ? 'Schau dir die Angebote oben an.' : 'Schau bald wieder vorbei.'}</p>
                </div></div>
            ` : `
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px">
                    ${list.map(renderCard).join('')}
                </div>
            `}
        </div>`;

        el.querySelectorAll('.c-tab').forEach(b => b.onclick = e => {
            filter = e.currentTarget.dataset.tab;
            draw();
        });
        el.querySelectorAll('.c-card-go').forEach(b => b.onclick = e => {
            const slug = e.currentTarget.dataset.slug;
            const isBundle = e.currentTarget.dataset.bundle === '1';
            Router.go(`/${isBundle ? 'bundles' : 'courses'}/${slug}`);
        });
        el.querySelectorAll('.c-card-learn').forEach(b => b.onclick = e => {
            const slug = e.currentTarget.dataset.slug;
            Router.go(`/courses/${slug}/learn`);
        });
    };

    function renderCard(item) {
        const isBundle = !!item._bundle;
        const hasAccess = !isBundle && item.has_access;
        const pct = item.progress_pct || 0;
        const pointsCost = !isBundle ? (parseInt(item.points_unlock_cost, 10) || 0) : 0;
        const thumb = item.thumbnail_url
            ? `<img src="${H.esc(item.thumbnail_url)}" alt="" style="width:100%;height:140px;object-fit:cover;display:block">`
            : `<div style="width:100%;height:140px;background:linear-gradient(135deg,var(--primary),#8b5cf6);display:flex;align-items:center;justify-content:center;font-size:36px">${isBundle ? '📦' : '🎓'}</div>`;
        const badge = isBundle ? '<span style="position:absolute;top:8px;left:8px;background:#f59e0b;color:#fff;padding:3px 8px;border-radius:10px;font-size:10px;font-weight:600">BUNDLE</span>'
                    : hasAccess ? '<span style="position:absolute;top:8px;left:8px;background:var(--success);color:#fff;padding:3px 8px;border-radius:10px;font-size:10px;font-weight:600">✓ MEIN KURS</span>'
                    : (pointsCost > 0 ? '<span style="position:absolute;top:8px;left:8px;background:#7c3aed;color:#fff;padding:3px 8px;border-radius:10px;font-size:10px;font-weight:600">⭐ PUNKTE</span>' : '');
        // v1.2: Punkte-Kurs zeigt Punkte-Kosten statt "Kostenlos".
        const priceStr = item.price > 0
            ? `<strong style="font-size:15px">${formatPrice(item.price)}</strong>`
            : (pointsCost > 0
                ? `<strong style="color:#7c3aed;font-size:14px">⭐ ${pointsCost} Punkte</strong>`
                : '<strong style="color:var(--success);font-size:14px">Kostenlos</strong>');

        return `<div class="card" style="overflow:hidden;cursor:pointer;position:relative">
            ${thumb}
            ${badge}
            <div class="card-body" style="padding:12px 14px">
                <strong style="font-size:14px;line-height:1.3;display:block;margin-bottom:6px">${H.esc(item.title)}</strong>
                ${item.sales_headline ? `<p class="text-xs text-muted" style="margin:0 0 8px;line-height:1.4">${H.esc(item.sales_headline)}</p>` : ''}
                ${hasAccess ? `
                    <div style="margin-bottom:10px">
                        <div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px">
                            <span>Fortschritt</span><span>${pct}%</span>
                        </div>
                        <div style="height:6px;background:var(--bg-secondary);border-radius:3px;overflow:hidden">
                            <div style="width:${pct}%;height:100%;background:var(--success);transition:width .3s"></div>
                        </div>
                    </div>
                    <button class="btn btn-primary c-card-learn" data-slug="${H.esc(item.slug)}" style="width:100%;padding:8px 12px;font-size:13px">${pct > 0 ? '▶ Weiter lernen' : '▶ Starten'}</button>
                ` : `
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                        ${priceStr}
                        <span class="text-xs text-muted">${item.module_count || (isBundle ? `${getBundleCount(item)} Kurse` : '0')} ${isBundle ? '' : 'Module'}</span>
                    </div>
                    <button class="btn btn-primary c-card-go" data-slug="${H.esc(item.slug)}" data-bundle="${isBundle ? 1 : 0}" style="width:100%;padding:8px 12px;font-size:13px">Mehr erfahren →</button>
                `}
            </div>
        </div>`;
    }

    function getBundleCount(b) {
        try { return (JSON.parse(b.courses || '[]') || []).length; }
        catch { return 0; }
    }

    function formatPrice(eur) {
        return (parseFloat(eur) || 0).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });
    }

    draw();
}, { auth: true });

// ═══════════════════════════════════════════════════════════════
// Route: /courses/:slug  →  Detail / Verkaufsseite (Fallback;
//   primaer von member-course-detail-redesign.js bedient)
// ═══════════════════════════════════════════════════════════════
Router.add('/courses/:slug', async function PageCourseDetail(params, el) {
    Layout.setTitle('Kurs');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const res = await API.get(`/courses/${encodeURIComponent(params.slug)}`);
    if (!res?.course) {
        el.innerHTML = '<div style="padding:48px;text-align:center"><h2>Kurs nicht gefunden</h2><button class="btn btn-primary" id="c-back-empty">← Zur Übersicht</button></div>';
        document.getElementById('c-back-empty')?.addEventListener('click', glCoursesBack);
        return;
    }
    const { course, modules, preview } = res;
    const bullets = course.sales_bullets ? (typeof course.sales_bullets === 'string' ? JSON.parse(course.sales_bullets) : course.sales_bullets) : [];

    Layout.setTitle(course.title);

    const checkoutUrl = course.has_access ? null
        : (course.digistore_product_id ? `https://www.digistore24.com/product/${encodeURIComponent(course.digistore_product_id)}` : null);

    el.innerHTML = `
    <div style="max-width:840px;margin:0 auto;padding:0 16px">
        <div style="margin-bottom:14px">
            <button class="btn btn-ghost" id="c-back-btn" style="padding:6px 10px;font-size:13px">← Übersicht</button>
        </div>

        ${preview ? `
            <div style="margin-bottom:20px;border-radius:12px;overflow:hidden;background:#000">
                ${renderVideo(preview.video_url)}
            </div>
        ` : course.thumbnail_url ? `
            <div style="margin-bottom:20px;border-radius:12px;overflow:hidden">
                <img src="${H.esc(course.thumbnail_url)}" style="width:100%;display:block">
            </div>
        ` : ''}

        <h1 style="margin:0 0 6px;font-size:24px">${H.esc(course.title)}</h1>
        ${course.sales_headline ? `<p style="margin:0 0 16px;color:var(--text-muted);font-size:16px">${H.esc(course.sales_headline)}</p>` : ''}

        ${course.description ? `<div style="margin-bottom:20px;line-height:1.6;white-space:pre-wrap">${H.esc(course.description)}</div>` : ''}

        ${bullets.length > 0 ? `
            <div class="card" style="margin-bottom:20px"><div class="card-body" style="padding:16px">
                <strong style="display:block;margin-bottom:10px;font-size:15px">Was du lernst:</strong>
                <ul style="margin:0;padding-left:0;list-style:none">
                    ${bullets.map(b => `<li style="padding:4px 0 4px 24px;position:relative">
                        <span style="position:absolute;left:0;color:var(--success);font-weight:bold">✓</span>${H.esc(b)}
                    </li>`).join('')}
                </ul>
            </div></div>
        ` : ''}

        ${modules.length > 0 ? `
            <div class="card" style="margin-bottom:20px"><div class="card-body" style="padding:16px">
                <strong style="display:block;margin-bottom:10px;font-size:15px">Kursinhalt:</strong>
                <div>
                    ${modules.map((m, i) => `<div style="padding:8px 0;${i < modules.length - 1 ? 'border-bottom:1px solid var(--border)' : ''}">
                        <span style="color:var(--text-muted);margin-right:8px">${i + 1}.</span>
                        <strong>${H.esc(m.title)}</strong>
                        <span class="text-xs text-muted" style="margin-left:8px">${m.lesson_count} Lektion${m.lesson_count == 1 ? '' : 'en'}</span>
                    </div>`).join('')}
                </div>
            </div></div>
        ` : ''}

        <div class="card" style="position:sticky;bottom:0;margin-bottom:0;box-shadow:0 -4px 12px rgba(0,0,0,.08)">
            <div class="card-body" style="padding:16px">
                ${course.has_access ? `
                    <button class="btn btn-primary" id="c-start" style="width:100%;padding:14px;font-size:15px">▶ Jetzt starten</button>
                ` : `
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                        <div>
                            <strong style="font-size:22px">${(parseFloat(course.price) || 0).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' })}</strong>
                        </div>
                    </div>
                    ${checkoutUrl ? `
                        <a href="${H.esc(checkoutUrl)}" target="_blank" rel="noopener" class="btn btn-primary" style="display:block;width:100%;padding:14px;font-size:15px;text-align:center;text-decoration:none">
                            🎓 Jetzt kaufen →
                        </a>
                        <p class="text-xs text-muted" style="margin:8px 0 0;text-align:center">Sicheres Bezahlen über Digistore24</p>
                    ` : `<p class="text-sm text-muted" style="text-align:center;margin:0">Kurs derzeit nicht buchbar</p>`}
                `}
            </div>
        </div>
    </div>`;

    document.getElementById('c-back-btn')?.addEventListener('click', glCoursesBack);

    const startBtn = document.getElementById('c-start');
    if (startBtn) startBtn.onclick = () => Router.go(`/courses/${encodeURIComponent(course.slug)}/learn`);

    function renderVideo(url) {
        if (!url) return '';
        const yt = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([\w-]+)/);
        if (yt) return `<div style="position:relative;padding-bottom:56.25%"><iframe src="https://www.youtube.com/embed/${yt[1]}" style="position:absolute;inset:0;width:100%;height:100%;border:0" allowfullscreen></iframe></div>`;
        const vm = url.match(/vimeo\.com\/(\d+)/);
        if (vm) return `<div style="position:relative;padding-bottom:56.25%"><iframe src="https://player.vimeo.com/video/${vm[1]}" style="position:absolute;inset:0;width:100%;height:100%;border:0" allowfullscreen></iframe></div>`;
        return `<div style="position:relative;padding-bottom:56.25%"><video controls style="position:absolute;inset:0;width:100%;height:100%"><source src="${H.esc(url)}"></video></div>`;
    }
}, { auth: true });

// ═══════════════════════════════════════════════════════════════
// Route: /bundles/:slug  →  Bundle-Detail
// ═══════════════════════════════════════════════════════════════
Router.add('/bundles/:slug', async function PageBundleDetail(params, el) {
    Layout.setTitle('Bundle');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const res = await API.get('/courses');
    const bundle = (res?.bundles || []).find(b => b.slug === params.slug);
    if (!bundle) {
        el.innerHTML = '<div style="padding:48px;text-align:center"><h2>Bundle nicht gefunden</h2><button class="btn btn-primary" id="b-back-empty">← Zur Übersicht</button></div>';
        document.getElementById('b-back-empty')?.addEventListener('click', glCoursesBack);
        return;
    }

    Layout.setTitle(bundle.title);
    const courseIds = JSON.parse(bundle.courses || '[]') || [];
    const includedCourses = (res.courses || []).filter(c => courseIds.includes(c.id));
    const checkoutUrl = bundle.digistore_product_id
        ? `https://www.digistore24.com/product/${encodeURIComponent(bundle.digistore_product_id)}` : null;

    el.innerHTML = `
    <div style="max-width:840px;margin:0 auto;padding:0 16px">
        <div style="margin-bottom:14px">
            <button class="btn btn-ghost" id="b-back-btn" style="padding:6px 10px;font-size:13px">← Übersicht</button>
        </div>
        <div style="background:linear-gradient(135deg,#f59e0b,#ef4444);color:#fff;padding:24px;border-radius:12px;margin-bottom:20px;text-align:center">
            <div style="font-size:48px;margin-bottom:8px">📦</div>
            <h1 style="margin:0 0 8px;font-size:24px;color:#fff">${H.esc(bundle.title)}</h1>
            <p style="margin:0;opacity:.9">${courseIds.length} Kurse in einem Paket</p>
        </div>
        ${bundle.description ? `<div style="margin-bottom:20px;line-height:1.6;white-space:pre-wrap">${H.esc(bundle.description)}</div>` : ''}

        <strong style="display:block;margin-bottom:10px;font-size:15px">Enthaltene Kurse:</strong>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px;margin-bottom:20px">
            ${includedCourses.map(c => `
                <div class="card" style="overflow:hidden">
                    ${c.thumbnail_url ? `<img src="${H.esc(c.thumbnail_url)}" style="width:100%;height:100px;object-fit:cover">` : `<div style="height:100px;background:linear-gradient(135deg,var(--primary),#8b5cf6);display:flex;align-items:center;justify-content:center;font-size:28px">🎓</div>`}
                    <div class="card-body" style="padding:10px 12px">
                        <strong style="font-size:13px;line-height:1.3">${H.esc(c.title)}</strong>
                    </div>
                </div>
            `).join('')}
        </div>

        <div class="card" style="position:sticky;bottom:0;box-shadow:0 -4px 12px rgba(0,0,0,.08)"><div class="card-body" style="padding:16px">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
                <strong style="font-size:22px">${(parseFloat(bundle.price) || 0).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' })}</strong>
                <span class="text-xs text-muted">${courseIds.length} Kurse</span>
            </div>
            ${checkoutUrl
                ? `<a href="${H.esc(checkoutUrl)}" target="_blank" rel="noopener" class="btn btn-primary" style="display:block;width:100%;padding:14px;text-align:center;text-decoration:none">📦 Bundle kaufen →</a>
                   <p class="text-xs text-muted" style="margin:8px 0 0;text-align:center">Sicheres Bezahlen über Digistore24</p>`
                : `<p class="text-sm text-muted" style="text-align:center;margin:0">Bundle derzeit nicht buchbar</p>`}
        </div></div>
    </div>`;

    document.getElementById('b-back-btn')?.addEventListener('click', glCoursesBack);
}, { auth: true });
