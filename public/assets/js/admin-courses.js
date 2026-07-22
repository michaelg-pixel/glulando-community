/**
 * glulando — Admin Courses v2.1
 *
 * Verwaltung von Videokursen + Bundles fuer Admins.
 * Gating: video_courses Add-On (DS24-Produkt 75457, 777€).
 * Ohne Kauf → Upgrade-CTA. Mit Kauf → Vollzugriff.
 *
 * Route: /admin/courses
 * Detail-Editor: /admin/courses/{id}/edit  → admin-course-editor.js
 * Mobile-optimiert
 *
 * v2.1 (Jul 2026): BUNDLES wie Kurse. Bundle-Karten zeigen jetzt das
 *                  Auto-Cover (Collage aus den Kurs-Covern, serverseitig via
 *                  BundleThumbnailService generiert) + ein Live/Entwurf-Badge
 *                  und einen Veroeffentlichen/Entwurf-Toggle (active). Im Modal:
 *                  Hinweis auf das automatische Cover + optionales Feld fuer ein
 *                  eigenes Cover-Bild + Status-Auswahl beim Bearbeiten.
 * v2.0 (Jul 2026): + Sternchen-Hinweis "Unbegrenzt viele Videokurse*" im Neu-Kurs-Modal
 *                  mit Verweis auf die Fair-Use-Regelung in den AGB (/legal/agb).
 * v1.9 (Jun 2026): + Kategorien. Kurse koennen einer frei waehlbaren Kategorie
 *                  zugeordnet werden (Feld im Einstellungen-Modal mit Vorschlags-
 *                  Liste bereits genutzter Kategorien). Die Kursliste wird nach
 *                  Kategorie gruppiert dargestellt; "Ohne Kategorie" am Ende.
 * v1.8 (Jun 2026): + "Mit Punkten freischalten" (points_unlock_cost) im
 *                  Einstellungen-Modal. 0 = aus. Member koennen den Kurs dann
 *                  alternativ mit gesammelten Gamification-Punkten freischalten.
 * v1.7 (Jun 2026): FIX Email-Platzhalter [CUSTOMER_EMAIL] statt [EMAIL] (DS24-Syntax).
 *                  v1.6 haengte &email=[CUSTOMER_EMAIL] an
 *                  (race-fester Fallback im CourseThankYouController v1.7,
 *                  wenn DS24-Redirect schneller ist als der IPN).
 * v1.5 (Jun 2026): FIX DS24-Platzhalter-Syntax — eckige Klammern [ORDER_ID]
 *                  statt {order_id}. DS24 ersetzt nur [ORDER_ID]; {order_id}
 *                  blieb wörtlich stehen → Käufer landete auf "Link ungültig".
 *                  ensureOrderParam migriert alt gespeicherte {order_id}-URLs.
 * v1.4 (Jun 2026): Thank-You-URL enthält jetzt order_id-Platzhalter.
 *                  DS24 ersetzt ihn beim Redirect → CourseThankYouController
 *                  findet den Käufer und gibt Auto-Login frei (statt /login).
 *                  Gilt für neue UND bestehende Kurse/Bundles (ensureOrderParam).
 * v1.3 (Mai 2026): Cover-Thumbnail nicht mehr croppen — object-fit:contain
 *                  + heller Letterbox-BG, Höhe 140px für mehr Sichtbarkeit.
 * v1.2 (Mai 2026): Begriffe vereinheitlicht — "Editor" → "📚 Inhalte",
 *                  "Grunddaten" → "Einstellungen". Tooltips für alle Icons.
 * v1.1 (Mai 2026): Thank-You-URL wird automatisch generiert (subdomain/kurs/danke/{slug})
 *                  und im Modal mit Copy-Button angezeigt.
 */

