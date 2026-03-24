/**
 * glulando — Bubble Streaming v1.6
 * v1.6: FIX doppelter Text — data-Attribut statt Klasse zum Finden des Stream-Div.
 *       FIX vertikaler Text — white-space:normal statt pre-wrap.
 *       FIX User-Nachricht wird bei Fallback nicht doppelt angezeigt.
 * v1.5: einzelner span mit textContent statt viele TextNodes
 * v1.3: IntentRouter middleware
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined') return;

var STREAM_URL = (window.__GLULANDO__?.apiBase || '/api/v1') + '/chat/stream';
var _streamEnabled = true;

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
        // v1.6: data-Attribut fuer sicheres Auffinden (auch nach finishStream)
        aiDiv.dataset.streamActive = '1';

        var textSpan = document.createElement('span');
        textSpan.className = 'ba-stream-text';
        aiDiv.appendChild(textSpan);

        var cursor = document.createElement('span');
        cursor.className = 'ba-stream-cursor';
        aiDiv.appendChild(cursor);

        msgs.appendChild(aiDiv);
        BubbleAgent._scrollToBottom(msgs);

        var fullText = '';
        var displayText = '';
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
                            if(fullText.indexOf('##ACTIONS##') === -1){
                                displayText += data;
                                textSpan.textContent = displayText;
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
                cursor.remove();
                aiDiv.classList.remove('ba-msg-streaming');
                // v1.6: data-Attribut entfernen nach erfolgreichem Finish
                delete aiDiv.dataset.streamActive;

                if(fullText){
                    var extracted = extractActions(fullText);
                    var html = typeof renderBubbleMessage === 'function'
                        ? renderBubbleMessage(fullText)
                        : (typeof renderMarkdown === 'function'
                            ? renderMarkdown(extracted.cleanText) + extracted.chipsHtml
                            : extracted.cleanText + extracted.chipsHtml);
                    if(typeof sanitizeHtml === 'function') html = sanitizeHtml(html);
                    aiDiv.innerHTML = html;
                    BubbleAgent._scrollToBottom(msgs);
                }
                resolve({content:fullText, model:'stream'});
            }

            read();
        }).catch(reject);
    });
}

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
    // v1.6: User-Nachricht mit data-Attribut markieren
    var userDiv = document.createElement('div');
    userDiv.className = 'ba-msg ba-msg-user';
    userDiv.dataset.streamUserMsg = '1';
    userDiv.textContent = text;
    if(msgs) msgs.appendChild(userDiv);
    this._scrollToBottom(msgs);

    if(typeof IntentRouter!=='undefined'){
        IntentRouter.runMiddleware('before', text, {page:location.pathname});
    }

    this.setState('thinking');
    this._sending = true;

    try {
        var result = await streamMessage(text, msgs);
        this.setState('speaking');
        // v1.6: data-Attribut von User-Nachricht entfernen nach Erfolg
        delete userDiv.dataset.streamUserMsg;
        if(typeof IntentRouter!=='undefined'){
            IntentRouter.runMiddleware('after', text, {response:{message:result?.content||''}});
        }
        setTimeout(function(){ BubbleAgent.setState('idle'); },1500);
    } catch(err){
        console.warn('[Stream] Fallback:', err.message);
        // v1.6: Stream-Div UND User-Nachricht entfernen via data-Attribut
        if(msgs){
            var streamDiv = msgs.querySelector('[data-stream-active]');
            if(streamDiv) streamDiv.remove();
            var streamUser = msgs.querySelector('[data-stream-user-msg]');
            if(streamUser) streamUser.remove();
        }
        this._sending = false;
        _streamEnabled = false;
        return _origSendPipeline.call(this, text);
    }
    this._sending = false;
};

// v1.6: CSS — white-space:normal statt pre-wrap (behebt vertikalen Text)
var css = document.createElement('style');
css.id = 'ba-stream-css';
css.textContent = [
'.ba-stream-text{white-space:normal;word-break:break-word;line-height:1.5}',
'.ba-stream-cursor{display:inline-block;width:2px;height:14px;margin-left:1px;animation:ba-blink .6s infinite;vertical-align:text-bottom}',
'.dark .ba-stream-cursor{background:rgba(255,255,255,.6)}',
'body:not(.dark) .ba-stream-cursor{background:rgba(0,0,0,.4)}',
'@keyframes ba-blink{0%,100%{opacity:1}50%{opacity:0}}',
'.ba-msg-streaming{min-height:20px;max-width:88%!important;align-self:flex-start!important}',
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

})();
