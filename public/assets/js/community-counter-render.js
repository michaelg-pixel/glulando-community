/**
 * community-counter-render.js v2.2
 * v2.2: + Auth-Guard: kein API-Call wenn State.token fehlt
 *         (verhindert 401 auf /community/countdown-posts im Inkognito/Logout)
 * v2.1: + Backwards-Compat: [live-counter] ohne Werte → 100/0 Default
 *         + Selektor .wfc-card (Member-Dashboard /dashboard nutzt wfc-Layout)
 *         + Debug-Logs (console)
 * v2.0: Counter folgt Countdown-Logik des Posts.
 *         Token wird aus Content-Body entfernt, Widget UNTER .ccr-wrap (CTA).
 *         Sichtbar nur countdown_target → countdown_cta_expires.
 *         Sqrt-Curve Decrement, garantiert 0 bei expires.
 */
(function(){
'use strict';

if (document.getElementById('glc-counter-css')) return;
var st = document.createElement('style'); st.id = 'glc-counter-css';
st.textContent =
 '.glc-counter{background:linear-gradient(135deg,#0f172a,#1e1b4b);border:1px solid rgba(99,102,241,.3);border-radius:14px;padding:14px 16px;margin:10px 12px 6px;color:#e2e8f0;text-align:center;overflow:hidden}'+
 '.glc-counter.warn{border-color:rgba(251,191,36,.4);background:linear-gradient(135deg,#1a1207,#27200a)}'+
 '.glc-counter.crit{border-color:rgba(239,68,68,.45);background:linear-gradient(135deg,#1a0707,#270a0a);animation:glc-pulse 2s ease infinite}'+
 '.glc-counter.sold-out{background:linear-gradient(135deg,#7f1d1d,#991b1b);border-color:#b91c1c;animation:none}'+
 '@keyframes glc-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,0)}50%{box-shadow:0 0 16px 2px rgba(239,68,68,.18)}}'+
 '.glc-head{display:flex;align-items:center;justify-content:center;gap:8px;font-size:12px;font-weight:700;color:#fff;text-transform:uppercase;letter-spacing:.6px;margin-bottom:6px}'+
 '.glc-num{font-size:36px;font-weight:900;color:#fff;line-height:1.05;font-variant-numeric:tabular-nums;transition:transform .25s}'+
 '.glc-num small{font-size:13px;font-weight:600;opacity:.65;margin-left:6px}'+
 '.glc-num-val.bump{display:inline-block;transform:scale(1.18);transition:transform .25s}'+
 '.glc-bar{height:8px;background:rgba(255,255,255,.1);border-radius:4px;margin:10px 0 0;overflow:hidden;position:relative}'+
 '.glc-fill{height:100%;border-radius:4px;background:linear-gradient(90deg,#10b981,#3b82f6);transition:width 1s ease;position:relative}'+
 '.glc-fill::after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,transparent 40%,rgba(255,255,255,.2) 50%,transparent 60%);animation:glc-shim 2.4s linear infinite}'+
 '@keyframes glc-shim{0%{transform:translateX(-100%)}100%{transform:translateX(200%)}}'+
 '.glc-counter.warn .glc-fill{background:linear-gradient(90deg,#f59e0b,#f97316)}'+
 '.glc-counter.crit .glc-fill{background:linear-gradient(90deg,#ef4444,#dc2626)}'+
 '.glc-sub{font-size:12px;opacity:.7;margin-top:8px}'+
 '.glc-sub strong{color:#fff;font-weight:700}'+
 '@media(max-width:480px){.glc-counter{padding:12px 14px;margin:8px 8px 4px}.glc-num{font-size:30px}.glc-num small{font-size:12px}}';
document.head.appendChild(st);

var DBG = function(){ try { console.log.apply(console, ['[Counter]'].concat([].slice.call(arguments))); } catch(e){} };

// Match: [live-counter:T:S] ODER [live-counter] (Default 100/0, Backwards-Compat)
var TOKEN_FULL = /\[live-counter:(\d+):(\d+)\]/;
var TOKEN_ANY = /\[live-counter(?::\d+:\d+)?\]/;
var TOKEN_ANY_G = /\[live-counter(?::\d+:\d+)?\]\s*/g;

var countdowns = {};
var cdFetched = false, cdFetching = false;

function parseDate(s){
    if (!s) return 0;
    var d = String(s);
    if (d.length >= 19 && !d.endsWith('Z') && !/[+-]\d{2}:\d{2}$/.test(d)) d = d.replace(' ','T') + 'Z';
    var t = new Date(d).getTime();
    return isNaN(t) ? 0 : t;
}

function hasAuthToken(){
    try { return typeof State !== 'undefined' && !!State.token; }
    catch(e){ return false; }
}

function loadCountdowns(){
    if (cdFetching || cdFetched || typeof API === 'undefined' || !API.get) return Promise.resolve();
    // v2.2: Auth-Guard — ohne Token gar nicht erst feuern (verhindert 401 im Inkognito/Logout)
    if (!hasAuthToken()) {
        cdFetched = true;
        DBG('Kein Auth-Token \u2014 Countdown-Load uebersprungen');
        return Promise.resolve();
    }
    cdFetching = true;
    return API.get('/community/countdown-posts').then(function(r){
        var list = (r && r.countdowns) || (r && r.data && r.data.countdowns) || [];
        list.forEach(function(c){
            countdowns[String(c.post_id)] = {
                target: parseDate(c.countdown_target),
                expires: parseDate(c.countdown_cta_expires)
            };
        });
        cdFetched = true; cdFetching = false;
        DBG('Countdowns geladen:', Object.keys(countdowns).length, countdowns);
    }).catch(function(e){ cdFetched = true; cdFetching = false; DBG('Countdown-Load fehler:', e); });
}

function rng(seed){
    return function(){ seed |= 0; seed = seed + 0x6D2B79F5 | 0;
        var t = Math.imul(seed ^ seed >>> 15, 1 | seed);
        t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
        return ((t ^ t >>> 14) >>> 0) / 4294967296;
    };
}

function timeSold(initSold, total, startMs, endMs){
    var now = Date.now();
    if (now <= startMs) return initSold;
    if (now >= endMs) return total;
    var t = Math.min(1, Math.max(0, (now - startMs) / (endMs - startMs)));
    var curve = Math.pow(t, 0.55);
    var maxSell = Math.max(initSold, total - 1);
    var calc = Math.floor(initSold + (maxSell - initSold) * curve);
    var minSeed = Math.floor(now / 60000);
    var jitter = Math.floor(rng(minSeed * 31 + initSold)() * 3);
    return Math.max(initSold, Math.min(maxSell, calc + jitter));
}

function buildHtml(total, sold, soldOut){
    if (soldOut) return { cls: 'sold-out',
        html: '<div class="glc-head">\u26d4 Ausverkauft</div>'+
              '<div class="glc-num">0<small>von ' + total + '</small></div>'+
              '<div class="glc-sub">Alle Pl\u00e4tze vergeben</div>'
    };
    var avail = Math.max(0, total - sold);
    var pct = Math.min(100, Math.round(sold / total * 100));
    var cls = pct >= 92 ? 'crit' : (pct >= 70 ? 'warn' : '');
    var icon = pct >= 70 ? '\ud83d\udd25' : '\ud83d\udcca';
    return { cls: cls,
        html: '<div class="glc-head">' + icon + ' Limitierte Pl\u00e4tze</div>'+
              '<div class="glc-num"><span class="glc-num-val">' + avail + '</span><small>von ' + total + '</small></div>'+
              '<div class="glc-bar"><div class="glc-fill" style="width:' + pct + '%"></div></div>'+
              '<div class="glc-sub"><strong>' + sold + '</strong> bereits vergeben \u2014 nur noch <strong>' + avail + '</strong> frei</div>'
    };
}

function insertAfterAnchor(card, data){
    // Insert-Reihenfolge: nach CTA-Wrap, sonst nach Body, sonst ans Card-Ende
    var anchor = card.querySelector('.ccr-wrap')
              || card.querySelector('.cf-card-content,.wfc-body,.post-content');
    if (!anchor) {
        DBG('kein Anchor in Card', card.dataset.postId);
        return null;
    }
    var div = document.createElement('div');
    div.className = 'glc-counter ' + data.cls;
    div.innerHTML = data.html;
    anchor.parentNode.insertBefore(div, anchor.nextSibling);
    DBG('Counter eingefuegt fuer Post', card.dataset.postId, 'nach', anchor.className);
    return div;
}

function applyUpdate(el, data, total, sold){
    var prev = parseInt((el.querySelector('.glc-num-val') || {}).textContent, 10);
    el.className = 'glc-counter ' + data.cls;
    el.innerHTML = data.html;
    if (!isNaN(prev)) {
        var newAvail = Math.max(0, total - sold);
        if (newAvail < prev) {
            var n = el.querySelector('.glc-num-val');
            if (n) { n.classList.add('bump'); setTimeout(function(){ n.classList.remove('bump'); }, 260); }
        }
    }
}

function processCard(card){
    var pid = card.dataset.postId; if (!pid) return;
    var content = card.querySelector('.post-content,.cf-card-content,.wfc-body');
    if (!content) return;

    // Token einmalig pro content-State extrahieren
    if (content.innerHTML.indexOf('[live-counter') !== -1) {
        var mFull = content.innerHTML.match(TOKEN_FULL);
        if (mFull) {
            card.dataset.counterTotal = mFull[1];
            card.dataset.counterSold = mFull[2];
            DBG('Token mit Werten gefunden:', pid, mFull[1] + '/' + mFull[2]);
        } else if (TOKEN_ANY.test(content.innerHTML)) {
            // Backwards-Compat: alter Token ohne Werte → Default 100/0
            card.dataset.counterTotal = '100';
            card.dataset.counterSold = '0';
            DBG('Token ohne Werte (alter Format) gefunden, nutze 100/0:', pid);
        }
        content.innerHTML = content.innerHTML.replace(TOKEN_ANY_G, '');
    }

    var totalAttr = card.dataset.counterTotal;
    if (!totalAttr) return;

    var total = parseInt(totalAttr, 10) || 0;
    var initSold = parseInt(card.dataset.counterSold, 10) || 0;
    if (total < 1) return;

    var cd = countdowns[String(pid)];
    var existing = card.querySelector('.glc-counter');
    var now = Date.now();

    if (cd && cd.target) {
        if (now < cd.target) {
            if (existing) existing.remove();
            DBG('Pre-Launch fuer Post', pid, 'noch', Math.round((cd.target-now)/1000) + 's');
            return;
        }
        if (cd.expires && now >= cd.expires) {
            var dEnd = buildHtml(total, total, true);
            if (existing) applyUpdate(existing, dEnd, total, total);
            else insertAfterAnchor(card, dEnd);
            return;
        }
        var endMs = cd.expires || (cd.target + 7 * 86400000);
        var sold = timeSold(initSold, total, cd.target, endMs);
        var dActive = buildHtml(total, sold, false);
        if (existing) applyUpdate(existing, dActive, total, sold);
        else insertAfterAnchor(card, dActive);
        return;
    }

    // Kein Countdown: statisch
    if (existing) return;
    DBG('Kein Countdown fuer Post', pid, '— statischer Counter');
    insertAfterAnchor(card, buildHtml(total, initSold, initSold >= total));
}

function scan(){
    var cards = document.querySelectorAll('.cf-card[data-post-id],.feed-post[data-post-id],.wfc-card[data-post-id]');
    if (cards.length) DBG('Scan:', cards.length, 'Cards');
    cards.forEach(processCard);
}

function tick(){
    var existing = document.querySelectorAll('[data-counter-total]');
    if (!existing.length) return;
    existing.forEach(processCard);
}

var scanScheduled = false;
function scheduleScan(){
    if (scanScheduled) return;
    scanScheduled = true;
    setTimeout(function(){ scanScheduled = false; scan(); }, 120);
}

var mo = new MutationObserver(function(muts){
    for (var i = 0; i < muts.length; i++) {
        var nodes = muts[i].addedNodes;
        for (var j = 0; j < nodes.length; j++) {
            var n = nodes[j];
            if (n.nodeType !== 1) continue;
            if ((n.matches && (n.matches('.cf-card,.feed-post,.wfc-card') || n.matches('.post-content,.cf-card-content,.wfc-body')))
                || (n.querySelector && n.querySelector('.cf-card,.feed-post,.wfc-card,.post-content,.cf-card-content,.wfc-body'))) {
                scheduleScan();
                return;
            }
        }
    }
});

function boot(){
    if (!document.body) { setTimeout(boot, 100); return; }
    DBG('Boot v2.2');
    loadCountdowns().then(scan);
    mo.observe(document.body, { childList: true, subtree: true });
    setInterval(tick, 5000);
    setInterval(function(){
        // v2.2: Refresh-Loop respektiert ebenfalls Auth-Status
        if (!hasAuthToken()) return;
        cdFetched = false;
        loadCountdowns().then(scan);
    }, 60000);
}
boot();
})();
