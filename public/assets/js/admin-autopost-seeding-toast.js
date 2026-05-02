/**
 * glulando.de — admin-autopost-seeding-toast v1.1 (LITE)
 * v1.1 02.05.2026: BUGFIX Auth. Nutzt globalen API.get-Helper statt fetch
 *       mit gerateten localStorage-Keys. Andere admin-Pages folgen demselben
 *       Pattern (siehe admin-affiliate-products.js).
 * v1.0: Polling-Banner waehrend Background-Seeding der 10 KI-Experten beim
 *       Admin-Onboarding. Wird nur auf /admin/community-autopost angezeigt.
 *       Pollt /admin/onboarding/seeding-status alle 5 Sek (max 5 Min).
 *       Mobile-optimiert: full-width Banner, max 480px desktop.
 */
(function () {
    'use strict';

    var PAGE_MATCH = /\/admin\/community[-/]autopost/i;
    var POLL_INTERVAL = 5000;
    var MAX_POLLS = 60; // ~5 Min

    var pollTimer = null;
    var pollCount = 0;
    var lastCount = -1;
    var banner = null;

    function onPage() {
        var path = (location.pathname || '') + (location.hash || '');
        return PAGE_MATCH.test(path);
    }

    function injectStyleOnce() {
        if (document.getElementById('lite-seeding-style')) return;
        var s = document.createElement('style');
        s.id = 'lite-seeding-style';
        s.textContent =
            '@keyframes lite-pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.4;transform:scale(.7)}}' +
            '#lite-seeding-toast{position:fixed;top:12px;left:12px;right:12px;max-width:480px;margin:0 auto;' +
            'background:linear-gradient(135deg,#1E40AF,#2563EB);color:#fff;padding:12px 16px;border-radius:10px;' +
            "font:14px/1.4 -apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;" +
            'box-shadow:0 8px 24px rgba(30,64,175,.25);z-index:99999;display:flex;align-items:center;gap:10px}' +
            '#lite-seeding-toast .dot{display:inline-block;width:10px;height:10px;border-radius:50%;background:#fff;flex:0 0 auto;animation:lite-pulse 1.2s ease-in-out infinite}' +
            '#lite-seeding-toast .txt{flex:1;min-width:0}' +
            '#lite-seeding-toast.done{background:linear-gradient(135deg,#059669,#10B981)}' +
            '#lite-seeding-toast.done .dot{animation:none}';
        document.head.appendChild(s);
    }

    function ensureBanner() {
        if (banner && document.body.contains(banner)) return banner;
        injectStyleOnce();
        banner = document.createElement('div');
        banner.id = 'lite-seeding-toast';
        banner.setAttribute('role', 'status');
        banner.setAttribute('aria-live', 'polite');
        banner.innerHTML = '<span class="dot"></span><span class="txt">KI-Experten werden generiert...</span>';
        document.body.appendChild(banner);
        return banner;
    }

    function removeBanner() {
        if (banner && banner.parentNode) banner.parentNode.removeChild(banner);
        banner = null;
    }

    function showProgress(count, max) {
        var b = ensureBanner();
        var t = b.querySelector('.txt');
        if (t) t.textContent = 'KI-Experten werden generiert... (' + count + '/' + max + ')';
    }

    function showDone(count) {
        var b = ensureBanner();
        b.classList.add('done');
        var t = b.querySelector('.txt');
        if (t) t.textContent = count + ' KI-Experten sind bereit. Lade neu...';
    }

    function reloadSoon() {
        setTimeout(function () {
            try { window.location.reload(); } catch (e) {}
        }, 1500);
    }

    /**
     * v1.1: API-Helper nutzen wenn verfuegbar (Auth-Header + Token-Refresh
     * werden zentral gehandhabt). Fallback: stiller Abbruch.
     */
    function pollOnce() {
        if (typeof window.API === 'undefined' || typeof window.API.get !== 'function') {
            stopPoll();
            return;
        }
        window.API.get('/admin/onboarding/seeding-status').then(function (res) {
            if (!res) { stopPoll(); return; }
            var data = (res && typeof res === 'object' && res.data) ? res.data : res;
            if (!data || typeof data.count === 'undefined') { stopPoll(); return; }

            var count = data.count | 0;
            var max = data.max | 0;
            var seeding = !!data.seeding;
            var blocked = !!data.blocked;

            if (count > lastCount && lastCount >= 0) {
                try {
                    document.dispatchEvent(new CustomEvent('lite-experts-updated', { detail: { count: count } }));
                } catch (e) {}
            }
            lastCount = count;

            if (seeding) {
                showProgress(count, max);
                return;
            }

            // seeding done (voll, geblockt, oder Timeout)
            if (count >= max || blocked) {
                showDone(count);
                stopPoll();
                reloadSoon();
            } else {
                // Timeout ohne Erfolg — Banner still entfernen
                stopPoll();
                removeBanner();
            }
        }).catch(function (e) {
            // 401/403/Netzwerk: still stoppen, kein User-Spam
            console.warn('[lite-seeding] poll failed', e);
            stopPoll();
            removeBanner();
        });
    }

    function startPoll() {
        if (pollTimer) return;
        if (typeof window.API === 'undefined') return; // API noch nicht geladen
        pollCount = 0;
        pollOnce();
        pollTimer = setInterval(function () {
            pollCount++;
            if (pollCount >= MAX_POLLS) {
                stopPoll();
                removeBanner();
                return;
            }
            pollOnce();
        }, POLL_INTERVAL);
    }

    function stopPoll() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    function check() {
        if (!onPage()) { stopPoll(); removeBanner(); return; }
        // API koennte spaet bereitstehen — kurzes Retry
        if (typeof window.API === 'undefined') {
            setTimeout(check, 800);
            return;
        }
        startPoll();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', check);
    } else {
        check();
    }
    document.addEventListener('glulando:route-change', check);
    window.addEventListener('hashchange', check);
    window.addEventListener('popstate', check);
})();
