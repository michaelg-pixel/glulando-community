/**
 * glulando — Bubble Send Pipeline v1.3
 * v1.3: FIX — ##ACTIONS## VOR renderMarkdown extrahieren (## = H2 in MD → Parser-Bug)
 *       FIX — renderBubbleMessage global exponiert (fuer persist.js)
 *       IMPROVE — Dark Mode Chip-CSS besser sichtbar
 * v1.2: BUG FIX — Route-Intent navigiert jetzt wirklich (war: nur return)
 *       AfterSend-Middleware bekommt vollständiges response-Objekt
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof IntentRouter==='undefined') return;

// ══════════════════════════════════════════
// ##ACTIONS## PARSER — VOR Markdown ausfuehren!
// ══════════════════════════════════════════

/**
 * Extrahiert ##ACTIONS## aus RAW-Text BEVOR renderMarkdown laeuft.
 * Gibt {cleanText, chipsHtml} zurueck.
 */
function extractActionsFromRaw(rawText){
    var chipsHtml = '';
    var patterns = [
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*##ACTIONS##/g,
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*$/gm,
        /\*\*ACTIONS\*\*\s*(\[[\s\S]*?\])/g,
    ];
    var clean = rawText;
    for(var i=0; i<patterns.length; i++){
        clean = clean.replace(patterns[i], function(match, json){
            try {
                var actions = JSON.parse(json);
                if(!Array.isArray(actions)||!actions.length) return '';
                var chips = actions.map(function(a){
                    var cls = a.action === 'navigate' ? 'ba-achip-nav' : 'ba-achip-fu';
                    return '<button class="ba-action-chip '+cls+'" data-action="'+
                        (a.action||'followup')+'" data-target="'+(a.target||'').replace(/"/g,'&quot;')+
                        '">'+(a.label||'Weiter').replace(/</g,'&lt;')+'</button>';
                }).join('');
                chipsHtml += '<div class="ba-action-chips">'+chips+'</div>';
                return '';
            } catch(e){ return ''; }
        });
    }
    return { cleanText: clean.trim(), chipsHtml: chipsHtml };
}

/**
 * Globale Renderfunktion fuer Bubble-Messages:
 * Extrahiert ##ACTIONS## BEVOR Markdown rendert, haengt Chips an.
 * Wird von bubble-chat-persist.js genutzt.
 */
window.renderBubbleMessage = function(rawText){
    var extracted = extractActionsFromRaw(rawText);
    var html = typeof renderMarkdown === 'function'
        ? renderMarkdown(extracted.cleanText)
        : (typeof H !== 'undefined' ? H.esc(extracted.cleanText) : extracted.cleanText);
    return html + extracted.chipsHtml;
};

// Legacy-Kompatibilitaet: parseAndRenderActions bleibt erhalten
function parseAndRenderActions(html){ return html; } // no-op: Chips sind jetzt im raw-Schritt
window.parseAndRenderActions = parseAndRenderActions;

// Action-Chip Clicks
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ba-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action;
    var target = chip.dataset.target;
    if(action === 'navigate' && target){ Router.navigate(target); }
    else if(target){ BubbleAgent.send(target); }
});

// ══════════════════════════════════════════
// UNDO SYSTEM
// ══════════════════════════════════════════
window.BubbleUndo = {
    show: function(msg, undoFn, timeout){
        timeout = timeout || 8000;
        var toast = document.createElement('div');
        toast.className = 'ba-undo-toast';
        toast.innerHTML = '<span>'+msg+'</span><button class="ba-undo-btn">R&uuml;ckg&auml;ngig</button>';
        document.body.appendChild(toast);
        requestAnimationFrame(function(){ toast.classList.add('ba-undo-visible'); });
        var timer = setTimeout(function(){ toast.classList.remove('ba-undo-visible'); setTimeout(function(){toast.remove();},300); }, timeout);
        toast.querySelector('.ba-undo-btn').addEventListener('click', function(){
            clearTimeout(timer); toast.remove(); if(undoFn) undoFn();
        });
    }
};

