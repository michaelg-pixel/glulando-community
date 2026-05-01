/**
 * admin-home-sparkline-mobile-fix.js v2.0
 * v2.0: PERFORMANCE — MutationObserver auf document.body ersetzt durch
 *       gezielten Observer auf #as-stats Container (mit auto-disconnect).
 *       Fallback: einmaliges Polling beim Pfadwechsel auf /admin/home.
 * v1.0: Sparkline-Cards Mobile-Fix + Credits-Sparkline ausblenden
 */
(function(){
'use strict';

var css = document.createElement('style');
css.id = 'ali-mobile-fix-css';
css.textContent = [
 /* Mobile: 1 Spalte statt 2 auf sehr kleinen Screens */
 '@media(max-width:400px){',
 ' .ali-sparks{grid-template-columns:1fr!important;gap:6px}',
 '}',

 /* Label kuerzen / nicht umbrechen */
 '.ali-spark-label{',
 ' overflow:hidden;',
 ' text-overflow:ellipsis;',
 ' white-space:nowrap;',
 ' max-width:60px;',
 '}',

 /* Trend nicht umbrechen */
 '.ali-spark-trend{',
 ' white-space:nowrap;',
 ' flex-shrink:0;',
 '}',

 /* Card min-width damit nichts bricht */
 '.ali-spark-card{',
 ' min-width:0;',
 ' overflow:hidden;',
 '}',

 /* Burn-Rate (Credits) ausblenden */
 '.ali-burn{display:none!important}',
].join('\n');
document.head.appendChild(css);

/* Credits-Sparkline gezielt verstecken */
function hideCreditsSparkline(root){
    var scope = root || document;
    var labels = scope.querySelectorAll('.ali-spark-label');
    labels.forEach(function(lbl){
        if(lbl.textContent.trim() === 'Credits'){
            var card = lbl.closest('.ali-spark-card');
            if(card) card.style.display = 'none';
        }
    });
}

var _obs = null;
function attachToStats(){
    var stats = document.getElementById('as-stats') || document.querySelector('.ali-sparks');
    if(!stats) return false;
    hideCreditsSparkline(stats);
    if(_obs) return true;
    _obs = new MutationObserver(function(){ hideCreditsSparkline(stats); });
    _obs.observe(stats, {childList:true, subtree:true});
    return true;
}

function bootstrap(){
    if(location.pathname !== '/admin/home'){
        if(_obs){ _obs.disconnect(); _obs = null; }
        return;
    }
    if(attachToStats()) return;
    /* Retry: 5x mit 400ms Abstand, dann aufgeben */
    var tries = 0;
    var iv = setInterval(function(){
        tries++;
        if(tries > 5 || attachToStats()) clearInterval(iv);
    }, 400);
}

window.addEventListener('popstate', bootstrap);
if(typeof Router !== 'undefined' && Router.navigate){
    var _origNav = Router.navigate.bind(Router);
    Router.navigate = function(p, r){
        var res = _origNav(p, r);
        if(res && typeof res.then === 'function') res.then(function(){ setTimeout(bootstrap, 50); });
        else setTimeout(bootstrap, 100);
        return res;
    };
}

setTimeout(bootstrap, 300);

})();
