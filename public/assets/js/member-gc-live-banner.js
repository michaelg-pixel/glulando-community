/**
 * member-gc-live-banner.js v1.1
 * v1.1: Banner auf ALLEN Member-Routes (außer Login/Public/Admin/im Raum selbst)
 * v1.0: Initial — nur Dashboard/Feed/Group-Coaching/Chat/Spaces
 */

(function() {
    var BANNER_ID = 'gc-live-banner';
    var CHECK_INTERVAL = 30000;
    var _interval = null;
    var _dismissed = {};

    // ★ v1.1: Banner überall zeigen außer auf bestimmten Pages
    function shouldCheck() {
        var p = location.pathname || '';
        // Skip: Auth-/Public-/Admin-Pages und im Raum selbst
        var skip = ['/login', '/register', '/verify-email', '/legal-', '/p/', '/admin', '/superadmin', '/coming-soon'];
        for (var i = 0; i < skip.length; i++) {
            if (p.indexOf(skip[i]) === 0) return false;
        }
        // Im Coaching-Raum selbst keinen Banner zeigen (Pfad ist /group-coaching/{id})
        if (/^\/group-coaching\/\d+/.test(p)) return false;
        return true;
    }

    async function checkLiveSessions() {
        if (!shouldCheck()) { removeBanner(); return; }
        try {
            var res = await API.get('/group-coaching');
            var rooms = (res && res.rooms) ? res.rooms : [];
            var live = rooms.filter(function(r) {
                return r.status === 'live' && !_dismissed[r.id];
            });
            if (live.length > 0) showBanner(live);
            else removeBanner();
        } catch (e) { /* silent */ }
    }

    function showBanner(liveRooms) {
        var existing = document.getElementById(BANNER_ID);
        if (existing) {
            // Banner schon da — Daten aktualisieren statt neu erstellen
            updateBannerContent(existing, liveRooms);
            return;
        }

        var banner = document.createElement('div');
        banner.id = BANNER_ID;
        banner.className = 'gc-live-banner';
        banner.style.cssText = 'background:linear-gradient(135deg,#EF4444,#DC2626);color:#fff;padding:12px 16px;border-radius:0;margin:0 0 12px 0;display:flex;align-items:center;gap:12px;box-shadow:0 4px 14px rgba(239,68,68,.25);position:relative;z-index:50;animation:gc-banner-slide-in .4s ease-out';

        updateBannerContent(banner, liveRooms);

        // Animation einmalig injizieren
        if (!document.getElementById('gc-banner-anim')) {
            var st = document.createElement('style');
            st.id = 'gc-banner-anim';
            st.textContent = '@keyframes gc-banner-slide-in{from{transform:translateY(-100%);opacity:0}to{transform:translateY(0);opacity:1}}'
                + '@keyframes gc-pulse-dot{0%,100%{opacity:.5}50%{opacity:1}}'
                + '.gc-live-banner__pulse{width:10px;height:10px;border-radius:50%;background:#fff;animation:gc-pulse-dot 1.4s infinite;flex-shrink:0}'
                + '.gc-live-banner__btn{background:#fff;color:#DC2626;border:0;padding:8px 16px;border-radius:8px;font-weight:700;font-size:13px;cursor:pointer;flex-shrink:0}'
                + '.gc-live-banner__close{background:none;border:0;color:#fff;font-size:20px;cursor:pointer;padding:4px 8px;opacity:.7;flex-shrink:0}'
                + '.gc-live-banner__close:hover{opacity:1}'
                + '@media(max-width:480px){.gc-live-banner{padding:10px 12px !important;gap:8px !important}.gc-live-banner__text strong{font-size:13px}.gc-live-banner__meta{font-size:11px !important}.gc-live-banner__btn{padding:7px 12px;font-size:12px}}';
            document.head.appendChild(st);
        }

        var target = document.getElementById('app-content') || document.querySelector('.page-content') || document.body;
        if (target) target.insertBefore(banner, target.firstChild);
    }

    function updateBannerContent(banner, liveRooms) {
        var room = liveRooms[0];
        var count = liveRooms.length;
        var title = count > 1
            ? count + ' Coaching-Sessions sind LIVE!'
            : '\u201e' + escH(room.title || 'Coaching-Session') + '\u201c ist LIVE!';
        var parts = room.max_participants > 0
            ? ' \u00b7 ' + (room.participant_count || 0) + '/' + room.max_participants + ' Teilnehmer'
            : '';

        banner.innerHTML = '<div class="gc-live-banner__pulse"></div>'
            + '<div class="gc-live-banner__text" style="flex:1;min-width:0">'
            + '<strong style="display:block">' + title + '</strong>'
            + '<span class="gc-live-banner__meta" style="font-size:12px;opacity:.9">KI-Coach antwortet live' + parts + '</span>'
            + '</div>'
            + '<button class="gc-live-banner__btn" onclick="Router.navigate(\'/group-coaching/' + room.id + '\')">Beitreten</button>'
            + '<button class="gc-live-banner__close" onclick="dismissGcBanner(' + room.id + ')" aria-label="Schlie\u00dfen">\u00d7</button>';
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
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function init() {
        if (_interval) clearInterval(_interval);
        setTimeout(checkLiveSessions, 1500);
        _interval = setInterval(checkLiveSessions, CHECK_INTERVAL);
    }

    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(function() { setTimeout(checkLiveSessions, 500); });
    }
    window.addEventListener('popstate', function() { setTimeout(checkLiveSessions, 500); });

    if (document.readyState === 'complete') init();
    else window.addEventListener('load', init);
})();
