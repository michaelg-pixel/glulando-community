/**
 * glulando.de — Auto-Provisioned Integration Badge v1.1
 *
 * v1.1: + "Auf Platform-Library umstellen"-Button fuer Bunny-Karten ohne auto_provisioned
 *       (existierende manuelle Eintraege koennen migriert werden ohne Console-Hack)
 * v1.0: Phase 3 — Platform-Badge + Hinweisbox + read-only fuer auto_provisioned=1
 *
 * Ergaenzt admin-integrations-bunny-patch.js und admin-integrations-share-patch.js.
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
            .platform-migrate-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;
                margin-top:10px;padding:10px 12px;border-radius:8px;
                background:rgba(245,158,11,.08);border:1px dashed rgba(245,158,11,.4);
                font-size:12px;line-height:1.4;}
            .platform-migrate-row .pmr-info{flex:1;min-width:0;color:var(--text-muted);}
            .platform-migrate-row .pmr-info strong{color:var(--text);display:block;font-weight:600;font-size:12px;}
            .platform-migrate-row button{flex-shrink:0;}
            @media(max-width:480px){
                .platform-badge{font-size:10px;padding:2px 6px;}
                .platform-locked-info,.platform-migrate-row{font-size:11px;padding:8px 10px;}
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
        if (!item) return;

        const isBunny = (item.slug === 'bunny') || /Bunny\.net/i.test(item.name || '');

        if (item.auto_provisioned) {
            // Auto-provisioniert -> Platform-Badge + Hinweis + read-only
            card.setAttribute('data-auto-provisioned', '1');
            addBadge(card);
            addInfoBox(card, item);
            wireEditOverride(card, id);
            return;
        }

        // v1.1: Manuelle Bunny-Karte -> "Auf Platform-Library umstellen"-Button anbieten
        if (isBunny) {
            addMigrateBox(card, id);
        }
    }

    function addBadge(card) {
        const titleNode = card.querySelector('h3, h4, .font-bold, .int-name')
            || card.querySelector('.card-header, .card-title, .int-card-title');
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

    /**
     * v1.1: Migrations-Box fuer manuelle Bunny-Karten (auto_provisioned=0).
     * Erlaubt 1-Klick-Migration auf Platform-Library.
     */
    function addMigrateBox(card, id) {
        const body = card.querySelector('.card-body');
        if (!body) return;
        if (body.querySelector('.platform-migrate-row')) return;

        const row = document.createElement('div');
        row.className = 'platform-migrate-row';
        row.innerHTML = `
            <div class="pmr-info">
                <strong>\ud83d\udca1 Tipp: Platform-Library nutzen</strong>
                Glulando kann deine Bunny-Library automatisch verwalten \u2014 inkl. eigener Library, Storage und CDN.
            </div>
            <button class="btn btn-primary btn-sm" data-pmr-action="migrate">\ud83d\udd04 Auf Platform umstellen</button>
        `;

        row.querySelector('[data-pmr-action="migrate"]').addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            const btn = e.currentTarget;
            if (!confirm('Aktuelle Bunny-Konfiguration wird ersetzt. Fortfahren?\n\n(Hinweis: Bestehende Videos in der alten Library bleiben dort \u2014 nichts wird geloescht.)')) return;

            const api = getAPI();
            if (!api) { Toast.error('API nicht verfuegbar.'); return; }

            btn.disabled = true;
            const oldText = btn.textContent;
            btn.innerHTML = '\u23f3 Erstelle Library\u2026';

            try {
                const res = await api.post('/admin/integrations/bunny/provision', { force: true });
                if (res && res.library_id) {
                    if (typeof Toast !== 'undefined') Toast.success(`\u2705 Library ${res.library_id} erstellt`);
                    cachedData = null;
                    setTimeout(() => {
                        if (typeof loadIntTab === 'function') loadIntTab('active');
                        else location.reload();
                    }, 800);
                } else {
                    btn.disabled = false;
                    btn.textContent = oldText;
                    if (typeof Toast !== 'undefined' && !res) {
                        // Wenn Response null -> Toast wurde schon vom API-Helper gezeigt
                    } else if (typeof Toast !== 'undefined') {
                        Toast.error('Provisioning fehlgeschlagen.');
                    }
                }
            } catch (err) {
                btn.disabled = false;
                btn.textContent = oldText;
                if (typeof Toast !== 'undefined') Toast.error('Fehler: ' + (err?.message || err));
            }
        });

        body.appendChild(row);
    }

    function wireEditOverride(card, id) {
        const editBtn = card.querySelector('.edit-int');
        if (!editBtn || editBtn.dataset.platformOverride) return;
        editBtn.dataset.platformOverride = '1';

        editBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            e.preventDefault();
            if (typeof Toast !== 'undefined' && Toast.info) {
                Toast.info('\ud83c\udfdb\ufe0f Platform-Library aktiv. F\u00fcr eigenen Bunny-Account: Support kontaktieren.');
            } else {
                alert('Platform-Library ist aktiv.');
            }
        }, true);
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
        console.log('[PlatformBadge] v1.1 ready');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
