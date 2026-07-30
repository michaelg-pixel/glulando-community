/**
 * member-post-boost-countdown-patch.js v1.1
 *
 * Live-Countdown im Crown-Badge (.m-pb-crown): "Geboostet · 18h 23min".
 *
 * v1.1 (2026-07-30): Zwei Bugs behoben, die dazu fuehrten, dass die Krone
 *   mitten in der Session verschwand:
 *   1) Dieses File UND member-post-boost-cf-patch.js verwalteten dieselbe
 *      Krone mit getrennten Caches. Eine leere/verzoegerte Antwort hier hat
 *      die Krone per display:none ausgeblendet, obwohl der Boost noch lief.
 *      -> Card-Layouts (.wfc-card/.cf-card) gehoeren jetzt allein dem
 *         cf-patch; hier wird dort nichts mehr angefasst.
 *      -> Ausblenden passiert nur noch bei wirklich abgelaufener Zeit,
 *         nie mehr aufgrund einer fehlenden API-Antwort.
 *   2) MutationObserver auf document.body mit subtree:true (Projektregel:
 *      verboten, CPU-Freeze-Risiko) -> durch getakteten Scan ersetzt.
 *
 * Zustaendig: Chat-/Bubble-Layouts (Krone ausserhalb von .wfc-card/.cf-card).
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;
    if (window.__mPbCountdownBooted) return;
    window.__mPbCountdownBooted = true;

    var cache = {};                     // postId -> expiresAt (ms) | 0 = abgelaufen
    var pending = {};
    var fetchTimer = null;
    var lastFetch = 0;
    var FETCH_THROTTLE = 8000;
    var REFRESH_INTERVAL = 60000;

    // ─── CSS ───────────────────────────────────────────────
    function injectCSS() {
        if (document.getElementById('m-pb-countdown-css')) return;
        var s = document.createElement('style');
        s.id = 'm-pb-countdown-css';
        s.textContent = [
            '.m-pb-crown-time{margin-left:5px;padding-left:6px;',
            'border-left:1px solid rgba(212,175,55,.4);font-variant-numeric:tabular-nums;',
            'opacity:.95;white-space:nowrap}',
            '@media (max-width:480px){',
            '.m-pb-crown-time{margin-left:4px;padding-left:5px;font-size:10px}',
            '}',
        ].join('');
        document.head.appendChild(s);
    }

    function formatRemaining(expiresAt) {
        var diff = expiresAt - Date.now();
        if (diff <= 0) return null;
        var mins = Math.floor(diff / 60000);
        var hrs = Math.floor(mins / 60);
        if (hrs >= 1) return hrs + 'h ' + (mins % 60) + 'min';
        if (mins >= 1) return mins + 'min';
        return '<1min';
    }

    function getCard(crown) {
        return crown.closest ? crown.closest('[data-post-id]') : null;
    }

    // v1.1: Card-Layouts gehoeren dem cf-patch
    function ownedByCfPatch(card) {
        return !!(card && card.classList &&
            (card.classList.contains('wfc-card') || card.classList.contains('cf-card')));
    }

    function scheduleFetch() {
        if (fetchTimer) return;
        var wait = Math.max(300, FETCH_THROTTLE - (Date.now() - lastFetch));
        fetchTimer = setTimeout(function () { fetchTimer = null; doFetch(); }, wait);
    }

    async function doFetch() {
        var ids = Object.keys(pending).map(function (x) { return parseInt(x, 10); });
        pending = {};
        if (!ids.length) return;
        lastFetch = Date.now();
        try {
            var data = await API.get('/posts/boosted?ids=' + ids.slice(0, 50).join(','));
            var list = (data && Object.prototype.toString.call(data.boosted) === '[object Array]')
                ? data.boosted : null;
            // v1.1: unbrauchbare Antwort -> Cache unveraendert lassen
            if (!list) return;
            list.forEach(function (b) {
                var t = new Date(b.boost_until).getTime();
                if (isNaN(t)) t = new Date(String(b.boost_until).replace(' ', 'T')).getTime();
                if (!isNaN(t)) cache[b.id] = t;
            });
            updateAll();
        } catch (e) { /* silent */ }
    }

    function updateCrown(crown) {
        var card = getCard(crown);
        if (!card || ownedByCfPatch(card)) return;      // v1.1: nicht anfassen
        var postId = parseInt(card.getAttribute('data-post-id') || '0', 10);
        if (!postId) return;

        if (!(postId in cache)) {
            pending[postId] = true;
            scheduleFetch();
            return;
        }

        var remaining = formatRemaining(cache[postId]);
        if (!remaining) {
            // v1.1: nur bei echt abgelaufener Zeit ausblenden
            crown.style.display = 'none';
            card.classList.remove('m-pb-active');
            return;
        }

        crown.style.display = '';
        var timeEl = crown.querySelector('.m-pb-crown-time');
        if (!timeEl) {
            timeEl = document.createElement('span');
            timeEl.className = 'm-pb-crown-time';
            crown.appendChild(timeEl);
        }
        if (timeEl.textContent !== remaining) timeEl.textContent = remaining;
    }

    function updateAll() {
        document.querySelectorAll('.m-pb-crown').forEach(updateCrown);
    }

    function init() {
        injectCSS();
        // v1.1: getakteter Scan statt MutationObserver(document.body, subtree)
        setInterval(updateAll, 2000);
        setInterval(REFRESH_INTERVAL === 60000 ? updateAll : updateAll, REFRESH_INTERVAL);
        setTimeout(updateAll, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
