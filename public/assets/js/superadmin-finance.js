/**
 * glulando — SuperAdmin Finance v4.0 (Lite)
 *
 * v4.0 05.05.2026: COMPLETE REWRITE für Lite
 *   - PageSACredits ENTFERNT (Credit-System tot, Lite = Flat-Abo)
 *   - PageSAContracts ENTFERNT (Compliance/Contracts raus laut Plan)
 *   - PageSARevenue Fallback minimal — wird durch
 *     superadmin-finance-tabs.js mit kompletter Tab-Navigation ersetzt
 *   - Sidebar (sidebar-lite-patch.js v2.6) zeigt nur noch /superadmin/finance
 */

// Globaler EUR-Formatter (von Tabs-Datei genutzt)
const fmtEur = (n) => {
    const v = Number(n) || 0;
    try { return v.toLocaleString('de-DE', { style: 'currency', currency: 'EUR', maximumFractionDigits: 2 }); }
    catch (e) { return '€ ' + v.toFixed(2); }
};

// Fallback: Wenn finance-tabs.js noch lädt
async function PageSARevenue(_, el) {
    if (typeof Layout !== 'undefined') Layout.setTitle('Plans & Billing');
    el.innerHTML = '<h1 class="page-title">💵 Plans & Billing</h1><div class="skeleton" style="height:400px"></div>';
}

if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/superadmin/revenue', PageSARevenue, { auth: true, superadmin: true });
    Router.add('/superadmin/finance', PageSARevenue, { auth: true, superadmin: true });
}
