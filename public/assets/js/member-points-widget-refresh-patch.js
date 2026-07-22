/**
 * member-points-widget-refresh-patch.js v1.0 (22.07.2026)
 *
 * Bug: Das Punkte-Widget (my_points) in der Community-Sidebar
 *      (community-widgets-sidebar.js) aktualisiert seine Punkte-/XP-Anzahl
 *      nicht, wenn Punkte eingeloest oder vergeben wurden — erst nach Reload
 *      oder Pfadwechsel. Das Widget-Modul kapselt seinen Reload in einer IIFE
 *      und hoert nicht auf 'gulu:points-changed'.
 *
 * Fix (additiv, kein Eingriff ins Hauptmodul): Bei 'gulu:points-changed' die
 *      aktuellen Werte aus /gamification/profile holen und die sichtbaren
 *      my_points-Widget-Cards direkt im DOM aktualisieren (Zahl, Level, Bar,
 *      Streak). Findet die Card ueber ihre stabile Struktur:
 *      .cw-card, deren Kopf (.cw-h) das my_points-Label traegt bzw. deren
 *      Body die charakteristische "XP"-Zeile enthaelt.
 *
 * Fail-silent, mobil-neutral (nur Textinhalte), debounced.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var busy=false, lastRun=0;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

// Findet alle my_points-Widget-Cards anhand der "XP"-Zeile im Body.
function findPointsCards(){
    var cards=document.querySelectorAll('.cw-card');
    var out=[];
    cards.forEach(function(c){
        // charakteristisch: erstes Body-Element enthaelt "XP" in einem <span>
        var big=c.querySelector('div[style*="font-size:22px"]');
        if(big && /XP/.test(big.textContent)) out.push(c);
    });
    return out;
}

function pct(xp, next){
    return Math.min(100, Math.round((xp / Math.max(next,1)) * 100));
}

function updateCard(card, p){
    // p: {balance, level, level_name, next_level_at, streak_days}
    var xp = parseInt(p.balance,10) || 0;
    var next = parseInt(p.next_level_at,10) || Math.max(xp,1);

    // Grosse Zahl (XP)
    var big=card.querySelector('div[style*="font-size:22px"]');
    if(big){
        big.innerHTML = xp + ' <span style="font-size:11px;color:#94a3b8;font-weight:500">XP</span>';
    }
    // Level-Zeile: zweites div (Level N · Name)
    var lvlLine=card.querySelector('div[style*="font-size:10px"][style*="color:#64748b"]');
    if(lvlLine && typeof p.level!=='undefined'){
        lvlLine.textContent = 'Level ' + p.level + ' \u00B7 ' + (p.level_name || '');
    }
    // Fortschrittsbalken
    var fill=card.querySelector('.cw-bar-fill');
    if(fill){ fill.style.width = pct(xp, next) + '%'; }
    // "xp / next"-Zeile (font-size:10px, color:#94a3b8)
    var ratio=card.querySelector('div[style*="font-size:10px"][style*="color:#94a3b8"]');
    if(ratio){ ratio.textContent = xp + ' / ' + next; }
}

async function refresh(){
    if(!isMember()) return;
    if(busy) return;
    var now=Date.now();
    if(now-lastRun<1200) return; // Debounce
    lastRun=now;

    var cards=findPointsCards();
    if(!cards.length) return; // Widget nicht sichtbar -> nichts zu tun

    busy=true;
    try{
        var p=await API.get('/gamification/profile');
        if(p && typeof p.balance!=='undefined'){
            cards.forEach(function(c){ updateCard(c, p); });
        }
    }catch(e){ /* silent */ }
    finally{ busy=false; }
}

function boot(){
    window.addEventListener('gulu:points-changed', function(){
        setTimeout(refresh, 550);
    });
}

var bi=setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bi);
        boot();
    }
},400);
setTimeout(function(){ clearInterval(bi); }, 30000);

window.__glPointsWidgetRefresh='1.0';
})();
