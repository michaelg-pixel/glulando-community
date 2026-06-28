/**
 * member-wa-discover-paid-patch.js v1.2 (28.06.2026)
 *
 * v1.2: Kaufen-Button Kontrast-Fix. Vorher nur background:#f59e0b ohne
 *       Textfarbe -> auf hellem Orange war der Preis schlecht lesbar.
 *       Jetzt: kraeftiges Orange (#ea580c) + weisser, fetter Text +
 *       Padding/Radius/Shadow fuer klare Lesbarkeit (mobil optimiert).
 * v1.1: buy_url traegt jetzt ?u={userId} (aus localStorage gl_user) mit,
 *       bevor sie geoeffnet/gesetzt wird. Die /join-Sales-Seite reicht die
 *       ID als DS24-custom=cjoin_{uid} weiter -> der IPN ordnet den Kauf dem
 *       BESTEHENDEN, eingeloggten Account zu (kein Doppel-Account, keine
 *       neuen Zugangsdaten). Backend buy_url (HubController::discover) liefert
 *       die ID noch nicht mit, daher haengen wir sie hier an.
 *
 * Macht die "Entdecken"-Community-Liste im WA-Dashboard
 * (member-dashboard-wa.js -> renderCommunities) paid-aware:
 *   - Kostenpflichtige Communities bekommen statt "Beitreten" einen
 *     "Kaufen \u00b7 \u20acX"-Button, der die /join Sales-Seite oeffnet.
 *   - Ein Capture-Phase-Click-Handler verhindert den Gratis-Join
 *     (POST /hub/join) BEVOR der Original-Handler feuert.
 *
 * Hintergrund: HubController::join() (Backend v2.0) blockt paid-Joins
 * ohnehin serverseitig mit 402 + buy_url. Dieser Patch ist die saubere
 * UI-Schicht, damit der User statt einer Fehlermeldung direkt zur Kasse
 * gefuehrt wird. Datenquelle: GET /hub/discover (liefert is_paid +
 * price_eur + buy_url pro Community).
 *
 * Selbst-enthaltener Patch (kein Eingriff in die grosse Dashboard-Datei).
 */
(function(){
'use strict';

var _paid = {};                 // wid -> {buy_url, price_eur}
var _loaded = false, _loading = false, _fail = 0, _backoff = 0;

function fmtPrice(p){
    if (p == null) return '';
    try { return parseFloat(p).toFixed(2).replace('.', ',') + ' \u20AC'; }
    catch (e) { return ''; }
}

/* v1.1: aktuelle User-ID aus dem im localStorage gespeicherten gl_user */
function currentUid(){
    try {
        var u = JSON.parse(localStorage.getItem('gl_user') || '{}');
        return parseInt(u && (u.id || u.sub), 10) || 0;
    } catch (e) { return 0; }
}

/* v1.1: ?u={uid} an die buy_url anhaengen (Identitaet bis zum DS24-Checkout) */
function withUid(url){
    if (!url) return url;
    var id = currentUid();
    if (!id) return url;
    if (/[?&]u=/.test(url)) return url;
    return url + (url.indexOf('?') >= 0 ? '&' : '?') + 'u=' + id;
}

/* v1.2: kontraststarkes Styling fuer den Kaufen-Button */
function styleBuyBtn(btn){
    btn.style.background = '#ea580c';
    btn.style.color = '#ffffff';
    btn.style.fontWeight = '700';
    btn.style.border = 'none';
    btn.style.padding = '7px 14px';
    btn.style.borderRadius = '10px';
    btn.style.whiteSpace = 'nowrap';
    btn.style.boxShadow = '0 1px 3px rgba(234,88,12,.35)';
    btn.style.textShadow = '0 1px 1px rgba(0,0,0,.25)';
}

function load(cb){
    if (_loaded) { cb && cb(); return; }
    if (_loading) return;
    if (_fail >= 3 && Date.now() < _backoff) return;
    if (typeof API === 'undefined' || !API.get) return;
    _loading = true;
    API.get('/hub/discover').then(function(d){
        var coms = (d && d.communities) || [];
        coms.forEach(function(c){
            if (c && c.is_paid) {
                _paid[c.webapp_id] = {
                    buy_url: c.buy_url || '',
                    price_eur: (c.price_eur != null ? c.price_eur : null)
                };
            }
        });
        _loaded = true; _loading = false; _fail = 0;
        cb && cb();
    }).catch(function(){
        _loading = false; _fail++;
        _backoff = Date.now() + [5000, 30000, 300000][Math.min(_fail - 1, 2)];
    });
}

/* Buttons der paid-Communities zu "Kaufen" umlabeln */
function enrich(){
    var btns = document.querySelectorAll('.wa-com-join[data-wid]:not([data-paid-checked])');
    if (!btns.length) return;
    btns.forEach(function(btn){
        btn.setAttribute('data-paid-checked', '1');
        var info = _paid[btn.getAttribute('data-wid')];
        if (!info) return;
        var price = fmtPrice(info.price_eur);
        btn.textContent = price ? ('Kaufen \u00B7 ' + price) : 'Kaufen';
        styleBuyBtn(btn);
        if (info.buy_url) btn.setAttribute('data-buy', withUid(info.buy_url));
    });
}

/* Capture-Phase: verhindert Gratis-Join fuer paid Communities,
   feuert VOR dem Original-Click-Handler aus member-dashboard-wa.js */
function onClickCapture(e){
    var btn = e.target.closest && e.target.closest('.wa-com-join[data-wid]');
    if (!btn) return;
    var info = _paid[btn.getAttribute('data-wid')];
    if (!info) return;   // nicht paid -> normaler Join laeuft durch
    e.stopImmediatePropagation();
    e.preventDefault();
    var url = withUid(btn.getAttribute('data-buy') || info.buy_url || '');
    if (typeof Toast !== 'undefined') Toast.info('Diese Community ist kostenpflichtig.');
    if (url) window.open(url, '_blank', 'noopener');
}

function tick(){
    if (location.pathname !== '/dashboard') return;
    if (_loaded) enrich();
    else load(enrich);
}

document.addEventListener('click', onClickCapture, true);

new MutationObserver(function(){
    if (location.pathname === '/dashboard') tick();
}).observe(document.body, {childList:true, subtree:true});

setInterval(function(){ if (location.pathname === '/dashboard') tick(); }, 800);

window.addEventListener('community-switch', function(){
    _paid = {}; _loaded = false; _loading = false; _fail = 0; _backoff = 0;
    setTimeout(tick, 300);
});

setTimeout(tick, 600);
})();
