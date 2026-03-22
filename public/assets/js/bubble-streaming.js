/**
 * glulando — Bubble Streaming v1.0
 * #1 Streaming-Antworten: Wort fuer Wort via SSE (Server-Sent Events)
 * Nutzt bestehenden /api/v1/chat/stream Endpoint.
 * Fallback auf /bubble/message wenn Stream fehlschlaegt.
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined') return;

var STREAM_URL = (window.__GLULANDO__?.apiBase || '/api/v1') + '/chat/stream';
var _streamEnabled = true;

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
                        // Stream fertig
                        aiDiv.querySelector('.ba-stream-cursor')?.remove();
                        aiDiv.classList.remove('ba-msg-streaming');
                        // Markdown rendern wenn vorhanden
                        if(fullText && typeof renderMarkdown === 'function'){
                            var html = renderMarkdown(fullText);
                            if(typeof sanitizeHtml === 'function') html = sanitizeHtml(html);
                            aiDiv.innerHTML = html;
                        }
                        resolve({content: fullText, model:'stream'});
                        return;
                    }

                    buffer += decoder.decode(result.value, {stream:true});
                    var lines = buffer.split('\n');
                    buffer = lines.pop() || '';

                    for(var i=0; i<lines.length; i++){
                        var line = lines[i].trim();
                        if(!line) continue;

                        if(line.startsWith('event: ')){
                            var eventType = line.substring(7).trim();
                            // Naechste Zeile ist data
                            continue;
                        }

                        if(line.startsWith('data: ')){
                            var data = line.substring(6);

                            // Token Event
                            if(data && data !== '[DONE]'){
                                try {
                                    var parsed = JSON.parse(data);
                                    if(parsed.error){
                                        reject(new Error(parsed.error));
                                        return;
                                    }
                                    // done event mit Credits
                                    if(parsed.credits){
                                        resolve({content:fullText, credits:parsed.credits, model:parsed.model||'stream'});
                                        return;
                                    }
                                } catch(e){
                                    // Nicht JSON → ist ein Token-Text
                                    fullText += data;
                                    // Cursor vor dem neuen Text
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
                    }

                    read(); // Weiter lesen
                }).catch(function(err){
                    reject(err);
                });
            }
            read();
        }).catch(function(err){
            reject(err);
        });
    });
}

// ══════════════════════════════════════════
// Send-Pipeline patchen: Stream statt POST
// ══════════════════════════════════════════
var _origSendPipeline = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(!text?.trim() || this._sending) return;

    // Intent-Check zuerst (lokale Actions, Commands etc.)
    if(typeof IntentRouter !== 'undefined'){
        var intent = IntentRouter.detect(text);
        if(intent){
            // IntentRouter handled → nicht streamen
            return _origSendPipeline.call(this, text);
        }
    }

    // Kein Intent → KI-Call mit Streaming
    if(!_streamEnabled) return _origSendPipeline.call(this, text);

    var isHome = this.mode === 'home';
    var input = document.getElementById(isHome ? 'ba-home-input' : 'ba-feat-input');
    if(input) input.value = '';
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

        // Message speichern (Stream-Endpoint macht das serverseitig)
        // Credits-Update
        if(result.credits){
            // Optional: Credit-Anzeige aktualisieren
        }
    } catch(err){
        console.warn('[Stream] Fallback to POST:', err.message);
        // Streaming-Div entfernen
        var streamDiv = msgs?.querySelector('.ba-msg-streaming');
        if(streamDiv) streamDiv.remove();
        // Fallback: normaler POST
        this._sending = false;
        _streamEnabled = false; // Fuer diese Session deaktivieren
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
'.ba-msg-streaming{min-height:20px}'
].join('\n');
if(document.getElementById('ba-stream-css')) document.getElementById('ba-stream-css').remove();
document.head.appendChild(css);

console.log('[Streaming] SSE Wort-fuer-Wort aktiviert');
})();
