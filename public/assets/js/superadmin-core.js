/**
 * glulando — SuperAdmin Core v3.0
 * Zentrale PLANS-Konfiguration + Helpers für alle SuperAdmin-Seiten.
 * Muss VOR allen anderen superadmin-*.js geladen werden.
 */

// ═══════════════════════════════════════════════════
// PLAN CONFIG (zentral — von allen SA-Dateien genutzt)
// ═══════════════════════════════════════════════════
const PLANS = {
    starter:    { label: 'Starter',    price: 199, limit: 250,  color: 'neutral' },
    pro:        { label: 'Pro',        price: 299, limit: 500,  color: 'info',    badge: 'Beliebt' },
    business:   { label: 'Business',   price: 399, limit: 750,  color: 'warning' },
    enterprise: { label: 'Enterprise', price: null, limit: 9999, color: 'danger',  badge: 'Auf Anfrage' },
};

const planBadge = (p) => {
    const pl = PLANS[p] || PLANS.starter;
    return `<span class="badge badge-${pl.color}">${pl.label}</span>`;
};

const planPrice = (p) => {
    const pl = PLANS[p];
    if (!pl || !pl.price) return 'Auf Anfrage';
    return H.formatEur(pl.price) + '/Mo';
};

const memberBadge = (count, plan) => {
    const n = count ?? 0;
    const limit = PLANS[plan]?.limit || 250;
    const pct = Math.round((n / limit) * 100);
    if (pct >= 90) return `<span class="badge badge-danger">🔴 ${n}/${limit}</span>`;
    if (pct >= 70) return `<span class="badge badge-warning">⚠️ ${n}/${limit}</span>`;
    return `<span class="text-sm">${n} <span class="text-muted">/${limit}</span></span>`;
};

/**
 * Voice-Upload Helper: Blob → Server-Datei → URL
 * @param {Blob} blob - Audio Blob (z.B. von MediaRecorder)
 * @param {number} ticketId - Ticket-ID
 * @returns {Promise<{url: string, size: number}|null>}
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
