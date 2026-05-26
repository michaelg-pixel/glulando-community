/**
 * member-header-badge-fix.js v1.1
 * Problem (mobil): Punkte-Chip (#m-rew-chip), Zahnrad-Button und das 🎁-::after-Badge
 *   liegen als fixe Overlays oben rechts und ueberlappen bei langem Punktestand
 *   (z.B. 192779) den Community-/Space-Titel -> Titel abgeschnitten.
 * Fix (nur <=768px, kein Desktop-Risiko):
 *   1) Grosse Punktezahl kompakt als "k" anzeigen -> Chip wird ~halb so breit.
 *   2) Header (.wa-ct-head = Space, .wa-header = Feed) reserviert rechts Platz
 *      -> Titel kuerzt sauber mit Ellipsis statt unter den Chip zu laufen.
 * v1.1: ellipsis-Span auf inline-block (war wirkungslos) + box-sizing:border-box
 *       an den Headern (Overflow-Schutz falls global nicht gesetzt).
 */
(function(){
'use strict';

var CSS_ID = 'm-hdr-badge-fix-css';
if(!document.getElementById(CSS_ID)){
    var s = document.createElement('style');
    s.id = CSS_ID;
    s.textContent = [
        '@media(max-width:768px){',
        '  .wa-ct-head,.wa-header{padding-right:116px;box-sizing:border-box}',
        '  #m-rew-chip{max-width:34vw}',
        '  #m-rew-chip #m-rew-bal{display:inline-block;max-width:100%;',
        '    overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:bottom}',
        '}'
    ].join('');
    document.head.appendChild(s);
}

function compact(n){
    n = parseInt(n, 10);
    if(isNaN(n)) return null;
    if(n >= 100000) return Math.round(n/1000) + 'k';
    if(n >= 10000)  return (n/1000).toFixed(1).replace('.0','') + 'k';
    return null; // <10000 bleibt voll lesbar
}

function applyBal(){
    var b = document.getElementById('m-rew-bal');
    if(!b) return;
    var raw = (b.textContent || '').trim();
    // Nur rohe 5+stellige Zahlen kuerzen -> "193k" matcht nicht, also keine Loop
    if(/^\d{5,}$/.test(raw)){
        var f = compact(raw);
        if(f){ b.title = raw; b.textContent = f; }
    }
}

var mo = new MutationObserver(applyBal);
var iv = setInterval(function(){
    var b = document.getElementById('m-rew-bal');
    if(b){
        clearInterval(iv);
        applyBal();
        mo.observe(b, { childList:true, characterData:true, subtree:true });
    }
}, 500);
setTimeout(function(){ clearInterval(iv); }, 30000);

})();
