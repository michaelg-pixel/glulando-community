/**
 * glulando — Bubble Streaming v1.1
 * v1.1: FIX — ##ACTIONS## werden nach Stream-Ende geparsed und als Chips gerendert.
 *        Eigener Inline-Parser statt Abhaengigkeit von core-send-pipeline.
 * v1.0: SSE Wort-fuer-Wort
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined') return;

var STREAM_URL = (window.__GLULANDO__?.apiBase || '/api/v1') + '/chat/stream';
var _streamEnabled = true;

// ══════════════════════════════════════════
// ##ACTIONS## PARSER (eigenstaendig, kein Import noetig)
// ══════════════════════════════════════════
function parseActions(html){
    var patterns = [
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*##ACTIONS##/g,
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*$/gm,
    ];
    for(var i=0; i<patterns.length; i++){
        html = html.replace(patterns[i], function(match, json){
            try {
                var actions = JSON.parse(json);
                if(!Array.isArray(actions)||!actions.length) return '';
                var chips = actions.map(function(a){
                    var cls = a.action==='navigate'?'ba-achip-nav':'ba-achip-fu';
                    return '<button class="ba-action-chip '+cls+'" data-action="'+(a.action||'followup')+'" data-target="'+(a.target||'')+'">'+((a.label||'').length>0?a.label:'Weiter')+'</button>';
                }).join('');
                return '<div class="ba-action-chips">'+chips+'</div>';
            } catch(e){ return ''; }
        });
    }
    return html;
}

/**
 * SSE-Stream starten und Token fuer Token rendern.
 */
async function streamMessage(text, msgs){
    return new Promise(function(resolve, reject){
        var aiDiv = document.createElement('div');
        aiDiv.className = 'ba-msg ba-msg-ai ba-msg-streaming';
        aiDiv.innerHTML = '<span class="ba-stream-cursor"></span>';
        msgs.appendChild(aiDiv);
        BubbleAgent._scrollToBottom(msgs);

        var fullText = '';
        var headers = {'Content-Type':'application/json','Accept':'text/event-stream'};
        if(State.token) headers['Authorization'] = 'Bearer ' + State.token;

        var ctx = {
            type: BubbleAgent._getPageType(),
            page: location.pathname,
            page_title: document.title || '',
            page_content: BubbleAgent._getPageContent()
        };

        fetch(STREAM_URL, {
            method: 'POST',
            headers: headers,
            credentials: 'include',
            body: JSON.stringify({
                message: text,
                agent: 'coach',
                context: ctx
            })
        }).then(function(response){
            if(!response.ok){
                reject(new Error('Stream HTTP ' + response.status));
                return;
            }
            var reader = response.body.getReader();
            var decoder = new TextDecoder();
            var buffer = '';

            function read(){
                reader.read().then(function(result){
                    if(result.done){
                        finishStream();
                        return;
                    }

                    buffer += decoder.decode(result.value, {stream:true});
                    var lines = buffer.split('\n');
                    buffer = lines.pop() || '';

                    for(var i=0; i<lines.length; i++){
                        var line = lines[i].trim();
                        if(!line || line.startsWith('event: ')) continue;

                        if(line.startsWith('data: ')){
                            var data = line.substring(6);
                            if(!data || data === '[DONE]') continue;

                            try {
                                var parsed = JSON.parse(data);
                                if(parsed.error){ reject(new Error(parsed.error)); return; }
                                if(parsed.credits){
                                    finishStream();
                                    resolve({content:fullText, credits:parsed.credits, model:parsed.model||'stream'});
                                    return;
                                }
                            } catch(e){
                                // Token-Text
                                fullText += data;
                                var cursor = aiDiv.querySelector('.ba-stream-cursor');
                                if(cursor){
                                    var span = document.createElement('span');
                                    span.textContent = data;
                                    aiDiv.insertBefore(span, cursor);
                                } else {
                                    aiDiv.textContent += data;
                                }
                                BubbleAgent._scrollToBottom(msgs);
                            }
                        }
                    }
                    read();
                }).catch(reject);
            }

            var _finished = false;
            function finishStream(){
                if(_finished) return;
                _finished = true;
                aiDiv.querySelector('.ba-stream-cursor')?.remove();
                aiDiv.classList.remove('ba-msg-streaming');

                if(fullText){
                    // 1. Markdown rendern
                    var html = typeof renderMarkdown === 'function' ? renderMarkdown(fullText) : fullText;
                    // 2. XSS sanitizen
                    if(typeof sanitizeHtml === 'function') html = sanitizeHtml(html);
                    // 3. ##ACTIONS## parsen → Chips
                    html = parseActions(html);
                    aiDiv.innerHTML = html;
                    BubbleAgent._scrollToBottom(msgs);
                }
                resolve({content: fullText, model:'stream'});
            }

            read();
        }).catch(reject);
    });
}

