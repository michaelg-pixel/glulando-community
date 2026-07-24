/**
 * community-widget-level-progress-patch.js v1.1 (24.07.2026)
 *
 * Bug: Das my_points-Widget zeigte dauerhaft "500" als naechstes Ziel und
 *      passte sich beim Level-Up nie an. Zwei Ursachen:
 *      1) Backend: CommunityWidgetController hielt eine veraltete Kopie der
 *         Level-Schwellen (500/1500/4000/10000, nur 5 Level). Gefixt in
 *         Controller v1.13 -> liefert jetzt level_min_at, level_progress,
 *         points_to_next, next_level_name, is_max_level.
 *      2) Frontend: renderMyPoints() in community-widgets-sidebar.js rechnet
 *         den Balken als xp_total / next_level_xp. Das ist der Fortschritt
 *         seit NULL, nicht innerhalb der Stufe — wer Level 2 (1.000 XP) neu
 *         erreicht, saehe bei Ziel 5.000 sofort 20% statt 0%.
 *
 * Fix (additiv, kein Eingriff ins Hauptmodul): ueberschreibt die
 *      my_points-Card nach jedem Render im DOM mit der korrekten Darstellung:
 *      - Balken = level_progress (Fortschritt INNERHALB der Stufe)
 *      - Zielzeile = "Noch X bis Level N (Name)" statt "xp / 500"
 *      - Max-Level: Balken 100%, Hinweis statt Zielzahl
 *
 * v1.1: Zwei Review-Fixes.
 *   a) Flackern/"/ null": Bei Max-Level liefert das Backend next_level_xp=null,
 *      die Basisdatei rendert daraufhin kurz "12345 / null". Der Patch setzt
 *      jetzt SOFORT beim Erkennen einer frisch gerenderten Card einen
 *      Platzhalter (statt erst nach dem API-Call), und cached danach.
 *   b) Doppelarbeit: Cards werden per data-Flag markiert, damit nicht bei
 *      jedem Intervall-Tick unnoetig geschrieben wird. Neu gerenderte Cards
 *      haben das Flag nicht -> werden erkannt und neu befuellt.
 *
 * Nutzt ausschliesslich die Backend-Werte (single source of truth). Wenn die
 * neuen Felder fehlen (alter Cache / Fallback-Pfad), bleibt die Card
 * unveraendert — fail-silent, kein Layout-Bruch.
 *
 * Mobil: nur Textinhalte + Balkenbreite, keine Layout-Aenderung.
 */
