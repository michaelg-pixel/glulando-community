/**
 * glulando — Bubble Streaming v1.3
 * v1.3: FIX — IntentRouter middleware (Sound-Hooks) im Streaming-Pfad ausfuehren.
 * v1.2: FIX — ##ACTIONS## wird VOR renderMarkdown extrahiert (## = MD H2 Bug).
 *        Proaktive Konfusions-Erkennung in KI-Antwort.
 * v1.1: Actions-Parser
 * v1.0: SSE Wort-fuer-Wort
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined') return;

var STREAM_URL = (window.__GLULANDO__?.apiBase || '/api/v1') + '/chat/stream';
var _streamEnabled = true;

/**
 * ##ACTIONS## aus Rohtext extrahieren BEVOR Markdown es zerstoert.
 * Gibt {cleanText, chipsHtml} zurueck.
 */
function extractActions(rawText){
    var chipsHtml = '';
    var patterns = [
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*##ACTIONS##/g,
        /##ACTIONS##\s*(\[[\s\S]*?\])\s*$/gm,
    ];
    var clean = rawText;
    for(var i=0; i<patterns.length; i++){
        clean = clean.replace(patterns[i], function(match, json){
            try {
                var actions = JSON.parse(json);
                if(!Array.isArray(actions)||!actions.length) return '';
                chipsHtml = '<div class="ba-action-chips">' + actions.map(function(a){
                    var cls = a.action==='navigate'?'ba-achip-nav':'ba-achip-fu';
                    var label = (a.label||'Weiter').replace(/</g,'&lt;');
                    var target = (a.target||'').replace(/"/g,'&quot;');
                    return '<button class="ba-action-chip '+cls+'" data-action="'+(a.action||'followup')+'" data-target="'+target+'">'+label+'</button>';
                }).join('') + '</div>';
                return '';
            } catch(e){ return ''; }
        });
    }
    return { cleanText: clean.trim(), chipsHtml: chipsHtml };
}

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
            body: JSON.stringify({ message: text, agent: 'coach', context: ctx })
        }).then(function(response){
            if(!response.ok){ reject(new Error('Stream HTTP '+response.status)); return; }
            var reader = response.body.getReader();
            var decoder = new TextDecoder();
            var buffer = '';

            function read(){
                reader.read().then(function(result){
                    if(result.done){ finishStream(); return; }
                    buffer += decoder.decode(result.value, {stream:true});
                    var lines = buffer.split('\n');
                    buffer = lines.pop() || '';

                    for(var i=0; i<lines.length; i++){
                        var line = lines[i].trim();
                        if(!line || line.startsWith('event: ')) continue;
                        if(!line.startsWith('data: ')) continue;
                        var data = line.substring(6);
                        if(!data || data==='[DONE]') continue;

                        try {
                            var parsed = JSON.parse(data);
                            if(parsed.error){ reject(new Error(parsed.error)); return; }
                            if(parsed.credits){ finishStream(); resolve({content:fullText,credits:parsed.credits,model:parsed.model||'stream'}); return; }
                        } catch(e){
                            fullText += data;
                            // Waehrend des Streams: ##ACTIONS## nicht anzeigen
                            if(fullText.indexOf('##ACTIONS##') === -1){
                                var cursor = aiDiv.querySelector('.ba-stream-cursor');
                                if(cursor){
                                    var span = document.createElement('span');
                                    span.textContent = data;
                                    aiDiv.insertBefore(span, cursor);
                                }
                            }
                            BubbleAgent._scrollToBottom(msgs);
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
                    // REIHENFOLGE WICHTIG:
                    // 1. ##ACTIONS## aus Rohtext extrahieren (VOR Markdown!)
                    var extracted = extractActions(fullText);
                    // 2. Sauberen Text durch Markdown rendern
                    var html = typeof renderMarkdown === 'function'
                        ? renderMarkdown(extracted.cleanText)
                        : extracted.cleanText;
                    // 3. XSS sanitizen
                    if(typeof sanitizeHtml === 'function') html = sanitizeHtml(html);
                    // 4. Action-Chips anhaengen
                    html += extracted.chipsHtml;
                    aiDiv.innerHTML = html;
                    BubbleAgent._scrollToBottom(msgs);
                }
                resolve({content:fullText, model:'stream'});
            }

            read();
        }).catch(reject);
    });
}

// Send-Pipeline
var _origSendPipeline = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(!text?.trim()||this._sending) return;
    if(typeof IntentRouter!=='undefined'){
        var intent = IntentRouter.detect(text);
        if(intent) return _origSendPipeline.call(this, text);
    }
    if(!_streamEnabled) return _origSendPipeline.call(this, text);

    var isHome = this.mode==='home';
    var input = document.getElementById(isHome?'ba-home-input':'ba-feat-input');
    if(input){ input.value=''; if(input.tagName==='TEXTAREA') input.style.height='auto'; }
    var top = document.querySelector('.ba-home-top');
    if(top&&isHome) top.classList.add('ba-top-compact');
    if(!isHome&&!this.panelOpen) this.togglePanel();

    var msgs = this._getMsgs();
    if(msgs) msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
    this._scrollToBottom(msgs);

    // v1.3: Middleware BEFORE (triggert Sound-Hooks wie BubbleSound.play('send'))
    if(typeof IntentRouter!=='undefined'){
        IntentRouter.runMiddleware('before', text, {page:location.pathname});
    }

    this.setState('thinking');
    this._sending = true;

    try {
        var result = await streamMessage(text, msgs);
        this.setState('speaking');

        // v1.3: Middleware AFTER (triggert Sound-Hooks wie BubbleSound.play('receive'))
        if(typeof IntentRouter!=='undefined'){
            IntentRouter.runMiddleware('after', text, {response:{message:result?.content||''}});
        }

        setTimeout(function(){ BubbleAgent.setState('idle'); },1500);
    } catch(err){
        console.warn('[Stream] Fallback:', err.message);
        msgs?.querySelector('.ba-msg-streaming')?.remove();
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
'.ba-stream-cursor{display:inline-block;width:2px;height:14px;margin-left:1px;animation:ba-blink .6s infinite;vertical-align:text-bottom}',
'.dark .ba-stream-cursor{background:rgba(255,255,255,.6)}',
'body:not(.dark) .ba-stream-cursor{background:rgba(0,0,0,.4)}',
'@keyframes ba-blink{0%,100%{opacity:1}50%{opacity:0}}',
'.ba-msg-streaming{min-height:20px}',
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

document.addEventListener('click', function(e){
    var chip = e.target.closest('.ba-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action=chip.dataset.action, target=chip.dataset.target;
    if(action==='navigate'&&target&&typeof Router!=='undefined') Router.navigate(target);
    else if(target) BubbleAgent.send(target);
});

console.log('[Streaming] v1.3 — Middleware/Sound-Hooks im Stream-Pfad');
})();
