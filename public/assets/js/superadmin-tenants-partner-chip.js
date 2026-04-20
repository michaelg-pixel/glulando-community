/**
 * glulando — SuperAdmin Tenants: Partner-Chip Patch v1.0
 *
 * Fuegt einen "Geworben von"-Chip in das Tenants-Grid ein.
 * Zeigt u.referral_digistore_id des Owners an (die permanent verankerte
 * Affiliate-ID). Bei Hover/Klick volle Info mit Lock-Zeitstempel +
 * wie viele Members dieses Tenants selbst durch Partner kamen.
 *
 * Greift NICHT in die Haupt-Render-Logik ein — monkey-patcht nur
 * nach dem initialen Render-Lauf per MutationObserver.
 *
 * 20260420-v001
 */
(function() {
'use strict';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);

let tenantsCache = [];

// API-Response cachen, damit wir bei DOM-Render die Daten haben
const origGet = window.API ? window.API.get : null;
if (origGet) {
    window.API.get = async function(path) {
        const result = await origGet.apply(this, arguments);
        if (typeof path === 'string' && path === '/superadmin/tenants' && result && Array.isArray(result.tenants)) {
            tenantsCache = result.tenants;
        }
        return result;
    };
}

function findTenantById(id) {
    return tenantsCache.find(t => String(t.id) === String(id));
}

function renderPartnerChip(t) {
    const ref = t.referral_digistore_id;
    const refCount = parseInt(t.referred_member_count || 0);

    // Owner selbst wurde nicht geworben — nur Members geworben oder gar nichts
    if (!ref) {
        if (refCount > 0) {
            return `<div class="satc-chip" style="background:#f0fdf4;color:#065f46;" title="${refCount} Members wurden durch Partner geworben">🤝 ${refCount} Partner-Leads</div>`;
        }
        return '';
    }

    // Owner selbst kam über Partner — zeigen
    const locked = t.referral_locked_at
        ? new Date(String(t.referral_locked_at).replace(' ', 'T')).toLocaleDateString('de-DE')
        : '';
    const title = `Geworben von Partner: ${ref}${locked ? '\nVerankert: ' + locked : ''}\nPermanent (nicht überschreibbar)${refCount > 0 ? '\n+ ' + refCount + ' weitere Members via Partner' : ''}`;

    const extra = refCount > 0 ? ` · +${refCount}` : '';
    return `<div class="satc-chip" style="background:#fef3c7;color:#92400e;cursor:help;" title="${esc(title)}">🤝 ${esc(ref)}${extra}</div>`;
}

function patchCards() {
    const cards = document.querySelectorAll('.satc-card');
    if (!cards.length || !tenantsCache.length) return 0;

    let patched = 0;
    cards.forEach(card => {
        if (card.dataset.partnerPatched === '1') return;
        const imp = card.querySelector('.satc-imp');
        const id = imp ? imp.dataset.id : null;
        if (!id) return;
        const t = findTenantById(id);
        if (!t) return;

        const chipHtml = renderPartnerChip(t);
        if (!chipHtml) { card.dataset.partnerPatched = '1'; return; }

        const meta = card.querySelector('.satc-meta');
        if (meta) {
            meta.insertAdjacentHTML('beforeend', chipHtml);
            card.dataset.partnerPatched = '1';
            patched++;
        }
    });
    return patched;
}

// Watch for Tenants-Page renders (handles SPA-Navigation)
function observe() {
    const target = document.getElementById('app') || document.body;
    if (!target) { setTimeout(observe, 200); return; }

    const obs = new MutationObserver(() => {
        if (location.pathname === '/superadmin/tenants') {
            patchCards();
        }
    });
    obs.observe(target, { childList: true, subtree: true });

    // Initial patch (falls Seite schon da ist)
    if (location.pathname === '/superadmin/tenants') {
        setTimeout(patchCards, 500);
        setTimeout(patchCards, 1500);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', observe);
} else {
    observe();
}

})();
