/**
 * glulando — SuperAdmin Tenants: Partner-Chip v2.1
 *
 * 1) Zeigt Partner-Referral-Chip in Tenant-Karten
 * 2) Entfernt Starter/Pro/Business-Plan-Badges
 *
 * v2.1: Direct fetch() statt window.API (window.API ist zum Zeitpunkt
 *       des Script-Loads noch nicht initialisiert)
 */
(function() {
'use strict';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);

let refMap = null;
let fetchPromise = null;

async function fetchMap() {
    if (refMap !== null) return refMap;
    if (fetchPromise) return fetchPromise;
    fetchPromise = (async () => {
        try {
            const token = localStorage.getItem('gl_token') || '';
            const apiBase = (window.API && window.API.base) || '/api/v1';
            const res = await fetch(apiBase + '/superadmin/partner-referrals', {
                headers: { 'Authorization': 'Bearer ' + token },
                credentials: 'include'
            });
            const json = await res.json();
            const payload = json?.data || json;
            refMap = payload?.map || {};
            console.log('[partner-chip v2.1] fetched, entries:', Object.keys(refMap).length);
            return refMap;
        } catch (e) {
            console.error('[partner-chip v2.1] fetch failed:', e);
            refMap = {};
            return refMap;
        }
    })();
    return fetchPromise;
}

function chipHtml(entry) {
    const ref = entry.digistore_id;
    const refCount = parseInt(entry.referred_count || 0);
    if (!ref && refCount === 0) return '';

    if (!ref && refCount > 0) {
        return `<div class="satc-chip" style="background:#f0fdf4;color:#065f46;" title="${refCount} Members via Partner-Link geworben">🤝 ${refCount} via Partner</div>`;
    }

    const locked = entry.locked_at
        ? new Date(String(entry.locked_at).replace(' ', 'T')).toLocaleDateString('de-DE')
        : '';
    const extra = refCount > 0 ? ` · +${refCount}` : '';
    const title = `Geworben von Partner: ${ref}${locked ? '\nVerankert: ' + locked : ''}\nPermanent (nicht überschreibbar)${refCount > 0 ? '\n+ ' + refCount + ' weitere Members via Partner' : ''}`;
    return `<div class="satc-chip" style="background:#fef3c7;color:#92400e;cursor:help;" title="${esc(title)}">🤝 ${esc(ref)}${extra}</div>`;
}

async function patchCards() {
    const cards = document.querySelectorAll('.satc-card');
    if (!cards.length) return;

    // 1) Plan-Badge entfernen
    cards.forEach(card => {
        if (card.dataset.planRemoved === '1') return;
        const chips = card.querySelectorAll('.satc-chip');
        chips.forEach(chip => {
            if (chip.querySelector('.badge[class*="badge-"]')) chip.remove();
        });
        card.dataset.planRemoved = '1';
    });

    // 2) Partner-Chip injizieren
    if (refMap === null) await fetchMap();
    if (!refMap) return;

    let patched = 0;
    cards.forEach(card => {
        if (card.dataset.partnerPatched === '1') return;
        const imp = card.querySelector('.satc-imp');
        const id = imp ? imp.dataset.id : null;
        if (!id) return;
        card.dataset.partnerPatched = '1';
        const entry = refMap[String(id)];
        if (!entry) return;
        const html = chipHtml(entry);
        if (!html) return;
        const meta = card.querySelector('.satc-meta');
        if (meta) { meta.insertAdjacentHTML('beforeend', html); patched++; }
    });
    if (patched > 0) console.log('[partner-chip v2.1] patched', patched, 'cards');
}

function observe() {
    const target = document.getElementById('app') || document.body;
    if (!target) { setTimeout(observe, 200); return; }

    let timer = null;
    const scheduled = () => {
        if (location.pathname !== '/superadmin/tenants') return;
        clearTimeout(timer);
        timer = setTimeout(patchCards, 150);
    };
    new MutationObserver(scheduled).observe(target, { childList: true, subtree: true });

    if (location.pathname === '/superadmin/tenants') {
        setTimeout(patchCards, 300);
        setTimeout(patchCards, 1200);
        setTimeout(patchCards, 2500);
    }
    console.log('[partner-chip v2.1] observer attached');
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', observe);
} else {
    observe();
}

})();
