/**
 * member-post-boost-countdown-patch.js v1.0
 *
 * Live-Countdown im Crown-Badge (.m-pb-crown):
 *  Statt "Geboostet" → "Geboostet · 18h 23min" mit Live-Update.
 *
 * - Holt boost_until-Zeiten gebatcht via /posts/boosted?ids=...
 * - Aktualisiert alle 60 Sekunden den sichtbaren Text
 * - Versteckt automatisch das Badge wenn Boost abgelaufen ist
 * - MutationObserver erkennt neu eingefuegte Crown-Badges
 *
 * Non-invasiv: ueberschreibt nur den Text-Knoten im Badge,
 * laesst Icon und Styling der anderen Patches unangetastet.
 *
 * Laedt NACH member-post-boost*.js Files.
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;
    if (window.__mPbCountdownBooted) return;
    window.__mPbCountdownBooted = true;

    var cache = {};                     // postId -> expiresAt (ms)
    var pending = {};                   // postId -> true (queue for next fetch)
    var fetchTimer = null;
    var lastFetch = 0;
    var FETCH_THROTTLE = 8000;          // min Abstand zwischen API-Calls (ms)
    var REFRESH_INTERVAL = 60000;       // Text-Update alle 60s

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

    // ─── Zeit-Format ───────────────────────────────────────
    function formatRemaining(expiresAt) {
        var diff = expiresAt - Date.now();
        if (diff <= 0) return null;
        var mins = Math.floor(diff / 60000);
        var hrs = Math.floor(mins / 60);
        if (hrs >= 1) return hrs + 'h ' + (mins % 60) + 'min';
        if (mins >= 1) return mins + 'min';
        return '<1min';
    }

    // ─── Post-ID aus Crown-Element holen ───────────────────
    function getPostId(crown) {
        var post = crown.closest && crown.closest('[data-post-id]');
        return post ? parseInt(post.getAttribute('data-post-id') || '0', 10) : 0;
    }

    // ─── Gebatchter Fetch ──────────────────────────────────
    function scheduleFetch() {
        if (fetchTimer) return;
        var wait = Math.max(300, FETCH_THROTTLE - (Date.now() - lastFetch));
        fetchTimer = setTimeout(function () {
            fetchTimer = null;
            doFetch();
        }, wait);
    }

    async function doFetch() {
        var ids = Object.keys(pending).map(function (x) { return parseInt(x, 10); });
        pending = {};
        if (!ids.length) return;
        lastFetch = Date.now();
        try {
            var data = await API.get('/posts/boosted?ids=' + ids.slice(0, 50).join(','));
            var boosted = (data && data.boosted) || [];
            var found = {};
            boosted.forEach(function (b) {
                var t = new Date(b.boost_until).getTime();
                if (!isNaN(t)) {
                    cache[b.id] = t;
                    found[b.id] = true;
                }
            });
            // Nicht gefundene = nicht (mehr) geboostet → expired markieren
            ids.forEach(function (id) {
                if (!found[id]) cache[id] = 0;
            });
            updateAll();
        } catch (e) { /* silent */ }
    }

    // ─── Einzelnes Crown updaten ───────────────────────────
    function updateCrown(crown) {
        var postId = getPostId(crown);
        if (!postId) return;

        if (!(postId in cache)) {
            pending[postId] = true;
            scheduleFetch();
            return;
        }

        var expiresAt = cache[postId];
        var remaining = formatRemaining(expiresAt);

        if (!remaining) {
            // Boost abgelaufen → Crown ausblenden
            crown.style.display = 'none';
            var parent = crown.closest('[data-post-id]');
            if (parent) parent.classList.remove('m-pb-active');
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

    // ─── MutationObserver fuer neue Crowns ─────────────────
    var scanScheduled = false;
    function scheduleScan() {
        if (scanScheduled) return;
        scanScheduled = true;
        setTimeout(function () { scanScheduled = false; updateAll(); }, 400);
    }

    function startObserver() {
        var obs = new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var m = mutations[i];
                for (var j = 0; j < m.addedNodes.length; j++) {
                    var n = m.addedNodes[j];
                    if (n.nodeType !== 1) continue;
                    if ((n.classList && n.classList.contains('m-pb-crown')) ||
                        (n.querySelector && n.querySelector('.m-pb-crown'))) {
                        scheduleScan();
                        return;
                    }
                }
            }
        });
        obs.observe(document.body, { childList: true, subtree: true });
    }

    // ─── Init ──────────────────────────────────────────────
    function init() {
        injectCSS();
        setInterval(updateAll, REFRESH_INTERVAL);
        // Cache periodisch invalidieren, damit Backend-Aenderungen
        // (z.B. FIFO-Bump) durchschlagen
        setInterval(function () { cache = {}; updateAll(); }, 5 * 60000);
        startObserver();
        setTimeout(updateAll, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
