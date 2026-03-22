/**
 * glulando — Admin Home Fix Patch v3.0
 * v3.0: 3 Fixes:
 *   1. Wave-Animation auf .ah-dot (Chat Bubbles) + Canvas-Verbesserung
 *   2. Spracheingabe via Wave-Klick (mit BubbleVoice-Fallback)
 *   3. ##ACTIONS## Links als klickbare Chips rendern
 */
(function(){

// ═══════════════════════════════════════════
// 1. CSS: Wave-Animation fuer .ah-dot + Recording State
// ═══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ah-fix-css';
css.textContent = [
    '@keyframes ahPulse{0%,100%{box-shadow:0 0 0 0 rgba(168,85,247,0.4)}50%{box-shadow:0 0 8px 4px rgba(168,85,247,0.15)}}',
    '@keyframes ahDotWave{0%{transform:scale(1)}50%{transform:scale(1.08)}100%{transform:scale(1)}}',
    '.ah-dot{animation:ahPulse 2.5s ease-in-out infinite,ahDotWave 3s ease-in-out infinite}',
    '#ah-wave{transition:box-shadow .3s,transform .2s}',
    '#ah-wave:hover{transform:scale(1.08)}',
    '#ah-wave.ah-recording{box-shadow:0 0 0 4px rgba(239,68,68,0.4);animation:ahRecPulse 1s ease-in-out infinite}',
    '@keyframes ahRecPulse{0%,100%{box-shadow:0 0 0 3px rgba(239,68,68,0.3)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0.15)}}',
    '.ah-action-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
    '.ah-action-chip{padding:7px 16px;border-radius:20px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid;transition:all .15s;line-height:1.3}',
    '.dark .ah-action-chip{background:rgba(255,255,255,0.06);border-color:#6366f1;color:#a5b4fc}',
    '.dark .ah-action-chip:hover{background:rgba(255,255,255,0.12);transform:translateY(-1px)}',
    'body:not(.dark) .ah-action-chip{background:rgba(0,0,0,0.02);border-color:#6366f1;color:#4f46e5}',
    'body:not(.dark) .ah-action-chip:hover{background:rgba(0,0,0,0.06)}',
    '@media(max-width:640px){.ah-action-chip{padding:6px 12px;font-size:11px}}'
].join('\n');
if(document.getElementById('ah-fix-css')) document.getElementById('ah-fix-css').remove();
document.head.appendChild(css);

// ═══════════════════════════════════════════
// 2. Canvas Wave — staerkere Animation neu starten
// ═══════════════════════════════════════════
var _wT = 0, _wRaf = null, _isRec = false;

function restartWave(){
    var cv = document.getElementById('ah-wave');
    if(!cv || cv._fixWave) return;
    cv._fixWave = true;
    // Canvas Retina-Fix
    var dpr = window.devicePixelRatio || 1;
    var size = parseInt(getComputedStyle(cv).width) || 40;
    cv.width = size * dpr;
    cv.height = size * dpr;
    var ctx = cv.getContext('2d');
    ctx.scale(dpr, dpr);
    if(_wRaf) cancelAnimationFrame(_wRaf);

    (function draw(){
        var w = size, h = size, cx = w/2, cy = h/2, r = w/2 - 2;
        ctx.clearRect(0, 0, w, h);
        ctx.save();
        ctx.beginPath(); ctx.arc(cx, cy, r, 0, Math.PI*2); ctx.clip();

        // Gradient BG
        var isDark = document.body.classList.contains('dark');
        var g = ctx.createRadialGradient(cx*0.7, cy*0.7, 2, cx, cy, r);
        if(isDark){ g.addColorStop(0,'#c084fc'); g.addColorStop(0.5,'#7c3aed'); g.addColorStop(1,'#4c1d95'); }
        else { g.addColorStop(0,'#e0e7ff'); g.addColorStop(0.5,'#a5b4fc'); g.addColorStop(1,'#4f46e5'); }
        ctx.fillStyle = g; ctx.fillRect(0, 0, w, h);

        // Waves — staerker sichtbar
        var amp = _isRec ? 8 : 5;
        var speed = _isRec ? 0.06 : 0.03;
        for(var i = 0; i < 3; i++){
            ctx.beginPath();
            ctx.strokeStyle = 'rgba(255,255,255,' + (0.2 + i*0.1) + ')';
            ctx.lineWidth = _isRec ? 2.5 : 2;
            for(var x = 0; x < w; x++){
                var y = cy + Math.sin(x*0.12 + _wT + i*1.2) * amp + Math.cos(x*0.07 + _wT*0.8 + i) * (amp*0.5);
                if(x===0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
            }
            ctx.stroke();
        }
        ctx.restore();

        // Outer glow ring
        var glowA = 0.3 + Math.sin(_wT) * 0.15;
        ctx.beginPath(); ctx.arc(cx, cy, r + Math.sin(_wT*0.8)*1.5, 0, Math.PI*2);
        ctx.strokeStyle = _isRec ? 'rgba(239,68,68,'+glowA+')' : 'rgba(168,85,247,'+glowA+')';
        ctx.lineWidth = 2; ctx.stroke();

        _wT += speed;
        _wRaf = requestAnimationFrame(draw);
    })();
}

// ═══════════════════════════════════════════
// 3. Voice Input via Wave-Klick
// ═══════════════════════════════════════════
var _fbRec = null;

function attachVoice(){
    var cv = document.getElementById('ah-wave');
    if(!cv || cv._voiceBound) return;
    cv._voiceBound = true;
    cv.style.cursor = 'pointer';
    cv.title = 'Spracheingabe';

    cv.addEventListener('click', function(){
        if(typeof BubbleVoice !== 'undefined' && BubbleVoice.toggle){
            // Patch BubbleVoice Input fuer admin-home
            patchBubbleVoiceInput();
            BubbleVoice.toggle();
            updateRecState();
        } else {
            toggleFallbackVoice();
        }
    });
}

function patchBubbleVoiceInput(){
    if(BubbleVoice._ahPatched) return;
    BubbleVoice._ahPatched = true;
    var orig = BubbleVoice._getInput.bind(BubbleVoice);
    BubbleVoice._getInput = function(){
        if(location.pathname === '/admin/home'){
            return document.getElementById('ah-input');
        }
        return orig();
    };
    // Patch finish to send via ah-send
    var origFinish = BubbleVoice.finish.bind(BubbleVoice);
    BubbleVoice.finish = function(){
        clearTimeout(BubbleVoice.silenceTimer);
        BubbleVoice._stopping = true;
        var text = (BubbleVoice._final + ' ' + BubbleVoice._interim).trim();
        BubbleVoice.stop();
        if(text && location.pathname === '/admin/home'){
            var inp = document.getElementById('ah-input');
            if(inp){ inp.value = text; document.getElementById('ah-send')?.click(); }
        } else if(text && typeof BubbleAgent !== 'undefined'){
            BubbleAgent.send(text);
        }
        updateRecState();
    };
    var origStop = BubbleVoice.stop.bind(BubbleVoice);
    BubbleVoice.stop = function(){ origStop(); updateRecState(); };
}

function updateRecState(){
    var cv = document.getElementById('ah-wave');
    if(!cv) return;
    var rec = (typeof BubbleVoice !== 'undefined' && BubbleVoice.isRecording) || !!_fbRec;
    cv.classList.toggle('ah-recording', rec);
    _isRec = rec;
}

function toggleFallbackVoice(){
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    if(!SR){ if(typeof Toast!=='undefined') Toast.error('Spracherkennung nicht verfuegbar'); return; }
    var input = document.getElementById('ah-input');
    if(!input) return;

    if(_fbRec){ try{_fbRec.abort()}catch(_){} _fbRec=null; input.placeholder='Was soll ich tun?'; updateRecState(); return; }

    _fbRec = new SR();
    _fbRec.lang = 'de-DE';
    _fbRec.continuous = false;
    _fbRec.interimResults = true;
    var final = '';
    updateRecState();

    _fbRec.onstart = function(){ input.placeholder = 'Sprich jetzt...'; updateRecState(); };
    _fbRec.onresult = function(e){
        var last = e.results[e.results.length-1];
        if(last.isFinal) final += last[0].transcript + ' ';
        input.value = (final + (last.isFinal ? '' : last[0].transcript)).trim();
    };
    _fbRec.onend = function(){
        _fbRec = null;
        input.placeholder = 'Was soll ich tun?';
        updateRecState();
        var text = (final || input.value).trim();
        if(text){ input.value = text; document.getElementById('ah-send')?.click(); }
    };
    _fbRec.onerror = function(){ _fbRec = null; input.placeholder = 'Was soll ich tun?'; updateRecState(); };
    try{ _fbRec.start(); }catch(_){ if(typeof Toast!=='undefined') Toast.error('Mikrofon nicht verfuegbar'); _fbRec=null; updateRecState(); }
}

// ═══════════════════════════════════════════
// 4. ##ACTIONS## Parser fuer .ah-msg-ai
// ═══════════════════════════════════════════
function parseActions(text){
    if(!text || text.indexOf('ACTIONS') === -1) return null;
    var m = text.match(/##ACTIONS##\s*([\s\S]*?)(?:##ACTIONS##|$)/);
    if(!m || !m[1]) return null;
    var js = m[1].trim();
    if(js[0] !== '[') return null;
    var depth=0, end=-1;
    for(var i=0;i<js.length;i++){ if(js[i]==='[')depth++; if(js[i]===']')depth--; if(depth===0){end=i;break;} }
    if(end===-1) return null;
    try{ var arr=JSON.parse(js.substring(0,end+1)); return Array.isArray(arr)&&arr.length?arr:null; }catch(_){return null;}
}

function buildChips(actions){
    return '<div class="ah-action-chips">' + actions.map(function(a){
        var label = (a.label||'Weiter').replace(/</g,'&lt;');
        var action = a.action || 'followup';
        var target = (a.target || '').replace(/"/g,'&quot;');
        return '<button class="ah-action-chip" data-action="'+action+'" data-target="'+target+'">'+label+'</button>';
    }).join('') + '</div>';
}

function cleanActionsInHome(){
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-msg-ai').forEach(function(msg){
        if(msg.querySelector('.ah-action-chips')) return;
        var text = msg.textContent || '';
        if(text.indexOf('##ACTIONS##') === -1 && text.indexOf('ACTIONS##') === -1) return;

        var raw = msg.innerHTML.replace(/<[^>]+>/g,' ').replace(/&quot;/g,'"').replace(/&amp;/g,'&').replace(/&#34;/g,'"');
        var actions = parseActions(raw);
        if(!actions) return;

        // Clean HTML
        var html = msg.innerHTML;
        html = html.replace(/##ACTIONS##[\s\S]*$/i, '');
        html = html.replace(/<h[1-6]>ACTIONS<\/h[1-6]>[\s\S]*/i, '');
        html = html.replace(/<p>[^<]*ACTIONS[^<]*<\/p>[\s\S]*/i, '');
        html = html.replace(/\[\{&quot;label[\s\S]*$/i, '');
        html = html.replace(/\[\{"label[\s\S]*$/i, '');

        // Find the .ah-bub inside
        var bub = msg.querySelector('.ah-bub');
        if(bub){
            bub.innerHTML = html.indexOf('ah-bub') > -1 ? bub.innerHTML : html;
            // Reparse just the bub content
            var bubRaw = bub.innerHTML.replace(/<[^>]+>/g,' ').replace(/&quot;/g,'"').replace(/&amp;/g,'&');
            if(bubRaw.indexOf('ACTIONS') > -1 || bubRaw.indexOf('"action"') > -1){
                bub.innerHTML = bub.innerHTML.replace(/##ACTIONS##[\s\S]*$/i, '');
                bub.innerHTML = bub.innerHTML.replace(/\[\{&quot;label[\s\S]*$/i, '');
                bub.innerHTML = bub.innerHTML.replace(/\[\{"label[\s\S]*$/i, '');
            }
            bub.innerHTML = bub.innerHTML.trim() + buildChips(actions);
        } else {
            msg.innerHTML = html.trim() + buildChips(actions);
        }
    });
}

// Periodischer Check
setInterval(cleanActionsInHome, 600);

// Click Handler fuer Action Chips
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ah-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action, target = chip.dataset.target;
    if(action === 'navigate' && target && typeof Router !== 'undefined'){
        Router.navigate(target);
    } else if(target){
        var input = document.getElementById('ah-input');
        if(input){ input.value = target; document.getElementById('ah-send')?.click(); }
    }
});

// ═══════════════════════════════════════════
// 5. Rebind ah-act/ah-chip (el out-of-scope Fix)
// ═══════════════════════════════════════════
function rebindButtons(){
    if(location.pathname !== '/admin/home') return;
    document.querySelectorAll('.ah-act[data-msg],.ah-chip[data-msg]').forEach(function(btn){
        if(btn._ahBound) return;
        btn._ahBound = true;
        btn.addEventListener('click', function(){
            var msg = btn.dataset.msg;
            if(!msg) return;
            var input = document.getElementById('ah-input');
            if(input){ input.value = msg; document.getElementById('ah-send')?.click(); }
        });
    });
}

// ═══════════════════════════════════════════
// INIT: Observer + Timing
// ═══════════════════════════════════════════
var _obs = new MutationObserver(function(){
    if(location.pathname !== '/admin/home') return;
    restartWave();
    attachVoice();
    rebindButtons();
});
_obs.observe(document.body, {childList:true, subtree:true});

setTimeout(function(){ restartWave(); attachVoice(); rebindButtons(); }, 400);
setTimeout(function(){ restartWave(); attachVoice(); rebindButtons(); }, 1200);

// Cleanup wenn Seite verlassen wird
var _lastPath = location.pathname;
setInterval(function(){
    var p = location.pathname;
    if(p === _lastPath) return;
    _lastPath = p;
    if(p !== '/admin/home' && _wRaf){ cancelAnimationFrame(_wRaf); _wRaf = null; }
    if(p === '/admin/home'){ setTimeout(function(){ restartWave(); attachVoice(); rebindButtons(); }, 300); }
}, 300);

console.log('[AdminHomeFix] v3.0 — Wave, Voice, Actions');
})();
