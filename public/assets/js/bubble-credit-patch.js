/**
 * glulando — Bubble Credit Patch v1.0
 * Zeigt Credit-Balance in der Bubble an:
 * - Badge im Home-Topbar + Feature-Panel
 * - Kosten-Feedback nach jeder Nachricht
 * - Warnung bei niedrigem Guthaben (<5)
 * - Aufladen-Link bei 0 Credits
 * Max 200 Zeilen, mobil optimiert
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

var _balance=null;
var LOW_THRESHOLD=5;

// ── CSS ──
var css=document.createElement('style');
css.id='ba-credit-css';
css.textContent=
'.ba-credit-badge{display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:20px;font-size:12px;font-weight:600;cursor:pointer;transition:all .25s;white-space:nowrap;'+
'background:rgba(99,102,241,0.12);border:1px solid rgba(99,102,241,0.2);color:#8B9FFF}'+
'.ba-credit-badge:hover{background:rgba(99,102,241,0.2);border-color:rgba(99,102,241,0.4)}'+
'.ba-credit-badge.ba-credit-low{background:rgba(239,68,68,0.12);border-color:rgba(239,68,68,0.25);color:#FCA5A5;animation:baCreditPulse 2s ease-in-out infinite}'+
'@keyframes baCreditPulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,0)}50%{box-shadow:0 0 0 4px rgba(239,68,68,0.15)}}'+
'.ba-credit-cost{display:inline-flex;align-items:center;gap:3px;font-size:11px;color:rgba(200,215,255,0.4);margin-top:2px;animation:baCostIn .4s ease}'+
'@keyframes baCostIn{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}'+
'.ba-credit-warn{padding:10px 14px;border-radius:12px;font-size:12px;line-height:1.5;margin:4px 0;'+
'background:rgba(239,68,68,0.08);border:1px solid rgba(239,68,68,0.15);color:#FCA5A5}'+
'.ba-credit-warn a{color:#818CF8;text-decoration:underline;cursor:pointer}'+
'body:not(.dark) .ba-credit-badge{background:rgba(99,102,241,0.08);border-color:rgba(99,102,241,0.15);color:#6366F1}'+
'body:not(.dark) .ba-credit-badge.ba-credit-low{background:rgba(239,68,68,0.08);border-color:rgba(239,68,68,0.15);color:#DC2626}'+
'body:not(.dark) .ba-credit-cost{color:rgba(0,0,0,0.35)}'+
'body:not(.dark) .ba-credit-warn{background:rgba(239,68,68,0.06);border-color:rgba(239,68,68,0.12);color:#DC2626}'+
'body:not(.dark) .ba-credit-warn a{color:#4F46E5}'+
'@media(max-width:768px){.ba-credit-badge{font-size:11px;padding:3px 8px}}';
document.head.appendChild(css);

// ── Badge rendern ──
function renderBadge(container,id){
    if(!container||document.getElementById(id))return;
    var badge=document.createElement('button');
    badge.id=id;
    badge.className='ba-credit-badge';
    badge.innerHTML='&#128142; --';
    badge.title='Credits';
    badge.addEventListener('click',function(){Router.navigate('/credits')});
    container.appendChild(badge);
}

function updateBadges(bal){
    _balance=bal;
    var isLow=bal!==null&&bal<LOW_THRESHOLD;
    document.querySelectorAll('.ba-credit-badge').forEach(function(b){
        b.innerHTML='&#128142; '+(bal!==null?bal:'--');
        b.classList.toggle('ba-credit-low',isLow);
        b.title=isLow?'Credits niedrig! Jetzt aufladen':'Credits: '+bal;
    });
}

// ── Balance vom Server laden ──
async function fetchBalance(){
    try{
        var res=await API.get('/credits/balance');
        if(res&&typeof res.balance==='number'){updateBadges(res.balance)}
    }catch(_){}
}

// ── Kosten-Feedback nach Nachricht ──
function showCostFeedback(msgs,used,newBalance){
    if(!msgs||!used||used<=0)return;
    updateBadges(newBalance);
    var el=document.createElement('div');
    el.className='ba-credit-cost';
    el.innerHTML='-'+used+' &#128142;';
    // An letzte AI-Nachricht anhaengen
    var lastAi=msgs.querySelectorAll('.ba-msg-ai:not(.ba-typing)');
    var target=lastAi.length?lastAi[lastAi.length-1]:null;
    if(target){target.appendChild(el)}
}

// ── Low-Balance Warnung ──
function showLowBalanceWarning(msgs,bal){
    if(!msgs||bal===null||bal>=LOW_THRESHOLD)return;
    // Nur einmal pro Session warnen
    if(msgs.querySelector('.ba-credit-warn'))return;
    var w=document.createElement('div');
    w.className='ba-msg ba-msg-ai ba-credit-warn';
    if(bal<=0){
        w.innerHTML='&#9888; Deine Credits sind aufgebraucht. <a href="#" class="ba-credit-topup">Jetzt aufladen</a>, um weiter mit mir zu chatten.';
    }else{
        w.innerHTML='&#128161; Du hast nur noch <strong>'+bal+' Credits</strong>. <a href="#" class="ba-credit-topup">Hier aufladen</a>, damit dir nichts ausgeht.';
    }
    msgs.appendChild(w);
    BubbleAgent._scrollToBottom(msgs);
    w.querySelector('.ba-credit-topup')?.addEventListener('click',function(e){
        e.preventDefault();Router.navigate('/credits');
    });
}

// ── Patch: renderHome — Badge in Topbar ──
var _origRenderHomeCR=BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome=function(){
    _origRenderHomeCR();
    var topbar=document.querySelector('.ba-topbar-home');
    if(topbar){
        // Badge zwischen Theme-Toggle und Quick-Toggle
        var themeBtn=document.getElementById('ba-theme-toggle');
        if(themeBtn){
            var wrap=document.createElement('div');
            wrap.style.cssText='display:flex;align-items:center;gap:6px;';
            wrap.appendChild(themeBtn.cloneNode(true));
            var badgeEl=document.createElement('button');
            badgeEl.id='ba-credit-home';
            badgeEl.className='ba-credit-badge';
            badgeEl.innerHTML='&#128142; --';
            badgeEl.addEventListener('click',function(){Router.navigate('/credits')});
            wrap.appendChild(badgeEl);
            themeBtn.parentNode.replaceChild(wrap,themeBtn);
            // Re-bind theme toggle
            wrap.querySelector('.ba-theme-toggle')?.addEventListener('click',function(){
                var d=document.body.classList.toggle('dark');
                document.documentElement.classList.toggle('dark',d);
                localStorage.setItem('gl_dark',d?'1':'0');
                this.textContent=d?'\u2600':'\uD83C\uDF19';
            });
        }
    }
    fetchBalance();
};

// ── Patch: renderFeature — Badge in Panel-Header ──
var _origRenderFeatCR=BubbleAgent.renderFeature.bind(BubbleAgent);
BubbleAgent.renderFeature=function(){
    _origRenderFeatCR();
    setTimeout(function(){
        var head=document.querySelector('.ba-panel-head');
        if(head)renderBadge(head,'ba-credit-feat');
        fetchBalance();
    },60);
};

// ── Patch: send — Credit-Feedback nach Antwort ──
var _origSendCR=BubbleAgent.send;
BubbleAgent.send=async function(text){
    if(!text?.trim()||this._sending)return;

    // Normaler Send-Flow ausfuehren
    var self=this;
    var isHome=this.mode==='home';
    var input=document.getElementById(isHome?'ba-home-input':'ba-feat-input');
    if(input)input.value='';
    var top=document.querySelector('.ba-home-top');
    if(top&&isHome)top.classList.add('ba-top-compact');

    var intent=this.detectIntent(text);
    if(intent){
        // Intent-Handling an Original delegieren
        return _origSendCR.call(this,text);
    }

    if(!isHome&&!this.panelOpen)this.togglePanel();
    var msgs=this._getMsgs();
    if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
    if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai ba-typing" id="ba-typ"><span></span><span></span><span></span></div>';
    this._scrollToBottom(msgs);
    this.setState('thinking');this._sending=true;

    try{
        var ctx={type:this._getPageType(),page:location.pathname,page_title:document.title||'',page_content:this._getPageContent()};
        var res=await API.post('/bubble/message',{message:text,context:ctx});
        document.getElementById('ba-typ')?.remove();

        if(res?.message){
            this.setState('speaking');
            var html=typeof renderMarkdown==='function'?renderMarkdown(res.message):H.esc(res.message);
            if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai">'+html+'</div>';
            this._scrollToBottom(msgs);

            // Credit-Feedback
            if(res.credits){
                showCostFeedback(msgs,res.credits.used,res.credits.balance);
                showLowBalanceWarning(msgs,res.credits.balance);
            }

            setTimeout(function(){BubbleAgent.setState('idle')},2000);
        }else{
            if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-ai" style="opacity:.5">Keine Antwort.</div>';
            this._scrollToBottom(msgs);this.setState('idle');
        }
    }catch(e){
        document.getElementById('ba-typ')?.remove();
        // 402 = keine Credits
        if(e&&e.status===402){
            if(msgs){
                msgs.innerHTML+='<div class="ba-msg ba-msg-ai ba-credit-warn">&#9888; Nicht genug Credits. <a href="#" class="ba-credit-topup">Jetzt aufladen</a>, um weiterzumachen.</div>';
                msgs.querySelector('.ba-credit-warn:last-child .ba-credit-topup')?.addEventListener('click',function(ev){ev.preventDefault();Router.navigate('/credits')});
                this._scrollToBottom(msgs);
            }
            updateBadges(0);
            this.setState('idle');
        }else{
            this.setState('idle');
        }
    }
    this._sending=false;
};

})();
