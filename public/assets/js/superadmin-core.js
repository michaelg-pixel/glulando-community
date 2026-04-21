/**
 * glulando — SuperAdmin Core v5.0
 * v5.0: Single-Plan-Modell
 *   - MEMBER_TIERS entfernt (Staffelpreise gibt's nicht mehr)
 *   - CREDIT_PACKAGES entfernt (keine Credits mehr)
 *   - PLANS vereinfacht auf ein einziges 'pro'-Objekt
 *   - Legacy-Helper (planBadge, tierBadge, memberBadge, tierPrice, renderTierTable)
 *     bleiben als No-Op / Minimal-Implementierung erhalten, damit abhängige
 *     Dateien (superadmin-tenants.js etc.) nicht brechen. Sie zeigen jetzt
 *     einfache Status-Infos statt Tier-Logik.
 */

// ═══════════════════════════════════════════════════
// SINGLE PLAN (Preis kommt live aus platform_settings,
// dieser Fallback nur wenn Settings noch nicht geladen)
// ═══════════════════════════════════════════════════
const PLANS = {
    pro: { label: 'Glulando Pro', monthly: 69, color: 'success' },
};

// ═══════════════════════════════════════════════════
// LEGACY HELPER — NO-OP / MINIMAL
// Diese Funktionen bleiben als Stubs, weil andere Files sie aufrufen.
// Sie geben jetzt simple, plan-neutrale Anzeigen zurück.
// ═══════════════════════════════════════════════════

/** Plan-Badge: zeigt nur noch "Glulando Pro" oder nichts */
const planBadge = (_p) => `<span class="badge badge-success">${PLANS.pro.label}</span>`;

/** Plan-Preis: immer 69€/Mo */
const planPrice = (_p, _billing) => `${H.formatEur(PLANS.pro.monthly)}/Mo`;

/** Tier-Badge: zeigt nur die Member-Anzahl */
const tierBadge = (memberCount) => {
    const n = memberCount ?? 0;
    return `<span class="badge badge-neutral">👥 ${n} Members</span>`;
};

/** Tier-Preis: immer derselbe Plan */
const tierPrice = (_memberCount) => `${H.formatEur(PLANS.pro.monthly)}/Mo`;

/** Member-Badge: reine Anzahl, keine Tier-Warnung mehr */
const memberBadge = (count, _plan) => {
    const n = count ?? 0;
    return `<span class="text-sm">${n} <span class="text-muted">Members</span></span>`;
};

/** Tier-Warnung: gibt es nicht mehr, liefert null */
function getTierWarning(_memberCount) {
    return null;
}

/** Tier-Getter: liefert einheitlich "pro" */
function getTier(_memberCount) {
    return { min: 0, max: 99999, price: PLANS.pro.monthly, label: PLANS.pro.label, color: 'success', icon: '💎' };
}

/** Tier-Tabelle: jetzt nur noch eine Zeile mit dem einen Plan */
function renderTierTable() {
    return `<table class="table-sm" style="width:100%;font-size:13px;">
        <thead><tr><th>Plan</th><th>Preis</th></tr></thead>
        <tbody><tr>
            <td>💎 ${PLANS.pro.label}</td>
            <td><strong>${H.formatEur(PLANS.pro.monthly)}/Mo</strong> <span class="text-muted">netto</span></td>
        </tr></tbody>
    </table>`;
}

/** Voice-Upload Helper (beibehalten, unverändert) */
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
