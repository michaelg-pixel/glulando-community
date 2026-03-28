/**
 * glulando — Admin Home Fix Patch v7.0
 * v7.0: CLEANUP — Voice-Code + setInterval(100ms) entfernt
 *       (beides jetzt in admin-home-bugfix-patch.js v2.0 unified)
 *       Behaelt: CSS, ##ACTIONS## Fallback-Parsing, Chip-Clicks, Rebind
 * v6.0: cleanActions deaktiviert wenn parseAndRenderActions geladen
 * v5.0: CSS-ONLY Back-Button-Kill
 */
(function(){

/* ═══ 0. CSS ═══ */
var css = document.createElement('style'); css.id = 'ah-fix-css';
css.textContent = [
'body.ah-active #ba-back-btn{display:none!important;visibility:hidden!important;pointer-events:none!important;width:0!important;height:0!important;overflow:hidden!important;position:absolute!important;left:-9999px!important}',
'body.ah-active #ah-back-btn{display:none!important;visibility:hidden!important;pointer-events:none!important;width:0!important;height:0!important;overflow:hidden!important;position:absolute!important;left:-9999px!important}',
'@keyframes ahPulse{0%,100%{box-shadow:0 0 0 0 rgba(168,85,247,0.4)}50%{box-shadow:0 0 10px 4px rgba(168,85,247,0.18)}}',
'@keyframes ahDotWave{0%{transform:scale(1)}50%{transform:scale(1.1)}100%{transform:scale(1)}}',
'.ah-dot{animation:ahPulse 2.5s ease-in-out infinite,ahDotWave 3s ease-in-out infinite}',
/* ah-action-chip + ba-action-chip vereinheitlicht */
'.ah-action-chips,.ba-action-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
'.ah-action-chip,.ba-action-chip{padding:7px 16px;border-radius:20px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid;transition:all .15s;line-height:1.3;touch-action:manipulation}',
'.dark .ah-action-chip,.dark .ba-action-chip{background:rgba(255,255,255,0.06);border-color:#6366f1;color:#a5b4fc}',
'.dark .ah-action-chip:hover,.dark .ba-action-chip:hover{background:rgba(255,255,255,0.12);transform:translateY(-1px)}',
'body:not(.dark) .ah-action-chip,body:not(.dark) .ba-action-chip{background:rgba(0,0,0,0.02);border-color:#6366f1;color:#4f46e5}',
'body:not(.dark) .ah-action-chip:hover,body:not(.dark) .ba-action-chip:hover{background:rgba(0,0,0,0.06)}',
'@media(max-width:640px){.ah-action-chip,.ba-action-chip{padding:6px 12px;font-size:11px}}'
].join('\n');
if(document.getElementById('ah-fix-css')) document.getElementById('ah-fix-css').remove();
document.head.appendChild(css);

/* ═══ body.ah-active ENTFERNT — jetzt in bugfix-patch v2.0 via Router ═══ */
/* ═══ Voice via #ah-wave ENTFERNT — jetzt in bugfix-patch v2.0 unified ═══ */

/* ═══ 1. ##ACTIONS## Fallback-Parsing ═══
   Nur aktiv wenn window.parseAndRenderActions NICHT geladen ist */
function parseActionsLegacy(text){
    if(!text || text.indexOf('ACTIONS') === -1) return null;
    var m = text.match(/##ACTIONS##\s*([\s\S]*?)(?:##ACTIONS##|$)/);
    if(!m || !m[1]) return null;
    var js = m[1].trim();
    if(js[0] !== '[') return null;
    var depth = 0, end = -1;
    for(var i = 0; i < js.length; i++){
        if(js[i] === '[') depth++;
        if(js[i] === ']') depth--;
        if(depth === 0){ end = i; break; }
    }
    if(end === -1) return null;
    try{
        var a = JSON.parse(js.substring(0, end + 1));
        return Array.isArray(a) && a.length ? a : null;
    } catch(_){ return null; }
}

function buildChipsLegacy(actions){
    return '<div class="ah-action-chips">' + actions.map(function(a){
        return '<button class="ah-action-chip" data-action="' + (a.action || 'followup')
            + '" data-target="' + ((a.target || '').replace(/"/g, '&quot;'))
            + '">' + (a.label || 'Weiter').replace(/</g, '&lt;') + '</button>';
    }).join('') + '</div>';
}

var _cleanInterval = setInterval(function(){
    if(typeof window.parseAndRenderActions === 'function'){
        clearInterval(_cleanInterval);
        return;
    }
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-msg-ai').forEach(function(msg){
        if(msg.querySelector('.ah-action-chips')) return;
        if((msg.textContent || '').indexOf('ACTIONS') === -1) return;
        var raw = msg.innerHTML.replace(/<[^>]+>/g, ' ').replace(/&quot;/g, '"').replace(/&amp;/g, '&');
        var actions = parseActionsLegacy(raw); if(!actions) return;
        var bub = msg.querySelector('.ah-bub'); if(!bub) return;
        var h = bub.innerHTML.replace(/##ACTIONS##[\s\S]*$/i, '').replace(/\[\{(&quot;|")label[\s\S]*$/i, '');
        bub.innerHTML = h.trim() + buildChipsLegacy(actions);
    });
}, 600);

/* ═══ 2. Unified Click-Handler fuer ah-action-chip ═══ */
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ah-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action, target = chip.dataset.target;
    if(action === 'navigate' && target) Router.navigate(target);
    else if(target){
        var inp = document.getElementById('ah-input');
        if(inp){ inp.value = target; document.getElementById('ah-send')?.click(); }
    }
});

/* ═══ 3. Rebind Buttons ═══ */
function rebind(){
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-act[data-msg],.ah-chip[data-msg]').forEach(function(btn){
        if(btn._ahB) return; btn._ahB = true;
        btn.addEventListener('click', function(){
            var msg = btn.dataset.msg; if(!msg) return;
            var inp = document.getElementById('ah-input');
            if(inp){ inp.value = msg; document.getElementById('ah-send')?.click(); }
        });
    });
}

var _obs = new MutationObserver(function(){
    if(location.pathname !== '/admin/home') return;
    rebind();
});
_obs.observe(document.body, {childList:true, subtree:true});
setTimeout(rebind, 400);

})();
