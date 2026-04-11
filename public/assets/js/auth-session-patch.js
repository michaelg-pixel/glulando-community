/**
 * glulando.de — Auth Session Patch v1.1
 * v1.1: scheduleRefresh-Timer auf 3300s angepasst (passend zu access_ttl=3600)
 * v1.0: Session-Schutz — kein sofortiger Logout bei Refresh-Fehler
 *       window.getValidToken() Helper für Wizard-Fetches
 */
(function () {
    'use strict';

    // ── 1. scheduleRefresh-Timer korrigieren ──────────────────────────────────
    // app.js hat scheduleRefresh auf 840s (passte zu altem access_ttl=900).
    // Neues access_ttl = 3600s → Refresh bei ~3300s (55 Min).
    function patchScheduleRefresh() {
        if (typeof Auth === 'undefined' || typeof API === 'undefined') {
            setTimeout(patchScheduleRefresh, 100);
            return;
        }
        const REFRESH_IN_MS = 3300 * 1000; // 55 Minuten
        Auth.scheduleRefresh = function () {
            this.clearTimer();
            State.refreshTimer = setTimeout(async () => {
                const ok = await API.refreshToken();
                if (!ok) {
                    // Sanfter Retry statt sofortiger Logout
                    setTimeout(async () => {
                        const ok2 = await API.refreshToken();
                        if (!ok2) Auth.handleSessionExpired();
                    }, 5000);
                }
            }, REFRESH_IN_MS);
        };
        // Sofort neu planen mit korrektem Timer (falls bereits gestartet)
        if (State.token) Auth.scheduleRefresh();
    }

    // ── 2. handleSessionExpired mit Retry-Schutz wrappen ─────────────────────
    let _sessionExpiredRetries = 0;
    const MAX_RETRIES = 2;
    const RETRY_DELAY_MS = 4000;

    function patchHandleSessionExpired() {
        if (typeof Auth === 'undefined') {
            setTimeout(patchHandleSessionExpired, 100);
            return;
        }
        const _orig = Auth.handleSessionExpired.bind(Auth);
        Auth.handleSessionExpired = async function () {
            if (_sessionExpiredRetries < MAX_RETRIES) {
                _sessionExpiredRetries++;
                console.warn('[AuthPatch] Session-Fehler, Retry ' + _sessionExpiredRetries + '/' + MAX_RETRIES);
                await new Promise(r => setTimeout(r, RETRY_DELAY_MS));
                const ok = await API.refreshToken().catch(() => false);
                if (ok) { _sessionExpiredRetries = 0; return; }
            }
            _sessionExpiredRetries = 0;
            _orig();
        };
    }

    // ── 3. getValidToken() Helper ─────────────────────────────────────────────
    window.getValidToken = function () {
        if (typeof State !== 'undefined' && State.token) return State.token;
        return localStorage.getItem('gl_token') || '';
    };

    // ── 4. Nutzer-Aktivität tracken ───────────────────────────────────────────
    window.__lastUserActivity = Date.now();
    ['click', 'keydown', 'touchstart'].forEach(function (evt) {
        document.addEventListener(evt, function () { window.__lastUserActivity = Date.now(); }, { passive: true });
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            patchScheduleRefresh();
            patchHandleSessionExpired();
        });
    } else {
        patchScheduleRefresh();
        patchHandleSessionExpired();
    }

    console.log('[AuthPatch] v1.1 — Token-TTL 60 Min, Retry-Schutz aktiv');
})();
