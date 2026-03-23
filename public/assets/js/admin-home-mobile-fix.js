/**
 * glulando — Admin Home Mobile Fix v3.0
 * Fixes:
 *   1. Chat-Bubbles breiter auf Mobile (max-width:95%)
 *   2. Action-Chips/Buttons volle Breite + besseres Wrapping
 *   3. Bottom-Bar: Chips ausblenden, Input-Row sauber
 *   4. Nachrichten-Bereich mehr Platz
 *   5. Safe-Area für Android Nav-Bar
 */
(function(){
if(window.innerWidth > 768) return;
if(document.getElementById('ahm-fix3-css')) return;

var s = document.createElement('style');
s.id = 'ahm-fix3-css';
s.textContent = [
'@media(max-width:768px){',

/* === Chat Bubbles breiter === */
'  .ah-bub{max-width:95%!important;word-break:break-word}',
'  .ah-msg-ai .ah-bub{max-width:95%!important}',
'  .ah-msg-u .ah-bub{max-width:85%!important}',

/* === Action-Buttons in Bubbles: volle Breite, vertikal === */
'  .ah-actions{flex-direction:column!important;gap:6px!important;width:100%!important}',
'  .ah-act{width:100%!important;text-align:center!important;padding:10px 14px!important;font-size:12px!important;border-radius:12px!important;box-sizing:border-box!important}',

/* === Action-Chips (KI-Antwort Buttons) volle Breite === */
'  .ah-action-chips,.ba-action-chips{flex-direction:column!important;gap:6px!important;width:100%!important}',
'  .ah-action-chip,.ba-action-chip{width:100%!important;text-align:center!important;padding:10px 14px!important;font-size:12px!important;border-radius:12px!important;box-sizing:border-box!important}',

/* === Nachrichten-Bereich === */
'  #ah-msgs{padding:10px 10px!important;gap:8px}',
'  .ah-msg{gap:6px!important;margin-bottom:10px!important}',
'  .ah-dot{width:26px!important;height:26px!important;min-width:26px!important;flex-shrink:0!important}',

/* === Bottom Bar Fix === */
'  #ah-bottom{padding:6px 8px 0!important;gap:4px!important;flex-wrap:wrap!important}',

/* Chips-Leiste: horizontal scrollbar, kompakt */
'  #ah-chips{max-width:100%!important;width:100%!important;order:1!important;overflow-x:auto!important;padding:4px 2px!important;gap:5px!important;flex-shrink:0!important;-webkit-overflow-scrolling:touch}',
'  .ah-chip{padding:5px 10px!important;font-size:10px!important;flex-shrink:0!important;white-space:nowrap!important}',

/* Input-Row unter Chips */
'  .ahm-irow{order:2!important;width:100%!important;gap:6px!important;padding:4px 2px 8px!important}',
'  #ah-wave{width:34px!important;height:34px!important;flex-shrink:0!important}',
'  #ah-input{flex:1!important;min-width:0!important;padding:9px 12px!important;font-size:13px!important}',
'  #ah-send{width:34px!important;height:34px!important;flex-shrink:0!important;font-size:14px!important}',

/* Falls ahm-irow nicht existiert: Wave+Input+Send direkt layouten */
'  #ah-bottom:not(:has(.ahm-irow)){flex-wrap:wrap!important}',
'  #ah-bottom:not(:has(.ahm-irow)) #ah-wave{order:2}',
'  #ah-bottom:not(:has(.ahm-irow)) #ah-input{order:3;flex:1;min-width:0}',
'  #ah-bottom:not(:has(.ahm-irow)) #ah-send{order:4}',

/* Safe-Area Android */
'  #ah-bottom{padding-bottom:max(8px, env(safe-area-inset-bottom, 8px))!important}',

/* Skeleton Fix */
'  .ah-skel{margin:4px 0!important}',

/* KI-Home Header kompakter */
'  #ah-bar{padding:8px 10px!important;min-height:auto!important}',

'}',

/* === Extra kleine Phones === */
'@media(max-width:380px){',
'  .ah-bub{font-size:12px!important;padding:9px 11px!important}',
'  .ah-act,.ah-action-chip,.ba-action-chip{font-size:11px!important;padding:9px 10px!important}',
'  #ah-input{font-size:12px!important;padding:8px 10px!important}',
'  #ah-wave{width:30px!important;height:30px!important}',
'  #ah-send{width:30px!important;height:30px!important}',
'}'
].join('\n');

document.head.appendChild(s);

/* Sicherstellen: Input-Row existiert wenn mobile-patch nicht greift */
function ensureInputRow(){
    if(location.pathname !== '/admin/home') return;
    var bottom = document.getElementById('ah-bottom');
    if(!bottom) return;
    /* Wenn kein .ahm-irow und Wave/Input/Send lose im Bottom */
    if(!bottom.querySelector('.ahm-irow')){
        var wave = document.getElementById('ah-wave');
        var inp = document.getElementById('ah-input');
        var send = document.getElementById('ah-send');
        if(wave && inp && send && wave.parentElement === bottom){
            var row = document.createElement('div');
            row.className = 'ahm-irow';
            row.style.cssText = 'display:flex;align-items:center;gap:6px;width:100%;order:2;padding:4px 2px 8px';
            row.appendChild(wave);
            row.appendChild(inp);
            row.appendChild(send);
            bottom.appendChild(row);
        }
    }
}

/* Init mit Retry */
var tries = 0;
var iv = setInterval(function(){
    tries++;
    if(tries > 30){ clearInterval(iv); return; }
    if(location.pathname !== '/admin/home') return;
    ensureInputRow();
    if(document.querySelector('.ahm-irow') || tries > 10) clearInterval(iv);
}, 300);

/* Route-Watcher */
var lastP = '';
setInterval(function(){
    var p = location.pathname;
    if(p === lastP) return;
    lastP = p;
    if(p === '/admin/home') setTimeout(ensureInputRow, 300);
}, 500);

})();
