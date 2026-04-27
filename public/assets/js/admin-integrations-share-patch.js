/**
 * glulando.de — Admin Integrationen: Tenant-Share Toggle v2.0
 *
 * v2.0 (FIX): window.API war undefined → nutzt jetzt globales `API` direkt.
 *             DOM-basiert: Toggle direkt unter jeder Karte sichtbar (kein Edit-Form-Hook).
 * v1   : war API.get-Hook basiert — funktionierte nicht weil `window.API` nicht gesetzt.
 *
 * Multi-Community-Sharing fuer Upsell-Kunden:
 *   1x API-Key + Toggle aktiv → alle Communities des Tenants nutzen ihn.
 *
 * Backend: PATCH /api/v1/admin/integrations/:id { share_with_tenant: 0|1 }
 * DB-Flag: webapp_api_integrations.share_with_tenant
 * Helper-Resolution: webapp own > tenant shared > .env
 */
(function () {
    'use strict';

    const PATCHED = 'data-tenant-share-patched';

    function injectStyles() {
        if (document.getElementById('tenant-share-styles')) return;
        const s = document.createElement('style');
        s.id = 'tenant-share-styles';
        s.textContent = `
            .int-share-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;
                margin-top:10px;padding-top:10px;border-top:1px dashed var(--border);}
            .int-share-row .int-share-label{flex:1;min-width:0;font-size:13px;color:var(--text-muted);line-height:1.35;}
            .int-share-row .int-share-label strong{color:var(--text);display:block;font-weight:600;font-size:13px;}
            .int-share-toggle{position:relative;width:42px;height:24px;flex-shrink:0;cursor:pointer;}
            .int-share-toggle input{opacity:0;width:0;height:0;position:absolute;}
            .int-share-toggle .slider{position:absolute;inset:0;background:var(--bg-secondary);
                border:1px solid var(--border);border-radius:12px;transition:.2s;}
            .int-share-toggle .slider::before{content:'';position:absolute;height:18px;width:18px;
                left:2px;top:2px;background:#fff;border-radius:50%;transition:.2s;
                box-shadow:0 1px 3px rgba(0,0,0,.2);}
            .int-share-toggle input:checked + .slider{background:var(--success);border-color:var(--success);}
            .int-share-toggle input:checked + .slider::before{transform:translateX(18px);}
            .int-share-toggle input:disabled + .slider{opacity:.5;cursor:not-allowed;}
            .int-share-badge{display:inline-flex;align-items:center;gap:4px;font-size:10px;font-weight:600;
                padding:2px 6px;border-radius:4px;background:rgba(34,197,94,.12);color:var(--success);
                border:1px solid rgba(34,197,94,.3);margin-left:6px;}
            @media(max-width:480px){
                .int-share-row{gap:8px;}
                .int-share-row .int-share-label{font-size:12px;}
                .int-share-row .int-share-label strong{font-size:12px;}
            }
        `;
        document.head.appendChild(s);
    }

    // API ist globale const im SPA — nicht window.API.
    // Sichere Aufloesung: window.API ODER globale API-Variable.
    function getAPI() {
        if (typeof API !== 'undefined' && API && typeof API.get === 'function') return API;
        if (typeof window.API !== 'undefined' && window.API && typeof window.API.get === 'function') return window.API;
        return null;
    }

    let cachedData = null;
    let cacheTime = 0;
    let inflight = null;

    async function getData() {
        const now = Date.now();
        if (cachedData && (now - cacheTime) <= 5000) return cachedData;
        if (inflight) return inflight;
        const api = getAPI();
        if (!api) return [];
        inflight = (async () => {
            try {
                const res = await api.get('/admin/integrations');
                cachedData = res?.integrations || [];
                cacheTime = Date.now();
                return cachedData;
            } catch (e) {
                console.warn('[TenantShare] /admin/integrations failed:', e);
                return cachedData || [];
            } finally { inflight = null; }
        })();
        return inflight;
    }

    function findIntegrationId(card) {
        const btn = card.querySelector('[data-id].edit-int, [data-id].test-int, [data-id].del-int, [data-id].analyze-int');
        return btn ? parseInt(btn.dataset.id, 10) : null;
    }

    async function patchCard(card) {
        if (card.hasAttribute(PATCHED)) return;
        const id = findIntegrationId(card);
        if (!id) return;
        card.setAttribute(PATCHED, '1');

        const items = await getData();
        const item = items.find(x => x.id === id);
        if (!item || !item.has_key) return;

        const body = card.querySelector('.card-body');
        if (!body) return;
        if (body.querySelector('.int-share-row')) return;

        const isShared = !!item.share_with_tenant;
        const row = document.createElement('div');
        row.className = 'int-share-row';
        row.innerHTML = `
            <div class="int-share-label">
                <strong>\ud83d\udd17 Mit allen meinen Communities teilen
                ${isShared ? '<span class="int-share-badge">\u2713 Geteilt</span>' : ''}</strong>
                <span>Andere Communities deines Accounts nutzen automatisch diesen Key.</span>
            </div>
            <label class="int-share-toggle" title="Tenant-Sharing">
                <input type="checkbox" ${isShared ? 'checked' : ''}>
                <span class="slider"></span>
            </label>
        `;

        const inlineForm = body.querySelector('.int-inline-form');
        if (inlineForm) body.insertBefore(row, inlineForm);
        else body.appendChild(row);

        const cb = row.querySelector('input[type="checkbox"]');
        const badgeWrap = row.querySelector('.int-share-label strong');

        cb.addEventListener('change', async () => {
            const api = getAPI();
            if (!api) return;
            cb.disabled = true;
            const newVal = cb.checked ? 1 : 0;
            try {
                await api.patch(`/admin/integrations/${id}`, { share_with_tenant: newVal });
                if (typeof Toast !== 'undefined') {
                    Toast.success(newVal
                        ? '\u2705 Wird jetzt mit allen Communities geteilt'
                        : '\u2139\ufe0f Sharing deaktiviert');
                }
                cachedData = null;
                badgeWrap.innerHTML = '\ud83d\udd17 Mit allen meinen Communities teilen' +
                    (newVal ? ' <span class="int-share-badge">\u2713 Geteilt</span>' : '');
            } catch (e) {
                cb.checked = !cb.checked;
                if (typeof Toast !== 'undefined') Toast.error('Fehler beim Speichern.');
            } finally {
                cb.disabled = false;
            }
        });
    }

    function isOnIntegrationsPage() {
        const h = location.hash || '';
        const p = location.pathname || '';
        return h.includes('/admin/integrations') || p.includes('/admin/integrations');
    }

    function scan() {
        if (!isOnIntegrationsPage()) return;
        const cards = document.querySelectorAll('#int-tab-content .card');
        cards.forEach(c => {
            if (!c.querySelector('.edit-int, .test-int')) return;
            patchCard(c);
        });
    }

    let scanTimer = null;
    function scheduleScan() {
        if (scanTimer) return;
        scanTimer = setTimeout(() => { scanTimer = null; scan(); }, 80);
    }

    function init() {
        injectStyles();
        scan();
        const obs = new MutationObserver(() => {
            const tabActive = document.querySelector('#int-tabs .tab.active');
            if (tabActive && tabActive.dataset.tab !== 'active') return;
            scheduleScan();
        });
        obs.observe(document.body, { childList: true, subtree: true });
        window.addEventListener('hashchange', () => { cachedData = null; setTimeout(scan, 200); });
        window.addEventListener('popstate', () => { cachedData = null; setTimeout(scan, 200); });
        // Late-load Resolver — falls API erst nach uns initialisiert wird
        setTimeout(scan, 600);
        setTimeout(scan, 1500);
        console.log('[TenantShare] v2.0 ready');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
