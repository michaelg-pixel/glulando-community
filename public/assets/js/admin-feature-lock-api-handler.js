/**
 * glulando — Feature Lock API Handler v1.0
 *
 * Fangt alle 403-Responses mit { feature_locked: true } ab
 * und oeffnet automatisch das Upgrade-Modal von admin-feature-gate.js.
 *
 * Wirkt als letzter Schutz: falls der User per manipulierter URL oder
 * Browser-DevTools eine geschuetzte API-Route aufruft, bekommt er
 * eine aufgeraeumte Upgrade-UI statt eines hart abgelehnten Toasts.
 *
 * Patcht:
 *  - window.fetch — API-Aufrufe ueber Standard-fetch
 *  - API.request  — falls vorhanden, fuer app-interne Calls
 *
 * Nur fuer normale Admins aktiv (SuperAdmin bypasst im Backend).
 */

(function() {
    'use strict';

    const MODAL_COOLDOWN_MS = 1500; // Verhindert mehrfache Modals bei Schleife
    let lastModalAt = 0;

    function handleLockedResponse(data) {
        if (!data || !data.errors || !data.errors.feature_locked) return false;
        const key = data.errors.feature_key;
        if (!key) return false;

        // Anti-Spam: nicht innerhalb MODAL_COOLDOWN_MS zweimal oeffnen
        const now = Date.now();
        if (now - lastModalAt < MODAL_COOLDOWN_MS) return true;
        lastModalAt = now;

        // AdminFeatures-Modul vorhanden? → Modal, sonst Toast-Fallback
        if (window.AdminFeatures && typeof window.AdminFeatures.showUpgrade === 'function') {
            setTimeout(() => window.AdminFeatures.showUpgrade(key), 100);
        } else if (typeof toast !== 'undefined') {
            toast(`${data.errors.label || key}: noch nicht freigeschaltet`, 'warning');
        } else {
            console.warn('[FeatLockHandler] Feature gesperrt:', key, data.errors);
        }
        return true;
    }

    // ── fetch-Wrapper ──────────────────────────────────────
    const origFetch = window.fetch;
    window.fetch = async function(input, init) {
        const response = await origFetch.apply(this, arguments);
        if (response.status !== 403) return response;

        // 403 — Body klonen und checken
        try {
            const cloned = response.clone();
            const text = await cloned.text();
            if (text && text.includes('feature_locked')) {
                const data = JSON.parse(text);
                handleLockedResponse(data);
            }
        } catch (e) { /* ignore parse errors */ }

        return response;
    };

    // ── API.request wrapper (falls vorhanden) ──────────────
    function patchApi() {
        if (typeof API === 'undefined' || !API.request || API._featLockPatched) {
            setTimeout(patchApi, 500);
            return;
        }
        API._featLockPatched = true;

        // API.request wirft bei 403 typischerweise einen Error mit response-Data
        // Wir koennen den Error abfangen via globalem window.onunhandledrejection
        // oder einem Patch auf API.request selbst
        const orig = API.request.bind(API);
        API.request = async function(...args) {
            try {
                return await orig(...args);
            } catch (err) {
                // err hat oft .response oder .data - wir pruefen beides
                const data = (err && err.response) || (err && err.data) || null;
                if (data && data.errors && data.errors.feature_locked) {
                    handleLockedResponse(data);
                }
                throw err;
            }
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(patchApi, 500));
    } else {
        setTimeout(patchApi, 500);
    }
})();
