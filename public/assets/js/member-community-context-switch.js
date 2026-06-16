/**
 * glulando — Member Community Context Switch v1.0 (16.06.2026)
 *
 * Setzt beim Oeffnen einer Community im WhatsApp-Hub den Server-Kontext
 * (users.active_webapp_id) auf die geoeffnete Community. Dadurch zeigen
 * nachfolgende Member-Endpoints (Kurse, Feed, Spaces) Inhalte DIESER
 * Community — auch wenn die Subdomain eine andere ist (z.B. community.glulando.de).
 *
 * Backend: POST /api/v1/hub/switch-context { webapp_id } (membership-gated,
 * AuthMiddleware v2.6 + CommunityListController v2.13).
 *
 * Mechanik: Hook auf WaContent.open(item). Bei item.type==='community' wird
 * vor dem Oeffnen der Switch best-effort gefeuert. Idempotent: gleiche
 * webapp_id wird nicht erneut gesendet. Fail-safe: Fehler werden ignoriert,
 * das Oeffnen laeuft normal weiter.
 *
 * Additiv, ueberlebt SPA-Rerenders (kein Eingriff in bestehende Dateien).
 * Mobile-optimiert (keine UI).
 */
(function () {
    'use strict';
    if (window.__glMemberCtxSwitch) return;
    window.__glMemberCtxSwitch = true;

    var _lastWid = 0;
    var _pending = null;

    function widOf(item) {
        if (!item || !item.raw) return 0;
        var r = item.raw;
        var w = r.webapp_id || r.id || 0;
        return parseInt(w, 10) || 0;
    }

    async function switchTo(wid) {
        if (!wid || wid === _lastWid) return;
        if (!window.API || !API.post) return;
        if (_pending) { try { await _pending; } catch (e) {} }
        _pending = (async function () {
            try {
                var r = await API.post('/hub/switch-context', { webapp_id: wid });
                if (r) {
                    _lastWid = wid;
                    // State aktualisieren, damit andere Komponenten den Kontext kennen.
                    try { if (window.State && State.webapp) State.webapp.id = wid; } catch (e) {}
                    try { window.dispatchEvent(new CustomEvent('member-community-switch', { detail: { webapp_id: wid } })); } catch (e) {}
                }
            } catch (e) { /* fail-safe: Oeffnen laeuft normal weiter */ }
            _pending = null;
        })();
        try { await _pending; } catch (e) {}
    }

    function hookWaContent() {
        if (!window.WaContent || typeof WaContent.open !== 'function' || WaContent.__ctxHooked) {
            return false;
        }
        var orig = WaContent.open.bind(WaContent);
        WaContent.open = function (item) {
            try {
                if (item && item.type === 'community') {
                    var wid = widOf(item);
                    if (wid) {
                        // Switch best-effort, dann oeffnen. Nicht blockierend lange warten:
                        // open() wird sofort aufgerufen; nachfolgende /courses-Calls
                        // profitieren vom gesetzten active_webapp_id.
                        switchTo(wid);
                    }
                }
            } catch (e) { /* ignore */ }
            return orig(item);
        };
        WaContent.__ctxHooked = true;
        return true;
    }

    // WaContent wird spaeter geladen — pollen bis verfuegbar.
    if (!hookWaContent()) {
        var tries = 0;
        var iv = setInterval(function () {
            tries++;
            if (hookWaContent() || tries > 100) clearInterval(iv);
        }, 150);
    }
})();
