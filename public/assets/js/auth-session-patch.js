/**
 * glulando.de — Auth Session Patch v1.2
 * v1.2: KEIN sofortiges scheduleRefresh-Override (kein Timer-Cancel), robuster Retry
 * v1.1: scheduleRefresh-Timer korrigiert, Retry vor Logout
 * v1.0: handleSessionExpired-Schutz, getValidToken() Helper
 */
(function () {
    'use strict';

    // ── 1. handleSessionExpired: Retry vor Logout ─────────────────────────────
    // Wrapping mit 2 Retry-Versuchen. Erst nach allen Retries wirklich logout.
    function patchHandleSessionExpired() {
        if (typeof Auth === 'undefined' || typeof API === 'undefined') {
            setTimeout(patchHandleSessionExpired, 200);
            return;
        }
        if (Auth.__sessionPatchApplied) return;
        Auth.__sessionPatchApplied = true;

        const _orig = Auth.handleSessionExpired.bind(Auth);
        Auth.handleSessionExpired = async function () {
            // Erster stiller Retry
            await new Promise(r => setTimeout(r, 2000));
            let ok = await API.refreshToken().catch(() => false);
            if (ok) { console.log('[AuthPatch] Session gerettet (Retry 1)'); return; }
            // Zweiter Retry
            await new Promise(r => setTimeout(r, 3000));
            ok = await API.refreshToken().catch(() => false);
            if (ok) { console.log('[AuthPatch] Session gerettet (Retry 2)'); return; }
            // Wirklich abgelaufen
            console.warn('[AuthPatch] Session abgelaufen — Logout');
            _orig();
        };
    }

    // ── 2. scheduleRefresh: nur NACH Login neu planen, nie überschreiben ─────
    // Patcht nur den scheduleRefresh-INHALT (Timer-Dauer), nicht den Timer selbst.
    // Der neue Timer-Wert (3300s) gilt ab dem NÄCHSTEN scheduleRefresh()-Aufruf.
    function patchScheduleRefreshContent() {
        if (typeof Auth === 'undefined' || typeof API === 'undefined') {
            setTimeout(patchScheduleRefreshContent, 200);
            return;
        }
        if (Auth.__schedulePatchApplied) return;
        Auth.__schedulePatchApplied = true;

        Auth.scheduleRefresh = function () {
            this.clearTimer();
            // 55 Min — passt zu access_ttl=3600 (60 Min)
            State.refreshTimer = setTimeout(async () => {
                const ok = await API.refreshToken();
                if (ok) {
                    // nächsten Refresh planen
                } else {
                    // Einmal Retry nach 5s, dann handleSessionExpired
                    setTimeout(async () => {
                        const ok2 = await API.refreshToken();
                        if (!ok2) Auth.handleSessionExpired();
                    }, 5000);
                }
            }, 3300 * 1000);
        };
        // KEIN sofortiger Aufruf von Auth.scheduleRefresh() hier!
        // Der bestehende Timer von Auth.init() läuft weiter.
    }

    // ── 3. getValidToken() Helper ─────────────────────────────────────────────
    window.getValidToken = function () {
        if (typeof State !== 'undefined' && State.token) return State.token;
        return localStorage.getItem('gl_token') || '';
    };

    // ── 4. Aktivität tracken ──────────────────────────────────────────────────
    window.__lastUserActivity = Date.now();
    ['click', 'keydown', 'touchstart'].forEach(function (evt) {
        document.addEventListener(evt, function () { window.__lastUserActivity = Date.now(); }, { passive: true });
    });

    // Init nach DOM-Ready
    function init() {
        patchHandleSessionExpired();
        patchScheduleRefreshContent();
        console.log('[AuthPatch] v1.2 geladen');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        setTimeout(init, 50); // kurze Verzögerung damit Auth/API definiert sind
    }
})();
