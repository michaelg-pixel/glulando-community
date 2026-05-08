/**
 * member-points-toast.js v1.0
 * Zeigt In-App-Toasts wenn der Member Punkte oder Achievements erhält.
 * Pollt Notifications mit type='gamification_points' / 'achievement' / 'level_up'
 * alle 30 Sek + nach API-Calls die Punkte vergeben (Post, Comment, Login).
 *
 * Mobile: Toast unten zentriert, Tap-to-dismiss.
 * Korrekte Schreibweise: "Punkte" (nie "Pinke").
 */
(function(){
'use strict';
if(typeof Toast==='undefined' || typeof API==='undefined') return;

var POLL_MS = 30000;
var seenIds = new Set();
var lastCheck = 0;
var _booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('mpt-css')) return;
    var s=document.createElement('style'); s.id='mpt-css';
    s.textContent=[
        '.mpt-toast{position:fixed;left:50%;transform:translateX(-50%);bottom:90px;z-index:9999;',
        'background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;padding:12px 18px;border-radius:14px;',
        'box-shadow:0 8px 24px rgba(0,168,132,.35);font-size:14px;font-weight:600;display:flex;align-items:center;',
        'gap:10px;max-width:90vw;cursor:pointer;animation:mpt-in .3s ease-out;}',
        '.mpt-toast .mpt-ico{font-size:22px;flex-shrink:0}',
        '.mpt-toast .mpt-txt{line-height:1.3;flex:1;min-width:0}',
        '.mpt-toast .mpt-sub{font-size:11px;opacity:.92;font-weight:500;margin-top:2px}',
        '@keyframes mpt-in{from{opacity:0;transform:translate(-50%,20px)}to{opacity:1;transform:translate(-50%,0)}}',
        '@keyframes mpt-out{to{opacity:0;transform:translate(-50%,20px)}}',
        '.mpt-toast.mpt-leave{animation:mpt-out .3s ease-in forwards}',
        '@media(max-width:600px){.mpt-toast{bottom:78px;font-size:13px;padding:10px 14px}}',
    ].join('');
    document.head.appendChild(s);
}

function showToast(icon, title, sub){
    var t=document.createElement('div');
    t.className='mpt-toast';
    t.innerHTML='<span class="mpt-ico">'+icon+'</span><div class="mpt-txt"><div>'+escapeHtml(title)+'</div>'+
        (sub?'<div class="mpt-sub">'+escapeHtml(sub)+'</div>':'')+'</div>';
    document.body.appendChild(t);
    var dismiss=function(){
        t.classList.add('mpt-leave');
        setTimeout(function(){ if(t.parentNode) t.parentNode.removeChild(t); }, 320);
    };
    t.addEventListener('click', dismiss);
    setTimeout(dismiss, 4500);
}

function escapeHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

async function checkNotifications(){
    if(!isMember()) return;
    try{
        var res = await API.get('/notifications?limit=10');
        var items = (res && res.notifications) || (res && res.items) || res || [];
        if(!Array.isArray(items)) return;

        // Nur Gamification-Notifications, ungelesen, neu seit letztem Check
        items.forEach(function(n){
            var id = n.id || n.notification_id;
            if(!id || seenIds.has(id)) return;
            if(n.is_read) { seenIds.add(id); return; }

            var type = n.type || '';
            if(type==='gamification_points'){
                // Format: "🎯 +5 Punkte" → Icon + Body
                var t = String(n.title||'');
                var ico = (t.match(/^([\p{Emoji}\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}])/u) || [])[1] || "\u{2B50}";
                var rest = t.replace(/^[\p{Emoji}\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]\s*/u, '');
                showToast(ico, rest || '+Punkte', n.message||'');
                seenIds.add(id);
            } else if(type==='achievement'){
                showToast("\u{1F3C6}", n.title||'Neues Abzeichen!', n.message||'');
                seenIds.add(id);
            } else if(type==='level_up'){
                showToast("\u{1F389}", n.title||'Level-Up!', n.message||'');
                seenIds.add(id);
            } else {
                seenIds.add(id);
            }
        });
    }catch(e){
        // still — kein lautes Logging bei Toast-Polling
    }
}

function init(){
    if(_booted) return;
    if(typeof State==='undefined' || !State.user) return;
    if(!isMember()) return;
    _booted = true;
    injectCSS();
    // Initial nicht alles wegspammen — markiere alle existierenden als gesehen
    API.get('/notifications?limit=20').then(function(res){
        var items = (res && res.notifications) || (res && res.items) || res || [];
        if(Array.isArray(items)) items.forEach(function(n){
            var id = n.id || n.notification_id;
            if(id) seenIds.add(id);
        });
    }).catch(function(){});
    setInterval(checkNotifications, POLL_MS);
}

// State.user kann verzögert da sein → poll bis ready
var _bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(_bootInt);
        init();
    }
}, 500);
})();
