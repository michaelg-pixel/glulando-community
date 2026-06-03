/**
 * glulando — Admin Home History v2.2
 * v2.2: FIX — auch die JSON-ANTWORT der Verkaufs-Analyse (rohes Array mit
 *       "typ":"push"/"post", "zielgruppe", "grund") wurde im Verlauf
 *       gespeichert und beim Zurueck-Navigieren als roher Text-Block
 *       gerendert. Filter erkennt jetzt zusaetzlich diese JSON-Antworten.
 * v2.1: FIX — Verkaufs-Analyse-Prompts (interner Steuer-Text) wurden als
 *       Chat-Nachricht im Verlauf gespeichert und beim Zurueck-Navigieren
 *       wieder gerendert (roter "Kontext"-Block mit ANTWORTE NUR MIT JSON usw.).
 *       Diese internen Prompts werden jetzt beim Laden des Verlaufs
 *       herausgefiltert (Alt- und Restfaelle), egal ob user- oder ai-Rolle.
 * v2.0: Desktop UX — Hover-Delete pro Nachricht + klarer Alle-Löschen Button
 *       Swipe-to-delete weiterhin auf Mobile
 * v1.1: API.delete -> API.del
 */
(function(){

var _loaded = false;
var _rendering = false;

/* Erkennt interne Steuer-Prompts UND deren rohe JSON-Antworten
   (Verkaufs-Analyse), die NICHT als sichtbare Chat-Nachricht erscheinen
   duerfen. Die JSON-Antwort wird von smart-actions.js in Karten gewandelt;
   im gespeicherten Verlauf darf nur der Roh-Text nicht auftauchen. */
function isInternalPrompt(content){
    if(!content) return false;
    var t = String(content);
    // 1) Der Prompt selbst
    if(t.indexOf('ANTWORTE NUR MIT JSON') !== -1
        || t.indexOf('Verkaufs-Stratege') !== -1
        || t.indexOf('ECHTE DATEN:') !== -1
        || t.indexOf('Stimmungs-/Emotionsannahmen') !== -1) return true;
    // 2) Die rohe JSON-Antwort (Aktions-Array)
    if((t.indexOf('"typ"') !== -1 || t.indexOf('"typ":') !== -1)
        && (t.indexOf('"zielgruppe"') !== -1 || t.indexOf('"grund"') !== -1
            || t.indexOf('"segment"') !== -1)) return true;
    return false;
}

function renderMsg(m){
    var idAttr = m.id ? ' data-msg-id="'+m.id+'"' : '';
    var ts = m.created_at ? '<span class="ahh-ts">'+fmtTime(m.created_at)+'</span>' : '';
    var delBtn = m.id ? '<button class="ahh-del-single" data-del-id="'+m.id+'" title="L\u00f6schen">&times;</button>' : '';
    if(m.role === 'user'){
        return '<div class="ah-msg ah-msg-u ahh-entry"'+idAttr+'>'+delBtn
            +'<div class="ah-bub">'+H.esc(m.content)+ts+'</div></div>';
    }
    var html = typeof renderBubbleMessage === 'function'
        ? renderBubbleMessage(m.content)
        : (typeof renderMarkdown === 'function' ? renderMarkdown(m.content) : H.esc(m.content));
    return '<div class="ah-msg ah-msg-ai ahh-entry"'+idAttr+'>'
        +'<div class="ah-dot" data-av="1"></div>'
        +'<div class="ah-bub">'+html+ts+'</div>'+delBtn+'</div>';
}

function fmtTime(ts){
    if(!ts) return '';
    try{
        var d = new Date(ts.replace(' ','T')+'Z');
        var now = new Date();
        var diff = (now - d) / 1000;
        if(diff < 60)   return 'Gerade';
        if(diff < 3600) return Math.floor(diff/60)+'m';
        if(diff < 86400) return d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});
        return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'});
    }catch(e){ return ''; }
}

