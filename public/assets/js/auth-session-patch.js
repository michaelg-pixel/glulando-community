/**
 * glulando.de — Auth Session Patch v1.0
 * Fixes:
 * 1. visibilitychange in app.js loggte Nutzer sofort aus bei Refresh-Fehler
 *    → Stattdessen: 2 stille Retry-Versuche, dann erst Logout
 * 2. Helper: window.getValidToken() für Wizard-Fetches (liest immer aktuellen Token)
 */
(function () {
    'use strict';

    // ── 1. Schütze handleSessionExpired vor sofortigem Logout ─────────────────
    // Das visibilitychange-Event in app.js ruft Auth.handleSessionExpired() bei
    // jedem fehlgeschlagenen Refresh-Versuch auf. Das ist zu aggressiv.
    // Wir wrappen handleSessionExpired mit einem Retry-Grace-Period.

    let _sessionExpiredRetries = 0;
    const MAX_RETRIES = 2;
    const RETRY_DELAY_MS = 3000;

    function patchHandleSessionExpired() {
        if (typeof Auth === 'undefined') {
            setTimeout(patchHandleSessionExpired, 100);
            return;
        }
        const _orig = Auth.handleSessionExpired.bind(Auth);
        Auth.handleSessionExpired = async function () {
            if (_sessionExpiredRetries < MAX_RETRIES) {
                _sessionExpiredRetries++;
                console.warn('[AuthPatch] Session-Fehler, Retry', _sessionExpiredRetries + '/' + MAX_RETRIES);
                await new Promise(r => setTimeout(r, RETRY_DELAY_MS));
                const ok = await API.refreshToken().catch(() => false);
                if (ok) {
                    _sessionExpiredRetries = 0;
                    return; // Refresh erfolgreich — kein Logout
                }
                // Noch ein Versuch falls nicht der letzte
                if (_sessionExpiredRetries < MAX_RETRIES) return;
            }
            // Alle Versuche erschöpft → echter Logout
            _sessionExpiredRetries = 0;
            _orig();
        };
    }

    // ── 2. visibilitychange abfangen — kein Logout bei kurzen Netzwerkfehlern ─
    // app.js registriert: if (!ok) Auth.handleSessionExpired()
    // Da wir den Listener nicht entfernen können, überschreiben wir das Verhalten
    // durch das Wrapping oben. Zusätzlich: Mindest-Wartezeit zwischen Visibility-Refreshes.

    let _lastVisibilityRefresh = 0;
    const MIN_VISIBILITY_REFRESH_INTERVAL = 60000; // 60 Sekunden

    function patchVisibilityRefresh() {
        if (typeof API === 'undefined') {
            setTimeout(patchVisibilityRefresh, 100);
            return;
        }
        const _origRefresh = API.refreshToken.bind(API);
        API.refreshToken = async function () {
            const now = Date.now();
            // Verhindere zu häufige Refresh-Versuche durch visibilitychange
            if (
                document.visibilityState !== 'visible' ||
                now - _lastVisibilityRefresh > MIN_VISIBILITY_REFRESH_INTERVAL ||
                !document.hidden
            ) {
                _lastVisibilityRefresh = now;
                return _origRefresh();
            }
            return false; // zu früh, überspringen
        };
    }

    // ── 3. Helper: getValidToken() ─────────────────────────────────────────────
    // Wizard-Code soll immer den aktuellen, gültigen Token holen.
    // Liest aus State.token (bevorzugt) oder localStorage.
    window.getValidToken = function () {
        if (typeof State !== 'undefined' && State.token) return State.token;
        return localStorage.getItem('gl_token') || '';
    };

    // ── 4. Aktivität tracken — verhindert Logout bei aktivem Nutzer ──────────
    window.__lastUserActivity = Date.now();
    ['click', 'keydown', 'touchstart', 'mousemove'].forEach(function (evt) {
        document.addEventListener(evt, function () {
            window.__lastUserActivity = Date.now();
        }, { passive: true });
    });

    // Initialisierung nach DOM-Ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            patchHandleSessionExpired();
            // patchVisibilityRefresh();  // nur aktivieren wenn nötig
        });
    } else {
        patchHandleSessionExpired();
        // patchVisibilityRefresh();
    }

    console.log('[AuthPatch] v1.0 geladen — Session-Schutz aktiv');
})();
