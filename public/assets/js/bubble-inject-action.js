/**
 * bubble-inject-action.js v1.0
 * Feature 4: "Sofort umsetzen" — KI-generierter Text direkt in aktives Textfeld einfuegen.
 * Erkennt wenn KI Text-Content generiert (Posts, Emails, etc.) und bietet
 * einen "In Editor einfuegen"-Chip an, der den Text-Inhalt injiziert.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// Erkennungs-Pattern fuer generierten Text-Content
var CONTENT_PATTERNS = [
    /betreff[\s:]+.{5,}/i,
    /caption[\s:]+.{5,}/i,
    /headline[\s:]+.{5,}/i,
    /email-text|e-mail-text/i,
    /hier ist dein (post|text|email|inhalt)/i,
    /hier (ist|sind|hast du) (ein|eine|dein)/i,
    /ich habe (dir )?(einen|eine|ein) .{3,20} (erstellt|geschrieben|generiert)/i,
    /\*\*betreff\*\*|\*\*headline\*\*|\*\*caption\*\*/i,
];

// Aktives Textfeld auf der Seite finden
function findActiveTextField(){
    // Zuletzt fokussiertes Feld
    var focused = document.activeElement;
    if(focused && (focused.tagName === 'TEXTAREA' || (focused.tagName === 'INPUT' && focused.type === 'text'))){
        if(!focused.closest('#ba-home-wrap,#ba-agent-wrap,#gl-agent-bubble-wrap')) return focused;
    }
    // Bekannte Editor-Selektoren
    var selectors = [
        '[contenteditable="true"]:not(#ba-home-input):not(#ba-feat-input)',
        'textarea:not(#ba-home-input):not(#ba-feat-input)',
        '.ql-editor','trix-editor','.ProseMirror',
        '[data-field="content"],[data-field="body"],[data-field="text"]',
    ];
    for(var i=0; i<selectors.length; i++){
        var el = document.querySelector(selectors[i]);
        if(el && !el.closest('#ba-home-wrap,#ba-agent-wrap,#gl-agent-bubble-wrap')) return el;
    }
    return null;
}

function extractPlainText(html){
    var tmp = document.createElement('div');
    tmp.innerHTML = html;
    // Action-Chips entfernen
    tmp.querySelectorAll('.ba-action-chips,.bsc-chips,.bip-preview-wrap').forEach(function(el){ el.remove(); });
    return tmp.innerText || tmp.textContent || '';
}

function isContentGeneration(text){
    for(var i=0; i<CONTENT_PATTERNS.length; i++){
        if(CONTENT_PATTERNS[i].test(text)) return true;
    }
    // Heuristik: Antwort >100 Zeichen mit Absaetzen → wahrscheinlich Content
    return text.length > 120 && (text.split('\n').length > 2 || text.includes('\n\n'));
}

function addInjectChip(msgEl){
    if(msgEl.dataset.injectDone) return;
    msgEl.dataset.injectDone = '1';

    var rawText = extractPlainText(msgEl.innerHTML);
    if(!isContentGeneration(rawText)) return;

    var chip = document.createElement('button');
    chip.className = 'bia-chip';
    chip.innerHTML = '📋 In Editor einfügen';
    chip.title = 'Text in das aktive Textfeld auf der Seite einfuegen';

    chip.addEventListener('click', function(e){
        e.stopPropagation();
        var field = findActiveTextField();
        if(!field){
            chip.textContent = '⚠️ Kein Textfeld gefunden';
            chip.disabled = true;
            setTimeout(function(){ chip.innerHTML = '📋 In Editor einfügen'; chip.disabled = false; }, 2500);
            return;
        }
        var clean = rawText.trim();
        if(field.tagName === 'TEXTAREA' || field.tagName === 'INPUT'){
            field.value = clean;
            field.dispatchEvent(new Event('input', {bubbles:true}));
            field.dispatchEvent(new Event('change', {bubbles:true}));
        } else if(field.contentEditable === 'true'){
            field.focus();
            document.execCommand('selectAll');
            document.execCommand('insertText', false, clean);
        }
        chip.innerHTML = '✅ Eingefügt!';
        chip.style.background = 'rgba(34,197,94,.25)';
        chip.style.color = '#86efac';
        chip.style.borderColor = 'rgba(34,197,94,.4)';
        setTimeout(function(){
            chip.innerHTML = '📋 In Editor einfügen';
            chip.style.background = '';
            chip.style.color = '';
            chip.style.borderColor = '';
        }, 2500);
    });

    // Als erste Aktion einfuegen (vor anderen Chips)
    var existing = msgEl.querySelector('.ba-action-chips,.bsc-chips');
    if(existing) existing.insertAdjacentElement('beforebegin', chip);
    else msgEl.appendChild(chip);
}

// Observer: neue AI-Messages beobachten
var _obs = new MutationObserver(function(muts){
    muts.forEach(function(mut){
        mut.addedNodes.forEach(function(node){
            if(node.nodeType !== 1) return;
            if(node.classList?.contains('ba-msg-ai') && !node.classList.contains('ba-typing')){
                setTimeout(function(){ addInjectChip(node); }, 900);
            }
        });
    });
});

function startObserver(){
    var msgs = document.getElementById('ba-home-messages') || document.getElementById('ba-panel-msgs');
    if(msgs && !msgs.dataset.injectObs){ msgs.dataset.injectObs = '1'; _obs.observe(msgs, {childList:true}); }
}

document.addEventListener('DOMContentLoaded', startObserver);
var _mo = new MutationObserver(startObserver);
_mo.observe(document.body, {childList:true, subtree:true});

// CSS
var s = document.createElement('style');
s.id = 'bia-css';
s.textContent = [
'.bia-chip{display:inline-flex;align-items:center;gap:5px;margin-top:8px;padding:6px 14px;border-radius:14px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid rgba(34,197,94,.35);background:rgba(34,197,94,.1);color:#86efac;transition:all .2s;white-space:nowrap}',
'.bia-chip:hover,.bia-chip:active{background:rgba(34,197,94,.22);color:#bbf7d0}',
'body.light .bia-chip{background:rgba(34,197,94,.08);color:#16a34a;border-color:rgba(34,197,94,.3)}',
].join('\n');
if(!document.getElementById('bia-css')) document.head.appendChild(s);

console.log('[InjectAction] v1.0 — Sofort-in-Editor einfuegen');
})();
