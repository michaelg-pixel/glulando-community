/**
 * member-perks-frame-alias-patch.js v1.0
 *
 * Haertet die Avatar-Rahmen-Anzeige gegen Farb-Namen als perk_value.
 *
 * Hintergrund: member-perks-display.js mappt perk_value ueber
 * frameClassFor() und kennt dort NUR '1' (gold) und '2' (blau). Faellt der
 * Wert anders aus, liefert die Funktion '' und es wird gar kein Rahmen
 * gezeichnet — stillschweigend, ohne Fehler.
 *
 * RewardEffectService::grantAvatarFrame() setzt aber 'gold' als Fallback,
 * wenn reward_reference_id leer ist. Genau das war bei vier Tenants der
 * Fall (Referenzen sind inzwischen in der DB nachgetragen). Dieser Patch
 * ist die zweite Verteidigungslinie, damit derselbe Fehler nicht erneut
 * auftritt, wenn irgendwo eine neue Belohnung ohne Referenz angelegt wird.
 *
 * Vorgehen: die vom Basis-Script gesetzten Frame-Wrapper werden nachtraeglich
 * geprueft. Traegt ein Avatar-Container einen bekannten Farbnamen, aber
 * keinen Rahmen, wird die passende Klasse ergaenzt.
 *
 * Additiv — member-perks-display.js bleibt unveraendert.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

// Farbname -> CSS-Klasse aus member-perks-display.js
var ALIAS = {
    'gold':    'frame-gold',
    '1':       'frame-gold',
    'blue':    'frame-blue',
    'blau':    'frame-blue',
    '2':       'frame-blue'
};

var cache = {};   // userId -> frameClass | false
var pending = false;
var booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-pfa-css')) return;
    var s = document.createElement('style');
    s.id = 'm-pfa-css';
    // Nur Fallback-Styles, falls das Basis-Script seine CSS noch nicht
    // injiziert hat. Identische Optik wie dort.
    s.textContent = [
        '.m-perk-frame.frame-gold{background:linear-gradient(135deg,#FFD700,#FFA500);',
        'box-shadow:0 0 8px rgba(255,215,0,.5)}',
        '.m-perk-frame.frame-blue{background:linear-gradient(135deg,#4F8EF7,#22d3ee);',
        'box-shadow:0 0 8px rgba(79,142,247,.5)}',
    ].join('');
    document.head.appendChild(s);
}

// Eigene Perks pruefen — reicht als Absicherung, weil der Besitzer
// den fehlenden Rahmen als erster bemerkt.
async function loadMine(){
    var myId = (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
    if(!myId || pending || (myId in cache)) return;
    pending = true;
    try{
        var d = await API.get('/gamification/perks');
        var perks = (d && d.perks) || [];
        var frame = null;
        perks.forEach(function(p){
            if(p.perk_type === 'avatar_frame' && !frame) frame = String(p.perk_value || '');
        });
        cache[myId] = frame ? (ALIAS[frame.toLowerCase()] || 'frame-gold') : false;
    } catch(e){
        // Bei Fehler nichts cachen — naechster Lauf versucht es erneut
    }
    pending = false;
}

function fixFrames(){
    var myId = (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
    if(!myId) return;
    var cls = cache[myId];
    if(!cls) return;   // kein Rahmen oder noch nicht geladen

    document.querySelectorAll('[data-user-id="' + myId + '"]').forEach(function(n){
        var wrap = n.querySelector('.m-perk-frame');
        if(!wrap) return;
        // Traegt der Wrapper bereits eine Farb-Klasse? Dann nichts tun.
        if(wrap.classList.contains('frame-gold') || wrap.classList.contains('frame-blue')) return;
        wrap.classList.add(cls);
    });
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    loadMine().then(fixFrames);

    setInterval(fixFrames, 2000);
    [600, 1500, 3000].forEach(function(t){ setTimeout(fixFrames, t); });

    // Nach Einloesung neu laden
    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var url = String(args[0]||'');
                if(url.indexOf('/gamification/redeem') !== -1){
                    Promise.resolve(p).then(function(){
                        var myId = (typeof State!=='undefined' && State.user) ? parseInt(State.user.id||0,10) : 0;
                        if(myId) delete cache[myId];
                        setTimeout(function(){ loadMine().then(fixFrames); }, 700);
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
