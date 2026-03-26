/**
 * glulando — Community Emoji Picker v1.0
 * Fuegt Emoji-Button neben Kommentar-Inputs ein
 * Abhaengig von: community-helpers.js
 */
(function(){

var EMOJI_CSS_ID = 'emoji-picker-css';
var EMOJIS = [
    ['\uD83D\uDE00','\uD83D\uDE02','\uD83D\uDE0D','\uD83E\uDD29','\uD83D\uDE0E','\uD83E\uDD23','\uD83D\uDE09','\uD83D\uDE07'],
    ['\uD83D\uDE4F','\uD83D\uDCAA','\uD83D\uDD25','\uD83D\uDC4F','\uD83C\uDFAF','\uD83D\uDE80','\u2764\uFE0F','\uD83D\uDC9A'],
    ['\uD83D\uDCA1','\u2728','\uD83C\uDF89','\uD83C\uDF1F','\uD83D\uDC4D','\uD83D\uDC4C','\u270C\uFE0F','\uD83E\uDD1D'],
    ['\uD83C\uDFC6','\uD83C\uDF93','\uD83D\uDCDA','\uD83C\uDFAC','\uD83C\uDF99\uFE0F','\uD83D\uDCB0','\uD83D\uDEE0\uFE0F','\uD83C\uDFAF'],
    ['\uD83D\uDE4C','\uD83E\uDD73','\uD83D\uDE0A','\uD83E\uDD14','\uD83D\uDE31','\uD83D\uDE22','\uD83D\uDE24','\uD83D\uDE34']
];

function injectCSS(){
    if(document.getElementById(EMOJI_CSS_ID)) return;
    var s = document.createElement('style'); s.id = EMOJI_CSS_ID;
    s.textContent = `
.emoji-trigger{background:none;border:none;cursor:pointer;font-size:18px;padding:4px 6px;border-radius:8px;line-height:1;transition:background .15s;flex-shrink:0}
.emoji-trigger:hover{background:var(--bg-hover,#f0f0f0)}
.emoji-popup{position:absolute;bottom:calc(100% + 6px);right:0;background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:8px;box-shadow:0 4px 20px rgba(0,0,0,.12);z-index:100;display:none;width:280px;max-width:calc(100vw - 32px)}
.emoji-popup.show{display:block;animation:epFadeIn .15s ease}
.emoji-grid{display:grid;grid-template-columns:repeat(8,1fr);gap:2px}
.emoji-grid button{background:none;border:none;font-size:20px;padding:5px;cursor:pointer;border-radius:8px;transition:background .12s;line-height:1}
.emoji-grid button:hover{background:var(--bg-hover,#f0f0f0)}
@keyframes epFadeIn{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:480px){.emoji-popup{width:250px;right:-8px}.emoji-grid button{font-size:18px;padding:4px}}
`;
    document.head.appendChild(s);
}

function buildGrid(){
    var html = '<div class="emoji-grid">';
    for(var r=0;r<EMOJIS.length;r++){
        for(var c=0;c<EMOJIS[r].length;c++){
            html += '<button type="button" data-em="'+EMOJIS[r][c]+'">'+EMOJIS[r][c]+'</button>';
        }
    }
    html += '</div>';
    return html;
}

/* Emoji-Button + Popup an ein Input anhaengen */
function attachPicker(inputEl){
    if(!inputEl || inputEl.dataset.emojiReady) return;
    inputEl.dataset.emojiReady = '1';

    var wrapper = inputEl.parentElement;
    if(!wrapper) return;
    wrapper.style.position = 'relative';

    /* Trigger Button */
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'emoji-trigger';
    btn.textContent = '\uD83D\uDE0A';
    btn.title = 'Emoji';

    /* Popup */
    var popup = document.createElement('div');
    popup.className = 'emoji-popup';
    popup.innerHTML = buildGrid();

    /* Vor dem Senden-Button einfuegen */
    var sendBtn = wrapper.querySelector('.send-c');
    if(sendBtn){
        wrapper.insertBefore(btn, sendBtn);
    } else {
        wrapper.appendChild(btn);
    }
    wrapper.appendChild(popup);

    /* Toggle */
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        var isOpen = popup.classList.contains('show');
        closeAllPopups();
        if(!isOpen) popup.classList.add('show');
    });

    /* Emoji einfuegen */
    popup.addEventListener('click', function(e){
        var em = e.target.dataset.em;
        if(!em) return;
        e.stopPropagation();
        var start = inputEl.selectionStart || inputEl.value.length;
        var end = inputEl.selectionEnd || start;
        var val = inputEl.value;
        inputEl.value = val.substring(0,start) + em + val.substring(end);
        inputEl.focus();
        var newPos = start + em.length;
        inputEl.setSelectionRange(newPos, newPos);
        popup.classList.remove('show');
    });
}