async function loadHistory(force){
    if((_loaded && !force) || _rendering) return;
    var msgs = document.getElementById('ah-msgs'); if(!msgs) return;
    _rendering = true;
    try{
        var res = await API.get('/bubble/history?limit=60');
        if(!res?.messages?.length){ _loaded = true; _rendering = false; return; }
        var existing = msgs.querySelectorAll('.ahh-entry').length;
        if(existing > 0 && !force){ _loaded = true; _rendering = false; return; }
        var welcome = msgs.querySelector('.ah-msg-ai:first-child');
        /* v2.1/2.2: interne Steuer-Prompts + JSON-Antworten ausfiltern */
        var clean = res.messages.filter(function(m){ return !isInternalPrompt(m && m.content); });
        var html = clean.map(renderMsg).join('');
        if(welcome){ welcome.insertAdjacentHTML('afterend', html); }
        else { msgs.innerHTML = html; }
        msgs.scrollTop = msgs.scrollHeight;
        _loaded = true;
        patchDots();
    }catch(e){ console.warn('[HomeHistory] load error', e); }
    _rendering = false;
}

function patchDots(){
    if(typeof BubbleAgent === 'undefined') return;
    var coach = BubbleAgent.coach || {};
    document.querySelectorAll('.ah-dot:not([data-avp])').forEach(function(dot){
        dot.setAttribute('data-avp','1');
        dot.style.cssText += ';overflow:hidden;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;';
        if(coach.avatar){ dot.style.background = 'url('+coach.avatar+') center/cover no-repeat'; }
        else { dot.textContent = coach.initials || 'KI'; }
    });
}

/* ── DELETE ALL ─────────────────────────────────────────────── */
async function deleteAll(){
    if(!confirm('Chat-Verlauf wirklich l\u00f6schen?')) return;
    var btn = document.getElementById('ahh-del-btn'); if(btn) btn.disabled = true;
    try{
        var res = await API.del('/bubble/chat');
        if(res === null) throw new Error('del failed');
        var msgs = document.getElementById('ah-msgs'); if(!msgs) return;
        msgs.querySelectorAll('.ahh-entry').forEach(function(el){ el.remove(); });
        _loaded = false;
        if(typeof Toast !== 'undefined') Toast.success('Verlauf gel\u00f6scht.');
    }catch(e){
        if(typeof Toast !== 'undefined') Toast.error('Fehler beim L\u00f6schen.');
    }
    if(btn) btn.disabled = false;
}

/* ── DELETE SINGLE ─────────────────────────────────────────── */
async function deleteSingle(msgId, el){
    try{
        var res = await API.del('/bubble/chat/message/'+msgId);
        if(res === null) throw new Error('del failed');
        el.style.transition = 'opacity .25s, transform .25s';
        el.style.opacity = '0'; el.style.transform = 'translateX(40px)';
        setTimeout(function(){ el.remove(); }, 260);
    }catch(e){
        if(typeof Toast !== 'undefined') Toast.error('Fehler.');
    }
}

/* ── DELEGATED CLICK for single delete buttons ─────────────── */
function bindClickDelete(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._clickDel) return;
    msgs._clickDel = true;
    msgs.addEventListener('click', function(e){
        var btn = e.target.closest('.ahh-del-single');
        if(!btn) return;
        e.stopPropagation();
        var id = parseInt(btn.dataset.delId, 10);
        var entry = btn.closest('.ahh-entry');
        if(id > 0 && entry) deleteSingle(id, entry);
    });
}

