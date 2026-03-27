/**
 * glulando — Admin Home Mobile Fix v4.0
 * v4.0: Schriftgroessen deutlich erhoeht fuer bessere Lesbarkeit
 * Fixes:
 *   1. Chat-Bubbles breiter + groessere Schrift
 *   2. Action-Chips/Buttons volle Breite + besseres Wrapping
 *   3. Bottom-Bar: Chips ausblenden, Input-Row sauber
 *   4. Nachrichten-Bereich mehr Platz
 *   5. Safe-Area fuer Android Nav-Bar
 *   6. Stats, Labels, Quick Actions groessere Fonts
 */
(function(){
if(window.innerWidth > 768) return;
if(document.getElementById('ahm-fix3-css')) return;

var s = document.createElement('style');
s.id = 'ahm-fix3-css';
s.textContent = [
'@media(max-width:768px){',

/* === Chat Bubbles breiter + groessere Schrift === */
'  .ah-bub{max-width:95%!important;word-break:break-word;font-size:15px!important;line-height:1.65!important;padding:12px 16px!important}',
'  .ah-msg-ai .ah-bub{max-width:95%!important}',
'  .ah-msg-u .ah-bub{max-width:85%!important}',

/* === Agent Name / Title groesser === */
'  #ah-title{font-size:16px!important}',
'  #ah-bar{padding:12px 14px!important}',
'  #ah-bar div[style*="font-size:11px"]{font-size:13px!important}',

/* === Stats groesser === */
'  .ask-sv{font-size:20px!important}',
'  .ask-sl{font-size:12px!important}',
'  .ask-ss{font-size:11px!important}',
'  .ask-sb{padding:12px 10px!important}',

/* === Box Headers groesser === */
'  .ask-bh{font-size:15px!important;padding:12px 14px!important}',
'  .ask-bp{padding:12px 14px!important;font-size:14px!important}',
'  .ask-pill{font-size:11px!important}',

/* === Quick Action Buttons groesser === */
'  .ask-qab{font-size:14px!important;padding:10px!important}',

/* === Credit Box groesser === */
'  .ask-cr-label{font-size:12px!important}',
'  .ask-cr-val{font-size:32px!important}',
'  .ask-cr-sub{font-size:13px!important}',
'  .ask-cr-btn{font-size:14px!important;padding:10px!important}',

/* === Community List groesser === */
'  .ask-com div[style*="font-size:13px"]{font-size:15px!important}',
'  .ask-com div[style*="font-size:11px"]{font-size:13px!important}',

/* === Health Bar Text === */
'  #ask-hv{font-size:18px!important}',

/* === Action-Buttons in Bubbles: volle Breite, vertikal === */
'  .ah-actions{flex-direction:column!important;gap:8px!important;width:100%!important}',
'  .ah-act{width:100%!important;text-align:center!important;padding:12px 16px!important;font-size:14px!important;border-radius:12px!important;box-sizing:border-box!important}',

/* === Action-Chips volle Breite === */
'  .ah-action-chips,.ba-action-chips{flex-direction:column!important;gap:8px!important;width:100%!important}',
'  .ah-action-chip,.ba-action-chip{width:100%!important;text-align:center!important;padding:12px 16px!important;font-size:14px!important;border-radius:12px!important;box-sizing:border-box!important}',

/* === Nachrichten-Bereich === */
'  #ah-msgs{padding:10px 12px!important;gap:10px}',
'  .ah-msg{gap:8px!important;margin-bottom:12px!important}',
'  .ah-dot{width:28px!important;height:28px!important;min-width:28px!important;flex-shrink:0!important}',

/* === Bottom Bar Fix === */
'  #ah-bottom{padding:8px 10px 0!important;gap:6px!important;flex-wrap:wrap!important}',

/* Chips-Leiste: horizontal scrollbar, kompakt */
'  #ah-chips{max-width:100%!important;width:100%!important;order:1!important;overflow-x:auto!important;padding:6px 4px!important;gap:6px!important;flex-shrink:0!important;-webkit-overflow-scrolling:touch}',
'  .ah-chip{padding:7px 14px!important;font-size:13px!important;flex-shrink:0!important;white-space:nowrap!important}',

/* Input-Row unter Chips */
'  .ahm-irow{order:2!important;width:100%!important;gap:8px!important;padding:6px 2px 10px!important}',
'  #ah-wave{width:38px!important;height:38px!important;flex-shrink:0!important}',
'  #ah-input{flex:1!important;min-width:0!important;padding:10px 14px!important;font-size:15px!important}',
'  #ah-send{width:38px!important;height:38px!important;flex-shrink:0!important;font-size:15px!important}',

/* Falls ahm-irow nicht existiert */
'  #ah-bottom:not(:has(.ahm-irow)){flex-wrap:wrap!important}',
'  #ah-bottom:not(:has(.ahm-irow)) #ah-wave{order:2}',
'  #ah-bottom:not(:has(.ahm-irow)) #ah-input{order:3;flex:1;min-width:0}',
'  #ah-bottom:not(:has(.ahm-irow)) #ah-send{order:4}',

/* Safe-Area Android */
'  #ah-bottom{padding-bottom:max(10px, env(safe-area-inset-bottom, 10px))!important}',

/* Skeleton Fix */
'  .ah-skel{margin:5px 0!important;height:16px!important}',

/* KI-Home Header kompakter */
'  #ah-bar{min-height:auto!important}',

/* AutoPost Box */
'  #ask-autopost .ask-bp div[style*="font-size:13px"]{font-size:14px!important}',

'}',

/* === Extra kleine Phones === */
'@media(max-width:380px){',
'  .ah-bub{font-size:14px!important;padding:10px 14px!important}',
'  .ah-act,.ah-action-chip,.ba-action-chip{font-size:13px!important;padding:10px 14px!important}',
'  #ah-input{font-size:14px!important;padding:9px 12px!important}',
'  .ask-sv{font-size:18px!important}',
'  .ah-chip{font-size:12px!important;padding:6px 12px!important}',
'  #ah-wave{width:34px!important;height:34px!important}',
'  #ah-send{width:34px!important;height:34px!important}',
'}'
].join('\n');

document.head.appendChild(s);

/* Sicherstellen: Input-Row existiert wenn mobile-patch nicht greift */
function ensureInputRow(){
    if(location.pathname !== '/admin/home') return;
    var bottom = document.getElementById('ah-bottom');
    if(!bottom) return;
    if(!bottom.querySelector('.ahm-irow')){
        var wave = document.getElementById('ah-wave');
        var inp = document.getElementById('ah-input');
        var send = document.getElementById('ah-send');
        if(wave && inp && send && wave.parentElement === bottom){
            var row = document.createElement('div');
            row.className = 'ahm-irow';
            row.style.cssText = 'display:flex;align-items:center;gap:8px;width:100%;order:2;padding:6px 2px 10px';
            row.appendChild(wave);
            row.appendChild(inp);
            row.appendChild(send);
            bottom.appendChild(row);
        }
    }
}

var tries = 0;
var iv = setInterval(function(){
    tries++;
    if(tries > 30){ clearInterval(iv); return; }
    if(location.pathname !== '/admin/home') return;
    ensureInputRow();
    if(document.querySelector('.ahm-irow') || tries > 10) clearInterval(iv);
}, 300);

var lastP = '';
setInterval(function(){
    var p = location.pathname;
    if(p === lastP) return;
    lastP = p;
    if(p === '/admin/home') setTimeout(ensureInputRow, 300);
}, 500);

})();
