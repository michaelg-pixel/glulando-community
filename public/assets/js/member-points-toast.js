/**
 * member-points-toast.js v1.3
 * v1.3 (2026-05-11): Dispatcht window event 'gulu:points-changed' wenn ein
 *      Punkte-/Badge-/Level-Up-Toast gezeigt wird. Der Mobile-Rewards-Chip
 *      hoert darauf und refresht seine Balance sofort statt erst nach Polling.
 * v1.2: badge_unlock – spektakulärer Badge-Toast mit Konfetti + längerer Anzeigezeit
 * v1.1: Bug-Fixes (stacking, escapeHtml, polling-limit)
 * v1.0: In-App Toast bei Punkten/Achievements/Level-Up.
 */
(function(){
'use strict';
if(typeof Toast==='undefined' || typeof API==='undefined') return;

var POLL_MS = 30000;
var TOAST_OFFSET_BASE = 90;
var TOAST_GAP = 75;
var seenIds = new Set();
var activeToasts = [];
var _booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function escapeHtml(s){
    return String(s||'').replace(/[&<>"']/g,function(c){
        return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function injectCSS(){
    if(document.getElementById('mpt-css')) return;
    var s=document.createElement('style'); s.id='mpt-css';
    s.textContent=
        '.mpt-toast{position:fixed;left:50%;transform:translateX(-50%);z-index:9999;'+
        'background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;padding:12px 18px;border-radius:14px;'+
        'box-shadow:0 8px 24px rgba(0,168,132,.35);font-size:14px;font-weight:600;display:flex;align-items:center;'+
        'gap:10px;max-width:90vw;cursor:pointer;animation:mpt-in .3s ease-out;transition:bottom .25s ease}'+
        '.mpt-toast.mpt-badge{background:linear-gradient(135deg,#7c3aed,#f59e0b);'+
        'box-shadow:0 12px 32px rgba(124,58,237,.45);padding:16px 22px;border-radius:18px;'+
        'animation:mpt-badge-in .4s cubic-bezier(.175,.885,.32,1.275)}'+
        '.mpt-toast .mpt-ico{font-size:22px;flex-shrink:0;line-height:1}'+
        '.mpt-toast.mpt-badge .mpt-ico{font-size:32px}'+
        '.mpt-toast .mpt-txt{line-height:1.3;flex:1;min-width:0}'+
        '.mpt-toast.mpt-badge .mpt-ttl{font-size:15px;font-weight:700}'+
        '.mpt-toast .mpt-sub{font-size:11px;opacity:.92;font-weight:500;margin-top:2px}'+
        '.mpt-toast.mpt-badge .mpt-sub{font-size:12px;opacity:.95}'+
        '.mpt-confetti{position:fixed;pointer-events:none;z-index:10000;font-size:20px;animation:mpt-fall 1.8s ease-in forwards}'+
        '@keyframes mpt-in{from{opacity:0;transform:translate(-50%,20px)}to{opacity:1;transform:translate(-50%,0)}}'+
        '@keyframes mpt-badge-in{from{opacity:0;transform:translate(-50%,30px) scale(.8)}to{opacity:1;transform:translate(-50%,0) scale(1)}}'+
        '@keyframes mpt-fall{0%{opacity:1;transform:translateY(0) rotate(0deg)}100%{opacity:0;transform:translateY(120px) rotate(360deg)}}'+
        '.mpt-toast.mpt-leave{opacity:0;transform:translate(-50%,20px)!important}'+
        '@media(max-width:600px){.mpt-toast{font-size:13px;padding:10px 14px}.mpt-toast.mpt-badge{padding:14px 18px}}';
    document.head.appendChild(s);
}

function spawnConfetti(anchorEl){
    var emojis = ['🎉','✨','🌟','🎊','💫','⭐'];
    var rect = anchorEl.getBoundingClientRect();
    for(var i=0;i<8;i++){
        (function(idx){
            setTimeout(function(){
                var el=document.createElement('span');
                el.className='mpt-confetti';
                el.textContent=emojis[idx%emojis.length];
                el.style.left=(rect.left+Math.random()*rect.width)+'px';
                el.style.top=(rect.top-10)+'px';
                document.body.appendChild(el);
                setTimeout(function(){if(el.parentNode)el.parentNode.removeChild(el);},1900);
            },idx*100);
        })(i);
    }
}

function reflowStack(){
    activeToasts.forEach(function(t,idx){
        t.style.bottom=(TOAST_OFFSET_BASE+idx*TOAST_GAP)+'px';
    });
}

function showToast(icon, title, sub, isBadge){
    var t=document.createElement('div');
    t.className='mpt-toast'+(isBadge?' mpt-badge':'');
    t.style.bottom=(TOAST_OFFSET_BASE+activeToasts.length*TOAST_GAP)+'px';
    t.innerHTML='<span class="mpt-ico">'+escapeHtml(icon)+'</span>'+
        '<div class="mpt-txt"><div class="mpt-ttl">'+escapeHtml(title)+'</div>'+
        (sub?'<div class="mpt-sub">'+escapeHtml(sub)+'</div>':'')+
        '</div>';
    document.body.appendChild(t);
    activeToasts.push(t);

    if(isBadge) spawnConfetti(t);

    var duration = isBadge ? 6500 : 4500;
    var dismiss=function(){
        t.classList.add('mpt-leave');
        setTimeout(function(){
            if(t.parentNode) t.parentNode.removeChild(t);
            var i=activeToasts.indexOf(t);
            if(i>=0) activeToasts.splice(i,1);
            reflowStack();
        },260);
    };
    t.addEventListener('click',dismiss);
    setTimeout(dismiss,duration);
}

// v1.3: Sofort-Refresh-Trigger fuer den Rewards-Chip
function notifyPointsChanged(){
    try {
        window.dispatchEvent(new CustomEvent('gulu:points-changed'));
    } catch(e) {}
}

async function checkNotifications(){
    if(!isMember()) return;
    try{
        var res=await API.get('/notifications?limit=20');
        var items=(res&&res.notifications)||(res&&res.items)||res||[];
        if(!Array.isArray(items)) return;

        items.slice().reverse().forEach(function(n){
            var id=n.id||n.notification_id;
            if(!id||seenIds.has(id)) return;
            if(n.is_read){seenIds.add(id);return;}

            var type=n.type||'';
            if(type==='badge_unlock'){
                showToast('\u{1F3C5}',n.title||'Abzeichen freigeschaltet!',n.message||'',true);
                seenIds.add(id);
                notifyPointsChanged();
            } else if(type==='gamification_points'){
                showToast('\u{2B50}',n.title||'+Punkte',n.message||'',false);
                seenIds.add(id);
                notifyPointsChanged();
            } else if(type==='achievement'){
                showToast('\u{1F3C6}',n.title||'Neues Abzeichen!',n.message||'',false);
                seenIds.add(id);
                notifyPointsChanged();
            } else if(type==='level_up'){
                showToast('\u{1F389}',n.title||'Level-Up!',n.message||'',false);
                seenIds.add(id);
                notifyPointsChanged();
            } else {
                seenIds.add(id);
            }
        });
    }catch(e){}
}

function init(){
    if(_booted) return;
    if(typeof State==='undefined'||!State.user) return;
    if(!isMember()) return;
    _booted=true;
    injectCSS();
    API.get('/notifications?limit=50').then(function(res){
        var items=(res&&res.notifications)||(res&&res.items)||res||[];
        if(Array.isArray(items)) items.forEach(function(n){
            var id=n.id||n.notification_id;
            if(id) seenIds.add(id);
        });
    }).catch(function(){});
    setInterval(checkNotifications,POLL_MS);
}

var _bootInt=setInterval(function(){
    if(typeof State!=='undefined'&&State.user){
        clearInterval(_bootInt);
        init();
    }
},500);
})();
