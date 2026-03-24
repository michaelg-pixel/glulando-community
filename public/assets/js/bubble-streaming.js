/**
 * glulando — Bubble Streaming v2.1
 * v2.1: FINAL FIX — Text-Node VOR Cursor erstellt (textNode.nodeValue).
 *       v2.0 Bug: textEl.firstChild war der CURSOR-SPAN (width:2px)
 *       → Text wurde in 2px Span gequetscht → vertikaler Text.
 *       Fix: Expliziter TextNode + Referenz, Cursor DANACH.
 *       Kein Fallback auf non-stream (kein doppelter Text).
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined') return;

var STREAM_URL = (window.__GLULANDO__?.apiBase || '/api/v1') + '/chat/stream';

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

        // v2.1: Expliziter TextNode ZUERST, dann Cursor DANACH
        var textNode = document.createTextNode('');
        aiDiv.appendChild(textNode);

        var cursor = document.createElement('span');
        cursor.className = 'ba-stream-cursor';
        aiDiv.appendChild(cursor);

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
            if(!response.ok){
                aiDiv.innerHTML = '<span style="opacity:.5">Fehler ('+response.status+')</span>';
                aiDiv.classList.remove('ba-msg-streaming');
                reject(new Error('HTTP '+response.status));
                return;
            }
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
                            if(parsed.error){
                                aiDiv.innerHTML = '<span style="opacity:.5">'+parsed.error+'</span>';
                                aiDiv.classList.remove('ba-msg-streaming');
                                reject(new Error(parsed.error));
                                return;
                            }
                            if(parsed.credits){
                                finishStream();
                                resolve({content:fullText, credits:parsed.credits, model:parsed.model||'stream'});
                                return;
                            }
                        } catch(e){
                            fullText += data;
                            // v2.1: TextNode updaten — NICHT den Cursor-Span!
                            if(fullText.indexOf('##ACTIONS##') === -1){
                                textNode.nodeValue = fullText;
                            }
                            BubbleAgent._scrollToBottom(msgs);
                        }
                    }
                    read();
                }).catch(function(err){
                    finishStream();
                    resolve({content:fullText, model:'stream'});
                });
            }

            var _finished = false;
            function finishStream(){
                if(_finished) return;
                _finished = true;
                aiDiv.classList.remove('ba-msg-streaming');
                // v2.1: ba-enhanced entfernen damit bubble-chat-enhance.js Header neu setzt
                aiDiv.classList.remove('ba-enhanced');

                if(fullText){
                    var html = typeof renderBubbleMessage === 'function'
                        ? renderBubbleMessage(fullText)
                        : fullText;
                    aiDiv.innerHTML = html;
                } else {
                    aiDiv.innerHTML = '<span style="opacity:.5">Keine Antwort.</span>';
                }
                BubbleAgent._scrollToBottom(msgs);
                resolve({content:fullText, model:'stream'});
            }

            read();
        }).catch(function(err){
            aiDiv.innerHTML = '<span style="opacity:.5">Verbindungsfehler.</span>';
            aiDiv.classList.remove('ba-msg-streaming');
            reject(err);
        });
    });
}

var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(!text?.trim()||this._sending) return;

    if(typeof IntentRouter!=='undefined'){
        var intent = IntentRouter.detect(text);
        if(intent) return _origSend.call(this, text);
    }

    var isHome = this.mode==='home';
    var input = document.getElementById(isHome?'ba-home-input':'ba-feat-input');
    if(input){ input.value=''; if(input.tagName==='TEXTAREA') input.style.height='auto'; }
    var top = document.querySelector('.ba-home-top');
    if(top&&isHome) top.classList.add('ba-top-compact');
    if(!isHome&&!this.panelOpen) this.togglePanel();

    var msgs = this._getMsgs();
    if(msgs){
        var ud = document.createElement('div');
        ud.className = 'ba-msg ba-msg-user';
        ud.textContent = text;
        msgs.appendChild(ud);
    }
    this._scrollToBottom(msgs);

    if(typeof IntentRouter!=='undefined'){
        IntentRouter.runMiddleware('before', text, {page:location.pathname});
    }

    this.setState('thinking');
    this._sending = true;

    try {
        var result = await streamMessage(text, msgs);
        this.setState('speaking');
        if(typeof IntentRouter!=='undefined'){
            IntentRouter.runMiddleware('after', text, {response:{message:result?.content||''}});
        }
        setTimeout(function(){ BubbleAgent.setState('idle'); },1500);
    } catch(err){
        console.warn('[Stream] Error:', err.message);
        this.setState('idle');
    }
    this._sending = false;
};

// CSS v2.1
var css = document.createElement('style');
css.id = 'ba-stream-css';
css.textContent = [
'.ba-msg-streaming{width:80%;max-width:88%;min-width:180px}',
'.ba-stream-cursor{display:inline-block;width:2px;height:14px;margin-left:2px;vertical-align:text-bottom;animation:ba-blink .6s infinite}',
'.dark .ba-stream-cursor{background:rgba(255,255,255,.5)}',
'body:not(.dark) .ba-stream-cursor{background:rgba(0,0,0,.3)}',
'@keyframes ba-blink{0%,100%{opacity:1}50%{opacity:0}}',
'@media(max-width:640px){.ba-msg-streaming{width:85%;min-width:140px}}'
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
