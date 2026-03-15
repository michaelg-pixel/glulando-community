/**
 * glulando — SuperAdmin Core v3.1
 * Zentrale PLANS-Konfiguration + Helpers für alle SuperAdmin-Seiten.
 * Muss VOR allen anderen superadmin-*.js geladen werden.
 *
 * v3.1: PLANS korrigiert auf 3 Pläne (Starter/Pro/Enterprise)
 *        Preise laut CREDITS.md + UMSETZUNG_GLULANDO_V3-1.md
 */

// ═══════════════════════════════════════════════════
// PLAN CONFIG (zentral — von allen SA-Dateien genutzt)
// ═══════════════════════════════════════════════════
const PLANS = {
    starter: {
        label: 'Starter',
        monthly: 49,
        yearly: 490,       // 10 Monate (2 gratis)
        lifetime: 499,
        credits_monthly: 100,
        launch_bonus: 500,
        member_limit: 250,
        color: 'neutral',
    },
    pro: {
        label: 'Pro',
        monthly: 99,
        yearly: 990,
        lifetime: 999,
        credits_monthly: 300,
        launch_bonus: 1500,
        member_limit: 500,
        color: 'info',
        badge: 'Beliebt',
    },
    enterprise: {
        label: 'Enterprise',
        monthly: 199,
        yearly: 1990,
        lifetime: 1999,
        credits_monthly: 1000,
        launch_bonus: 5000,
        member_limit: 9999,
        color: 'warning',
    },
};

// Credit-Zusatzpakete (jederzeit kaufbar)
const CREDIT_PACKAGES = [
    { name: 'Small',  credits: 100,   price: 9,   per_credit: 0.09 },
    { name: 'Medium', credits: 300,   price: 24,  per_credit: 0.08 },
    { name: 'Large',  credits: 1000,  price: 69,  per_credit: 0.069 },
    { name: 'XL',     credits: 3000,  price: 179, per_credit: 0.060 },
];

const planBadge = (p) => {
    const pl = PLANS[p] || PLANS.starter;
    return `<span class="badge badge-${pl.color}">${pl.label}</span>`;
};

const planPrice = (p, billing = 'monthly') => {
    const pl = PLANS[p];
    if (!pl) return '—';
    if (billing === 'lifetime') return H.formatEur(pl.lifetime) + ' einmalig';
    if (billing === 'yearly') return H.formatEur(pl.yearly) + '/Jahr';
    return H.formatEur(pl.monthly) + '/Mo';
};

const memberBadge = (count, plan) => {
    const n = count ?? 0;
    const limit = PLANS[plan]?.member_limit || 250;
    const pct = Math.round((n / limit) * 100);
    if (pct >= 90) return `<span class="badge badge-danger">🔴 ${n}/${limit}</span>`;
    if (pct >= 70) return `<span class="badge badge-warning">⚠️ ${n}/${limit}</span>`;
    return `<span class="text-sm">${n} <span class="text-muted">/${limit}</span></span>`;
};

/**
 * Voice-Upload Helper: Blob → Server-Datei → URL
 */
async function uploadVoiceBlob(blob, ticketId) {
    try {
        const reader = new FileReader();
        const base64 = await new Promise((resolve, reject) => {
            reader.onloadend = () => resolve(reader.result);
            reader.onerror = () => reject(new Error('FileReader Fehler'));
            reader.readAsDataURL(blob);
        });
        const res = await API.post('/upload/voice', {
            audio_base64: base64,
            ticket_id: ticketId,
            purpose: 'support'
        });
        return res ? { url: res.url, size: res.size } : null;
    } catch (err) {
        console.error('Voice upload failed:', err);
        return null;
    }
}