Router.add('/admin/courses', async function PageAdminCourses(_, el) {
    Layout.setTitle('Videokurse');

    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    // 1. Feature-Status prüfen
    const status = await API.get('/admin/courses/feature-status');
    const hasFeature = status?.has_feature === true;

    if (!hasFeature) {
        return renderUpgrade(el, status);
    }

    // Helper: Auto-Thank-You-URL aus Slug bauen — inkl. [ORDER_ID]-Platzhalter,
    // damit DS24 die Bestellnummer durchreicht und der Käufer per Auto-Login
    // direkt in den Kurs gelangt (statt auf /login zu landen).
    const autoThankUrl = (slug) => slug ? `${location.protocol}//${location.host}/kurs/danke/${slug}?order_id=[ORDER_ID]&email=[CUSTOMER_EMAIL]` : '';
    // Stellt sicher, dass eine (evtl. alt gespeicherte) URL die Platzhalter hat.
    // DS24 nutzt eckige Klammern: [ORDER_ID]/[CUSTOMER_EMAIL]. Alte {order_id}-Werte werden migriert.
    const ensureOrderParam = (url) => {
        if (!url) return url;
        url = url.replace(/order_id=\{order_id\}/gi, 'order_id=[ORDER_ID]');
        if (!/[?&]order_id=/.test(url)) url += (url.includes('?') ? '&' : '?') + 'order_id=[ORDER_ID]';
        if (!/[?&]email=/.test(url)) url += '&email=[CUSTOMER_EMAIL]';
        return url;
    };

    // v1.9: bereits genutzte Kategorien sammeln (für Vorschlagsliste im Modal)
    let knownCategories = [];

    const render = async () => {
        el.innerHTML = '<div class="skeleton" style="height:400px"></div>';
        const res = await API.get('/admin/courses');
        const courses = res?.courses || [];
        const bundles = res?.bundles || [];

        // v1.9: Kategorien einsammeln + Kurse gruppieren
        knownCategories = [...new Set(courses
            .map(c => (c.category || '').trim())
            .filter(Boolean))].sort((a, b) => a.localeCompare(b, 'de'));

        el.innerHTML = `
        <div style="max-width:980px;margin:0 auto;padding:0 16px;">
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
                <div>
                    <h1 class="page-title" style="margin:0">🎓 Videokurse</h1>
                    <p class="text-sm text-muted" style="margin:4px 0 0">Verkaufe eigene Kurse direkt aus der Community</p>
                </div>
                <button class="btn btn-primary" id="c-add" style="padding:10px 16px">＋ Neuer Kurs</button>
            </div>

            <div id="c-list" style="margin-bottom:32px">
                ${courses.length === 0 ? renderEmpty('kurs') : renderGroupedCourses(courses)}
            </div>

            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;margin-top:24px">
                <h2 style="margin:0;font-size:18px">📦 Bundles</h2>
                <button class="btn btn-ghost" id="b-add" ${courses.length === 0 ? 'disabled title="Erst Kurse anlegen"' : ''}>＋ Neues Bundle</button>
            </div>

            <div id="b-list">
                ${bundles.length === 0 ? renderEmpty('bundle') : `
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px">
                        ${bundles.map(b => renderBundleCard(b, courses)).join('')}
                    </div>
                `}
            </div>
        </div>`;

        document.getElementById('c-add').onclick = () => openCourseModal();
        const bAdd = document.getElementById('b-add');
        if (bAdd && !bAdd.disabled) bAdd.onclick = () => openBundleModal(null, courses);

        el.querySelectorAll('.c-edit').forEach(b => b.onclick = e => {
            const id = parseInt(e.currentTarget.dataset.id);
            Router.go(`/admin/courses/${id}/edit`);
        });
        el.querySelectorAll('.c-meta').forEach(b => b.onclick = e => {
            const id = parseInt(e.currentTarget.dataset.id);
            const course = courses.find(c => c.id === id);
            if (course) openCourseModal(course);
        });
        el.querySelectorAll('.c-del').forEach(b => b.onclick = async e => {
            if (!confirm('Wirklich löschen? Alle Module und Lektionen werden mit gelöscht.')) return;
            const id = parseInt(e.currentTarget.dataset.id);
            await API.delete(`/admin/courses/${id}`);
            Toast.success('Gelöscht');
            render();
        });
        el.querySelectorAll('.b-edit').forEach(b => b.onclick = e => {
            const id = parseInt(e.currentTarget.dataset.id);
            const bundle = bundles.find(x => x.id === id);
            if (bundle) openBundleModal(bundle, courses);
        });
        el.querySelectorAll('.b-del').forEach(b => b.onclick = async e => {
            if (!confirm('Bundle wirklich löschen? Die enthaltenen Kurse bleiben erhalten.')) return;
            const id = parseInt(e.currentTarget.dataset.id);
            await API.delete(`/admin/courses/bundles/${id}`);
            Toast.success('Gelöscht');
            render();
        });
        // v2.1: Live/Entwurf-Toggle fuer Bundles (active)
        el.querySelectorAll('.b-pub').forEach(b => b.onclick = async e => {
            const id = parseInt(e.currentTarget.dataset.id);
            const bundle = bundles.find(x => x.id === id);
            if (!bundle) return;
            const next = (parseInt(bundle.active, 10) || 0) === 1 ? 0 : 1;
            const btn = e.currentTarget;
            btn.disabled = true;
            const res = await API.patch(`/admin/courses/bundles/${id}`, { active: next });
            if (res) { Toast.success(next ? 'Veröffentlicht' : 'Auf Entwurf gesetzt'); render(); }
            else btn.disabled = false;
        });
    };

    // v1.9: Kurse nach Kategorie gruppiert rendern. Kurse ohne Kategorie zuletzt.
    function renderGroupedCourses(courses) {
        const groups = new Map();
        for (const c of courses) {
            const key = (c.category || '').trim();
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(c);
        }
        // benannte Kategorien alphabetisch, "ohne" ans Ende
        const named = [...groups.keys()].filter(Boolean).sort((a, b) => a.localeCompare(b, 'de'));
        const order = [...named];
        if (groups.has('')) order.push('');

        // Wenn alles in einer (leeren) Kategorie liegt → keine Überschrift, normales Grid
        if (named.length === 0) {
            return `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px">
                ${courses.map(renderCourseCard).join('')}
            </div>`;
        }

        return order.map(key => {
            const list = groups.get(key);
            const label = key || 'Ohne Kategorie';
            return `<div style="margin-bottom:20px">
                <div style="display:flex;align-items:center;gap:8px;margin:0 0 10px">
                    <h2 style="margin:0;font-size:15px;font-weight:700">${key ? '📁 ' : '📂 '}${H.esc(label)}</h2>
                    <span class="text-xs text-muted">${list.length}</span>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px">
                    ${list.map(renderCourseCard).join('')}
                </div>
            </div>`;
        }).join('');
    }

    function renderEmpty(type) {
        const isCourse = type === 'kurs';
        return `<div class="card"><div class="card-body" style="text-align:center;padding:32px 16px">
            <div style="font-size:42px;margin-bottom:8px">${isCourse ? '🎓' : '📦'}</div>
            <h3 style="margin:0 0 6px">Noch ${isCourse ? 'kein Kurs' : 'kein Bundle'} angelegt</h3>
            <p class="text-sm text-muted" style="margin:0">${isCourse ? 'Lege deinen ersten Kurs an' : 'Erstelle ein Bundle aus mehreren Kursen'}.</p>
        </div></div>`;
    }

    function renderCourseCard(c) {
        const statusBadge = c.status === 'published'
            ? '<span style="background:var(--success);color:#fff;padding:2px 8px;border-radius:10px;font-size:11px">● Live</span>'
            : '<span style="background:var(--bg-secondary);padding:2px 8px;border-radius:10px;font-size:11px">Entwurf</span>';
        const pointsBadge = (parseInt(c.points_unlock_cost, 10) || 0) > 0
            ? `<span style="background:#ede9fe;color:#7c3aed;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600">⭐ ${parseInt(c.points_unlock_cost, 10)} Pkt</span>`
            : '';
        const thumb = c.thumbnail_url
            ? `<img src="${H.esc(c.thumbnail_url)}" alt="" style="width:100%;height:140px;object-fit:contain;background:#f8fafc;border-radius:8px 8px 0 0;display:block">`
            : `<div style="width:100%;height:140px;background:linear-gradient(135deg,var(--primary),#8b5cf6);border-radius:8px 8px 0 0;display:flex;align-items:center;justify-content:center;font-size:32px">🎓</div>`;
        return `<div class="card" style="overflow:hidden">
            ${thumb}
            <div class="card-body" style="padding:12px 14px">
                <div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap">
                    <strong style="font-size:14px;line-height:1.3">${H.esc(c.title || 'Ohne Titel')}</strong>
                    <div style="display:flex;gap:4px;flex-wrap:wrap">${pointsBadge}${statusBadge}</div>
                </div>
                <div style="font-size:13px;margin-bottom:8px;color:var(--text-muted)">
                    ${c.price > 0 ? `<strong style="color:var(--text)">${formatPrice(c.price)}</strong> · ` : ''}
                    ${c.module_count || 0} Module · ${c.enrollment_count || 0} Käufe
                </div>
                <div style="display:flex;gap:4px;flex-wrap:wrap">
                    <button class="btn btn-primary c-edit" data-id="${c.id}" style="flex:1;min-width:90px;padding:6px 8px;font-size:12px" title="Module + Lektionen bearbeiten">📚 Inhalte</button>
                    <button class="btn btn-ghost c-meta" data-id="${c.id}" style="padding:6px 8px;font-size:12px" title="Einstellungen (Titel, Preis, Cover, Kategorie, DS24)">⚙️</button>
                    <button class="btn btn-ghost c-del" data-id="${c.id}" style="padding:6px 8px;font-size:12px" title="Kurs löschen">🗑️</button>
                </div>
            </div>
        </div>`;
    }

    // v2.1: Bundle-Karte mit Auto-Cover, Live/Entwurf-Badge + Publish-Toggle.
    function renderBundleCard(b, allCourses) {
        const courseList = JSON.parse(b.courses || '[]') || [];
        const titles = courseList.map(id => allCourses.find(c => c.id === id)?.title || '?').slice(0, 3);
        const isLive = (parseInt(b.active, 10) || 0) === 1;
        const statusBadge = isLive
            ? '<span style="background:var(--success);color:#fff;padding:2px 8px;border-radius:10px;font-size:11px">● Live</span>'
            : '<span style="background:var(--bg-secondary);padding:2px 8px;border-radius:10px;font-size:11px">Entwurf</span>';
        const thumb = b.thumbnail_url
            ? `<img src="${H.esc(b.thumbnail_url)}" alt="" style="width:100%;height:140px;object-fit:cover;background:#f8fafc;border-radius:8px 8px 0 0;display:block">`
            : `<div style="width:100%;height:140px;background:linear-gradient(135deg,#f59e0b,#8b5cf6);border-radius:8px 8px 0 0;display:flex;align-items:center;justify-content:center;font-size:32px">📦</div>`;
        return `<div class="card" style="overflow:hidden">
            ${thumb}
            <div class="card-body" style="padding:14px">
                <div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap">
                    <strong style="font-size:14px">📦 ${H.esc(b.title || b.name || '')}</strong>
                    <div style="display:flex;gap:4px;align-items:center;flex-wrap:wrap">${statusBadge}<span style="font-weight:600">${formatPrice(b.price || b.bundle_price)}</span></div>
                </div>
                <div style="font-size:12px;color:var(--text-muted);margin-bottom:10px">
                    ${courseList.length} Kurse${titles.length ? ': ' + titles.map(H.esc).join(', ') + (courseList.length > 3 ? '…' : '') : ''}
                </div>
                <div style="display:flex;gap:4px;flex-wrap:wrap">
                    <button class="btn ${isLive ? 'btn-ghost' : 'btn-primary'} b-pub" data-id="${b.id}" style="flex:1;min-width:110px;padding:6px 8px;font-size:12px" title="${isLive ? 'Auf Entwurf setzen' : 'Veröffentlichen'}">${isLive ? '👁️ Entwurf' : '🚀 Live'}</button>
                    <button class="btn btn-ghost b-edit" data-id="${b.id}" style="padding:6px 8px;font-size:12px" title="Bundle bearbeiten">✏️</button>
                    <button class="btn btn-ghost b-del" data-id="${b.id}" style="padding:6px 8px;font-size:12px" title="Bundle löschen">🗑️</button>
                </div>
            </div>
        </div>`;
    }

    // Reusable: Render Thank-You-URL-Block (entweder Auto-URL+Copy oder Hinweis)
    function thankUrlBlock(slug, customUrl, inputId) {
        const auto = autoThankUrl(slug);
        if (!auto) {
            return `<div class="form-group">
                <label class="form-label">📎 DS24 Thank-You-URL <span class="text-xs text-muted">(in DS24 hinterlegen)</span></label>
                <div style="padding:10px 12px;background:var(--bg-secondary);border:1px dashed var(--border);border-radius:8px;font-size:13px;color:var(--text-muted)">
                    ⏳ Wird automatisch nach dem Speichern angezeigt
                </div>
                <input type="hidden" id="${inputId}" value="">
            </div>`;
        }
        const displayUrl = customUrl && customUrl.trim() ? ensureOrderParam(customUrl) : auto;
        return `<div class="form-group">
            <label class="form-label">📎 DS24 Thank-You-URL <span class="text-xs text-muted">(diese URL in DS24 hinterlegen)</span></label>
            <div style="display:flex;gap:6px;align-items:center;background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px;padding:6px 8px">
                <input type="text" readonly value="${H.esc(displayUrl)}" id="${inputId}-display"
                    style="flex:1;border:none;background:transparent;font-size:12px;font-family:monospace;padding:4px;color:var(--text);min-width:0;outline:none">
                <button class="btn btn-ghost ${inputId}-copy" type="button" style="padding:6px 10px;font-size:12px;white-space:nowrap;flex-shrink:0">📋 Kopieren</button>
            </div>
            <p class="text-xs text-muted" style="margin:6px 0 0">Kopiere diese URL und trage sie in deinem DS24-Produkt unter „Thank-You-URL" ein. Die Platzhalter <code>[ORDER_ID]</code> und <code>[CUSTOMER_EMAIL]</code> ersetzt DS24 automatisch.</p>
            <input type="hidden" id="${inputId}" value="${H.esc(displayUrl)}">
        </div>`;
    }

    function bindCopy(inputId, modal) {
        const btn = modal.querySelector(`.${inputId}-copy`);
        const inp = document.getElementById(`${inputId}-display`);
        if (!btn || !inp) return;
        btn.onclick = () => {
            navigator.clipboard.writeText(inp.value).then(() => {
                const orig = btn.textContent;
                btn.textContent = '✓ Kopiert';
                setTimeout(() => { btn.textContent = orig; }, 1500);
            }).catch(() => Toast.error('Kopieren fehlgeschlagen'));
        };
    }

    function openCourseModal(item = null) {
        const isEdit = !!item;
        const bullets = item?.sales_bullets ? (typeof item.sales_bullets === 'string' ? JSON.parse(item.sales_bullets) : item.sales_bullets) : [];
        // v1.9: Vorschlagsliste aus bereits genutzten Kategorien
        const catOptions = (knownCategories || []).map(c => `<option value="${H.esc(c)}"></option>`).join('');
        const m = makeModal(`
            <h3 style="margin:0 0 12px">${isEdit ? '⚙️ Einstellungen' : '＋ Neuer Kurs'}</h3>
            ${isEdit ? '' : `<p class="text-xs text-muted" style="margin:-6px 0 12px;line-height:1.5">Du kannst unbegrenzt viele Videokurse* anlegen. <a href="/legal/agb" target="_blank" rel="noopener" style="color:var(--primary)">*im Rahmen der Fair-Use-Regelung (AGB)</a>.</p>`}
            <div class="form-group"><label class="form-label">Titel *</label>
                <input class="form-input" id="cm-title" value="${H.esc(item?.title || '')}" placeholder="z.B. Online-Business für Einsteiger" maxlength="255"></div>
            <div class="form-group"><label class="form-label">📁 Kategorie <span class="text-xs text-muted">(zum Ordnen – frei wählbar, leer = ohne)</span></label>
                <input class="form-input" id="cm-category" list="cm-category-list" value="${H.esc(item?.category || '')}" placeholder="z.B. Marketing, Mindset, Finanzen" maxlength="100">
                <datalist id="cm-category-list">${catOptions}</datalist></div>
            <div class="form-group"><label class="form-label">Verkaufs-Headline</label>
                <input class="form-input" id="cm-headline" value="${H.esc(item?.sales_headline || '')}" placeholder="z.B. In 30 Tagen zum ersten Kunden" maxlength="255"></div>
            <div class="form-group"><label class="form-label">Beschreibung / Verkaufstext</label>
                <textarea class="form-textarea" id="cm-desc" rows="4" placeholder="Erklär was der Kurs bringt...">${H.esc(item?.description || '')}</textarea></div>
            <div class="form-group"><label class="form-label">Was lernt der Kunde? (1 pro Zeile)</label>
                <textarea class="form-textarea" id="cm-bullets" rows="4" placeholder="Punkt 1\nPunkt 2\nPunkt 3">${H.esc(bullets.join('\n'))}</textarea></div>
            <div class="form-group"><label class="form-label">Thumbnail-URL <span class="text-xs text-muted">(oder unten generieren)</span></label>
                <input class="form-input" id="cm-thumb" value="${H.esc(item?.thumbnail_url || '')}" placeholder="https://..." maxlength="500"></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div class="form-group"><label class="form-label">Preis (€)</label>
                    <input class="form-input" type="number" step="0.01" min="0" id="cm-price" value="${item?.price || ''}" placeholder="99.00"></div>
                <div class="form-group"><label class="form-label">DS24 Produkt-ID</label>
                    <input class="form-input" id="cm-ds24" value="${H.esc(item?.digistore_product_id || '')}" placeholder="z.B. 12345"></div>
            </div>
            <div class="form-group" style="background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px;padding:12px">
                <label class="form-label" style="display:flex;align-items:center;gap:6px;margin-bottom:4px">⭐ Mit Punkten freischalten</label>
                <p class="text-xs text-muted" style="margin:0 0 8px">Member können den Kurs alternativ mit gesammelten Punkten freischalten. <strong>0 = aus.</strong></p>
                <input class="form-input" type="number" min="0" step="1" id="cm-points" value="${parseInt(item?.points_unlock_cost, 10) || 0}" placeholder="z.B. 500">
                <p class="text-xs text-muted" style="margin:4px 0 0">Benötigte Punkte (z.B. 500). Zugang ist dauerhaft.</p>
            </div>
            ${thankUrlBlock(item?.slug, item?.ds24_thankyou_url, 'cm-thank')}
            ${isEdit ? `<div class="form-group"><label class="form-label">Status</label>
                <select class="form-input" id="cm-status">
                    <option value="draft" ${item.status === 'draft' ? 'selected' : ''}>Entwurf</option>
                    <option value="published" ${item.status === 'published' ? 'selected' : ''}>Veröffentlicht</option>
                </select></div>` : ''}
            <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
                <button class="btn btn-primary" id="cm-save" style="flex:1;min-width:140px">💾 Speichern</button>
                <button class="btn btn-ghost" id="cm-cancel" style="flex:1;min-width:100px">Abbrechen</button>
            </div>
        `);
        bindCopy('cm-thank', m);

        document.getElementById('cm-cancel').onclick = () => m.remove();
        document.getElementById('cm-save').onclick = async () => {
            const bulletsArr = document.getElementById('cm-bullets').value.split('\n').map(s => s.trim()).filter(Boolean);
            const payload = {
                title: document.getElementById('cm-title').value.trim(),
                category: document.getElementById('cm-category').value.trim(),
                sales_headline: document.getElementById('cm-headline').value.trim(),
                description: document.getElementById('cm-desc').value.trim(),
                sales_bullets: bulletsArr,
                thumbnail_url: document.getElementById('cm-thumb').value.trim(),
                price: parseFloat(document.getElementById('cm-price').value) || 0,
                points_unlock_cost: Math.max(0, parseInt(document.getElementById('cm-points').value, 10) || 0),
                digistore_product_id: document.getElementById('cm-ds24').value.trim(),
                ds24_thankyou_url: document.getElementById('cm-thank').value.trim(),
            };
            if (isEdit) payload.status = document.getElementById('cm-status').value;
            if (!payload.title) { Toast.error('Titel erforderlich'); return; }
            const btn = document.getElementById('cm-save');
            btn.disabled = true; btn.textContent = '⏳ Speichern...';
            const res = isEdit
                ? await API.patch(`/admin/courses/${item.id}`, payload)
                : await API.post('/admin/courses', payload);
            if (res) {
                Toast.success(isEdit ? 'Aktualisiert' : 'Angelegt');
                m.remove();
                if (!isEdit && res.data?.id) Router.go(`/admin/courses/${res.data.id}/edit`);
                else render();
            } else { btn.disabled = false; btn.textContent = '💾 Speichern'; }
        };
    }

    function openBundleModal(item, allCourses) {
        const isEdit = !!item;
        const selected = isEdit ? (JSON.parse(item.courses || '[]') || []) : [];
        const m = makeModal(`
            <h3 style="margin:0 0 12px">${isEdit ? '✏️ Bundle bearbeiten' : '＋ Neues Bundle'}</h3>
            <div class="form-group"><label class="form-label">Name *</label>
                <input class="form-input" id="bm-name" value="${H.esc(item?.title || item?.name || '')}" placeholder="z.B. Komplett-Paket" maxlength="200"></div>
            <div class="form-group"><label class="form-label">Beschreibung</label>
                <textarea class="form-textarea" id="bm-desc" rows="3">${H.esc(item?.description || '')}</textarea></div>
            <div class="form-group"><label class="form-label">Enthaltene Kurse *</label>
                <div id="bm-courses" style="max-height:200px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:8px">
                    ${allCourses.map(c => `<label style="display:flex;align-items:center;gap:8px;padding:6px;cursor:pointer">
                        <input type="checkbox" class="bm-course" value="${c.id}" ${selected.includes(c.id) ? 'checked' : ''}>
                        <span>${H.esc(c.title)} ${c.price > 0 ? `<span class="text-xs text-muted">(${formatPrice(c.price)})</span>` : ''}</span>
                    </label>`).join('')}
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">🖼️ Cover-Bild <span class="text-xs text-muted">(optional)</span></label>
                <input class="form-input" id="bm-thumb" value="${H.esc(item?.thumbnail_url || '')}" placeholder="https://... (leer = automatisch aus Kurs-Covern)" maxlength="500">
                <p class="text-xs text-muted" style="margin:6px 0 0">Leer lassen → das Cover wird automatisch aus den Bildern der gewählten Kurse erstellt.</p>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div class="form-group"><label class="form-label">Bundle-Preis (€) *</label>
                    <input class="form-input" type="number" step="0.01" min="0" id="bm-price" value="${item?.price || item?.bundle_price || ''}" placeholder="199.00"></div>
                <div class="form-group"><label class="form-label">DS24 Produkt-ID</label>
                    <input class="form-input" id="bm-ds24" value="${H.esc(item?.digistore_product_id || '')}" placeholder="12345"></div>
            </div>
            ${thankUrlBlock(item?.slug, item?.ds24_thankyou_url, 'bm-thank')}
            ${isEdit ? `<div class="form-group"><label class="form-label">Status</label>
                <select class="form-input" id="bm-status">
                    <option value="0" ${(parseInt(item.active, 10) || 0) === 0 ? 'selected' : ''}>Entwurf</option>
                    <option value="1" ${(parseInt(item.active, 10) || 0) === 1 ? 'selected' : ''}>Veröffentlicht</option>
                </select></div>` : ''}
            <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
                <button class="btn btn-primary" id="bm-save" style="flex:1;min-width:140px">💾 Speichern</button>
                <button class="btn btn-ghost" id="bm-cancel" style="flex:1;min-width:100px">Abbrechen</button>
            </div>
        `);
        bindCopy('bm-thank', m);

        document.getElementById('bm-cancel').onclick = () => m.remove();
        document.getElementById('bm-save').onclick = async () => {
            const courseIds = Array.from(m.querySelectorAll('.bm-course:checked')).map(i => parseInt(i.value));
            const payload = {
                name: document.getElementById('bm-name').value.trim(),
                description: document.getElementById('bm-desc').value.trim(),
                thumbnail_url: document.getElementById('bm-thumb').value.trim(),
                courses: courseIds,
                bundle_price: parseFloat(document.getElementById('bm-price').value) || 0,
                digistore_product_id: document.getElementById('bm-ds24').value.trim(),
                ds24_thankyou_url: document.getElementById('bm-thank').value.trim(),
            };
            if (isEdit) payload.active = parseInt(document.getElementById('bm-status').value, 10) || 0;
            if (!payload.name) { Toast.error('Name erforderlich'); return; }
            if (courseIds.length === 0) { Toast.error('Mindestens 1 Kurs auswählen'); return; }
            const btn = document.getElementById('bm-save');
            btn.disabled = true; btn.textContent = '⏳ Speichern...';
            const res = isEdit
                ? await API.patch(`/admin/courses/bundles/${item.id}`, payload)
                : await API.post('/admin/courses/bundles', payload);
            if (res) { Toast.success(isEdit ? 'Aktualisiert' : 'Angelegt'); m.remove(); render(); }
            else { btn.disabled = false; btn.textContent = '💾 Speichern'; }
        };
    }

    function makeModal(html) {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-start;justify-content:center;padding:16px;overflow-y:auto';
        m.innerHTML = `<div style="background:var(--bg);border-radius:12px;max-width:560px;width:100%;margin:20px 0;padding:20px">${html}</div>`;
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };
        return m;
    }

    function formatPrice(eur) {
        return (parseFloat(eur) || 0).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });
    }

    function renderUpgrade(el, status) {
        const price = status?.price_eur ? formatPrice(status.price_eur) : '777,00 €';
        const url = status?.checkout_url || '#';
        el.innerHTML = `
        <div style="max-width:640px;margin:0 auto;padding:20px 16px">
            <div class="card"><div class="card-body" style="text-align:center;padding:32px 20px">
                <div style="font-size:48px;margin-bottom:12px">🔒</div>
                <h1 style="margin:0 0 8px">Videokurs-Modul nicht aktiviert</h1>
                <p style="margin:0 0 20px;color:var(--text-muted)">Erstelle eigene Videokurse und verkaufe sie direkt aus deiner Community.</p>
                <div style="text-align:left;max-width:380px;margin:0 auto 24px;font-size:14px;line-height:1.8">
                    <div>✓ Unbegrenzte Kurse* + Module + Lektionen</div>
                    <div>✓ Bundle-Verkauf</div>
                    <div>✓ Drip-Content (zeitgesteuerte Freischaltung)</div>
                    <div>✓ Zertifikate</div>
                    <div>✓ Automatischer Zugang nach DS24-Kauf</div>
                    <div>✓ Mailjet-Email an Käufer</div>
                </div>
                <a href="${H.esc(url)}" target="_blank" rel="noopener" class="btn btn-primary" style="padding:14px 28px;font-size:15px;display:inline-block;text-decoration:none">
                    Jetzt für ${price} freischalten →
                </a>
                <p class="text-xs text-muted" style="margin:12px 0 0">Sicheres Bezahlen über Digistore24 · *im Rahmen der Fair-Use-Regelung (<a href="/legal/agb" target="_blank" rel="noopener" style="color:inherit;text-decoration:underline">AGB</a>)</p>
            </div></div>
        </div>`;
    }

    render();
}, { auth: true, admin: true });
