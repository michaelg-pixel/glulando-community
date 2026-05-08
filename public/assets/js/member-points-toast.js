/**
 * member-points-toast.js v1.1
 * v1.1: Bug-Fixes
 *  - Toast-Stacking: mehrere Toasts gleichzeitig stapeln vertikal (kein Overlap)
 *  - escapeHtml für icon (Defense in Depth)
 *  - Title komplett anzeigen statt Emoji-Split (kein \uFE0F-Rest mehr)
 *  - Polling-Limit auf 20 (vermeidet, dass Gamification-Events bei viel Comment-Spam durchrutschen)
 * v1.0: In-App Toast bei Punkten/Achievements/Level-Up.
 *
 * Korrekte Schreibweise: "Punkte" (nie "Pinke").
 */
(function(){
'use strict';
if(typeof Toast==='undefined' || typeof API==='undefined') return;

var POLL_MS = 30000;
var TOAST_OFFSET_BASE = 90; // px from bottom
var TOAST_GAP = 70;
var seenIds = new Set();
var activeToasts = [];
var _booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function escapeHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function injectCSS(){
    if(document.getElementById('mpt-css')) return;
    var s=document.createElement('style'); s.id='mpt-css';
    s.textContent=[
        '.mpt-toast{position:fixed;left:50%;transform:translateX(-50%);z-index:9999;',
        'background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;padding:12px 18px;border-radius:14px;',
        'box-shadow:0 8px 24px rgba(0,168,132,.35);font-size:14px;font-weight:600;display:flex;align-items:center;',
        'gap:10px;max-width:90vw;cursor:pointer;animation:mpt-in .3s ease-out;transition:bottom .25s ease}',
        '.mpt-toast .mpt-ico{font-size:22px;flex-shrink:0;line-height:1}',
        '.mpt-toast .mpt-txt{line-height:1.3;flex:1;min-width:0}',
        '.mpt-toast .mpt-sub{font-size:11px;opacity:.92;font-weight:500;margin-top:2px}',
        '@keyframes mpt-in{from{opacity:0;transform:translate(-50%,20px)}to{opacity:1;transform:translate(-50%,0)}}',
        '.mpt-toast.mpt-leave{opacity:0;transform:translate(-50%,20px)!important}',
        '@media(max-width:600px){.mpt-toast{font-size:13px;padding:10px 14px}}',
    ].join('');
    document.head.appendChild(s);
}

function reflowStack(){
    activeToasts.forEach(function(t, idx){
        t.style.bottom = (TOAST_OFFSET_BASE + idx * TOAST_GAP) + 'px';
    });
}

function showToast(icon, title, sub){
    var t=document.createElement('div');
    t.className='mpt-toast';
    t.style.bottom = (TOAST_OFFSET_BASE + activeToasts.length * TOAST_GAP) + 'px';
    t.innerHTML = '<span class="mpt-ico">' + escapeHtml(icon) + '</span>' +
                  '<div class="mpt-txt"><div>' + escapeHtml(title) + '</div>' +
                  (sub ? '<div class="mpt-sub">' + escapeHtml(sub) + '</div>' : '') +
                  '</div>';
    document.body.appendChild(t);
    activeToasts.push(t);

    var dismiss=function(){
        t.classList.add('mpt-leave');
        setTimeout(function(){
            if(t.parentNode) t.parentNode.removeChild(t);
            var i = activeToasts.indexOf(t);
            if(i >= 0) activeToasts.splice(i, 1);
            reflowStack();
        }, 260);
    };
    t.addEventListener('click', dismiss);
    setTimeout(dismiss, 4500);
}

async function checkNotifications(){
    if(!isMember()) return;
    try{
        var res = await API.get('/notifications?limit=20');
        var items = (res && res.notifications) || (res && res.items) || res || [];
        if(!Array.isArray(items)) return;

        // Älteste zuerst → Toast-Stack natürlich aufgebaut
        items.slice().reverse().forEach(function(n){
            var id = n.id || n.notification_id;
            if(!id || seenIds.has(id)) return;
            if(n.is_read) { seenIds.add(id); return; }

            var type = n.type || '';
            if(type === 'gamification_points'){
                // Title = "📝 +15 Punkte" → komplett anzeigen, Trophy-Icon davor
                showToast("\u{2B50}", n.title || '+Punkte', n.message || '');
                seenIds.add(id);
            } else if(type === 'achievement'){
                showToast("\u{1F3C6}", n.title || 'Neues Abzeichen!', n.message || '');
                seenIds.add(id);
            } else if(type === 'level_up'){
                showToast("\u{1F389}", n.title || 'Level-Up!', n.message || '');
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
    // Initial: alle existierenden Notifications als gesehen markieren — kein Toast-Spam beim Login
    API.get('/notifications?limit=50').then(function(res){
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
