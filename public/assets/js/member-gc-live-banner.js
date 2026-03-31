/**
 * member-gc-live-banner.js
 * 
 * Zeigt ein prominentes LIVE-Banner im Member-Dashboard wenn
 * eine Gruppen-Coaching-Session aktiv ist.
 * 
 * Prüft beim Seitenwechsel + alle 30 Sekunden.
 */

(function() {
    var BANNER_ID = 'gc-live-banner';
    var CHECK_INTERVAL = 30000;
    var _interval = null;
    var _dismissed = {};

    // Nur auf relevanten Member-Seiten prüfen
    function shouldCheck() {
        var p = location.pathname;
        return p === '/dashboard' || p === '/feed' || p === '/group-coaching'
            || p === '/chat' || p === '/spaces';
    }

    async function checkLiveSessions() {
        if (!shouldCheck()) { removeBanner(); return; }
        try {
            var res = await API.get('/group-coaching');
            var rooms = (res && res.rooms) ? res.rooms : [];
            var live = rooms.filter(function(r) {
                return r.status === 'live' && !_dismissed[r.id];
            });
            if (live.length > 0) {
                showBanner(live);
            } else {
                removeBanner();
            }
        } catch (e) { /* silent */ }
    }

    function showBanner(liveRooms) {
        var existing = document.getElementById(BANNER_ID);
        if (existing) return; // Schon sichtbar

        var room = liveRooms[0]; // Erste Live-Session
        var count = liveRooms.length;

        var banner = document.createElement('div');
        banner.id = BANNER_ID;
        banner.className = 'gc-live-banner';

        var title = count > 1
            ? count + ' Coaching-Sessions sind LIVE!'
            : '\u201e' + (room.title || 'Coaching-Session') + '\u201c ist LIVE!';

        var parts = room.max_participants > 0
            ? ' &middot; ' + (room.participant_count || 0) + '/' + room.max_participants + ' Teilnehmer'
            : '';

        banner.innerHTML = '<div class="gc-live-banner__content">'
            + '<div class="gc-live-banner__pulse"></div>'
            + '<div class="gc-live-banner__text">'
            + '<strong>' + escH(title) + '</strong>'
            + '<span class="gc-live-banner__meta">KI-Coach antwortet live' + parts + '</span>'
            + '</div>'
            + '<button class="gc-live-banner__btn" onclick="Router.navigate(\'/group-coaching/' + room.id + '\')">Beitreten</button>'
            + '<button class="gc-live-banner__close" onclick="dismissGcBanner(' + room.id + ')">&times;</button>'
            + '</div>';

        // Am Anfang des app-content einf\u00fcgen
        var target = document.getElementById('app-content') || document.querySelector('.page-content');
        if (target) {
            target.insertBefore(banner, target.firstChild);
        }
    }

    function removeBanner() {
        var el = document.getElementById(BANNER_ID);
        if (el) el.remove();
    }

    window.dismissGcBanner = function(roomId) {
        _dismissed[roomId] = true;
        removeBanner();
    };

    function escH(s) {
        if (!s) return '';
        return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // Start: Beim Laden + Interval
    function init() {
        if (_interval) clearInterval(_interval);
        setTimeout(checkLiveSessions, 1500);
        _interval = setInterval(checkLiveSessions, CHECK_INTERVAL);
    }

    // Bei Route-Wechsel neu pr\u00fcfen
    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(function() { setTimeout(checkLiveSessions, 500); });
    }
    window.addEventListener('popstate', function() { setTimeout(checkLiveSessions, 500); });

    if (document.readyState === 'complete') init();
    else window.addEventListener('load', init);
})();
