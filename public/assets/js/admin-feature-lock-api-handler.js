/**
 * glulando — Feature Lock API Handler v1.1
 * v1.1: Popup-Flut entfernt. Vorher: jeder 403-Response auf Locked-Pages
 *       triggerte ein Upgrade-Modal (Credits-Widget, Funnel-Validate etc.
 *       generieren alle 403 → mehrere Popups uebereinander).
 *
 *       Jetzt: Backend-403 wird still geloggt. Die UI-Kommunikation
 *       uebernimmt die Locked-Page aus Phase 4 (Router-Interceptor).
 *
 * Zweck weiter: API-Calls die 403 feature_locked zurueckgeben werden
 * still geschluckt, damit nicht jeder andere Code-Pfad (toast, error-Handler)
 * mit nervigen "Feature gesperrt"-Meldungen spamt.
 *
 * Das Upgrade-Modal oeffnet sich NUR noch ueber:
 *  - Sidebar-Click auf gesperrtes Feature (admin-feature-gate-sidebar.js)
 *  - Direkte URL-Navigation zu gated Route (Router-Interceptor)
 *  - Manueller AdminFeatures.showUpgrade(key)-Aufruf
 */

(function() {
    'use strict';

    function isLockedResponse(data) {
        return !!(data && data.errors && data.errors.feature_locked);
    }

    // ── fetch-Wrapper: 403-Body still pruefen ──────────────
    const origFetch = window.fetch;
    window.fetch = async function(input, init) {
        const response = await origFetch.apply(this, arguments);
        if (response.status !== 403) return response;

        // 403 — Body klonen, loggen, aber kein Modal
        try {
            const cloned = response.clone();
            const text = await cloned.text();
            if (text && text.includes('feature_locked')) {
                const data = JSON.parse(text);
                if (isLockedResponse(data)) {
                    // Still loggen, nicht poppen - die Locked-Page kommuniziert bereits
                    if (!window._featLockLogged) window._featLockLogged = new Set();
                    const key = data.errors.feature_key;
                    if (key && !window._featLockLogged.has(key)) {
                        window._featLockLogged.add(key);
                        console.info('[feat-lock] API 403 (silent):', key);
                    }
                }
            }
        } catch (e) { /* ignore */ }

        return response;
    };
})();
