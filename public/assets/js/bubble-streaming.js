/**
 * glulando — Bubble Streaming v2.0
 * v2.0: KOMPLETT-FIX vertikaler Text + doppelter Text.
 *       Root Cause: align-self:flex-start in column-flex = width:auto.
 *       Streaming-Div bekommt sofort width:80%.
 *       finishStream() ersetzt NUR den Inhalt, nicht das ganze Element.
 *       Kein Fallback mehr auf non-stream (eliminiert Double-Send).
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

/**
 * Kern: Stream-Nachricht anzeigen.
 * Das aiDiv bekommt sofort eine feste Breite (CSS-Klasse),
 * damit kein vertikaler Text entsteht.
 */
async function streamMessage(text, msgs){
    return new Promise(function(resolve, reject){
        var aiDiv = document.createElement('div');
        aiDiv.className = 'ba-msg ba-msg-ai ba-msg-streaming';

        var textEl = document.createElement('div');
        textEl.className = 'ba-stream-block';
        aiDiv.appendChild(textEl);

        var cursor = document.createElement('span');
        cursor.className = 'ba-stream-cursor';
        textEl.appendChild(cursor);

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
                            // Zeige nur den sichtbaren Text (ohne ##ACTIONS##)
                            if(fullText.indexOf('##ACTIONS##') === -1){
                                textEl.firstChild.textContent = fullText;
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

// Override: BubbleAgent.send mit Streaming
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(!text?.trim()||this._sending) return;

    // Intent-Check: bei lokalen Intents den Original-Handler nutzen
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
        // Kein Fallback auf non-stream — Fehler wird im aiDiv angezeigt
        this.setState('idle');
    }
    this._sending = false;
};

// CSS v2.0
var css = document.createElement('style');
css.id = 'ba-stream-css';
css.textContent = [
/* v2.0: Streaming-Div bekommt sofort volle Breite */
'.ba-msg-streaming{width:80%;max-width:88%;min-width:180px}',
/* Block-Element fuer Text — kein inline shrink */
'.ba-stream-block{display:block;line-height:1.6;min-height:18px}',
/* Text-Node als erstes Kind — normaler Textfluss */
'.ba-stream-block .ba-stream-cursor{display:inline-block;width:2px;height:14px;margin-left:2px;vertical-align:text-bottom;animation:ba-blink .6s infinite}',
'.dark .ba-stream-cursor{background:rgba(255,255,255,.5)}',
'body:not(.dark) .ba-stream-cursor{background:rgba(0,0,0,.3)}',
'@keyframes ba-blink{0%,100%{opacity:1}50%{opacity:0}}',
'@media(max-width:640px){.ba-msg-streaming{width:85%;min-width:140px}}'
].join('\n');
if(document.getElementById('ba-stream-css')) document.getElementById('ba-stream-css').remove();
document.head.appendChild(css);

// Action-Chip Clicks
document.addEventListener('click', function(e){
    var chip = e.target.closest('.ba-action-chip');
    if(!chip) return;
    e.stopPropagation();
    var action=chip.dataset.action, target=chip.dataset.target;
    if(action==='navigate'&&target&&typeof Router!=='undefined') Router.navigate(target);
    else if(target) BubbleAgent.send(target);
});

})();
