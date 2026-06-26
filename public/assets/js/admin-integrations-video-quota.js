/**
 * glulando.de — Admin Integrations Video-Quota Anzeige v1.0
 *
 * Rendert in der Bunny.net-Integrations-Card zwei kompakte Fortschrittsbalken:
 *   1) Videos     (used/limit, hart)
 *   2) Bandbreite (GB/Monat, soft)
 *
 * Daten kommen aus /admin/integrations -> item.video_quota (VideoQuotaService).
 * Mobil-optimiert, gl-Prefix fuer Marker-Klassen. Read-only, keine Aktionen.
 *
 * Faerbung: <80% gruen, 80-99% gelb (warn), >=100% rot (exceeded).
 */
(function () {
    'use strict';

    const PATCHED = 'data-gl-vquota-patched';

    function injectStyles() {
        if (document.getElementById('gl-vquota-styles')) return;
        const s = document.createElement('style');
        s.id = 'gl-vquota-styles';
        s.textContent = `
            .gl-vquota{margin-top:10px;padding:10px 12px;border-radius:8px;
                background:rgba(13,148,136,.05);border:1px solid rgba(13,148,136,.18);}
            .gl-vquota-title{font-size:12px;font-weight:600;color:var(--text,#1f2937);
                margin-bottom:8px;display:flex;align-items:center;gap:5px;}
            .gl-vquota-row{margin-bottom:10px;}
            .gl-vquota-row:last-child{margin-bottom:0;}
            .gl-vquota-label{display:flex;justify-content:space-between;align-items:baseline;
                font-size:11px;color:var(--text-muted,#6b7280);margin-bottom:4px;gap:8px;}
            .gl-vquota-label b{color:var(--text,#1f2937);font-weight:600;}
            .gl-vquota-bar{height:7px;border-radius:99px;background:rgba(0,0,0,.07);
                overflow:hidden;}
            .gl-vquota-fill{height:100%;border-radius:99px;transition:width .4s ease;
                background:#10b981;}
            .gl-vquota-fill.gl-warn{background:#f59e0b;}
            .gl-vquota-fill.gl-over{background:#ef4444;}
            .gl-vquota-note{margin-top:8px;font-size:10.5px;line-height:1.4;
                color:var(--text-muted,#6b7280);}
            .gl-vquota-note.gl-warn{color:#b45309;}
            .gl-vquota-note.gl-over{color:#b91c1c;font-weight:600;}
            @media(max-width:480px){
                .gl-vquota{padding:9px 10px;}
                .gl-vquota-title{font-size:11px;}
                .gl-vquota-label{font-size:10px;}
            }
        `;
        document.head.appendChild(s);
    }

    function getAPI() {
        if (typeof API !== 'undefined' && API && typeof API.get === 'function') return API;
        if (typeof window.API !== 'undefined' && window.API && typeof window.API.get === 'function') return window.API;
        return null;
    }

    let cache = null, cacheTime = 0, inflight = null;

    async function getData() {
        if (cache && (Date.now() - cacheTime) <= 5000) return cache;
        if (inflight) return inflight;
        const api = getAPI();
        if (!api) return [];
        inflight = (async () => {
            try {
                const res = await api.get('/admin/integrations');
                cache = res?.integrations || [];
                cacheTime = Date.now();
                return cache;
            } catch (e) { return cache || []; }
            finally { inflight = null; }
        })();
        return inflight;
    }

    function findId(card) {
        const btn = card.querySelector('[data-id].edit-int, [data-id].test-int, [data-id].del-int');
        return btn ? parseInt(btn.dataset.id, 10) : null;
    }

    function tierClass(pct, exceeded, warn) {
        if (exceeded) return 'gl-over';
        if (warn) return 'gl-warn';
        return '';
    }

    function renderBar(label, usedStr, limitStr, pct, cls) {
        const w = Math.max(2, Math.min(100, pct || 0));
        return `
            <div class="gl-vquota-row">
                <div class="gl-vquota-label"><span>${label}</span>
                    <span><b>${usedStr}</b> / ${limitStr}</span></div>
                <div class="gl-vquota-bar">
                    <div class="gl-vquota-fill ${cls}" style="width:${w}%"></div>
                </div>
            </div>`;
    }

    function buildBox(q) {
        const v = q.videos || {}, b = q.bandwidth || {};
        if (q.exempt) {
            return `<div class="gl-vquota">
                <div class="gl-vquota-title">📊 Video-Nutzung</div>
                <div class="gl-vquota-note">Diese Community ist von Limits ausgenommen.</div>
            </div>`;
        }

        const vCls = tierClass(v.percent, v.exceeded, v.warn);
        const bCls = tierClass(b.percent, b.exceeded, b.warn);

        let note = '', noteCls = '';
        if (v.exceeded) {
            note = '⛔ Video-Limit erreicht — keine weiteren Uploads moeglich. Loesche Videos oder kontaktiere den Support.';
            noteCls = 'gl-over';
        } else if (b.exceeded) {
            note = '⚠️ Monats-Bandbreite ueberschritten. Streams laufen weiter — der Support meldet sich ggf. bei dir.';
            noteCls = 'gl-over';
        } else if (v.warn || b.warn) {
            note = '⚠️ Du naeherst dich deinem inklusiven Limit.';
            noteCls = 'gl-warn';
        } else {
            note = 'Videos & Streaming sind in deinem Plan inklusive — fair fuer alle.';
        }

        return `<div class="gl-vquota">
            <div class="gl-vquota-title">📊 Video-Nutzung (inklusive)</div>
            ${renderBar('Videos', v.used ?? 0, v.limit ?? 0, v.percent ?? 0, vCls)}
            ${renderBar('Streaming/Monat', (b.used_gb ?? 0) + ' GB', (b.limit_gb ?? 0) + ' GB', b.percent ?? 0, bCls)}
            <div class="gl-vquota-note ${noteCls}">${note}</div>
        </div>`;
    }

    async function patchCard(card) {
        if (card.hasAttribute(PATCHED)) return;
        const id = findId(card);
        if (!id) return;

        const items = await getData();
        const item = items.find(x => x.id === id);
        if (!item) return;

        const isBunny = (item.slug === 'bunny') || /Bunny\.net/i.test(item.name || '');
        if (!isBunny || !item.video_quota) return;

        card.setAttribute(PATCHED, '1');
        const body = card.querySelector('.card-body');
        if (!body) return;
        if (body.querySelector('.gl-vquota')) return;

        const wrap = document.createElement('div');
        wrap.innerHTML = buildBox(item.video_quota);
        const box = wrap.firstElementChild;
        if (box) body.appendChild(box);
    }

    function isOnPage() {
        const h = location.hash || '', p = location.pathname || '';
        return h.includes('/admin/integrations') || p.includes('/admin/integrations');
    }

    function scan() {
        if (!isOnPage()) return;
        document.querySelectorAll('#int-tab-content .card').forEach(c => {
            if (!c.querySelector('.edit-int, .test-int')) return;
            patchCard(c);
        });
    }

    let scanTimer = null;
    function scheduleScan() {
        if (scanTimer) return;
        scanTimer = setTimeout(() => { scanTimer = null; scan(); }, 120);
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
        window.addEventListener('hashchange', () => { cache = null; setTimeout(scan, 250); });
        window.addEventListener('popstate', () => { cache = null; setTimeout(scan, 250); });
        setTimeout(scan, 700);
        setTimeout(scan, 1600);
        console.log('[VideoQuota] v1.0 ready');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
