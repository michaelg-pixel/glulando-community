/**
 * glulando - SuperAdmin Plans & Billing: DS24-Mapping Editor v1.5 (29.07.2026)
 *
 * Macht den bisher read-only Tab "DS24-Mapping" schreibfähig.
 * Felder: Zugangsstufe, Zugangsdauer (Wochen), Abrechnung, Community,
 *         Spaces (Mehrfachauswahl), Kurse (Mehrfachauswahl), Aktiv.
 *
 * v1.5: + Kurs-Mehrfachauswahl (course_ids). Kurse hingen bisher an einem
 *       separaten course_bundle mit derselben DS24-Produkt-ID – ein Produkt
 *       musste also an zwei Orten gepflegt werden. Jetzt wird ein Produkt
 *       hier vollständig konfiguriert. Kurse laufen bewusst NICHT ab
 *       (TransformationAccessService v1.4/v1.5), Spaces schon – deshalb sind
 *       es zwei getrennte Listen mit unterschiedlichem Hinweistext.
 * v1.4: FIX – der Dauer-Guard prüfte auf location.pathname beginnend mit
 *       '/superadmin/finance'. Das trifft nur auf community.glulando.de zu.
 *       Auf superadmin.glulando.de ist "superadmin" bereits die Domain, der
 *       Pfad lautet anders → der Guard lief dort nie an, und das Boot-Polling
 *       (10 s nach Laden) war beim Tab-Klick längst beendet. Ergebnis: auf dem
 *       Desktop-SuperAdmin blieb die alte read-only Tabelle stehen.
 *       Jetzt ohne Pfadprüfung – die Anwesenheit von .gl-fin-tabs ist das
 *       einzige verlässliche Signal, und patchTab() steigt selbst früh aus.
 * v1.3: + Space-Mehrfachauswahl (space_ids). community_spaces.digistore_product_id
 *       ist ein einzelnes Feld und ordnet einen Space nur EINEM Produkt zu –
 *       das 12-Wochen- und das 6-Monats-Programm sollen sich aber dieselben
 *       Räume teilen. Deshalb hängen die Spaces am Mapping.
 * v1.2: Echte Umlaute in allen sichtbaren Texten.
 * v1.1: Direkter fetch statt API-Wrapper – der Wrapper verschluckt
 *       Server-Fehlermeldungen (bekannt aus superadmin-wp-licenses-trial-patch
 *       v1.1, "BUG #2"). Ohne den direkten fetch wären Validierungstexte wie
 *       "DS24 Produkt-ID bereits vergeben" für den Nutzer unsichtbar.
 *
 * Endpoints (SuperAdminProductMappingController v1.2):
 *   GET/POST    /api/v1/superadmin/billing/mappings
 *   PATCH/DEL   /api/v1/superadmin/billing/mappings/{id}
 *
 * Architektur: Ersetzt NUR den Tab-Button "mappings" durch einen Klon
 * (Klon verliert die Listener der Basisdatei) und hängt den eigenen
 * Renderer an. superadmin-finance-tabs.js bleibt unverändert.
 *
 * Bewusst KEIN MutationObserver auf document.body mit subtree:true
 * (Projekt-Regel: CPU-Freeze). Stattdessen gedrosseltes, gegardetes Polling.
 *
 * Mobile-first: Karten statt Tabelle, Formular einspaltig ab schmalen Screens.
 */