/* ── DELETE-ALL BUTTON in header ───────────────────────────── */
function injectDeleteBtn(){
    if(document.getElementById('ahh-del-btn')) return;
    var bar = document.getElementById('ah-bar'); if(!bar) return;
    var btn = document.createElement('button');
    btn.id = 'ahh-del-btn';
    btn.innerHTML = '&#128465;';
    btn.title = 'Gesamten Verlauf l\u00f6schen';
    btn.setAttribute('type','button');
    btn.style.cssText = 'background:none;border:none;cursor:pointer;font-size:16px;padding:4px 6px;'
        +'border-radius:6px;opacity:0.5;transition:opacity .2s;flex-shrink:0;margin-left:auto;';
    btn.addEventListener('mouseenter',function(){ btn.style.opacity='1'; });
    btn.addEventListener('mouseleave',function(){ btn.style.opacity='0.5'; });
    btn.addEventListener('click', deleteAll);
    btn.addEventListener('touchend', function(e){ e.preventDefault(); deleteAll(); },{passive:false});
    bar.appendChild(btn);
}

/* ── SWIPE-TO-DELETE (mobile) ──────────────────────────────── */
function bindSwipeDelete(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._swipeDel) return;
    msgs._swipeDel = true;
    var _tx = 0, _ty = 0, _el = null;
    msgs.addEventListener('touchstart', function(e){
        var entry = e.target.closest('.ahh-entry[data-msg-id]');
        if(!entry) return;
        _tx = e.touches[0].clientX; _ty = e.touches[0].clientY; _el = entry;
    },{passive:true});
    msgs.addEventListener('touchend', function(e){
        if(!_el) return;
        var dx = e.changedTouches[0].clientX - _tx;
        var dy = Math.abs(e.changedTouches[0].clientY - _ty);
        if(dx < -60 && dy < 40){
            var id = parseInt(_el.dataset.msgId, 10);
            if(id > 0) deleteSingle(id, _el);
        }
        _el = null;
    },{passive:true});
}

/* ── CSS ───────────────────────────────────────────────────── */
function injectCSS(){
    if(document.getElementById('ahh-css')) return;
    var s = document.createElement('style'); s.id = 'ahh-css';
    s.textContent = [
        '.ahh-ts{display:block;font-size:9px;opacity:0.38;margin-top:4px}',
        '.ahh-entry{position:relative}',
        /* Single delete button — hidden by default, visible on hover */
        '.ahh-del-single{position:absolute;top:4px;right:4px;width:22px;height:22px;border-radius:50%;',
        '  border:none;cursor:pointer;font-size:14px;line-height:1;display:flex;align-items:center;',
        '  justify-content:center;opacity:0;transition:opacity .2s;z-index:2;padding:0}',
        '.dark .ahh-del-single{background:rgba(255,255,255,0.1);color:#f87171}',
        'body:not(.dark) .ahh-del-single{background:rgba(0,0,0,0.06);color:#dc2626}',
        '.ahh-entry:hover .ahh-del-single{opacity:1}',
        /* Auf user-msgs (rechts) den Button links positionieren */
        '.ah-msg-u .ahh-del-single{right:auto;left:4px}',
        /* Mobile: immer sichtbar wenn touch (kein hover) */
        '@media(max-width:768px){.ahh-del-single{opacity:0.4;width:20px;height:20px;font-size:12px}}',
        '@media(hover:none){.ahh-del-single{opacity:0.35}}',
    ].join('\n');
    document.head.appendChild(s);
}

/* ── NEW MSG OBSERVER ──────────────────────────────────────── */
function watchNewMessages(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._hhObs) return; msgs._hhObs = true;
    new MutationObserver(function(muts){
        muts.forEach(function(m){
            m.addedNodes.forEach(function(n){
                if(!n.classList) return;
                if(n.classList.contains('ah-msg') && !n.classList.contains('ahh-entry'))
                    n.classList.add('ahh-entry');
                patchDots();
            });
        });
    }).observe(msgs, {childList:true});
}

/* ── INIT ──────────────────────────────────────────────────── */
function init(){
    if(location.pathname !== '/admin/home') return;
    injectCSS();
    setTimeout(function(){
        injectDeleteBtn(); loadHistory(); bindSwipeDelete();
        bindClickDelete(); watchNewMessages();
    }, 500);
}

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home'){ _loaded = false; init(); }
}, 300);

init();
})();
