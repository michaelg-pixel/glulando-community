/**
 * member-name-highlight.js v1.0
 * Namens-Highlight (3.000 P): faerbt den Namen 90 Tage lang in Feed,
 * Chat und Mitgliederliste — sichtbar fuer ALLE, nicht nur den Besitzer.
 *
 * Aufbau bewusst als Batch-Lookup: das Script sammelt die sichtbaren
 * user_ids aus dem DOM und fragt sie gebuendelt ab (/name-highlights).
 * Bereits abgefragte IDs landen im Cache und werden nie erneut geholt —
 * auch negative Treffer, sonst wuerde bei jedem Scan erneut fuer alle
 * Nicht-Besitzer angefragt.
 *
 * Kein MutationObserver auf document.body (CPU-Freeze), stattdessen ein
 * setInterval mit Guard.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var cache = {};       // userId -> {color, expires_at} | false (kein Highlight)
var pending = false;  // verhindert parallele Batch-Calls
var booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-nh-css')) return;
    var s = document.createElement('style');
    s.id = 'm-nh-css';
    s.textContent = [
        '.m-nh{font-weight:800 !important;position:relative}',
        '.m-nh-gold{background:linear-gradient(135deg,#F59E0B,#FCD34D);',
        '-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;color:#F59E0B}',
        '.m-nh-violet{background:linear-gradient(135deg,#7C3AED,#C026D3);',
        '-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;color:#7C3AED}',
        '.m-nh-cyan{background:linear-gradient(135deg,#0891B2,#22D3EE);',
        '-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;color:#0891B2}',
        '.m-nh-emerald{background:linear-gradient(135deg,#059669,#34D399);',
        '-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent;color:#059669}',
        // kleiner Funke hinter dem Namen
        '.m-nh-spark{font-size:.85em;margin-left:3px;-webkit-text-fill-color:initial;',
        'vertical-align:baseline;opacity:.9}',
    ].join('');
    document.head.appendChild(s);
}

// ─── Namens-Elemente im DOM finden ─────────────────────────
// Erwartet einen Container mit data-user-id, darin ein Namens-Element.
function collectNameNodes(){
    var out = [];
    document.querySelectorAll('[data-user-id]').forEach(function(el){
        var uid = parseInt(el.getAttribute('data-user-id')||'0',10);
        if(!uid) return;
        // Namens-Node im Container suchen (mehrere bekannte Varianten)
        var nameEl = el.querySelector('[data-author-name]') ||
                     el.querySelector('.post-author') ||
                     el.querySelector('.wfc-author') ||
                     el.querySelector('.cf-author') ||
                     el.querySelector('.wa-msg-author') ||
                     el.querySelector('.author-name');
        if(!nameEl) return;
        if(nameEl.getAttribute('data-nh-done') === '1') return;
        out.push({ uid: uid, el: nameEl });
    });
    return out;
}

// ─── Batch-Abfrage ─────────────────────────────────────────
async function fetchMissing(uids){
    var missing = uids.filter(function(id){ return !(id in cache); });
    if(!missing.length || pending) return;
    pending = true;
    // Pre-fill mit false, damit parallele Scans nicht erneut anfragen
    missing.forEach(function(id){ cache[id] = false; });
    try{
        var d = await API.get('/name-highlights?ids=' + missing.slice(0,100).join(','));
        var hl = (d && d.highlights) || {};
        Object.keys(hl).forEach(function(k){
            cache[parseInt(k,10)] = hl[k];
        });
    } catch(e){
        // Bei Fehler die Pre-fills wieder entfernen, damit spaeter erneut
        // versucht wird (sonst bliebe das Highlight bis zum Reload aus).
        missing.forEach(function(id){ if(cache[id] === false) delete cache[id]; });
    }
    pending = false;
}

// ─── Anwenden ──────────────────────────────────────────────
function applyHighlights(nodes){
    nodes.forEach(function(n){
        var info = cache[n.uid];
        if(info === undefined) return;      // noch nicht geladen
        n.el.setAttribute('data-nh-done','1');
        if(!info) return;                    // kein Highlight
        var active = !info.expires_at || new Date(info.expires_at).getTime() > Date.now();
        if(!active) return;
        var color = info.color || 'gold';
        if(n.el.classList.contains('m-nh')) return;
        n.el.classList.add('m-nh', 'm-nh-' + color);
        if(!n.el.querySelector('.m-nh-spark')){
            var sp = document.createElement('span');
            sp.className = 'm-nh-spark';
            sp.textContent = '\u{2728}';
            n.el.appendChild(sp);
        }
    });
}

function scan(){
    var nodes = collectNameNodes();
    if(!nodes.length) return;
    var uids = nodes.map(function(n){ return n.uid; })
                    .filter(function(v,i,a){ return a.indexOf(v)===i; });
    var missing = uids.filter(function(id){ return !(id in cache); });
    if(missing.length){
        fetchMissing(uids).then(function(){ applyHighlights(nodes); });
    } else {
        applyHighlights(nodes);
    }
}

// Nach einer Einloesung: eigenen Cache-Eintrag verwerfen + Marker loesen,
// damit das frische Highlight sofort erscheint.
function resetSelf(){
    var myId = (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
    if(myId) delete cache[myId];
    document.querySelectorAll('[data-nh-done]').forEach(function(el){
        el.removeAttribute('data-nh-done');
    });
    scan();
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    scan();

    setInterval(scan, 2000);
    [400, 1200, 2500].forEach(function(t){ setTimeout(scan, t); });

    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var url = String(args[0]||'');
                if(url.indexOf('/gamification/redeem') !== -1){
                    Promise.resolve(p).then(function(){
                        setTimeout(resetSelf, 600);
                        setTimeout(resetSelf, 1800);
                    }).catch(function(){});
                }
            } catch(e){}
            return p;
        };
    }
}

var bootInt = setInterval(function(){
    if(isMember()){ clearInterval(bootInt); init(); }
}, 400);
setTimeout(function(){ clearInterval(bootInt); }, 30000);

})();
