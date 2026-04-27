/**
 * glulando.de — Auto-Provisioned Integration Badge v1.0
 *
 * Phase 3: UI-Anzeige fuer auto-provisionierte Integrationen
 *  - 🏛️ "Platform-bereitgestellt" Badge auf der Karte
 *  - Edit-Button -> "Eigene Library" (Hinweis statt Edit-Form)
 *  - Delete-Button entfernt (Customer soll Platform-Config nicht versehentlich loeschen)
 *  - Tenant-Share-Toggle ausgeblendet (Auto-Library ist eh pro Community)
 *
 * Ergaenzt admin-integrations-bunny-patch.js (das den manuellen Edit-Flow regelt)
 * und admin-integrations-share-patch.js (das den Share-Toggle baut).
 */
(function () {
    'use strict';

    const PATCHED = 'data-platform-badge-patched';

    function injectStyles() {
        if (document.getElementById('platform-badge-styles')) return;
        const s = document.createElement('style');
        s.id = 'platform-badge-styles';
        s.textContent = `
            .platform-badge{display:inline-flex;align-items:center;gap:4px;
                font-size:11px;font-weight:600;padding:3px 8px;border-radius:6px;
                background:linear-gradient(135deg,rgba(13,148,136,.15),rgba(13,148,136,.08));
                color:var(--primary,#0d9488);border:1px solid rgba(13,148,136,.3);
                white-space:nowrap;line-height:1;}
            .platform-locked-info{display:flex;align-items:flex-start;gap:8px;
                margin-top:10px;padding:10px 12px;border-radius:8px;
                background:rgba(13,148,136,.06);border:1px dashed rgba(13,148,136,.3);
                font-size:12px;color:var(--text-muted);line-height:1.4;}
            .platform-locked-info strong{color:var(--text);font-weight:600;display:block;
                margin-bottom:2px;font-size:12px;}
            .platform-locked-info-icon{flex-shrink:0;font-size:16px;line-height:1;}
            .card[data-auto-provisioned="1"] .del-int{display:none !important;}
            .card[data-auto-provisioned="1"] .int-share-row{display:none !important;}
            @media(max-width:480px){
                .platform-badge{font-size:10px;padding:2px 6px;}
                .platform-locked-info{font-size:11px;padding:8px 10px;}
            }
        `;
        document.head.appendChild(s);
    }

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
            } catch (e) { return cachedData || []; }
            finally { inflight = null; }
        })();
        return inflight;
    }

    function findIntegrationId(card) {
        const btn = card.querySelector('[data-id].edit-int, [data-id].test-int, [data-id].del-int');
        return btn ? parseInt(btn.dataset.id, 10) : null;
    }

    async function patchCard(card) {
        if (card.hasAttribute(PATCHED)) return;
        const id = findIntegrationId(card);
        if (!id) return;
        card.setAttribute(PATCHED, '1');

        const items = await getData();
        const item = items.find(x => x.id === id);
        if (!item || !item.auto_provisioned) return;

        // Karte als auto-provisioniert markieren (CSS blendet Delete + Share aus)
        card.setAttribute('data-auto-provisioned', '1');

        // Badge in den Header injizieren
        addBadge(card);

        // Hinweisbox unten anhaengen
        addInfoBox(card, item);

        // Edit-Button umfunktionieren -> Modal mit Hinweis
        wireEditOverride(card, id);
    }

    function addBadge(card) {
        const header = card.querySelector('.card-header, .card-title, .int-card-title');
        const titleNode = card.querySelector('h3, h4, .font-bold, .int-name') || header;
        if (!titleNode) return;
        if (titleNode.querySelector('.platform-badge')) return;

        const badge = document.createElement('span');
        badge.className = 'platform-badge';
        badge.title = 'Diese Integration wird von der Plattform bereitgestellt.';
        badge.innerHTML = '\ud83c\udfdb\ufe0f Platform';
        titleNode.appendChild(badge);
    }

    function addInfoBox(card, item) {
        const body = card.querySelector('.card-body');
        if (!body) return;
        if (body.querySelector('.platform-locked-info')) return;

        const cfg = item.config_json || {};
        const libId = cfg.library_id || '–';

        const box = document.createElement('div');
        box.className = 'platform-locked-info';
        box.innerHTML = `
            <span class="platform-locked-info-icon">\ud83d\udd12</span>
            <div>
                <strong>Platform-bereitgestellt</strong>
                Eigene Library f\u00fcr deine Community (ID ${escapeHtml(libId)}). Glulando verwaltet Storage, CDN und Bandbreite f\u00fcr dich \u2014 du brauchst keinen eigenen Account.
            </div>
        `;
        body.appendChild(box);
    }

    function wireEditOverride(card, id) {
        const editBtn = card.querySelector('.edit-int');
        if (!editBtn || editBtn.dataset.platformOverride) return;
        editBtn.dataset.platformOverride = '1';

        editBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            e.preventDefault();
            showOwnLibraryHint(id);
        }, true);
    }

    function showOwnLibraryHint(id) {
        // Toast + Konsolen-Anweisung. Falls modal-System spaeter vorhanden, hier Modal oeffnen.
        if (typeof Toast !== 'undefined' && Toast.info) {
            Toast.info('\ud83c\udfdb\ufe0f Platform-Library aktiv. F\u00fcr eigenen Bunny-Account: Support kontaktieren.');
        } else {
            alert('Platform-Library ist aktiv. Fuer eigenen Bunny-Account: Support kontaktieren.');
        }
    }

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, c => ({
            '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
        }[c]));
    }

    function isOnIntegrationsPage() {
        const h = location.hash || '';
        const p = location.pathname || '';
        return h.includes('/admin/integrations') || p.includes('/admin/integrations');
    }

    function scan() {
        if (!isOnIntegrationsPage()) return;
        document.querySelectorAll('#int-tab-content .card').forEach(c => {
            if (!c.querySelector('.edit-int, .test-int')) return;
            patchCard(c);
        });
    }

    let scanTimer = null;
    function scheduleScan() {
        if (scanTimer) return;
        scanTimer = setTimeout(() => { scanTimer = null; scan(); }, 100);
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
        setTimeout(scan, 600);
        setTimeout(scan, 1500);
        console.log('[PlatformBadge] v1.0 ready');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
