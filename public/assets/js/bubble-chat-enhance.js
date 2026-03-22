/**
 * glulando — Bubble Chat Enhance v1.0
 * 1. KI-Avatar + Name bei jeder Antwort (inline, kompakt)
 * 2. Zeitmarkierungen im Chat ("Heute", "Gestern", "15. Maerz")
 * 3. Sanfte Einblend-Animation fuer neue Nachrichten
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// ══════════════════════════════════════════
// 1. KI-AVATAR bei jeder Antwort
// ══════════════════════════════════════════
function getAvatarHTML(){
    var c = BubbleAgent.coach;
    if(c.avatar){
        return '<img src="'+H.esc(c.avatar)+'" class="ba-msg-avatar" onerror="this.style.display=\'none\'">';
    }
    return '<div class="ba-msg-avatar ba-msg-avatar-fallback">'+(c.initials||'KI')+'</div>';
}

function getCoachName(){
    return BubbleAgent.coach.name || 'KI-Coach';
}

// Patch: Jede KI-Nachricht bekommt Avatar + Name
var _origAddMsg = BubbleAgent.addMessage;
BubbleAgent.addMessage = function(html, type){
    var msgs = this._getMsgs(); if(!msgs) return null;
    var div = document.createElement('div');
    div.className = 'ba-msg ba-msg-'+type+' ba-msg-fade';
    if(type === 'ai'){
        div.innerHTML = '<div class="ba-msg-header">'+getAvatarHTML()+'<span class="ba-msg-name">'+H.esc(getCoachName())+'</span></div>'+html;
    } else {
        div.innerHTML = html;
    }
    msgs.appendChild(div);
    this._scrollToBottom(msgs);
    return div;
};

// MutationObserver: KI-Nachrichten nachtraeglich mit Header versehen
function enhanceAiMessages(container){
    if(!container) return;
    container.querySelectorAll('.ba-msg-ai:not(.ba-enhanced)').forEach(function(msg){
        // Skip wenn schon Header hat oder Typing ist
        if(msg.querySelector('.ba-msg-header') || msg.classList.contains('ba-typing')) return;
        msg.classList.add('ba-enhanced');
        var header = document.createElement('div');
        header.className = 'ba-msg-header';
        header.innerHTML = getAvatarHTML()+'<span class="ba-msg-name">'+H.esc(getCoachName())+'</span>';
        msg.insertBefore(header, msg.firstChild);
    });
}

// Observer fuer neue Nachrichten
var _enhanceObs = new MutationObserver(function(muts){
    for(var i=0;i<muts.length;i++){
        var t = muts[i].target;
        if(t.id === 'ba-home-messages' || t.id === 'ba-panel-msgs'){
            enhanceAiMessages(t);
        }
        for(var j=0;j<muts[i].addedNodes.length;j++){
            var n = muts[i].addedNodes[j];
            if(n.nodeType!==1) continue;
            var c = n.querySelector?.('#ba-home-messages,#ba-panel-msgs');
            if(c) setTimeout(function(){enhanceAiMessages(c);},120);
            if(n.id==='ba-home-messages'||n.id==='ba-panel-msgs'){
                setTimeout(function(){enhanceAiMessages(n);},120);
            }
        }
    }
});
_enhanceObs.observe(document.body, {childList:true, subtree:true});

// ══════════════════════════════════════════
// 2. ZEITMARKIERUNGEN
// ══════════════════════════════════════════
function insertTimeSeparators(container){
    if(!container) return;
    var msgs = container.querySelectorAll('.ba-msg[data-msg-id]');
    if(msgs.length < 2) return;

    var today = new Date(); today.setHours(0,0,0,0);
    var yesterday = new Date(today); yesterday.setDate(yesterday.getDate()-1);
    var lastDate = null;

    msgs.forEach(function(msg){
        // Versuche Zeitstempel aus data-Attribut oder Position
        var timeEl = msg.querySelector('.ba-msg-time');
        var time = msg.dataset.time || (timeEl ? timeEl.textContent : null);
        if(!time) return;

        var d = new Date(time); d.setHours(0,0,0,0);
        var dateKey = d.toISOString().split('T')[0];
        if(dateKey === lastDate) return;
        lastDate = dateKey;

        // Separator schon vorhanden?
        if(msg.previousElementSibling?.classList?.contains('ba-time-sep')) return;

        var label;
        if(d.getTime() === today.getTime()) label = 'Heute';
        else if(d.getTime() === yesterday.getTime()) label = 'Gestern';
        else label = d.toLocaleDateString('de-DE',{day:'numeric',month:'long'});

        var sep = document.createElement('div');
        sep.className = 'ba-time-sep';
        sep.textContent = label;
        msg.parentElement.insertBefore(sep, msg);
    });
}

// Nach History-Load Separatoren einfuegen
var _origRH3 = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _origRH3.call(this);
    setTimeout(function(){
        insertTimeSeparators(document.getElementById('ba-home-messages'));
    }, 300);
};

// ══════════════════════════════════════════
// CSS
// ══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-chat-enhance-css';
css.textContent = [
/* Avatar + Name Header */
'.ba-msg-header{display:flex;align-items:center;gap:6px;margin-bottom:4px}',
'.ba-msg-avatar{width:22px;height:22px;border-radius:50%;flex-shrink:0;object-fit:cover}',
'.ba-msg-avatar-fallback{font-size:9px;font-weight:700;display:flex;align-items:center;justify-content:center;letter-spacing:0.5px}',
'.dark .ba-msg-avatar-fallback{background:rgba(99,102,241,0.3);color:#a5b4fc}',
'body:not(.dark) .ba-msg-avatar-fallback{background:rgba(99,102,241,0.1);color:#6366f1}',
'.ba-msg-name{font-size:11px;font-weight:600;opacity:0.6}',

/* Fade-In Animation */
'.ba-msg-fade{animation:ba-fade-in .3s ease}',
'@keyframes ba-fade-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}',

/* Zeitmarkierungen */
'.ba-time-sep{text-align:center;font-size:10px;font-weight:600;letter-spacing:0.5px;text-transform:uppercase;padding:12px 0 6px;position:relative}',
'.dark .ba-time-sep{color:rgba(255,255,255,0.25)}',
'body:not(.dark) .ba-time-sep{color:#94a3b8}',
'.ba-time-sep::before,.ba-time-sep::after{content:"";position:absolute;top:50%;height:1px;width:25%}',
'.ba-time-sep::before{left:10%}',
'.ba-time-sep::after{right:10%}',
'.dark .ba-time-sep::before,.dark .ba-time-sep::after{background:rgba(255,255,255,0.08)}',
'body:not(.dark) .ba-time-sep::before,body:not(.dark) .ba-time-sep::after{background:rgba(0,0,0,0.06)}',

/* Mobile Compact */
'@media(max-width:640px){',
  '.ba-msg-avatar{width:18px;height:18px}',
  '.ba-msg-name{font-size:10px}',
  '.ba-msg-header{gap:4px;margin-bottom:2px}',
'}'
].join('\n');
if(document.getElementById('ba-chat-enhance-css')) document.getElementById('ba-chat-enhance-css').remove();
document.head.appendChild(css);

console.log('[ChatEnhance] Avatar + Zeit + Animation geladen');
})();
