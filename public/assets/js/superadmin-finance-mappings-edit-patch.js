/**
 * glulando - SuperAdmin Plans & Billing: DS24-Mapping Editor v1.2 (27.07.2026)
 *
 * Macht den bisher read-only Tab "DS24-Mapping" schreibfähig.
 * Neu: Feld "Zugangsdauer" (access_weeks) - leer = unbefristet.
 *
 * v1.2: Echte Umlaute in allen sichtbaren Texten. Die ae/ue/oe-Schreibweise
 *       ist eine PHP-Regel dieses Projekts (braced \u{XXXX} nur in
 *       Double-Quotes) - in JS-Dateien gibt es das Problem nicht.
 * v1.1: Direkter fetch statt API-Wrapper.
 *   Grund 1: API.post ist im Projekt nirgends belegt (nur get/patch/del).
 *   Grund 2: Der Wrapper schluckt Server-Fehlermeldungen (bekannt aus
 *            superadmin-wp-licenses-trial-patch v1.1, "BUG #2"). Ohne den
 *            direkten fetch wären Validierungstexte wie "DS24 Produkt-ID
 *            bereits vergeben" für den Nutzer unsichtbar.
 *
 * Endpoints (SuperAdminProductMappingController):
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
    const PATH = '/superadmin/billing/mappings';

    let cache = { mappings: [], webapps: [] };
    let editId = null;   // null = Formular zu, 0 = neu, >0 = bearbeiten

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

        host.querySelector('#gl-map-new')?.addEventListener('click', () => { editId = 0; paintForm(host); });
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
                    <span class="badge badge-neutral">${esc(BILL_LABEL[r.billing_type] || r.billing_type || '-')}</span>
                    <span class="badge badge-neutral">${esc(r.webapp_name || ('#' + r.webapp_id))}</span>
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
            b.addEventListener('click', () => { editId = parseInt(b.dataset.id, 10); paintForm(host); });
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

        box.querySelector('#gl-m-cancel')?.addEventListener('click', () => { editId = null; paintForm(host); });
        box.querySelector('#gl-m-save')?.addEventListener('click', () => save(host, box));
        box.querySelector('#gl-m-ds')?.focus();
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
            editId = null;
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

        /* Klon übernimmt Optik, verliert aber die Listener der Basisdatei */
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

        /* War "mappings" der gespeicherte Tab, rendert die Basisdatei zuerst
           ihre read-only Tabelle -> danach einmal nachziehen. */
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

    /* Gedrosseltes Polling statt Body-Observer */
    let tries = 0;
    const boot = setInterval(() => {
        tries++;
        if (patchTab() || tries > 40) clearInterval(boot);
    }, 250);

    /* SPA-Rückkehr auf die Seite: leichtgewichtiger Guard */
    setInterval(() => {
        if (location.pathname.indexOf('/superadmin/finance') === 0 ||
            location.pathname.indexOf('/superadmin/revenue') === 0) {
            patchTab();
        }
    }, 800);

    console.log('[SA Mapping-Editor v1.2] Loaded');
})();
