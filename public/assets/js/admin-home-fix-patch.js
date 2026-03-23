/**
 * glulando — Admin Home Fix Patch v6.0
 * v6.0: BUG FIX — cleanActions() Interval deaktiviert wenn parseAndRenderActions
 *       (core-send-pipeline) verfügbar ist — verhindert Doppel-Parsing.
 *       ah-action-chip und ba-action-chip unified über gemeinsamen Click-Handler.
 * v5.0: CSS-ONLY Back-Button-Kill
 */
(function(){

// ═══════════════════════════════════════════
// 0. CSS
// ═══════════════════════════════════════════
var css = document.createElement('style'); css.id = 'ah-fix-css';
css.textContent = [
'body.ah-active #ba-back-btn{display:none!important;visibility:hidden!important;pointer-events:none!important;width:0!important;height:0!important;overflow:hidden!important;position:absolute!important;left:-9999px!important}',
'body.ah-active #ah-back-btn{display:none!important;visibility:hidden!important;pointer-events:none!important;width:0!important;height:0!important;overflow:hidden!important;position:absolute!important;left:-9999px!important}',
'@keyframes ahPulse{0%,100%{box-shadow:0 0 0 0 rgba(168,85,247,0.4)}50%{box-shadow:0 0 10px 4px rgba(168,85,247,0.18)}}',
'@keyframes ahDotWave{0%{transform:scale(1)}50%{transform:scale(1.1)}100%{transform:scale(1)}}',
'.ah-dot{animation:ahPulse 2.5s ease-in-out infinite,ahDotWave 3s ease-in-out infinite}',
'#ah-wave{transition:box-shadow .3s,transform .2s;box-shadow:0 0 12px 2px rgba(168,85,247,0.3)}',
'#ah-wave:hover{transform:scale(1.1);box-shadow:0 0 18px 4px rgba(168,85,247,0.4)}',
'#ah-wave.ah-rec{box-shadow:0 0 0 4px rgba(239,68,68,0.5);animation:ahRecP 1s ease-in-out infinite}',
'@keyframes ahRecP{0%,100%{box-shadow:0 0 0 3px rgba(239,68,68,0.35)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0.12)}}',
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

setInterval(function(){
    document.body.classList.toggle('ah-active', location.pathname === '/admin/home');
}, 100);

// ═══════════════════════════════════════════
// 2. Spracheingabe via Wave-Klick
// ═══════════════════════════════════════════
var _fbRec = null;

function attachVoice(){
    var cv = document.getElementById('ah-wave');
    if(!cv || cv._voiceBound) return;
    cv._voiceBound = true;
    cv.style.cursor = 'pointer';
    cv.title = 'Spracheingabe starten';
    cv.addEventListener('click', function(e){
        e.preventDefault(); e.stopPropagation();
        if(typeof BubbleVoice !== 'undefined' && BubbleVoice.toggle){
            patchBVInput(); BubbleVoice.toggle(); setTimeout(syncRecState, 100);
        } else { toggleFallback(); }
    });
}

function patchBVInput(){
    if(typeof BubbleVoice === 'undefined' || BubbleVoice._ahPatch) return;
    BubbleVoice._ahPatch = true;
    var origGet = BubbleVoice._getInput;
    BubbleVoice._getInput = function(){
        if(location.pathname === '/admin/home') return document.getElementById('ah-input');
        return origGet.call(BubbleVoice);
    };
    var origFinish = BubbleVoice.finish;
    BubbleVoice.finish = function(){
        clearTimeout(BubbleVoice.silenceTimer); BubbleVoice._stopping = true;
        var text = (BubbleVoice._final + ' ' + BubbleVoice._interim).trim();
        BubbleVoice.stop(); syncRecState();
        if(text && location.pathname === '/admin/home'){
            var inp = document.getElementById('ah-input');
            if(inp){ inp.value = text; document.getElementById('ah-send')?.click(); }
        } else if(text && typeof BubbleAgent !== 'undefined'){ BubbleAgent.send(text); }
    };
    var origStop = BubbleVoice.stop;
    BubbleVoice.stop = function(){ origStop.call(BubbleVoice); syncRecState(); };
}

function syncRecState(){
    var cv = document.getElementById('ah-wave'); if(!cv) return;
    var rec = (typeof BubbleVoice !== 'undefined' && BubbleVoice.isRecording) || !!_fbRec;
    cv.classList.toggle('ah-rec', rec);
    var inp = document.getElementById('ah-input');
    if(inp) inp.placeholder = rec ? 'Sprich jetzt...' : 'Was soll ich tun?';
}

function toggleFallback(){
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if(!SR){ if(typeof Toast!=='undefined') Toast.error('Spracherkennung nicht verfuegbar'); return; }
    var input = document.getElementById('ah-input'); if(!input) return;
    if(_fbRec){ try{_fbRec.abort()}catch(_){} _fbRec=null; syncRecState(); return; }
    _fbRec = new SR(); _fbRec.lang = 'de-DE'; _fbRec.continuous = false; _fbRec.interimResults = true;
    var final = ''; syncRecState();
    _fbRec.onstart = function(){ syncRecState(); };
    _fbRec.onresult = function(e){
        var last = e.results[e.results.length-1];
        if(last.isFinal) final += last[0].transcript + ' ';
        input.value = (final + (last.isFinal ? '' : last[0].transcript)).trim();
    };
    _fbRec.onend = function(){ _fbRec = null; syncRecState();
        var text = (final || input.value).trim();
        if(text){ input.value = text; document.getElementById('ah-send')?.click(); }
    };
    _fbRec.onerror = function(_){ _fbRec = null; syncRecState(); };
    try{ _fbRec.start(); }catch(_){ _fbRec = null; syncRecState(); }
}

// ═══════════════════════════════════════════
// 3. ##ACTIONS## — nur als Fallback wenn parseAndRenderActions NICHT geladen
// v6.0: Interval läuft NUR wenn window.parseAndRenderActions fehlt
// ═══════════════════════════════════════════
function parseActionsLegacy(text){
    if(!text || text.indexOf('ACTIONS') === -1) return null;
    var m = text.match(/##ACTIONS##\s*([\s\S]*?)(?:##ACTIONS##|$)/);
    if(!m || !m[1]) return null;
    var js = m[1].trim();
    if(js[0] !== '[') return null;
    var depth=0, end=-1;
    for(var i=0; i<js.length; i++){
        if(js[i]==='[') depth++;
        if(js[i]===']') depth--;
        if(depth===0){ end=i; break; }
    }
    if(end===-1) return null;
    try{ var a=JSON.parse(js.substring(0,end+1)); return Array.isArray(a)&&a.length?a:null; }catch(_){ return null; }
}

function buildChipsLegacy(actions){
    return '<div class="ah-action-chips">'+actions.map(function(a){
        return '<button class="ah-action-chip" data-action="'+(a.action||'followup')+
            '" data-target="'+((a.target||'').replace(/"/g,'&quot;'))+'">'+(a.label||'Weiter').replace(/</g,'&lt;')+'</button>';
    }).join('')+'</div>';
}

// Fallback-Interval — stoppt sich selbst wenn parseAndRenderActions verfügbar wird
var _cleanInterval = setInterval(function(){
    // v6.0: deaktivieren wenn globale Funktion geladen
    if(typeof window.parseAndRenderActions === 'function'){
        clearInterval(_cleanInterval);
        return;
    }
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-msg-ai').forEach(function(msg){
        if(msg.querySelector('.ah-action-chips')) return;
        if((msg.textContent||'').indexOf('ACTIONS') === -1) return;
        var raw = msg.innerHTML.replace(/<[^>]+>/g,' ').replace(/&quot;/g,'"').replace(/&amp;/g,'&');
        var actions = parseActionsLegacy(raw); if(!actions) return;
        var bub = msg.querySelector('.ah-bub'); if(!bub) return;
        var h = bub.innerHTML.replace(/##ACTIONS##[\s\S]*$/i,'').replace(/\[\{(&quot;|")label[\s\S]*$/i,'');
        bub.innerHTML = h.trim() + buildChipsLegacy(actions);
    });
}, 600);

// Unified Click-Handler für ah-action-chip (beide Chip-Klassen)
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

// ═══════════════════════════════════════════
// 4. Rebind Buttons
// ═══════════════════════════════════════════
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
    attachVoice(); rebind();
});
_obs.observe(document.body, {childList:true, subtree:true});
setTimeout(function(){ attachVoice(); rebind(); }, 400);

console.log('[AdminHomeFixPatch] v6.0 — cleanActions deaktiviert wenn parseAndRenderActions geladen');
})();
