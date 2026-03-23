/**
 * bubble-pin-answer.js v1.0
 * Feature 10: "Merken"-Quick-Action — KI-Antwort mit einem Tap in Wissensbasis speichern.
 * Feature 2: 👍/👎 Feedback-Buttons mit Lern-Loop
 */
(function(){
if(typeof BubbleAgent==='undefined'||typeof API==='undefined') return;

var PIN_SVG     = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>';
var THUMB_UP    = '👍';
var THUMB_DOWN  = '👎';

// ── Feature 2: Feedback-Buttons ──────────────────────────

function addFeedbackBar(msgEl, msgId){
    if(msgEl.dataset.fbDone || !msgId) return;
    msgEl.dataset.fbDone = '1';

    var bar = document.createElement('div');
    bar.className = 'bpa-feedback-bar';
    bar.innerHTML = [
        '<button class="bpa-thumb bpa-up" data-val="up" title="Hilfreich">'+THUMB_UP+'</button>',
        '<button class="bpa-thumb bpa-dn" data-val="down" title="Nicht hilfreich">'+THUMB_DOWN+'</button>',
        '<button class="bpa-pin" title="In Wissensbasis merken">'+PIN_SVG+'</button>',
    ].join('');
    msgEl.appendChild(bar);

    // Thumbs Up
    bar.querySelector('.bpa-up').addEventListener('click', function(e){
        e.stopPropagation();
        submitFeedback(msgId, 'up', null, bar);
    });

    // Thumbs Down → Folgefrage
    bar.querySelector('.bpa-dn').addEventListener('click', function(e){
        e.stopPropagation();
        showFeedbackFollowUp(msgEl, msgId, bar);
    });

    // Pin → Wissensbasis
    bar.querySelector('.bpa-pin').addEventListener('click', function(e){
        e.stopPropagation();
        pinToKnowledge(msgEl, msgId, bar.querySelector('.bpa-pin'));
    });
}

async function submitFeedback(msgId, rating, comment, barEl){
    try {
        await API.post('/bubble/feedback', { message_id: msgId, rating: rating, comment: comment || null });
    } catch(_){}

    if(barEl){
        barEl.innerHTML = rating === 'up'
            ? '<span class="bpa-done">✅ Danke!</span>'
            : '<span class="bpa-done">📚 Notiert — ich lerne daraus!</span>';
        setTimeout(function(){ barEl.style.opacity='0'; setTimeout(function(){ barEl?.remove(); }, 400); }, 2500);
    }
}

function showFeedbackFollowUp(msgEl, msgId, barEl){
    barEl.innerHTML = [
        '<span class="bpa-ask">Was hat nicht geholfen?</span>',
        '<div class="bpa-options">',
        '<button class="bpa-opt" data-reason="zu_lang">Zu lang</button>',
        '<button class="bpa-opt" data-reason="falsch">Falsch/ungenau</button>',
        '<button class="bpa-opt" data-reason="unklar">Zu unklar</button>',
        '<button class="bpa-opt" data-reason="unrelevant">Nicht relevant</button>',
        '</div>',
    ].join('');
    barEl.querySelectorAll('.bpa-opt').forEach(function(btn){
        btn.addEventListener('click', function(e){
            e.stopPropagation();
            submitFeedback(msgId, 'down', btn.dataset.reason, barEl);
        });
    });
}

async function pinToKnowledge(msgEl, msgId, pinBtn){
    pinBtn.disabled = true;
    pinBtn.innerHTML = '⏳';
    var text = (msgEl.innerText || msgEl.textContent || '').trim().substring(0, 800);
    try {
        await API.post('/bubble/pin', { message_id: msgId, content: text });
        pinBtn.innerHTML = '⭐';
        pinBtn.title = 'Gespeichert!';
        pinBtn.style.color = '#fbbf24';
    } catch(_){
        pinBtn.innerHTML = PIN_SVG;
        pinBtn.disabled = false;
    }
}

// ── Observer: neue AI-Messages ────────────────────────────

function attachToMessage(node){
    if(!node.classList?.contains('ba-msg-ai') || node.classList.contains('ba-typing')) return;
    if(node.dataset.fbDone) return;
    setTimeout(function(){
        var msgId = node.dataset.msgId || null;
        // msgId kann noch fehlen → nochmal nach kurzer Zeit
        if(!msgId){ setTimeout(function(){ addFeedbackBar(node, node.dataset.msgId || null); }, 1000); return; }
        addFeedbackBar(node, msgId);
    }, 600);
}

var _obs = new MutationObserver(function(muts){
    muts.forEach(function(mut){
        mut.addedNodes.forEach(function(node){
            if(node.nodeType === 1) attachToMessage(node);
        });
        // dataset.msgId wird spaeter gesetzt → nochmal pruefen
        if(mut.type === 'attributes' && mut.attributeName === 'data-msg-id'){
            attachToMessage(mut.target);
        }
    });
});

function startObserver(){
    ['ba-home-messages','ba-panel-msgs'].forEach(function(id){
        var el = document.getElementById(id);
        if(el && !el.dataset.paObs){ el.dataset.paObs='1'; _obs.observe(el, {childList:true, attributes:true, subtree:true, attributeFilter:['data-msg-id']}); }
    });
}

var _bodyObs = new MutationObserver(startObserver);
_bodyObs.observe(document.body, {childList:true, subtree:true});

// CSS
var s = document.createElement('style');
s.id = 'bpa-css';
s.textContent = [
'.bpa-feedback-bar{display:flex;align-items:center;gap:4px;margin-top:8px;padding-top:6px;border-top:1px solid rgba(255,255,255,.07);opacity:.55;transition:opacity .2s}',
'.bpa-feedback-bar:hover{opacity:1}',
'body.light .bpa-feedback-bar{border-top-color:rgba(0,0,0,.07)}',
'.bpa-thumb,.bpa-pin{background:none;border:none;cursor:pointer;padding:3px 6px;border-radius:8px;font-size:14px;transition:background .15s;line-height:1;display:flex;align-items:center}',
'.bpa-thumb:hover{background:rgba(255,255,255,.12)}',
'.bpa-pin{opacity:.5;transition:all .2s}',
'.bpa-pin svg{stroke:currentColor}',
'.bpa-pin:hover{opacity:1;background:rgba(251,191,36,.15)}',
'.bpa-pin:hover svg{stroke:#fbbf24}',
'.bpa-done{font-size:11px;opacity:.7;font-style:italic}',
'.bpa-ask{font-size:11px;opacity:.7;margin-right:4px;white-space:nowrap}',
'.bpa-options{display:flex;flex-wrap:wrap;gap:4px}',
'.bpa-opt{padding:3px 9px;border-radius:8px;font-size:10px;font-weight:600;cursor:pointer;border:1px solid rgba(255,255,255,.2);background:transparent;color:rgba(255,255,255,.6);transition:all .15s}',
'.bpa-opt:hover{background:rgba(255,255,255,.12);color:#fff}',
'body.light .bpa-opt{border-color:rgba(0,0,0,.15);color:rgba(0,0,0,.5)}',
'body.light .bpa-opt:hover{background:rgba(0,0,0,.07);color:#000}',
'.bpa-feedback-bar:empty{display:none}'
].join('\n');
if(!document.getElementById('bpa-css')) document.head.appendChild(s);

console.log('[PinAnswer] v1.0 — Feedback 👍/👎 + Merken-Pin');
})();
