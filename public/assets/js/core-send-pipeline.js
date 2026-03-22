/**
 * glulando — Bubble Send Pipeline v1.0
 * Ersetzt die fragmentierte send()-Hook-Kette.
 * 
 * Features:
 * - Event-basiert: before-send, after-send, on-error
 * - KI-Fallback wenn lokale Aktion fehlschlaegt
 * - ##ACTIONS## Parser: robust, auch bei KI-Format-Varianten
 * - Undo-Toast fuer destruktive Aktionen (30s)
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof IntentRouter==='undefined') return;

// ══════════════════════════════════════════
// ##ACTIONS## PARSER — robust
// ══════════════════════════════════════════
function parseAndRenderActions(html){
    // Verschiedene Formate die die KI produziert
    var patterns = [
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*##ACTIONS##/g,
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*$/gm,
        /\*\*ACTIONS\*\*\s*(\[[\s\S]*?\])/g,
    ];
    var found = false;
    for(var i=0; i<patterns.length; i++){
        html = html.replace(patterns[i], function(match, json){
            try {
                var actions = JSON.parse(json);
                if(!Array.isArray(actions)||!actions.length) return '';
                found = true;
                var chips = actions.map(function(a){
                    var cls = a.action === 'navigate' ? 'ba-achip-nav' : 'ba-achip-fu';
                    return '<button class="ba-action-chip '+cls+'" data-action="'+
                        (a.action||'followup')+'" data-target="'+(a.target||'')+
                        '">'+((a.label||'').length > 0 ? a.label : 'Weiter')+'</button>';
                }).join('');
                return '<div class="ba-action-chips">'+chips+'</div>';
            } catch(e){ return ''; } // Ungültiges JSON → entfernen
        });
    }
    return html;
}

// Action-Chip Clicks
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ba-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action;
    var target = chip.dataset.target;
    if(action === 'navigate' && target){
        Router.navigate(target);
    } else if(action === 'followup' && target){
        BubbleAgent.send(target);
    } else if(action === 'habit' && target){
        BubbleAgent.send(target);
    }
});

// ══════════════════════════════════════════
// UNDO SYSTEM — 30s Soft-Delete
// ══════════════════════════════════════════
var _undoTimer = null;
window.BubbleUndo = {
    show: function(msg, undoFn, timeout){
        timeout = timeout || 8000;
        var toast = document.createElement('div');
        toast.className = 'ba-undo-toast';
        toast.innerHTML = '<span>'+msg+'</span><button class="ba-undo-btn">Rueckgaengig</button>';
        document.body.appendChild(toast);
        requestAnimationFrame(function(){ toast.classList.add('ba-undo-visible'); });
        var btn = toast.querySelector('.ba-undo-btn');
        var timer = setTimeout(function(){ toast.classList.remove('ba-undo-visible'); setTimeout(function(){toast.remove();},300); }, timeout);
        btn.addEventListener('click', function(){
            clearTimeout(timer);
            toast.remove();
            if(undoFn) undoFn();
        });
    }
};

// ══════════════════════════════════════════
// SEND PIPELINE — ersetzt BubbleAgent.send
// ══════════════════════════════════════════
BubbleAgent.send = async function(text){
    if(!text?.trim()||this._sending) return;
    var isHome = this.mode === 'home';
    var input = document.getElementById(isHome?'ba-home-input':'ba-feat-input');
    if(input) input.value = '';

    var top = document.querySelector('.ba-home-top');
    if(top && isHome) top.classList.add('ba-top-compact');
    if(!isHome && !this.panelOpen) this.togglePanel();

    // User-Nachricht anzeigen
    var msgs = this._getMsgs();
    if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
    this._scrollToBottom(msgs);

    // ── 1. Intent erkennen ──
    var intent = IntentRouter.detect(text);

    // ── 2. Lokale Ausfuehrung versuchen ──
    if(intent){
        this.setState('thinking');
        var handled = await IntentRouter.execute(intent, text);
        if(handled){
            this.setState('idle');
            return;
        }
        // Fallback: Choice/Wizard/Route die nicht vom Handler bearbeitet werden
        if(intent.type === 'choice' && intent.choice){
            this._showChoice(msgs, intent.choice);
            this._bindChoiceButtons(msgs, intent.choice);
            return;
        }
        if(intent.type === 'wizard' && intent.fn){
            if(msgs) msgs.innerHTML+='<div class="ba-msg ba-msg-ai">KI-Wizard oeffnet... &#9889;</div>';
            this._scrollToBottom(msgs);
            this.setState('acting');
            setTimeout(function(){
                if(typeof window[intent.fn]!=='undefined') window[intent.fn].open();
                BubbleAgent.setState('idle');
            },400);
            return;
        }
        if(intent.type === 'route' && intent.to){
            // Navigation wird vom Handler ausgefuehrt
            return;
        }
        // #5: FALLBACK ZU KI — Intent erkannt aber nicht handled
        // Weiter zum KI-Call
    }

    // ── 3. KI-Call ──
    if(msgs) msgs.innerHTML+='<div class="ba-msg ba-msg-ai ba-typing" id="ba-typ"><span></span><span></span><span></span></div>';
    this._scrollToBottom(msgs);
    this.setState('thinking');
    this._sending = true;

    try {
        var ctx = {
            type: this._getPageType(),
            page: location.pathname,
            page_title: document.title || '',
            page_content: this._getPageContent()
        };
        // Before-send middleware
        text = IntentRouter.runMiddleware('before', text, ctx);

        var res = await API.post('/bubble/message', {message:text, context:ctx});
        document.getElementById('ba-typ')?.remove();

        if(res?.message){
            this.setState('speaking');
            var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
            // ##ACTIONS## parsen
            html = parseAndRenderActions(html);
            if(msgs){
                var aiMsg = document.createElement('div');
                aiMsg.className = 'ba-msg ba-msg-ai';
                aiMsg.innerHTML = html;
                msgs.appendChild(aiMsg);
            }
            this._scrollToBottom(msgs);
            IntentRouter.runMiddleware('after', text, {response:res});
            setTimeout(function(){BubbleAgent.setState('idle');},2000);
        } else {
            if(msgs) msgs.innerHTML+='<div class="ba-msg ba-msg-ai" style="opacity:.5">Keine Antwort.</div>';
            this._scrollToBottom(msgs);
            this.setState('idle');
        }
    } catch(e){
        document.getElementById('ba-typ')?.remove();
        this.setState('idle');
    }
    this._sending = false;
};

// ══════════════════════════════════════════
// CSS: Action Chips + Undo Toast
// ══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-send-pipeline-css';
css.textContent = [
'.ba-action-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
'.ba-action-chip{padding:6px 14px;border-radius:16px;font-size:12px;font-weight:600;cursor:pointer;border:none;transition:all .15s}',
'.ba-achip-nav{background:rgba(59,130,246,.15);color:#60a5fa}',
'.ba-achip-nav:hover{background:rgba(59,130,246,.25)}',
'.ba-achip-fu{background:rgba(139,92,246,.15);color:#a78bfa}',
'.ba-achip-fu:hover{background:rgba(139,92,246,.25)}',
'body:not(.dark) .ba-achip-nav{background:rgba(59,130,246,.08);color:#2563eb}',
'body:not(.dark) .ba-achip-fu{background:rgba(139,92,246,.08);color:#7c3aed}',
'.ba-undo-toast{position:fixed;bottom:-60px;left:50%;transform:translateX(-50%);display:flex;align-items:center;gap:12px;padding:10px 18px;border-radius:12px;z-index:9999;transition:bottom .3s;font-size:13px}',
'.dark .ba-undo-toast{background:#1e293b;border:1px solid rgba(255,255,255,.15);color:#e2e8f0}',
'body:not(.dark) .ba-undo-toast{background:#fff;border:1px solid #e2e8f0;color:#1e293b;box-shadow:0 4px 20px rgba(0,0,0,.1)}',
'.ba-undo-visible{bottom:24px}',
'.ba-undo-btn{background:#ef4444;color:#fff;border:none;padding:5px 12px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer}',
'.ba-undo-btn:hover{background:#dc2626}',
'@media(max-width:640px){.ba-action-chip{padding:5px 10px;font-size:11px}.ba-undo-toast{left:12px;right:12px;transform:none}}'
].join('\n');
if(document.getElementById('ba-send-pipeline-css')) document.getElementById('ba-send-pipeline-css').remove();
document.head.appendChild(css);

console.log('[SendPipeline] Event-basiert + Actions-Parser + Undo + Fallback');
})();
