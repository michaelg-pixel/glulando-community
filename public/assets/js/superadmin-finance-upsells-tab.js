/**
 * glulando — SuperAdmin Plans & Billing: Upsells-Tab v1.0
 *
 * Erweitert PageSAFinanceTabs um einen 5. Tab "🎁 Upsells".
 * Verwaltung von DS24-Produkt-IDs fuer Slot-Pakete (3/5/10 Communities)
 * und kuenftige Upsell-Typen.
 *
 * Endpoints:
 *   GET   /api/v1/superadmin/upsells
 *   PATCH /api/v1/superadmin/upsells
 *
 * Architektur: Patcht das vorhandene Tab-System nach DOM-Erscheinen,
 * fuegt eigenen Tab-Button + Render-Funktion ein. Keine Aenderung an
 * superadmin-finance-tabs.js noetig.
 */
(function () {
    'use strict';
    if (window.__gl_sa_upsells_v1) return; window.__gl_sa_upsells_v1 = true;

    const esc = (s) => (typeof H !== 'undefined' && H.esc) ? H.esc(s) : String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);

    /* ════════ Tab-Renderer ════════ */
    async function renderUpsells(host) {
        host.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        let data;
        try { data = await API.get('/superadmin/upsells'); }
        catch (e) { host.innerHTML = `<div class="empty-state"><div class="icon">\u26A0\uFE0F</div><h3>Upsells nicht ladbar</h3></div>`; return; }

        const upsells = (data && data.upsells) || [];
        if (!upsells.length) { host.innerHTML = '<div class="empty-state"><div class="icon">\u{1F381}</div><h3>Keine Upsell-Typen registriert</h3></div>'; return; }

        let html = '';
        for (const u of upsells) {
            html += renderUpsellCard(u);
        }
        host.innerHTML = html;

        upsells.forEach(u => bindCard(host, u));
    }

    function renderUpsellCard(u) {
        const rows = (u.mappings || []).map((m, i) => mappingRowHtml(u.type_key, i, m.product_id, m.value, u.unit_label));
        const emptyRow = !rows.length ? mappingRowHtml(u.type_key, 0, '', '', u.unit_label) : '';

        return `
        <div class="card mb-4" data-upsell-card="${esc(u.type_key)}">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                <h3 style="margin:0;">${esc(u.icon || '\uD83C\uDF81')} ${esc(u.label)}</h3>
                <span class="badge badge-neutral" style="font-family:monospace;font-size:11px;">${esc(u.setting_key)}</span>
            </div>
            <div class="card-body">
                <p class="text-sm text-muted" style="margin:0 0 14px;line-height:1.55;">${esc(u.description)}</p>

                <div class="gl-upsell-rows" data-rows="${esc(u.type_key)}" style="display:flex;flex-direction:column;gap:8px;">
                    ${rows.join('')}
                    ${emptyRow}
                </div>

                <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap;">
                    <button class="btn btn-secondary btn-sm" data-add-row="${esc(u.type_key)}">+ Paket hinzuf\u00FCgen</button>
                    <button class="btn btn-primary btn-sm" data-save="${esc(u.type_key)}" style="margin-left:auto;">\u{1F4BE} Speichern</button>
                </div>
            </div>
        </div>`;
    }

    function mappingRowHtml(typeKey, idx, pid, val, unitLabel) {
        return `
        <div class="gl-upsell-row" data-row="${idx}" style="display:grid;grid-template-columns:1fr 110px 38px;gap:8px;align-items:center;">
            <input class="form-input gl-up-pid" type="text" placeholder="DS24 Produkt-ID (z.B. 685860)" value="${esc(pid)}" maxlength="50" style="font-family:monospace;font-size:13px;" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
            <div style="display:flex;align-items:center;gap:6px;">
                <input class="form-input gl-up-val" type="number" min="1" max="9999" placeholder="3" value="${esc(val)}" style="font-size:13px;text-align:right;">
                <span class="text-xs text-muted" style="white-space:nowrap;">${esc(unitLabel)}</span>
            </div>
            <button class="btn btn-ghost btn-sm gl-up-remove" title="Zeile entfernen" style="color:#EF4444;padding:4px 8px;">\u{1F5D1}</button>
        </div>`;
    }

    function bindCard(host, u) {
        const card = host.querySelector(`[data-upsell-card="${u.type_key}"]`);
        if (!card) return;

        const rowsEl = card.querySelector(`[data-rows="${u.type_key}"]`);

        /* Add row */
        card.querySelector(`[data-add-row="${u.type_key}"]`)?.addEventListener('click', () => {
            const idx = rowsEl.querySelectorAll('.gl-upsell-row').length;
            rowsEl.insertAdjacentHTML('beforeend', mappingRowHtml(u.type_key, idx, '', '', u.unit_label));
            bindRowRemovers(rowsEl);
            const last = rowsEl.querySelector('.gl-upsell-row:last-child .gl-up-pid');
            last?.focus();
        });

        bindRowRemovers(rowsEl);

        /* Save */
        card.querySelector(`[data-save="${u.type_key}"]`)?.addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            const mappings = collectMappings(rowsEl);
            const dupes = findDuplicateIds(mappings);
            if (dupes.length) {
                if (window.Toast) Toast.error('Doppelte Produkt-IDs: ' + dupes.join(', '));
                return;
            }
            btn.disabled = true; const orig = btn.innerHTML; btn.innerHTML = 'Speichert...';
            try {
                const res = await API.patch('/superadmin/upsells', {
                    type_key: u.type_key,
                    mappings: mappings,
                });
                if (res) {
                    if (window.Toast) Toast.success(`${res.count || 0} Mapping(s) gespeichert`);
                    await renderUpsells(host); /* reload card */
                    return;
                }
            } catch (err) {
                if (window.Toast) Toast.error('Speichern fehlgeschlagen: ' + (err?.message || ''));
            }
            btn.disabled = false; btn.innerHTML = orig;
        });
    }

    function bindRowRemovers(rowsEl) {
        rowsEl.querySelectorAll('.gl-up-remove').forEach(btn => {
            if (btn.__bound) return; btn.__bound = true;
            btn.addEventListener('click', () => {
                const row = btn.closest('.gl-upsell-row');
                if (row) row.remove();
                if (!rowsEl.querySelector('.gl-upsell-row')) {
                    rowsEl.insertAdjacentHTML('beforeend', mappingRowHtml('', 0, '', '', 'Slots'));
                    bindRowRemovers(rowsEl);
                }
            });
        });
    }

    function collectMappings(rowsEl) {
        const out = [];
        rowsEl.querySelectorAll('.gl-upsell-row').forEach(r => {
            const pid = r.querySelector('.gl-up-pid')?.value?.trim() || '';
            const val = parseInt(r.querySelector('.gl-up-val')?.value || '0', 10);
            if (pid && val > 0) out.push({ product_id: pid, value: val });
        });
        return out;
    }

    function findDuplicateIds(mappings) {
        const seen = {}, dupes = [];
        for (const m of mappings) {
            if (seen[m.product_id]) dupes.push(m.product_id);
            seen[m.product_id] = true;
        }
        return [...new Set(dupes)];
    }

    /* ════════ Tab-Patcher ════════ */
    function patchFinanceTabs() {
        const tabsEl = document.querySelector('.gl-fin-tabs');
        const contentEl = document.getElementById('gl-fin-content');
        if (!tabsEl || !contentEl) return false;
        if (tabsEl.querySelector('[data-tab="upsells"]')) return true; /* schon da */

        /* Tab-Button anhaengen */
        const btn = document.createElement('button');
        btn.className = 'btn btn-ghost btn-sm gl-fin-tab';
        btn.dataset.tab = 'upsells';
        btn.style.whiteSpace = 'nowrap';
        btn.innerHTML = '\uD83C\uDF81 Upsells';
        tabsEl.appendChild(btn);

        const setActive = (id) => {
            tabsEl.querySelectorAll('.gl-fin-tab').forEach(b => {
                const isA = b.dataset.tab === id;
                b.classList.toggle('btn-primary', isA);
                b.classList.toggle('btn-ghost', !isA);
            });
            try { localStorage.setItem('gl_finance_tab', id); } catch(_){}
        };

        btn.addEventListener('click', async () => {
            setActive('upsells');
            await renderUpsells(contentEl);
        });

        /* Falls beim Laden bereits "upsells" als gespeicherter Tab aktiv war */
        try {
            if (localStorage.getItem('gl_finance_tab') === 'upsells') {
                setActive('upsells');
                renderUpsells(contentEl);
            }
        } catch(_){}

        return true;
    }

    /* MutationObserver — Tab-System wird async geladen */
    const obs = new MutationObserver(() => {
        if (location.pathname.startsWith('/superadmin/finance') ||
            location.pathname.startsWith('/superadmin/revenue')) {
            patchFinanceTabs();
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    /* Polling-Fallback fuer initial Mount */
    let tries = 0;
    const tryPatch = setInterval(() => {
        tries++;
        if (patchFinanceTabs() || tries > 40) clearInterval(tryPatch);
    }, 250);

    console.log('[SA Upsells-Tab v1.0] Loaded');
})();
