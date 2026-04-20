/**
 * glulando — SuperAdmin Tenants: Partner-Chip + Plan-Badge-Remove v1.2
 *
 * 1) Zeigt Partner-Referral-Chip in Tenant-Karten (u.referral_digistore_id)
 * 2) Entfernt die Plan-Badge (Starter/Pro/Business) — nicht mehr relevant
 *    seit Abo-Modell mit Platform-Features
 *
 * v1.2: + Plan-Badge-Remove
 * v1.1: own fetch statt API.get hook (load-order independent)
 */
(function() {
'use strict';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);

let tenantsData = null;
let fetchPromise = null;

async function fetchTenants() {
    if (tenantsData) return tenantsData;
    if (fetchPromise) return fetchPromise;
    fetchPromise = (async () => {
        try {
            const data = await window.API.get('/superadmin/tenants');
            tenantsData = data?.tenants || [];
            console.log('[partner-chip] fetched', tenantsData.length, 'tenants');
            return tenantsData;
        } catch (e) {
            console.error('[partner-chip] fetch failed:', e);
            return [];
        }
    })();
    return fetchPromise;
}

function findTenant(id) {
    if (!tenantsData) return null;
    return tenantsData.find(t => String(t.id) === String(id));
}

function chipHtml(t) {
    const ref = t.referral_digistore_id;
    const refCount = parseInt(t.referred_member_count || 0);
    if (!ref && refCount === 0) return '';

    if (!ref && refCount > 0) {
        return `<div class="satc-chip" style="background:#f0fdf4;color:#065f46;" title="${refCount} Members wurden via Partner-Link geworben">🤝 ${refCount} via Partner</div>`;
    }

    const locked = t.referral_locked_at
        ? new Date(String(t.referral_locked_at).replace(' ', 'T')).toLocaleDateString('de-DE')
        : '';
    const extra = refCount > 0 ? ` · +${refCount}` : '';
    const title = `Geworben von Partner: ${ref}${locked ? '\nVerankert: ' + locked : ''}\nPermanent (nicht überschreibbar)${refCount > 0 ? '\n+ ' + refCount + ' weitere Members via Partner' : ''}`;
    return `<div class="satc-chip" style="background:#fef3c7;color:#92400e;cursor:help;" title="${esc(title)}">🤝 ${esc(ref)}${extra}</div>`;
}

async function patchCards() {
    const cards = document.querySelectorAll('.satc-card');
    if (!cards.length) return;

    // 1) Plan-Badge bei allen Karten immer entfernen
    cards.forEach(card => {
        if (card.dataset.planRemoved === '1') return;
        const chips = card.querySelectorAll('.satc-chip');
        chips.forEach(chip => {
            if (chip.querySelector('.badge[class*="badge-"]')) {
                // Das ist der Plan-Chip mit Starter/Pro/Business-Badge drin
                chip.remove();
            }
        });
        card.dataset.planRemoved = '1';
    });

    // 2) Partner-Chip injizieren (braucht Tenant-Daten)
    if (!tenantsData) await fetchTenants();
    if (!tenantsData || !tenantsData.length) return;

    let patched = 0;
    cards.forEach(card => {
        if (card.dataset.partnerPatched === '1') return;
        const imp = card.querySelector('.satc-imp');
        const id = imp ? imp.dataset.id : null;
        if (!id) return;
        const t = findTenant(id);
        if (!t) return;
        card.dataset.partnerPatched = '1';
        const html = chipHtml(t);
        if (!html) return;
        const meta = card.querySelector('.satc-meta');
        if (meta) { meta.insertAdjacentHTML('beforeend', html); patched++; }
    });
    if (patched > 0) console.log('[partner-chip] patched', patched, 'cards');
}

function observe() {
    const target = document.getElementById('app') || document.body;
    if (!target) { setTimeout(observe, 200); return; }

    let timer = null;
    const scheduledPatch = () => {
        if (location.pathname !== '/superadmin/tenants') return;
        clearTimeout(timer);
        timer = setTimeout(() => { patchCards(); }, 150);
    };

    const obs = new MutationObserver(scheduledPatch);
    obs.observe(target, { childList: true, subtree: true });

    if (location.pathname === '/superadmin/tenants') {
        setTimeout(patchCards, 300);
        setTimeout(patchCards, 1200);
        setTimeout(patchCards, 2500);
    }
    console.log('[partner-chip] v1.2 observer attached');
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', observe);
} else {
    observe();
}

})();
