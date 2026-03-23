/**
 * bubble-session-summary.js v1.0
 * Feature 5: Session-Zusammenfassung nach >5 Nachrichten.
 * Bietet Chip an → generiert Summary → speichert als Memory.
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined') return;

var MIN_MSGS    = 5;   // ab dieser Anzahl AI-Messages wird Chip angeboten
var _offered    = false;
var _summaryEl  = null;

function countAiMessages(){
    var msgs = document.getElementById('ba-home-messages') || document.getElementById('ba-panel-msgs');
    if(!msgs) return 0;
    return msgs.querySelectorAll('.ba-msg-ai:not(.ba-typing)').length;
}

function showSummaryChip(){
    if(_offered) return;
    _offered = true;

    var msgs = document.getElementById('ba-home-messages') || document.getElementById('ba-panel-msgs');
    if(!msgs) return;

    var chip = document.createElement('div');
    chip.className = 'bss-offer';
    chip.id = 'bss-offer';
    chip.innerHTML = '<span class="bss-icon">📝</span><span class="bss-label">Was haben wir heute erarbeitet?</span><button class="bss-btn">Zusammenfassen</button><button class="bss-skip">✕</button>';
    msgs.appendChild(chip);
    BubbleAgent._scrollToBottom?.(msgs);

    chip.querySelector('.bss-btn').addEventListener('click', function(){
        chip.remove();
        generateSummary();
    });
    chip.querySelector('.bss-skip').addEventListener('click', function(){
        chip.style.opacity = '0';
        setTimeout(function(){ chip.remove(); }, 250);
    });
}

async function generateSummary(){
    var msgs = document.getElementById('ba-home-messages') || document.getElementById('ba-panel-msgs');
    if(!msgs) return;

    // Typing-Indicator
    var typing = document.createElement('div');
    typing.className = 'ba-msg ba-msg-ai ba-typing';
    typing.innerHTML = '<span></span><span></span><span></span><em class="bss-hint">Erstelle Zusammenfassung\u2026</em>';
    msgs.appendChild(typing);
    BubbleAgent._scrollToBottom?.(msgs);

    try {
        var res = await API.post('/bubble/message', {
            message: 'Fasse in 3-5 klaren Stichpunkten zusammen, was ich in diesem Chat-Gespräch heute gelernt oder erarbeitet habe. Format: Stichpunkte mit Emoji. Dann füge automatisch [MEMORY:session_summary:heute] hinzu.',
            context: { type: 'session_summary', no_chips: true }
        });
        typing.remove();

        if(res?.message){
            var summaryEl = document.createElement('div');
            summaryEl.className = 'ba-msg ba-msg-ai bss-summary';
            summaryEl.innerHTML = (typeof renderBubbleMessage === 'function' ? renderBubbleMessage(res.message) : res.message);
            msgs.appendChild(summaryEl);
            _summaryEl = summaryEl;
            BubbleAgent._scrollToBottom?.(msgs);

            // "Nochmal zusammenfassen"-Chip
            var again = document.createElement('button');
            again.className = 'bss-again-btn';
            again.textContent = '🔄 Neue Session starten';
            again.addEventListener('click', function(){
                _offered = false;
                again.remove();
            });
            summaryEl.appendChild(again);
        }
    } catch(e){
        typing.remove();
    }
}

// Nach jeder gesendeten Nachricht pruefen
var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    await _origSend.call(this, text);
    setTimeout(function(){
        if(!_offered && countAiMessages() >= MIN_MSGS){
            showSummaryChip();
        }
    }, 1200);
};

// CSS
var s = document.createElement('style');
s.id = 'bss-css';
s.textContent = [
'.bss-offer{display:flex;align-items:center;gap:8px;padding:10px 14px;margin:8px 0;border-radius:12px;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);font-size:13px}',
'.dark .bss-offer,.bss-offer{color:#fde68a}',
'body.light .bss-offer{background:rgba(245,158,11,.08);color:#92400e}',
'.bss-icon{font-size:18px;flex-shrink:0}',
'.bss-label{flex:1;font-size:12px}',
'.bss-btn{background:rgba(245,158,11,.8);color:#000;border:none;padding:5px 12px;border-radius:8px;font-size:11px;font-weight:700;cursor:pointer;white-space:nowrap}',
'.bss-btn:hover{background:#f59e0b}',
'.bss-skip{background:none;border:none;color:rgba(255,255,255,.3);cursor:pointer;font-size:14px;padding:2px 4px;flex-shrink:0}',
'body.light .bss-skip{color:rgba(0,0,0,.25)}',
'.bss-summary{border-left:3px solid #f59e0b!important;background:rgba(245,158,11,.06)!important}',
'.bss-hint{font-size:11px;opacity:.55;font-style:italic;margin-left:6px;vertical-align:middle}',
'.bss-again-btn{display:inline-block;margin-top:10px;padding:5px 12px;border-radius:10px;font-size:11px;font-weight:600;cursor:pointer;border:1px solid rgba(255,255,255,.2);background:transparent;color:rgba(255,255,255,.5);transition:all .15s}',
'.bss-again-btn:hover{background:rgba(255,255,255,.1);color:rgba(255,255,255,.8)}',
'body.light .bss-again-btn{color:rgba(0,0,0,.35);border-color:rgba(0,0,0,.15)}',
].join('\n');
if(!document.getElementById('bss-css')) document.head.appendChild(s);

console.log('[SessionSummary] v1.0 — Zusammenfassung ab 5 Messages');
})();