// ══════════════════════════════════════════
// Send-Pipeline: Stream statt POST
// ══════════════════════════════════════════
var _origSendPipeline = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(!text?.trim() || this._sending) return;

    // Intent-Check (lokale Actions, Commands)
    if(typeof IntentRouter !== 'undefined'){
        var intent = IntentRouter.detect(text);
        if(intent) return _origSendPipeline.call(this, text);
    }

    if(!_streamEnabled) return _origSendPipeline.call(this, text);

    var isHome = this.mode === 'home';
    var input = document.getElementById(isHome ? 'ba-home-input' : 'ba-feat-input');
    if(input){ input.value = ''; if(input.tagName==='TEXTAREA') input.style.height='auto'; }
    var top = document.querySelector('.ba-home-top');
    if(top && isHome) top.classList.add('ba-top-compact');
    if(!isHome && !this.panelOpen) this.togglePanel();

    var msgs = this._getMsgs();
    if(msgs) msgs.innerHTML += '<div class="ba-msg ba-msg-user">' + H.esc(text) + '</div>';
    this._scrollToBottom(msgs);
    this.setState('thinking');
    this._sending = true;

    try {
        var result = await streamMessage(text, msgs);
        this.setState('speaking');
        setTimeout(function(){ BubbleAgent.setState('idle'); }, 1500);
    } catch(err){
        console.warn('[Stream] Fallback to POST:', err.message);
        var streamDiv = msgs?.querySelector('.ba-msg-streaming');
        if(streamDiv) streamDiv.remove();
        this._sending = false;
        _streamEnabled = false;
        return _origSendPipeline.call(this, text);
    }
    this._sending = false;
};

// CSS
var css = document.createElement('style');
css.id = 'ba-stream-css';
css.textContent = [
'.ba-stream-cursor{display:inline-block;width:2px;height:14px;margin-left:1px;animation:ba-blink 0.6s infinite;vertical-align:text-bottom}',
'.dark .ba-stream-cursor{background:rgba(255,255,255,0.6)}',
'body:not(.dark) .ba-stream-cursor{background:rgba(0,0,0,0.4)}',
'@keyframes ba-blink{0%,100%{opacity:1}50%{opacity:0}}',
'.ba-msg-streaming{min-height:20px}',
/* Action Chips (falls core-send-pipeline CSS nicht geladen) */
'.ba-action-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
'.ba-action-chip{padding:6px 14px;border-radius:16px;font-size:12px;font-weight:600;cursor:pointer;border:none;transition:all .15s}',
'.ba-achip-nav{background:rgba(59,130,246,.15);color:#60a5fa}',
'.ba-achip-nav:hover{background:rgba(59,130,246,.25)}',
'.ba-achip-fu{background:rgba(139,92,246,.15);color:#a78bfa}',
'.ba-achip-fu:hover{background:rgba(139,92,246,.25)}',
'body:not(.dark) .ba-achip-nav{background:rgba(59,130,246,.08);color:#2563eb}',
'body:not(.dark) .ba-achip-fu{background:rgba(139,92,246,.08);color:#7c3aed}',
'@media(max-width:640px){.ba-action-chip{padding:5px 10px;font-size:11px}}'
].join('\n');
if(document.getElementById('ba-stream-css')) document.getElementById('ba-stream-css').remove();
document.head.appendChild(css);

// Action-Chip Click-Handler (falls core-send-pipeline nicht geladen)
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ba-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action = chip.dataset.action;
    var target = chip.dataset.target;
    if(action === 'navigate' && target && typeof Router !== 'undefined'){
        Router.navigate(target);
    } else if(target){
        BubbleAgent.send(target);
    }
});

console.log('[Streaming] v1.1 + Actions-Parser');
})();
