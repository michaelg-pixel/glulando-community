/**
 * glulando — Bubble Security Layer v1.0
 * #6  XSS-Sanitizer fuer KI-Antworten
 * #7  Client-Side Rate-Limiting (max 1 Msg/2s)
 * #8  Delete-Bestaetigung vor destruktiven Aktionen
 * #10 Input-Zeichen-Counter (5000 max)
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// ══════════════════════════════════════════
// #6 XSS SANITIZER
// ══════════════════════════════════════════
var DANGEROUS_TAGS = /&lt;\s*\/?\s*(script|iframe|object|embed|form|input|button|link|meta|base|applet|svg\s+on|img\s+on)/gi;
var EVENT_ATTRS = /\s(on\w+)\s*=\s*["'][^"']*["']/gi;
var JS_URLS = /(?:javascript|data|vbscript)\s*:/gi;

window.sanitizeHtml = function(html){
    if(!html || typeof html !== 'string') return '';
    // Script tags komplett entfernen
    html = html.replace(/<script[\s\S]*?<\/script>/gi, '');
    html = html.replace(/<script[^>]*>/gi, '');
    // Iframe, object, embed entfernen
    html = html.replace(/<(iframe|object|embed|applet|form|input|button)[^>]*>[\s\S]*?<\/\1>/gi, '');
    html = html.replace(/<(iframe|object|embed|applet|form|input|button)[^>]*\/?>/gi, '');
    // Event-Handler entfernen (onclick, onerror etc.)
    html = html.replace(EVENT_ATTRS, '');
    // javascript: URLs entfernen
    html = html.replace(/href\s*=\s*["']javascript:[^"']*["']/gi, 'href="#"');
    html = html.replace(/src\s*=\s*["'](?:javascript|data):[^"']*["']/gi, 'src=""');
    // SVG mit Event-Handlers
    html = html.replace(/<svg[^>]*on\w+[^>]*>/gi, '<svg>');
    return html;
};

// Patch renderMarkdown falls vorhanden
if(typeof window.renderMarkdown === 'function'){
    var _origMD = window.renderMarkdown;
    window.renderMarkdown = function(text){
        var html = _origMD(text);
        return sanitizeHtml(html);
    };
}

// Fallback: MutationObserver fuer alle KI-Nachrichten
var _xssObs = new MutationObserver(function(muts){
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var n = muts[i].addedNodes[j];
            if(n.nodeType !== 1) continue;
            if(n.classList?.contains('ba-msg-ai')){
                // Gefaehrliche Elemente entfernen
                n.querySelectorAll('script,iframe,object,embed,form').forEach(function(el){ el.remove(); });
                // Event-Handler entfernen
                n.querySelectorAll('*').forEach(function(el){
                    var attrs = el.attributes;
                    for(var k=attrs.length-1; k>=0; k--){
                        if(attrs[k].name.startsWith('on')) el.removeAttribute(attrs[k].name);
                    }
                });
            }
        }
    }
});
_xssObs.observe(document.body, {childList:true, subtree:true});

// ══════════════════════════════════════════
// #7 CLIENT-SIDE RATE LIMITING
// ══════════════════════════════════════════
var _lastSendTime = 0;
var _sendCount = 0;
var _sendWindow = Date.now();
var RATE_LIMIT_MS = 2000;   // Min 2s zwischen Messages
var RATE_LIMIT_MAX = 15;    // Max 15 Messages pro Minute
var RATE_LIMIT_WINDOW = 60000;

if(typeof IntentRouter !== 'undefined'){
    IntentRouter.onSend('before', function(text){
        var now = Date.now();
        // Reset Fenster
        if(now - _sendWindow > RATE_LIMIT_WINDOW){
            _sendCount = 0;
            _sendWindow = now;
        }
        // Zu schnell?
        if(now - _lastSendTime < RATE_LIMIT_MS){
            if(typeof Toast !== 'undefined') Toast.info('Einen Moment bitte...');
            return false; // Blockiert
        }
        // Zu viele?
        if(_sendCount >= RATE_LIMIT_MAX){
            if(typeof Toast !== 'undefined') Toast.error('Max ' + RATE_LIMIT_MAX + ' Nachrichten/Minute');
            return false;
        }
        _lastSendTime = now;
        _sendCount++;
        return text;
    });
}

// ══════════════════════════════════════════
// #8 DELETE-BESTAETIGUNG
// ══════════════════════════════════════════
window.confirmDelete = function(msg, onConfirm, onCancel){
    // Inline-Bestaetigung im Chat statt Browser-Alert
    var msgs = BubbleAgent._getMsgs();
    if(!msgs){ if(confirm(msg)) onConfirm(); return; }
    var div = document.createElement('div');
    div.className = 'ba-msg ba-msg-ai ba-confirm-msg';
    div.innerHTML = '<div style="margin-bottom:8px;font-size:13px">' + msg + '</div>' +
        '<div style="display:flex;gap:8px">' +
        '<button class="ba-confirm-yes" style="flex:1;padding:8px;border-radius:8px;border:none;background:#ef4444;color:#fff;font-weight:600;font-size:12px;cursor:pointer">Ja, l&ouml;schen</button>' +
        '<button class="ba-confirm-no" style="flex:1;padding:8px;border-radius:8px;border:none;font-weight:600;font-size:12px;cursor:pointer">Abbrechen</button></div>';
    msgs.appendChild(div);
    BubbleAgent._scrollToBottom(msgs);

    div.querySelector('.ba-confirm-yes').addEventListener('click', function(){
        div.remove();
        if(onConfirm) onConfirm();
    });
    div.querySelector('.ba-confirm-no').addEventListener('click', function(){
        div.remove();
        if(onCancel) onCancel();
        else {
            var m = BubbleAgent._getMsgs();
            if(m){ m.innerHTML += '<div class="ba-msg ba-msg-ai" style="opacity:.6;font-size:12px">Abgebrochen.</div>'; }
        }
    });
};

// ══════════════════════════════════════════
// #10 INPUT-ZEICHEN-COUNTER
// ══════════════════════════════════════════
function addCharCounter(inputId, max){
    var input = document.getElementById(inputId);
    if(!input || document.getElementById(inputId+'-counter')) return;
    var counter = document.createElement('div');
    counter.id = inputId + '-counter';
    counter.className = 'ba-char-counter';
    input.parentElement.style.position = 'relative';
    input.parentElement.appendChild(counter);

    function update(){
        var len = (input.value || input.textContent || '').length;
        counter.textContent = len > (max * 0.7) ? len + '/' + max : '';
        counter.style.color = len > max ? '#ef4444' : len > max*0.9 ? '#eab308' : 'rgba(255,255,255,0.3)';
        if(len > max){
            input.value = input.value.substring(0, max);
            if(typeof Toast !== 'undefined') Toast.info('Max ' + max + ' Zeichen');
        }
    }
    input.addEventListener('input', update);
    input.addEventListener('keyup', update);
}

var _origBHE2 = BubbleAgent.bindHomeEvents;
BubbleAgent.bindHomeEvents = function(){
    _origBHE2.call(this);
    setTimeout(function(){ addCharCounter('ba-home-input', 5000); }, 100);
};

// CSS
var css = document.createElement('style');
css.id = 'ba-security-css';
css.textContent = [
'.ba-char-counter{position:absolute;right:90px;bottom:12px;font-size:10px;pointer-events:none;transition:color .2s}',
'body:not(.dark) .ba-char-counter{color:rgba(0,0,0,0.3)}',
'.ba-confirm-msg{border:1px solid rgba(239,68,68,0.3)!important}',
'.dark .ba-confirm-no{background:rgba(255,255,255,0.1);color:#e2e8f0}',
'body:not(.dark) .ba-confirm-no{background:#f1f5f9;color:#475569}',
'@media(max-width:640px){.ba-char-counter{right:80px;font-size:9px}}'
].join('\n');
if(document.getElementById('ba-security-css')) document.getElementById('ba-security-css').remove();
document.head.appendChild(css);

console.log('[Security] XSS + RateLimit + DeleteConfirm + CharCounter');
})();