function closeAllPopups(){
    document.querySelectorAll('.emoji-popup.show').forEach(function(p){
        p.classList.remove('show');
    });
}

/* Global Click schliesst Popups */
document.addEventListener('click', function(){ closeAllPopups(); });

/* MutationObserver: Beobachtet neue comment-input Elemente */
var observer = new MutationObserver(function(mutations){
    for(var i=0;i<mutations.length;i++){
        var nodes = mutations[i].addedNodes;
        for(var j=0;j<nodes.length;j++){
            if(nodes[j].nodeType !== 1) continue;
            /* Direkt ein Input? */
            if(nodes[j].classList && nodes[j].classList.contains('comment-input')){
                attachPicker(nodes[j]);
            }
            /* Kinder durchsuchen */
            var inputs = nodes[j].querySelectorAll ? nodes[j].querySelectorAll('.comment-input') : [];
            for(var k=0;k<inputs.length;k++){
                attachPicker(inputs[k]);
            }
        }
    }
});

function init(){
    injectCSS();
    observer.observe(document.body, { childList:true, subtree:true });
    /* Bereits vorhandene Inputs sofort behandeln */
    document.querySelectorAll('.comment-input').forEach(function(inp){
        attachPicker(inp);
    });
}

/* Auch Post-Textarea im Composer */
function attachComposerEmoji(){
    var ta = document.getElementById('cf-post-ta');
    if(!ta || ta.dataset.emojiReady) return;
    ta.dataset.emojiReady = '1';
    var parent = ta.parentElement;
    if(!parent) return;
    var btnsRow = parent.querySelector('.flex.justify-between');
    if(!btnsRow) return;
    var leftBtns = btnsRow.querySelector('.flex.gap-2');
    if(!leftBtns) return;

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-ghost btn-sm';
    btn.textContent = '\uD83D\uDE0A Emoji';
    btn.style.position = 'relative';

    var popup = document.createElement('div');
    popup.className = 'emoji-popup';
    popup.style.bottom = 'calc(100% + 4px)';
    popup.style.left = '0';
    popup.style.right = 'auto';
    popup.innerHTML = buildGrid();

    btn.appendChild(popup);
    leftBtns.appendChild(btn);

    btn.addEventListener('click', function(e){
        e.stopPropagation();
        var isOpen = popup.classList.contains('show');
        closeAllPopups();
        if(!isOpen) popup.classList.add('show');
    });

    popup.addEventListener('click', function(e){
        var em = e.target.dataset.em;
        if(!em) return;
        e.stopPropagation();
        var start = ta.selectionStart || ta.value.length;
        var end = ta.selectionEnd || start;
        ta.value = ta.value.substring(0,start) + em + ta.value.substring(end);
        ta.focus();
        ta.setSelectionRange(start+em.length, start+em.length);
        ta.dispatchEvent(new Event('input',{bubbles:true}));
        popup.classList.remove('show');
    });
}

/* Observer erkennt auch den Composer */
var composerObs = new MutationObserver(function(){
    attachComposerEmoji();
});

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', function(){
        init();
        composerObs.observe(document.body, {childList:true, subtree:true});
    });
} else {
    init();
    composerObs.observe(document.body, {childList:true, subtree:true});
}

})();
