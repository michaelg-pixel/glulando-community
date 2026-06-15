/**
 * admin-home-online-real-patch.js v1.0
 * FIX: Die "Online"-Kachel (HomeWidgets) zeigte faelschlich m.active_today
 *      ("heute eingeloggt") als "gerade aktiv". Korrekt ist die Live-Zahl
 *      der letzten 15 Min aus /admin/home-insights/online (total_online).
 *
 * Additiv: ueberschreibt HomeWidgets.renderValue fuer key='online' und
 *          aktualisiert die gerenderte Kachel nach Live-Fetch. Laedt NACH
 *          admin-home-widgets.js. Keine Backend-Aenderung noetig.
 */
(function(){
    if (typeof HomeWidgets === 'undefined') return;

    var _liveOnline = null;   // gecachter Live-Wert
    var _fetching = false;

    // 1) renderValue patchen: online -> Live-Wert (Fallback: active_today bis Fetch da ist)
    var _origRenderValue = HomeWidgets.renderValue.bind(HomeWidgets);
    HomeWidgets.renderValue = function(type, data){
        if (type === 'online') {
            var m = (data && data.members) || {};
            var val = _liveOnline !== null ? _liveOnline : (m.active_now != null ? m.active_now : 0);
            return { val: val, sub: 'gerade online' };
        }
        return _origRenderValue(type, data);
    };

    // 2) Live-Wert holen und Kachel patchen
    async function fetchLiveOnline(){
        if (_fetching) return;
        _fetching = true;
        try {
            var r = await API.get('/admin/home-insights/online');
            _liveOnline = (r && typeof r.total_online === 'number') ? r.total_online : 0;
            updateOnlineBox();
        } catch(_){ /* still */ }
        _fetching = false;
    }

    function updateOnlineBox(){
        if (_liveOnline === null) return;
        var box = document.querySelector('.bw-box[data-type="online"] .bw-box-value');
        if (box) box.innerHTML = String(_liveOnline);
        var sub = document.querySelector('.bw-box[data-type="online"] .bw-box-sub');
        if (sub) sub.textContent = 'gerade online';
    }

    // 3) Wenn Online-Kachel platziert ist + auf Admin-Home -> Live-Wert laden
    var _lastPath = '';
    setInterval(function(){
        var p = location.pathname;
        var pathChanged = (p !== _lastPath);
        if (pathChanged) { _lastPath = p; if (p === '/admin/home') _liveOnline = null; }
        if (p !== '/admin/home') return;
        try {
            var placed = HomeWidgets.getPlaced();
            if (placed.indexOf('online') === -1) return;
        } catch(_){ return; }
        // Box da, aber Live-Wert noch nicht -> holen
        if (document.querySelector('.bw-box[data-type="online"]') && _liveOnline === null && !_fetching) {
            fetchLiveOnline();
        } else if (_liveOnline !== null) {
            updateOnlineBox();
        }
    }, 1000);
})();