// ══════════════════════════════════════════
// SEND PIPELINE
// ══════════════════════════════════════════
BubbleAgent.send = async function(text){
    if(!text?.trim() || this._sending) return;
    var isHome = this.mode === 'home';
    var input = document.getElementById(isHome ? 'ba-home-input' : 'ba-feat-input');
    if(input) input.value = '';

    var top = document.querySelector('.ba-home-top');
    if(top && isHome) top.classList.add('ba-top-compact');
    if(!isHome && !this.panelOpen) this.togglePanel();

    var msgs = this._getMsgs();
    if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
    this._scrollToBottom(msgs);

    // ── 1. Intent erkennen ──
    var intent = IntentRouter.detect(text);

    // ── 2. Lokale Ausführung ──
    if(intent){
        this.setState('thinking');
        var handled = await IntentRouter.execute(intent, text);
        if(handled){ this.setState('idle'); return; }

        if(intent.type === 'choice' && intent.choice){
            this._showChoice(msgs, intent.choice);
            this._bindChoiceButtons(msgs, intent.choice);
            return;
        }
        if(intent.type === 'wizard' && intent.fn){
            if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai">KI-Wizard &ouml;ffnet... &#9889;</div>';
            this._scrollToBottom(msgs);
            this.setState('acting');
            setTimeout(function(){
                if(typeof window[intent.fn] !== 'undefined') window[intent.fn].open();
                BubbleAgent.setState('idle');
            }, 400);
            return;
        }
        if(intent.type === 'route' && intent.to){
            if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai">&Ouml;ffne Seite... &#128640;</div>';
            this._scrollToBottom(msgs);
            this.setState('acting');
            setTimeout(function(){ Router.navigate(intent.to); }, 350);
            return;
        }
    }

    // ── 3. KI-Call ──
    if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai ba-typing" id="ba-typ"><span></span><span></span><span></span></div>';
    this._scrollToBottom(msgs);
    this.setState('thinking');
    this._sending = true;

    try {
        var ctx = {
            type:       this._getPageType(),
            page:       location.pathname,
            page_title: document.title || '',
            page_content: this._getPageContent()
        };
        var msgToSend = IntentRouter.runMiddleware('before', text, ctx);

        var res = await API.post('/bubble/message', { message: msgToSend, context: ctx });
        document.getElementById('ba-typ')?.remove();

        if(res?.message){
            this.setState('speaking');
            // v1.3 FIX: ##ACTIONS## VOR renderMarkdown extrahieren!
            // ##ACTIONS## wuerde sonst zu <h2>ACTIONS</h2> werden → kein Match mehr
            var html = window.renderBubbleMessage(res.message);
            if(msgs){
                var aiMsg = document.createElement('div');
                aiMsg.className = 'ba-msg ba-msg-ai';
                aiMsg.innerHTML = html;
                msgs.appendChild(aiMsg);
            }
            this._scrollToBottom(msgs);
            IntentRouter.runMiddleware('after', msgToSend, { response: res });
            setTimeout(function(){ BubbleAgent.setState('idle'); }, 2000);
        } else {
            if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-ai" style="opacity:.5">Keine Antwort.</div>';
            this._scrollToBottom(msgs);
            this.setState('idle');
        }
    } catch(e){
        document.getElementById('ba-typ')?.remove();
        this.setState('idle');
        throw e;
    }
    this._sending = false;
};

// ══════════════════════════════════════════
// CSS — Dark Mode verbessert
// ══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-send-pipeline-css';
css.textContent = [
'.ba-action-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
'.ba-action-chip{padding:7px 16px;border-radius:18px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid transparent;transition:all .15s;touch-action:manipulation;line-height:1.4}',

// Dark Mode (Standard — Platform ist Dark-First)
'.ba-achip-nav{background:rgba(59,130,246,.25);color:#93c5fd;border-color:rgba(59,130,246,.45)}',
'.ba-achip-nav:hover,.ba-achip-nav:active{background:rgba(59,130,246,.4);color:#bfdbfe}',
'.ba-achip-fu{background:rgba(139,92,246,.25);color:#c4b5fd;border-color:rgba(139,92,246,.45)}',
'.ba-achip-fu:hover,.ba-achip-fu:active{background:rgba(139,92,246,.4);color:#ddd6fe}',

// Light Mode Override
'body.light .ba-achip-nav,body:not(.dark):not([data-theme]) .ba-achip-nav{background:rgba(59,130,246,.1);color:#2563eb;border-color:rgba(59,130,246,.3)}',
'body.light .ba-achip-fu,body:not(.dark):not([data-theme]) .ba-achip-fu{background:rgba(139,92,246,.1);color:#7c3aed;border-color:rgba(139,92,246,.3)}',

'.ba-undo-toast{position:fixed;bottom:-60px;left:50%;transform:translateX(-50%);display:flex;align-items:center;gap:12px;padding:10px 18px;border-radius:12px;z-index:9999;transition:bottom .3s;font-size:13px}',
'.dark .ba-undo-toast{background:#1e293b;border:1px solid rgba(255,255,255,.15);color:#e2e8f0}',
'body:not(.dark) .ba-undo-toast{background:#fff;border:1px solid #e2e8f0;color:#1e293b;box-shadow:0 4px 20px rgba(0,0,0,.1)}',
'.ba-undo-visible{bottom:24px}',
'.ba-undo-btn{background:#ef4444;color:#fff;border:none;padding:5px 12px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer}',
'@media(max-width:640px){.ba-action-chip{padding:8px 14px;font-size:12px}.ba-undo-toast{left:12px;right:12px;transform:none}}'
].join('\n');
if(document.getElementById('ba-send-pipeline-css')) document.getElementById('ba-send-pipeline-css').remove();
document.head.appendChild(css);

console.log('[SendPipeline] v1.3 — ##ACTIONS## vor Markdown, renderBubbleMessage global, Dark Mode fix');
})();
