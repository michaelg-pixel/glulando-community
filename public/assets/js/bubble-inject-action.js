/**
 * bubble-inject-action.js v1.1
 * Feature 4: "Sofort umsetzen" — KI-generierter Text direkt einfuegen.
 * v1.1: ContentFlow-Erkennung — auf /admin/content wird direkt ein
 *        Kalender-Eintrag via API erstellt statt Textfeld zu suchen.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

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

function isOnContentFlow(){
    var hash = window.location.hash || '';
    return hash === '#/admin/content' || hash.startsWith('#/admin/content?');
}

function findActiveTextField(){
    var focused = document.activeElement;
    if(focused && (focused.tagName === 'TEXTAREA' || (focused.tagName === 'INPUT' && focused.type === 'text'))){
        if(!focused.closest('#ba-home-wrap,#ba-agent-wrap,#gl-agent-bubble-wrap')) return focused;
    }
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
    tmp.querySelectorAll('.ba-action-chips,.bsc-chips,.bip-preview-wrap,.bia-chip').forEach(function(el){ el.remove(); });
    return tmp.innerText || tmp.textContent || '';
}

/** KI-Text in Titel + Caption + Hashtags parsen */
function parseContentText(raw){
    var lines = raw.trim().split('\n').filter(function(l){ return l.trim(); });
    var title = '', caption = '', hashtags = [], platform = 'instagram';

    // Hashtags extrahieren
    var hashLine = lines.find(function(l){ return /^#\w/.test(l.trim()); });
    if(hashLine){
        hashtags = hashLine.match(/#\w[\w]*/g) || [];
        lines = lines.filter(function(l){ return l !== hashLine; });
    }

    // Titel: erste nicht-leere Zeile (Markdown ** entfernen)
    if(lines.length > 0){
        title = lines[0].replace(/^\*\*|\*\*$/g,'').replace(/^#+\s*/,'').replace(/^[-–]\s*/,'').trim();
        if(title.length > 120) title = title.substring(0, 117) + '...';
    }

    // Caption: Rest
    caption = lines.slice(1).join('\n').trim();

    // Plattform-Erkennung aus Text
    var lower = raw.toLowerCase();
    if(lower.includes('linkedin')) platform = 'linkedin';
    else if(lower.includes('tiktok')) platform = 'tiktok';
    else if(lower.includes('youtube')) platform = 'youtube';
    else if(lower.includes('facebook') || lower.includes(' fb ')) platform = 'facebook';
    else if(lower.includes('twitter') || lower.includes(' x ')) platform = 'twitter';
    else if(lower.includes('blog')) platform = 'blog';

    return { title: title || 'KI-Content', caption: caption, hashtags: hashtags, platform: platform };
}

/** ContentFlow-Eintrag via API erstellen */
async function createContentFlowEntry(rawText, chip){
    var parsed = parseContentText(rawText);
    chip.innerHTML = '<span class="spinner-sm"></span> Speichere...';
    chip.disabled = true;

    try {
        var res = await API.post('/content-calendar', {
            title: parsed.title,
            caption: parsed.caption,
            platform: parsed.platform,
            status: 'idea',
            scheduled_at: null,
            media_urls: [],
            hashtags: parsed.hashtags
        });
        if(res){
            chip.innerHTML = '&#10003; Im ContentFlow gespeichert!';
            chip.style.background = 'rgba(34,197,94,.25)';
            chip.style.color = '#86efac';
            chip.style.borderColor = 'rgba(34,197,94,.4)';
            if(typeof Toast !== 'undefined') Toast.success('Content-Idee gespeichert!');
            // ContentFlow-Liste aktualisieren
            if(typeof window._acfRefresh === 'function') window._acfRefresh();
        } else {
            chip.innerHTML = '&#10060; Fehler beim Speichern';
        }
    } catch(e){
        chip.innerHTML = '&#10060; Fehler beim Speichern';
        if(typeof Toast !== 'undefined') Toast.error('Speichern fehlgeschlagen');
    }
    setTimeout(function(){
        chip.innerHTML = '&#128203; In Editor einfuegen';
        chip.disabled = false;
        chip.style.background = '';
        chip.style.color = '';
        chip.style.borderColor = '';
    }, 3000);
}

function isContentGeneration(text){
    for(var i=0; i<CONTENT_PATTERNS.length; i++){
        if(CONTENT_PATTERNS[i].test(text)) return true;
    }
    return text.length > 120 && (text.split('\n').length > 2 || text.includes('\n\n'));
}

function addInjectChip(msgEl){
    if(msgEl.dataset.injectDone) return;
    msgEl.dataset.injectDone = '1';

    var rawText = extractPlainText(msgEl.innerHTML);
    if(!isContentGeneration(rawText)) return;

    var onCF = isOnContentFlow();
    var chip = document.createElement('button');
    chip.className = 'bia-chip';
    chip.innerHTML = onCF ? '&#128197; Im ContentFlow speichern' : '&#128203; In Editor einfuegen';
    chip.title = onCF ? 'Als Content-Idee im Kalender speichern' : 'Text in das aktive Textfeld einfuegen';

    chip.addEventListener('click', function(e){
        e.stopPropagation();
        var text = extractPlainText(msgEl.innerHTML).trim();

        // ContentFlow-Seite: direkt Eintrag erstellen
        if(isOnContentFlow()){
            createContentFlowEntry(text, chip);
            return;
        }

        // Standard: in Textfeld einfuegen
        var field = findActiveTextField();
        if(!field){
            chip.textContent = '\u26A0\uFE0F Kein Textfeld gefunden';
            chip.disabled = true;
            setTimeout(function(){ chip.innerHTML = '&#128203; In Editor einfuegen'; chip.disabled = false; }, 2500);
            return;
        }
        if(field.tagName === 'TEXTAREA' || field.tagName === 'INPUT'){
            field.value = text;
            field.dispatchEvent(new Event('input', {bubbles:true}));
            field.dispatchEvent(new Event('change', {bubbles:true}));
        } else if(field.contentEditable === 'true'){
            field.focus();
            document.execCommand('selectAll');
            document.execCommand('insertText', false, text);
        }
        chip.innerHTML = '&#10003; Eingefuegt!';
        chip.style.background = 'rgba(34,197,94,.25)';
        chip.style.color = '#86efac';
        chip.style.borderColor = 'rgba(34,197,94,.4)';
        setTimeout(function(){
            chip.innerHTML = '&#128203; In Editor einfuegen';
            chip.style.background = '';
            chip.style.color = '';
            chip.style.borderColor = '';
        }, 2500);
    });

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

var s = document.createElement('style');
s.id = 'bia-css';
s.textContent = [
'.bia-chip{display:inline-flex;align-items:center;gap:5px;margin-top:8px;padding:6px 14px;border-radius:14px;font-size:12px;font-weight:600;cursor:pointer;border:1px solid rgba(34,197,94,.35);background:rgba(34,197,94,.1);color:#86efac;transition:all .2s;white-space:nowrap}',
'.bia-chip:hover,.bia-chip:active{background:rgba(34,197,94,.22);color:#bbf7d0}',
'body.light .bia-chip{background:rgba(34,197,94,.08);color:#16a34a;border-color:rgba(34,197,94,.3)}',
'.bia-chip .spinner-sm{width:12px;height:12px;border:2px solid rgba(134,239,172,.3);border-top-color:#86efac;border-radius:50%;animation:spin .6s linear infinite;display:inline-block}',
].join('\n');
if(document.getElementById('bia-css')) document.getElementById('bia-css').remove();
document.head.appendChild(s);

console.log('[InjectAction] v1.1 — ContentFlow + Editor einfuegen');
})();
