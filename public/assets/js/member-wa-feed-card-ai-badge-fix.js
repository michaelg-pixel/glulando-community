/**
 * member-wa-feed-card-ai-badge-fix.js v1.0
 * FIX (EU AI Act Art. 50): KI-Badge fehlte bei Coach-/Admin-Posts (is_ai_generated=1)
 * im WA-Community-Feed (wfc-cards).
 * Ursache: renderCard in member-wa-feed-cards-patch.js prueft nur _aiPostIds vom
 *   Endpoint /community/ai-labels. Dieser bekommt KEINE webapp_id uebergeben und
 *   loest bei Multi-Community-Tenants ueber den Fallback die FALSCHE Webapp auf
 *   -> AI-Posts der aktiven Community fehlen in der Liste -> kein Badge.
 * Loesung: /feed-Responses abfangen, is_ai_generated direkt nutzen (PostController
 *   liefert es seit v4.8) und Badge VOR dem Coach-Badge in .wfc-name einsetzen.
 * Greift NICHT in die grosse Card-Datei ein (Patch-Architektur).
 * Dedupe: prueft .ai-badge -> member-ai-label.js setzt dann kein zweites Badge.
 */
(function () {
    'use strict';

    var _aiIds = new Set();
    var TIP = 'Dieser Inhalt wurde durch k\u00fcnstliche Intelligenz erstellt';

    function applyBadges() {
        document.querySelectorAll('.wfc-card[data-post-id]').forEach(function (card) {
            var pid = parseInt(card.dataset.postId, 10);
            if (!pid || !_aiIds.has(pid)) return;
            if (card.dataset.aiGenerated !== '1') card.setAttribute('data-ai-generated', '1');
            var name = card.querySelector('.wfc-name');
            if (!name || name.querySelector('.ai-badge')) return;
            var b = document.createElement('span');
            b.className = 'wfc-ai-inline ai-badge';
            b.title = TIP;
            b.textContent = '\uD83E\uDD16 KI';
            var coach = name.querySelector('.wfc-badge');
            if (coach) name.insertBefore(b, coach);
            else name.appendChild(b);
        });
    }

    function collect(resp) {
        var posts = (resp && resp.posts) || [];
        var added = false;
        posts.forEach(function (p) {
            if (parseInt(p.is_ai_generated, 10) === 1) {
                var id = parseInt(p.id, 10);
                if (id && !_aiIds.has(id)) { _aiIds.add(id); added = true; }
            }
        });
        if (added) requestAnimationFrame(applyBadges);
    }

    function hookApi() {
        if (typeof window.API === 'undefined' || typeof window.API.get !== 'function') return false;
        if (window.API.__aiBadgeFixHooked) return true;
        var _get = window.API.get.bind(window.API);
        window.API.get = function (url) {
            var pr = _get.apply(null, arguments);
            if (typeof url === 'string' && url.indexOf('/feed') === 0 && pr && typeof pr.then === 'function') {
                pr.then(collect).catch(function () {});
            }
            return pr;
        };
        window.API.__aiBadgeFixHooked = true;
        return true;
    }

    // Hook so frueh wie moeglich (vor erstem Feed-Load der Community)
    if (!hookApi()) {
        var t = 0, iv = setInterval(function () {
            t++;
            if (hookApi() || t > 120) clearInterval(iv);
        }, 250);
    }

    // Backup: bereits gerenderte Cards regelmaessig nachlabeln
    setInterval(applyBadges, 1500);
})();
