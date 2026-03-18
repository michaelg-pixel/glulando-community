/**
 * glulando — SuperAdmin Core v4
 * Staffelpreis nach Member-Anzahl (keine festen Pläne mehr).
 * Credits sind komplett unabhängig (Pay-per-Use).
 *
 * v4: PLANS entfernt → MEMBER_TIERS Staffelmodell
 *     Community bis 100 Members = gratis
 *     Automatische Stufenberechnung + Vorwarnung
 */

// ═══════════════════════════════════════════════════
// TIER CONFIG (zentral — von allen SA-Dateien genutzt)
// ═══════════════════════════════════════════════════
const MEMBER_TIERS = [
    { min: 0,    max: 100,   price: 0,   label: 'Free',       color: 'neutral',  icon: '🆓' },
    { min: 101,  max: 200,   price: 49,  label: 'Starter',    color: 'info',     icon: '🚀' },
    { min: 201,  max: 400,   price: 99,  label: 'Growth',     color: 'success',  icon: '📈' },
    { min: 401,  max: 700,   price: 149, label: 'Scale',      color: 'warning',  icon: '⚡' },
    { min: 701,  max: 1000,  price: 199, label: 'Business',   color: 'danger',   icon: '🏢' },
    { min: 1001, max: 99999, price: -1,  label: 'Enterprise', color: 'premium',  icon: '👑' },
];

// Legacy PLANS Alias (für bestehende Referenzen, nicht für neue Features nutzen)
const PLANS = {
    starter:    { label: 'Starter',    monthly: 49,  color: 'info' },
    pro:        { label: 'Pro',        monthly: 99,  color: 'success' },
    enterprise: { label: 'Enterprise', monthly: 199, color: 'warning' },
};

// Credit-Zusatzpakete (jederzeit kaufbar, unabhängig von Tier)
const CREDIT_PACKAGES = [
    { name: 'Small',  credits: 100,   price: 9,   per_credit: 0.09 },
    { name: 'Medium', credits: 300,   price: 24,  per_credit: 0.08 },
    { name: 'Large',  credits: 1000,  price: 69,  per_credit: 0.069 },
    { name: 'XL',     credits: 3000,  price: 179, per_credit: 0.060 },
];

/**
 * Tier für eine bestimmte Member-Anzahl ermitteln
 */
function getTier(memberCount) {
    const n = memberCount ?? 0;
    return MEMBER_TIERS.find(t => n >= t.min && n <= t.max) || MEMBER_TIERS[0];
}

/**
 * Nächste Tier-Grenze + Warnschwelle
 */
function getTierWarning(memberCount) {
    const n = memberCount ?? 0;
    const tier = getTier(n);
    const nextTier = MEMBER_TIERS.find(t => t.min > tier.max);
    if (!nextTier) return null;
    const remaining = tier.max - n;
    const threshold = Math.max(5, Math.round(tier.max * 0.1)); // 10% oder min. 5
    return {
        current: tier,
        next: nextTier,
        remaining,
        warn: remaining <= threshold,
        critical: remaining <= 3,
    };
}

/**
 * Tier-Badge HTML
 */
const tierBadge = (memberCount) => {
    const tier = getTier(memberCount);
    return `<span class="badge badge-${tier.color}">${tier.icon} ${tier.label}</span>`;
};

/**
 * Preis-Anzeige für aktuellen Tier
 */
const tierPrice = (memberCount) => {
    const tier = getTier(memberCount);
    if (tier.price === 0) return '<span class="text-success font-semibold">Gratis</span>';
    if (tier.price === -1) return '<span class="text-muted">Individuell</span>';
    return `${H.formatEur(tier.price)}/Mo`;
};

/**
 * Member-Count Badge mit Tier-Warnung
 */
const memberBadge = (count, _plan) => {
    const n = count ?? 0;
    const w = getTierWarning(n);
    if (!w) return `<span class="text-sm">${n} <span class="text-muted">(Enterprise)</span></span>`;
    if (w.critical) return `<span class="badge badge-danger">🔴 ${n}/${w.current.max} — Upgrade bald!</span>`;
    if (w.warn) return `<span class="badge badge-warning">⚠️ ${n}/${w.current.max}</span>`;
    return `<span class="text-sm">${n} <span class="text-muted">/${w.current.max}</span></span>`;
};

// Legacy helpers (für bestehende Referenzen)
const planBadge = (p) => {
    const pl = PLANS[p] || PLANS.starter;
    return `<span class="badge badge-${pl.color}">${pl.label}</span>`;
};
const planPrice = (p, billing = 'monthly') => {
    const pl = PLANS[p];
    if (!pl) return '—';
    return H.formatEur(pl.monthly) + '/Mo';
};

/**
 * Tier-Übersicht HTML (für Modals, Info-Boxen)
 */
function renderTierTable() {
    return `<table class="table-sm" style="width:100%;font-size:13px;">
        <thead><tr><th>Members</th><th>Preis</th></tr></thead>
        <tbody>${MEMBER_TIERS.map(t => `<tr>
            <td>${t.icon} ${t.min}–${t.max === 99999 ? '∞' : t.max}</td>
            <td>${t.price === 0 ? '<strong class="text-success">Gratis</strong>' : t.price === -1 ? 'Individuell' : H.formatEur(t.price) + '/Mo'}</td>
        </tr>`).join('')}</tbody></table>`;
}

/**
 * Voice-Upload Helper (beibehalten)
 */
async function uploadVoiceBlob(blob, ticketId) {
    try {
        const reader = new FileReader();
        const base64 = await new Promise((resolve, reject) => {
            reader.onloadend = () => resolve(reader.result);
            reader.onerror = () => reject(new Error('FileReader Fehler'));
            reader.readAsDataURL(blob);
        });
        const res = await API.post('/upload/voice', { audio_base64: base64, ticket_id: ticketId, purpose: 'support' });
        return res ? { url: res.url, size: res.size } : null;
    } catch (err) {
        console.error('Voice upload failed:', err);
        return null;
    }
}