(function(){
'use strict';
if(typeof API === 'undefined') return;

var LAST = null;       // zuletzt geladene my_points-Daten
var lastFetch = 0;
var busy = false;
var FETCH_TTL = 20000; // Widget-Daten max. alle 20s neu holen
var STAMP = 'glLvlp';  // dataset-Flag: Card bereits mit Version X befuellt
var VER = '11';

function isMember(){
    return typeof State !== 'undefined' && State.user && State.user.role === 'member';
}

function getCurrentWebappId(){
    try { return localStorage.getItem('gl_last_community') || null; } catch(e){ return null; }
}

function esc(s){
    return !s ? '' : String(s).replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

/* Findet die my_points-Cards ueber die charakteristische XP-Zeile.
   Gleiche Heuristik wie member-points-widget-refresh-patch.js. */
function findPointsCards(){
    var out = [];
    document.querySelectorAll('.cw-card').forEach(function(c){
        var big = c.querySelector('div[style*="font-size:22px"]');
        if(big && /XP/.test(big.textContent)) out.push(c);
    });
    return out;
}

/* Zielzeile = kleine graue Zeile unter dem Balken (color:#94a3b8, 10px).
   Die grosse XP-Zahl nutzt 11px, kollidiert also nicht. */
function targetLine(card){
    return card.querySelector('div[style*="font-size:10px"][style*="color:#94a3b8"]');
}

/* v1.1a: Sofort-Massnahme gegen "/ null" bzw. veraltete Zahl, bevor die
   echten Daten da sind. Nur wenn die Zeile ein offensichtlich kaputtes
   oder noch nicht gepatchtes Format hat. */
function preclean(card){
    var ratio = targetLine(card);
    if(!ratio) return;
    var txt = ratio.textContent || '';
    if(/null|undefined|NaN/.test(txt)){
        ratio.textContent = '\u2026';
    }
}

/* Setzt die Ziel-/Fortschrittsanzeige einer Card anhand der Backend-Werte. */
function applyToCard(card, d){
    if(!d) return;

    // Ohne die neuen Felder nichts anfassen (alter Backend-Stand).
    if(typeof d.level_progress === 'undefined') return;

    var progress = parseInt(d.level_progress, 10);
    if(isNaN(progress)) return;
    progress = Math.max(0, Math.min(100, progress));

    var isMax = !!d.is_max_level;

    // 1) Fortschrittsbalken auf Stufen-Fortschritt setzen
    var fill = card.querySelector('.cw-bar-fill');
    if(fill) fill.style.width = progress + '%';

    // 2) Zielzeile
    var ratio = targetLine(card);
    if(ratio){
        if(isMax){
            ratio.innerHTML = '\uD83C\uDFC6 H\u00F6chstes Level erreicht';
        } else {
            var toNext = parseInt(d.points_to_next, 10);
            if(isNaN(toNext) || toNext < 0) toNext = 0;
            var lvName = d.next_level_name ? esc(d.next_level_name) : '';
            var curLv = parseInt(d.level, 10);
            if(isNaN(curLv) || curLv < 1) curLv = 1;
            var nextLv = curLv + 1;
            ratio.innerHTML = 'Noch <strong style="color:#475569">' +
                fmtNum(toNext) + '</strong> bis Level ' + nextLv +
                (lvName ? ' \u00B7 ' + lvName : '');
        }
    }

    // 3) Level-Zeile konsistent halten (Level N + Name)
    var lvlLine = card.querySelector('div[style*="font-size:10px"][style*="color:#64748b"]');
    if(lvlLine && typeof d.level !== 'undefined'){
        lvlLine.textContent = 'Level ' + d.level + ' \u00B7 ' + (d.level_name || '');
    }

    // v1.1b: Card als befuellt markieren
    try { card.dataset[STAMP] = VER; } catch(e){}
}

/* Holt die aktuellen my_points-Daten aus der Widget-Liste. */
async function fetchData(force){
    var now = Date.now();
    if(!force && LAST && (now - lastFetch) < FETCH_TTL) return LAST;
    if(busy) return LAST;
    busy = true;
    try{
        var wid = getCurrentWebappId();
        var r = await API.get('/community/widgets' + (wid ? '?webapp_id=' + wid : ''));
        var list = (r && r.widgets) ? r.widgets : [];
        var w = null;
        for(var i = 0; i < list.length; i++){
            if(list[i] && list[i].type === 'my_points'){ w = list[i]; break; }
        }
        LAST = w ? (w.data || null) : null;
        lastFetch = now;
    }catch(e){ /* silent */ }
    finally{ busy = false; }
    return LAST;
}

async function apply(force){
    if(!isMember()) return;
    var cards = findPointsCards();
    if(!cards.length) return;

    // Nur Cards die noch nicht (mit dieser Version) befuellt sind
    var todo = [];
    cards.forEach(function(c){
        var stamped = false;
        try { stamped = c.dataset[STAMP] === VER; } catch(e){}
        if(!stamped || force) todo.push(c);
    });
    if(!todo.length) return;

    // v1.1a: kaputte Platzhalter sofort entschaerfen
    todo.forEach(preclean);

    // Cache sofort anwenden (kein Warten auf Netzwerk)
    if(LAST) todo.forEach(function(c){ applyToCard(c, LAST); });

    var d = await fetchData(force);
    if(!d) return;
    todo.forEach(function(c){ applyToCard(c, d); });
}

function fmtNum(n){
    try { return Number(n).toLocaleString('de-DE'); }
    catch(e){ return String(n); }
}

function boot(){
    // Nach Punkte-Aenderung: frische Daten erzwingen (Level kann gewechselt haben)
    window.addEventListener('gulu:points-changed', function(){
        setTimeout(function(){ apply(true); }, 800);
    });

    // Sidebar rendert Cards bei Routen-/Community-Wechsel neu.
    // Guard-basiertes Polling statt MutationObserver auf body (CPU-Freeze-Regel).
    // Dank dataset-Flag laeuft pro Tick meist gar keine Arbeit an.
    setInterval(function(){ apply(false); }, 1200);

    apply(true);
}

var bi = setInterval(function(){
    if(typeof State !== 'undefined' && State.user){
        clearInterval(bi);
        boot();
    }
}, 400);
setTimeout(function(){ clearInterval(bi); }, 30000);

window.__glLevelProgressPatch = '1.1';
})();