(function () {
    'use strict';
    if (window.__gl_map_edit_v1) return; window.__gl_map_edit_v1 = true;

    const esc = (s) => (typeof H !== 'undefined' && H.esc)
        ? H.esc(s)
        : String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' })[c]);

    const LEVEL_LABEL = { free: 'Gratis', member: 'Member', premium: 'Premium' };
    const BILL_LABEL  = { monthly: 'monatlich', yearly: 'jährlich', lifetime: 'Lifetime', one_time: 'Einmalzahlung' };
    const TYPE_LABEL  = { feed: 'Feed', event: 'Termine', course: 'Kurse', resources: 'Material', chat: 'Chat' };
    const PATH = '/superadmin/billing/mappings';

    let cache = { mappings: [], webapps: [], spaces: [], courses: [] };
    let editId = null;   // null = Formular zu, 0 = neu, >0 = bearbeiten
    let pickedSpaces = [];
    let pickedCourses = [];

    /* ════════ Request-Helper (Server-Fehler bleiben sichtbar) ════════ */
    async function req(method, path, body) {
        const token = (typeof State !== 'undefined' && State.token) ? State.token : '';
        const base  = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (token) headers['Authorization'] = 'Bearer ' + token;

        const opt = { method: method, headers: headers, credentials: 'include' };
        if (body !== undefined) opt.body = JSON.stringify(body);

        const res = await fetch(base + path, opt);
        let parsed = null;
        try { parsed = await res.json(); } catch (e) {}

        if (!res.ok) {
            const msg = (parsed && (parsed.message || parsed.error)) || 'Anfrage fehlgeschlagen';
            throw new Error(msg);
        }
        return (parsed && parsed.data) ? parsed.data : (parsed || {});
    }

    /** space_ids/course_ids kommen als JSON-String aus der DB. */
    function parseIds(v) {
        if (!v) return [];
        if (Array.isArray(v)) return v.map(Number).filter(Boolean);
        try { const a = JSON.parse(v); return Array.isArray(a) ? a.map(Number).filter(Boolean) : []; }
        catch (e) { return []; }
    }

    /* ════════ Render ════════ */
    async function render(host) {
        if (!host) return;
        host.innerHTML = '<div class="skeleton" style="height:280px"></div>';
        let data;
        try { data = await req('GET', PATH); }
        catch (e) {
            host.innerHTML = '<div class="empty-state"><div class="icon">&#9888;</div><h3>Mappings nicht ladbar</h3>'
                + '<p class="text-sm text-muted">' + esc(e.message || '') + '</p></div>';
            return;
        }
        cache.mappings = data.mappings || [];
        cache.webapps  = data.webapps  || [];
        cache.spaces   = data.spaces   || [];
        cache.courses  = data.courses  || [];
        paint(host);
    }

    function paint(host) {
        const list = cache.mappings;
        host.innerHTML = `
        <div id="gl-map-root">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px;">
                <div>
                    <h3 style="margin:0;">&#128722; DS24-Produkte</h3>
                    <p class="text-sm text-muted" style="margin:4px 0 0;">${list.length} Produkt(e) hinterlegt</p>
                </div>
                <button class="btn btn-primary btn-sm" id="gl-map-new">+ Neues Produkt</button>
            </div>
            <div id="gl-map-form"></div>
            <div id="gl-map-list" style="display:flex;flex-direction:column;gap:10px;">
                ${list.length ? list.map(cardHtml).join('') : emptyHtml()}
            </div>
        </div>`;

        host.querySelector('#gl-map-new')?.addEventListener('click', () => {
            editId = 0; pickedSpaces = []; pickedCourses = []; paintForm(host);
        });
        bindListActions(host);
        if (editId !== null) paintForm(host);
    }

    function emptyHtml() {
        return `<div class="empty-state" style="padding:28px;"><div class="icon">&#128722;</div>
            <h3>Noch keine Produkte</h3>
            <p class="text-sm text-muted">Lege dein erstes DS24-Produkt an, damit Käufe automatisch Zugang freischalten.</p></div>`;
    }

    function weeksLabel(w) {
        const n = parseInt(w, 10);
        if (!n) return '&#8734; unbefristet';
        return n + (n === 1 ? ' Woche' : ' Wochen');
    }

    function cardHtml(r) {
        const lvl = r.access_level || 'member';
        const lvlBadge = lvl === 'premium' ? 'warning' : (lvl === 'free' ? 'neutral' : 'info');
        const sids = parseIds(r.space_ids);
        const cids = parseIds(r.course_ids);
        const spaceBadge = sids.length
            ? `<span class="badge badge-info">&#128101; ${sids.length} Space${sids.length === 1 ? '' : 's'}</span>` : '';
        const courseBadge = cids.length
            ? `<span class="badge badge-info">&#127891; ${cids.length} Kurs${cids.length === 1 ? '' : 'e'}</span>` : '';
        return `
        <div class="card" data-map-card="${r.id}" style="${r.active ? '' : 'opacity:.6;'}">
            <div class="card-body" style="padding:14px;">
                <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;flex-wrap:wrap;">
                    <div style="min-width:0;flex:1;">
                        <div class="font-semibold" style="word-break:break-word;">${esc(r.label || '-')}</div>
                        <div class="text-sm text-muted" style="font-family:monospace;margin-top:2px;">ID ${esc(r.digistore_product_id || '-')}</div>
                    </div>
                    <span class="badge badge-${r.active ? 'success' : 'neutral'}">${r.active ? 'Aktiv' : 'Inaktiv'}</span>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;">
                    <span class="badge badge-${lvlBadge}">${esc(LEVEL_LABEL[lvl] || lvl)}</span>
                    <span class="badge badge-neutral">${weeksLabel(r.access_weeks)}</span>
                    ${spaceBadge}
                    ${courseBadge}
                    <span class="badge badge-neutral">${esc(BILL_LABEL[r.billing_type] || r.billing_type || '-')}</span>
                </div>
                <div style="display:flex;gap:8px;margin-top:12px;">
                    <button class="btn btn-secondary btn-sm gl-map-edit" data-id="${r.id}">Bearbeiten</button>
                    <button class="btn btn-ghost btn-sm gl-map-del" data-id="${r.id}" style="color:#EF4444;margin-left:auto;">&#128465; Löschen</button>
                </div>
            </div>
        </div>`;
    }

    function bindListActions(host) {
        host.querySelectorAll('.gl-map-edit').forEach(b => {
            b.addEventListener('click', () => {
                editId = parseInt(b.dataset.id, 10);
                const r = cache.mappings.find(m => String(m.id) === String(editId)) || {};
                pickedSpaces = parseIds(r.space_ids);
                pickedCourses = parseIds(r.course_ids);
                paintForm(host);
            });
        });
        host.querySelectorAll('.gl-map-del').forEach(b => {
            b.addEventListener('click', async () => {
                const id = parseInt(b.dataset.id, 10);
                const row = cache.mappings.find(m => String(m.id) === String(id));
                if (!confirm('Produkt "' + (row ? row.label : id) + '" wirklich löschen?\n\nBereits vergebene Zugänge bleiben bestehen – künftige Käufe dieser ID werden aber nicht mehr zugeordnet.')) return;
                b.disabled = true;
                try {
                    await req('DELETE', PATH + '/' + id);
                    if (window.Toast) Toast.success('Produkt gelöscht');
                    editId = null;
                    await render(host);
                } catch (err) {
                    if (window.Toast) Toast.error(err.message || 'Löschen fehlgeschlagen');
                    b.disabled = false;
                }
            });
        });
    }

    /* ════════ Formular ════════ */
    function spacePickerHtml(webappId) {
        const list = cache.spaces.filter(s => String(s.webapp_id) === String(webappId));
        if (!list.length) {
            return '<p class="text-sm text-muted" style="margin:0;">Keine aktiven Spaces in dieser Community.</p>';
        }
        return `<div style="max-height:210px;overflow-y:auto;border:1px solid var(--border,#e2e8f0);border-radius:8px;padding:8px;">
            ${list.map(s => `
            <label style="display:flex;align-items:center;gap:10px;padding:8px 6px;cursor:pointer;border-radius:6px;">
                <input type="checkbox" class="gl-m-space" value="${s.id}" ${pickedSpaces.includes(Number(s.id)) ? 'checked' : ''}>
                <span style="flex:1;min-width:0;">
                    <span class="text-sm">${esc(s.name || ('#' + s.id))}</span>
                    <span class="badge badge-neutral" style="margin-left:6px;font-size:10px;">${esc(TYPE_LABEL[s.space_type] || s.space_type || '')}</span>
                </span>
            </label>`).join('')}
        </div>`;
    }

    /* v1.5: Kursliste derselben Community. Aufbau bewusst identisch zum
       Space-Picker, damit die Bedienung nicht neu gelernt werden muss. */
    function coursePickerHtml(webappId) {
        const list = cache.courses.filter(c => String(c.webapp_id) === String(webappId));
        if (!list.length) {
            return '<p class="text-sm text-muted" style="margin:0;">Keine veröffentlichten Kurse in dieser Community.</p>';
        }
        return `<div style="max-height:210px;overflow-y:auto;border:1px solid var(--border,#e2e8f0);border-radius:8px;padding:8px;">
            <label style="display:flex;align-items:center;gap:10px;padding:6px;cursor:pointer;border-bottom:1px solid var(--border,#e2e8f0);margin-bottom:4px;">
                <input type="checkbox" id="gl-m-course-all">
                <span class="text-sm font-semibold">Alle auswählen</span>
            </label>
            ${list.map(c => `
            <label style="display:flex;align-items:center;gap:10px;padding:8px 6px;cursor:pointer;border-radius:6px;">
                <input type="checkbox" class="gl-m-course" value="${c.id}" ${pickedCourses.includes(Number(c.id)) ? 'checked' : ''}>
                <span style="flex:1;min-width:0;">
                    <span class="text-sm">${esc(c.title || ('#' + c.id))}</span>
                </span>
            </label>`).join('')}
        </div>`;
    }

    function paintForm(host) {
        const box = host.querySelector('#gl-map-form');
        if (!box) return;
        if (editId === null) { box.innerHTML = ''; return; }

        const r = editId > 0 ? (cache.mappings.find(m => String(m.id) === String(editId)) || {}) : {};
        const wid = r.webapp_id || (cache.webapps[0] && cache.webapps[0].id) || '';
        const opt = (v, cur, lbl) => `<option value="${esc(v)}"${String(v) === String(cur) ? ' selected' : ''}>${esc(lbl)}</option>`;

        box.innerHTML = `
        <div class="card mb-4" style="border-left:4px solid var(--primary,#6366F1);">
            <div class="card-header"><h3 style="margin:0;">${editId > 0 ? 'Produkt bearbeiten' : 'Neues Produkt'}</h3></div>
            <div class="card-body" style="display:grid;gap:12px;">

                <div><label class="text-sm text-muted">DS24 Produkt-ID *</label>
                    <input class="form-input" id="gl-m-ds" type="text" inputmode="numeric" autocomplete="off"
                        spellcheck="false" placeholder="z.B. 693089" maxlength="100"
                        style="font-family:monospace;" value="${esc(r.digistore_product_id || '')}"></div>

                <div><label class="text-sm text-muted">Bezeichnung *</label>
                    <input class="form-input" id="gl-m-label" type="text" maxlength="255"
                        placeholder="z.B. 12-Wochen-Transformation" value="${esc(r.label || '')}"></div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;">
                    <div><label class="text-sm text-muted">Zugangsstufe</label>
                        <select class="form-input" id="gl-m-level">
                            ${opt('free', r.access_level, 'Gratis')}
                            ${opt('member', r.access_level || 'member', 'Member')}
                            ${opt('premium', r.access_level, 'Premium')}
                        </select></div>
                    <div><label class="text-sm text-muted">Zugangsdauer (Wochen)</label>
                        <input class="form-input" id="gl-m-weeks" type="number" min="1" max="520"
                            placeholder="leer = unbefristet" value="${r.access_weeks ? esc(r.access_weeks) : ''}"></div>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;">
                    <div><label class="text-sm text-muted">Abrechnung</label>
                        <select class="form-input" id="gl-m-bill">
                            ${opt('one_time', r.billing_type || 'one_time', 'Einmalzahlung')}
                            ${opt('monthly', r.billing_type, 'monatlich')}
                            ${opt('yearly', r.billing_type, 'jährlich')}
                            ${opt('lifetime', r.billing_type, 'Lifetime')}
                        </select></div>
                    <div><label class="text-sm text-muted">Community</label>
                        <select class="form-input" id="gl-m-webapp">
                            ${cache.webapps.map(w => opt(w.id, wid, w.name || ('#' + w.id))).join('')}
                        </select></div>
                </div>

                <div>
                    <label class="text-sm text-muted">Schaltet diese Spaces frei</label>
                    <div id="gl-m-spaces">${spacePickerHtml(wid)}</div>
                    <p class="text-xs text-muted" style="margin:6px 0 0;">
                        Mehrere Produkte dürfen dieselben Spaces freischalten – so treffen sich
                        12-Wochen- und 6-Monats-Teilnehmerinnen im selben Raum.
                        Spaces enden mit Ablauf der Zugangsdauer.
                    </p>
                </div>

                <div>
                    <label class="text-sm text-muted">Schaltet diese Kurse frei</label>
                    <div id="gl-m-courses">${coursePickerHtml(wid)}</div>
                    <p class="text-xs text-muted" style="margin:6px 0 0;">
                        Kurse bleiben dauerhaft – auch nach Ablauf der Zugangsdauer.
                        Nur veröffentlichte Kurse stehen zur Auswahl.
                    </p>
                </div>

                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                    <input type="checkbox" id="gl-m-active" ${(editId === 0 || r.active) ? 'checked' : ''}>
                    <span class="text-sm">Aktiv (Käufe dieser ID werden zugeordnet)</span>
                </label>

                <p class="text-xs text-muted" style="margin:0;line-height:1.5;">
                    Zugangsdauer leer lassen bei Lifetime-Produkten. Bei Upgrade oder
                    Verlängerung werden die Wochen zur bestehenden Laufzeit addiert.
                </p>

                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <button class="btn btn-ghost btn-sm" id="gl-m-cancel">Abbrechen</button>
                    <button class="btn btn-primary btn-sm" id="gl-m-save" style="margin-left:auto;">&#128190; Speichern</button>
                </div>
            </div>
        </div>`;

        // Community-Wechsel -> beide Listen neu aufbauen (Auswahl merken)
        box.querySelector('#gl-m-webapp')?.addEventListener('change', (e) => {
            collectSpaces(box);
            collectCourses(box);
            const sBox = box.querySelector('#gl-m-spaces');
            if (sBox) sBox.innerHTML = spacePickerHtml(e.target.value);
            const cBox = box.querySelector('#gl-m-courses');
            if (cBox) { cBox.innerHTML = coursePickerHtml(e.target.value); bindCourseAll(box); }
        });

        bindCourseAll(box);
        box.querySelector('#gl-m-cancel')?.addEventListener('click', () => { editId = null; paintForm(host); });
        box.querySelector('#gl-m-save')?.addEventListener('click', () => save(host, box));
        box.querySelector('#gl-m-ds')?.focus();
    }

    /* v1.5: "Alle auswählen" – bei jedem Neuaufbau der Liste neu binden,
       da innerHTML die alten Listener verwirft. */
    function bindCourseAll(box) {
        const all = box.querySelector('#gl-m-course-all');
        if (!all) return;
        const boxes = Array.from(box.querySelectorAll('.gl-m-course'));
        all.checked = boxes.length > 0 && boxes.every(c => c.checked);
        all.addEventListener('change', () => {
            boxes.forEach(c => { c.checked = all.checked; });
        });
    }

    function collectSpaces(box) {
        const checked = Array.from(box.querySelectorAll('.gl-m-space:checked')).map(c => Number(c.value));
        // Auswahl anderer Communities nicht verlieren
        const visible = Array.from(box.querySelectorAll('.gl-m-space')).map(c => Number(c.value));
        pickedSpaces = pickedSpaces.filter(id => !visible.includes(id)).concat(checked);
        return pickedSpaces;
    }

    function collectCourses(box) {
        const checked = Array.from(box.querySelectorAll('.gl-m-course:checked')).map(c => Number(c.value));
        const visible = Array.from(box.querySelectorAll('.gl-m-course')).map(c => Number(c.value));
        pickedCourses = pickedCourses.filter(id => !visible.includes(id)).concat(checked);
        return pickedCourses;
    }

    async function save(host, box) {
        const btn = box.querySelector('#gl-m-save');
        const payload = {
            digistore_product_id: (box.querySelector('#gl-m-ds')?.value || '').trim(),
            label:                (box.querySelector('#gl-m-label')?.value || '').trim(),
            access_level:         box.querySelector('#gl-m-level')?.value || 'member',
            access_weeks:         (box.querySelector('#gl-m-weeks')?.value || '').trim(),
            billing_type:         box.querySelector('#gl-m-bill')?.value || 'one_time',
            webapp_id:            parseInt(box.querySelector('#gl-m-webapp')?.value || '0', 10),
            space_ids:            collectSpaces(box),
            course_ids:           collectCourses(box),
            active:               box.querySelector('#gl-m-active')?.checked ? 1 : 0,
        };

        if (!payload.digistore_product_id) { if (window.Toast) Toast.error('DS24 Produkt-ID fehlt'); return; }
        if (!payload.label)                { if (window.Toast) Toast.error('Bezeichnung fehlt'); return; }
        if (!payload.webapp_id)            { if (window.Toast) Toast.error('Bitte Community wählen'); return; }

        btn.disabled = true; const orig = btn.innerHTML; btn.innerHTML = 'Speichert...';
        try {
            if (editId > 0) await req('PATCH', PATH + '/' + editId, payload);
            else            await req('POST', PATH, payload);
            if (window.Toast) Toast.success('Gespeichert');
            editId = null; pickedSpaces = []; pickedCourses = [];
            await render(host);
            return;
        } catch (err) {
            if (window.Toast) Toast.error(err.message || 'Speichern fehlgeschlagen');
        }
        btn.disabled = false; btn.innerHTML = orig;
    }

    /* ════════ Tab-Button übernehmen ════════ */
    function patchTab() {
        const tabsEl = document.querySelector('.gl-fin-tabs');
        const content = document.getElementById('gl-fin-content');
        if (!tabsEl || !content) return false;

        const btn = tabsEl.querySelector('[data-tab="mappings"]');
        if (!btn) return false;
        if (btn.dataset.glMapPatched === '1') return true;

        const clone = btn.cloneNode(true);
        clone.dataset.glMapPatched = '1';
        btn.replaceWith(clone);

        const setActive = (id) => {
            tabsEl.querySelectorAll('.gl-fin-tab').forEach(b => {
                const isA = b.dataset.tab === id;
                b.classList.toggle('btn-primary', isA);
                b.classList.toggle('btn-ghost', !isA);
            });
            try { localStorage.setItem('gl_finance_tab', id); } catch (_) {}
        };

        clone.addEventListener('click', () => { editId = null; setActive('mappings'); render(content); });

        let stored = '';
        try { stored = localStorage.getItem('gl_finance_tab') || ''; } catch (_) {}
        if (stored === 'mappings') {
            render(content);
            setTimeout(() => {
                if (!document.getElementById('gl-map-root')) render(content);
            }, 600);
        }
        return true;
    }

    /* Schnelles Polling direkt nach dem Laden */
    let tries = 0;
    const boot = setInterval(() => {
        tries++;
        if (patchTab() || tries > 40) clearInterval(boot);
    }, 250);

    /* v1.4: Dauerhafter Guard OHNE Pfadprüfung.
       Die alte Prüfung auf '/superadmin/finance' galt nur für
       community.glulando.de — auf superadmin.glulando.de lautet der Pfad
       anders, dort lief der Patch deshalb nie an.
       Kosten pro Tick: ein querySelector, danach greift der dataset-Guard. */
    setInterval(patchTab, 800);

    console.log('[SA Mapping-Editor v1.5] Loaded');
})();
