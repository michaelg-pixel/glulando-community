/**
 * glulando — Admin Home History v1.0
 * - Laed Chat-Verlauf aus /bubble/history in #ah-msgs
 * - "Verlauf loeschen" Button im Header (DELETE /bubble/chat)
 * - Lerndaten bleiben erhalten (learning_preserved = true)
 * - Einzel-Nachrichten loeschbar per Swipe / Long-Press
 */
(function(){

var _loaded = false;
var _rendering = false;

// ── RENDER HELPER ────────────────────────────────────────────────
function renderMsg(m){
    var idAttr = m.id ? ' data-msg-id="'+m.id+'"' : '';
    var ts = m.created_at ? '<span class="ahh-ts">'+fmtTime(m.created_at)+'</span>' : '';
    if(m.role === 'user'){
        return '<div class="ah-msg ah-msg-u ahh-entry"'+idAttr+'>'
            +'<div class="ah-bub">'+H.esc(m.content)+ts+'</div>'
            +'</div>';
    }
    var html = typeof renderBubbleMessage === 'function'
        ? renderBubbleMessage(m.content)
        : (typeof renderMarkdown === 'function' ? renderMarkdown(m.content) : H.esc(m.content));
    return '<div class="ah-msg ah-msg-ai ahh-entry"'+idAttr+'>'
        +'<div class="ah-dot" data-av="1"></div>'
        +'<div class="ah-bub">'+html+ts+'</div>'
        +'</div>';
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

// ── LOAD HISTORY ─────────────────────────────────────────────────
async function loadHistory(force){
    if((_loaded && !force) || _rendering) return;
    var msgs = document.getElementById('ah-msgs'); if(!msgs) return;
    _rendering = true;

    try{
        var res = await API.get('/bubble/history?limit=60');
        if(!res?.messages?.length){ _loaded = true; _rendering = false; return; }

        // Nur laden wenn Container leer oder fast leer (nur Willkommensnachricht)
        var existing = msgs.querySelectorAll('.ahh-entry').length;
        if(existing > 0 && !force){ _loaded = true; _rendering = false; return; }

        // Willkommensnachricht behalten
        var welcome = msgs.querySelector('.ah-msg-ai:first-child');

        var html = res.messages.map(renderMsg).join('');
        if(welcome){
            // Verlauf NACH der Willkommensnachricht einfuegen
            welcome.insertAdjacentHTML('afterend', html);
        } else {
            msgs.innerHTML = html;
        }

        msgs.scrollTop = msgs.scrollHeight;
        _loaded = true;

        // Dot-Avatar patchen (wow-patch ggf. nicht da)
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
        if(coach.avatar){
            dot.style.background = 'url('+coach.avatar+') center/cover no-repeat';
        } else {
            var ini = coach.initials || (coach.name ? coach.name.substring(0,2).toUpperCase() : 'KI');
            dot.textContent = ini;
        }
    });
}

// ── DELETE ALL ───────────────────────────────────────────────────
async function deleteAll(){
    if(!confirm('Chat-Verlauf wirklich l\u00f6schen?\n\nDeine Lerndaten (KI-Ged\u00e4chtnis) bleiben erhalten.')) return;

    var btn = document.getElementById('ahh-del-btn'); if(btn) btn.disabled = true;
    try{
        await API.delete('/bubble/chat');
        var msgs = document.getElementById('ah-msgs'); if(!msgs) return;
        // Alle History-Eintraege entfernen, Willkommensnachricht behalten
        msgs.querySelectorAll('.ahh-entry').forEach(function(el){ el.remove(); });
        _loaded = false;
        if(typeof Toast !== 'undefined') Toast.success('Verlauf gel\u00f6scht. KI-Ged\u00e4chtnis bleibt erhalten.');
    }catch(e){
        if(typeof Toast !== 'undefined') Toast.error('Fehler beim L\u00f6schen.');
    }
    if(btn) btn.disabled = false;
}

// ── DELETE SINGLE ────────────────────────────────────────────────
async function deleteSingle(msgId, el){
    try{
        await API.delete('/bubble/chat/message/'+msgId);
        el.style.transition = 'opacity 0.25s, transform 0.25s';
        el.style.opacity = '0'; el.style.transform = 'translateX(40px)';
        setTimeout(function(){ el.remove(); }, 260);
    }catch(e){
        if(typeof Toast !== 'undefined') Toast.error('Fehler.');
    }
}

// ── DELETE BUTTON ────────────────────────────────────────────────
function injectDeleteBtn(){
    if(document.getElementById('ahh-del-btn')) return;
    var bar = document.getElementById('ah-bar'); if(!bar) return;
    var btn = document.createElement('button');
    btn.id = 'ahh-del-btn';
    btn.innerHTML = '&#128465;';
    btn.title = 'Verlauf l\u00f6schen';
    btn.setAttribute('type','button');
    btn.style.cssText = 'background:none;border:none;cursor:pointer;font-size:16px;padding:4px 6px;border-radius:6px;opacity:0.55;transition:opacity .2s;flex-shrink:0;';
    btn.addEventListener('mouseenter',function(){ btn.style.opacity='1'; });
    btn.addEventListener('mouseleave',function(){ btn.style.opacity='0.55'; });
    btn.addEventListener('click', deleteAll);
    btn.addEventListener('touchend', function(e){ e.preventDefault(); deleteAll(); },{passive:false});
    bar.appendChild(btn);
}

// ── SWIPE-TO-DELETE (mobile) / RIGHT-CLICK (desktop) ────────────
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

    // Desktop: Rechtsklick -> Löschen
    msgs.addEventListener('contextmenu', function(e){
        var entry = e.target.closest('.ahh-entry[data-msg-id]');
        if(!entry) return;
        e.preventDefault();
        if(confirm('Diese Nachricht l\u00f6schen?')){
            deleteSingle(parseInt(entry.dataset.msgId,10), entry);
        }
    });
}

// ── CSS ──────────────────────────────────────────────────────────
function injectCSS(){
    if(document.getElementById('ahh-css')) return;
    var s = document.createElement('style'); s.id = 'ahh-css';
    s.textContent = [
        '.ahh-ts{display:block;font-size:9px;opacity:0.38;margin-top:4px;text-align:right}',
        '.ah-msg-u .ahh-ts{text-align:right}',
        '.ah-msg-ai .ahh-ts{text-align:left}',
        '.ahh-entry{position:relative}',
        /* Swipe-Indikator */
        '@media(max-width:768px){',
        '.ahh-entry[data-msg-id]{transition:background .2s}',
        '}',
        /* Verlauf-Trennlinie */
        '.ahh-divider{text-align:center;margin:8px 0;font-size:10px;opacity:0.32;',
        'display:flex;align-items:center;gap:8px;padding:0 8px}',
        '.ahh-divider::before,.ahh-divider::after{content:"";flex:1;height:1px;',
        'background:currentColor;opacity:0.2}',
    ].join('\n');
    document.head.appendChild(s);
}

// ── NEW MESSAGE OBSERVER — Geschichte ergaenzen ──────────────────
function watchNewMessages(){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs || msgs._hhObs) return;
    msgs._hhObs = true;
    // Neue USER-Nachrichten mit .ahh-entry markieren (damit sie loeschbar sind)
    new MutationObserver(function(muts){
        muts.forEach(function(m){
            m.addedNodes.forEach(function(n){
                if(!n.classList) return;
                if(n.classList.contains('ah-msg') && !n.classList.contains('ahh-entry')){
                    // IDs haben wir nicht real-time — aber Swipe geht trotzdem via Server
                    n.classList.add('ahh-entry');
                }
                patchDots();
            });
        });
    }).observe(msgs, {childList:true});
}

// ── INIT ─────────────────────────────────────────────────────────
function init(){
    if(location.pathname !== '/admin/home') return;
    injectCSS();
    setTimeout(function(){
        injectDeleteBtn();
        loadHistory();
        bindSwipeDelete();
        watchNewMessages();
    }, 500); // nach admin-home.js + wow-patch
}

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/home'){ _loaded = false; init(); }
}, 300);

init();
console.log('[HomeHistory] v1.0 — persist + delete + swipe');
})();
