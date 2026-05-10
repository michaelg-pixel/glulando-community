/**
 * gamification-post-refresh-patch.js v1.0
 * Sofortiger Punkte-Counter-Update nach Post/Kommentar.
 * Patcht API.post() — feuert 'glPointsRefresh' Event wenn /posts oder /comments getroffen.
 * member-wa-mobile-rewards-chip.js hört auf dieses Event und aktualisiert den Chip sofort.
 */
(function () {
    'use strict';

    var MAX_WAIT = 8000;
    var booted = false;

    function patchApi() {
        if (booted || typeof API === 'undefined' || typeof API.post !== 'function') return;
        booted = true;

        var _orig = API.post.bind(API);
        API.post = function (url, data, opts) {
            return _orig(url, data, opts).then(function (res) {
                if (typeof url === 'string' &&
                    (url.indexOf('/posts') !== -1 || url.indexOf('/comments') !== -1) &&
                    url.indexOf('/redeem') === -1 &&
                    url.indexOf('/admin') === -1) {
                    document.dispatchEvent(new CustomEvent('glPointsRefresh'));
                }
                return res;
            });
        };
    }

    // Chip: auf glPointsRefresh hören und updateBalance aufrufen
    function patchChip() {
        document.addEventListener('glPointsRefresh', function () {
            // member-wa-mobile-rewards-chip hält updateBalance in einem Closure.
            // Wir nutzen den /gamification/balance Endpoint direkt als Fallback.
            if (typeof API === 'undefined') return;
            API.get('/gamification/balance').then(function (data) {
                var points = data && typeof data.points === 'number' ? data.points : null;
                if (points === null) return;
                var balEl = document.getElementById('m-rew-bal');
                if (balEl && balEl.textContent !== String(points)) {
                    balEl.textContent = points;
                    // Kurzes Pulse-Feedback
                    var chip = document.getElementById('m-rew-chip');
                    if (chip) {
                        chip.classList.add('m-rew-pulse');
                        setTimeout(function () { chip.classList.remove('m-rew-pulse'); }, 600);
                    }
                }
            }).catch(function () {});
        });
    }

    // Kampagnen-Banner auf /rewards Seite: zeigt "2x Punkte bis [Datum]"
    function injectCampaignBanner() {
        if (typeof Router === 'undefined') return;
        var _lastPath = '';
        setInterval(function () {
            var p = location.pathname;
            if (p !== '/rewards' || p === _lastPath) return;
            _lastPath = p;
            setTimeout(function () {
                var el = document.querySelector('[id^="wa-"] .page-title, h1.page-title');
                if (!el || document.getElementById('gami-campaign-banner')) return;
                API.get('/gamification/profile').then(function (data) {
                    var c = data && data.active_campaign;
                    if (!c || c.multiplier <= 1.0) return;
                    var exp = c.expires_at ? new Date(c.expires_at) : null;
                    var expStr = exp ? exp.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }) : '';
                    var banner = document.createElement('div');
                    banner.id = 'gami-campaign-banner';
                    banner.style.cssText = 'margin:0 12px 16px;padding:10px 14px;border-radius:12px;' +
                        'background:linear-gradient(135deg,#f59e0b,#ef4444);color:#fff;font-size:14px;' +
                        'font-weight:700;text-align:center;display:flex;align-items:center;justify-content:center;gap:8px;';
                    banner.innerHTML = '\u{1F525} ' + c.multiplier + 'x Punkte Kampagne aktiv' +
                        (expStr ? ' \u2014 bis ' + expStr : '') + '!';
                    el.parentNode.insertBefore(banner, el.nextSibling);
                }).catch(function () {});
            }, 300);
        }, 500);
    }

    // Boot
    var _int = setInterval(function () {
        if (typeof API !== 'undefined') {
            clearInterval(_int);
            patchApi();
            patchChip();
            injectCampaignBanner();
        }
    }, 300);

    // Timeout-Schutz
    setTimeout(function () { clearInterval(_int); }, MAX_WAIT);
})();
