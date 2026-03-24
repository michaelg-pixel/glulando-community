/**
 * member-hub-wa-enhance.js — Hub Upgrades v1.1
 * 1. Credit-Balance Badge im Header
 * 2. FAB-Button (neuer Chat / Coach)
 * 3. Coach-Tab: Avatar-Puls, Typing-Dots, besseres Layout
 *    (via MutationObserver — IIFE-safe override)
 * 20260324-v002
 */
(function(){
if(typeof Router==='undefined') return;

var _enhReady = setInterval(function(){
    if(!document.querySelector('.wa-hub')) return;
    clearInterval(_enhReady);
    _enhanceHeader();
    _injectFAB();
    _startCoachObserver();
    _enhanceCSS();
}, 200);

/* Re-run on SPA navigation back to /dashboard */
var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p === '/dashboard' && _lastPath !== '/dashboard'){
        setTimeout(function(){
            _enhanceHeader();
            _injectFAB();
        }, 300);
    }
    _lastPath = p;
}, 400);

/* ── 1. Credit-Balance im Header ──────────── */

async function _enhanceHeader(){
    var actions = document.querySelector('.wa-header-actions');
    if(!actions || document.getElementById('wa-credit-badge')) return;

    var bal = 0;
    try {
        var res = await API.get('/credits/balance');
        bal = res?.balance ?? 0;
    } catch(_){}

    var btn = document.createElement('button');
    btn.id = 'wa-credit-badge';
    btn.className = 'wa-credit-btn';
    btn.innerHTML = '&#128142; ' + bal;
    btn.title = bal + ' Credits';
    btn.onclick = function(){ Router.navigate('/credits'); };
    actions.insertBefore(btn, actions.firstChild);
}

/* ── 2. FAB-Button ────────────────────────── */

function _injectFAB(){
    if(document.getElementById('wa-fab')) return;
    var fab = document.createElement('button');
    fab.id = 'wa-fab';
    fab.className = 'wa-fab';
    fab.innerHTML = '&#9998;';
    fab.title = 'Neuer Chat';
    fab.onclick = function(){ _showFABMenu(); };
    var hub = document.querySelector('.wa-hub');
    if(hub) hub.appendChild(fab);
}

function _showFABMenu(){
    var old = document.getElementById('wa-fab-menu');
    if(old){ old.remove(); return; }

    var menu = document.createElement('div');
    menu.id = 'wa-fab-menu';
    menu.className = 'wa-fab-menu';
    menu.innerHTML =
        '<button class="wa-fab-item" data-r="/chat">' +
            '<span class="wa-fab-ic">&#129302;</span> KI-Coach fragen</button>' +
        '<button class="wa-fab-item" data-r="/messages">' +
            '<span class="wa-fab-ic">&#128172;</span> Chat-Raum</button>' +
        '<button class="wa-fab-item" data-r="/spaces">' +
            '<span class="wa-fab-ic">&#128101;</span> Space beitreten</button>';
    menu.addEventListener('click', function(e){
        var item = e.target.closest('.wa-fab-item');
        if(item && item.dataset.r){
            Router.navigate(item.dataset.r);
            menu.remove();
        }
    });

    var hub = document.querySelector('.wa-hub');
    if(hub) hub.appendChild(menu);

    setTimeout(function(){
        document.addEventListener('click', function _cls(e){
            if(!e.target.closest('#wa-fab-menu') && !e.target.closest('#wa-fab')){
                var m = document.getElementById('wa-fab-menu');
                if(m) m.remove();
                document.removeEventListener('click', _cls);
            }
        });
    }, 50);
}

/* ── 3. Coach-Tab Enhancement (MutationObserver) ── */

function _startCoachObserver(){
    var content = document.getElementById('wa-content');
    if(!content) return;

    var obs = new MutationObserver(function(){
        var coach = content.querySelector('.wa-coach');
        if(!coach || coach.dataset.enhanced) return;
        coach.dataset.enhanced = '1';
        _upgradeCoach(coach);
    });
    obs.observe(content, { childList: true, subtree: true });
}

function _upgradeCoach(el){
    var coachName = 'KI-Coach';
    var coachAvatar = '';
    if(typeof BubbleAgent !== 'undefined' && BubbleAgent.coach){
        if(BubbleAgent.coach.name) coachName = BubbleAgent.coach.name;
        if(BubbleAgent.coach.avatar) coachAvatar = BubbleAgent.coach.avatar;
    }

    /* Replace content but keep parent */
    el.classList.add('wa-coach-v2');
    el.innerHTML =
        '<div class="wa-coach-avatar wa-coach-pulse">' +
            (coachAvatar
                ? '<img src="'+H.esc(coachAvatar)+'" class="wa-coach-img">'
                : '<span class="wa-coach-emoji">&#129302;</span>') +
        '</div>' +
        '<div class="wa-coach-name">'+H.esc(coachName)+'</div>' +
        '<div class="wa-coach-status">' +
            '<span class="wa-online-dot"></span> Online' +
        '</div>' +
        '<div class="wa-coach-typing" id="wa-typing">' +
            '<span></span><span></span><span></span>' +
            '<em>Bereit zu helfen...</em>' +
        '</div>' +
        '<div class="wa-coach-chips" id="wa-coach-chips">' +
            '<button class="wa-chip" data-r="/chat">&#128172; Chat starten</button>' +
            '<button class="wa-chip" data-r="/courses">&#128218; Meine Kurse</button>' +
            '<button class="wa-chip" data-r="/spaces">&#128101; Community</button>' +
            '<button class="wa-chip" data-r="/credits">&#128142; Credits</button>' +
        '</div>' +
        '<div class="wa-coach-input">' +
            '<input id="wa-coach-msg" placeholder="Nachricht an '+H.esc(coachName)+'..." autocomplete="off">' +
            '<button id="wa-coach-send">&#10148;</button>' +
        '</div>';

    document.getElementById('wa-coach-send')?.addEventListener('click', function(){ _sendMsg(); });
    document.getElementById('wa-coach-msg')?.addEventListener('keydown', function(e){ if(e.key==='Enter') _sendMsg(); });
    document.getElementById('wa-coach-chips')?.addEventListener('click', function(e){
        var btn = e.target.closest('.wa-chip');
        if(btn && btn.dataset.r) Router.navigate(btn.dataset.r);
    });

    setTimeout(function(){
        var t = document.getElementById('wa-typing');
        if(t) t.classList.add('wa-typing-active');
    }, 1200);
}

function _sendMsg(){
    var inp = document.getElementById('wa-coach-msg');
    var msg = inp?.value?.trim();
    if(!msg) return;
    try{ sessionStorage.setItem('gl_coach_msg', msg); }catch(_){}
    Router.navigate('/chat');
}

/* ── Enhanced CSS ─────────────────────────── */

function _enhanceCSS(){
    if(document.getElementById('wa-enhance-css')) return;
    var s = document.createElement('style'); s.id = 'wa-enhance-css';
    s.textContent = [
        '.wa-credit-btn{display:flex;align-items:center;gap:4px;padding:5px 12px;border-radius:16px;border:none;font-size:13px;font-weight:700;cursor:pointer;transition:all .2s}',
        '.dark .wa-credit-btn{background:rgba(37,211,102,.12);color:#25D366}',
        'body:not(.dark) .wa-credit-btn{background:#dcfce7;color:#16a34a}',
        '.wa-credit-btn:active{transform:scale(.95)}',
        '.wa-fab{position:absolute;bottom:20px;right:16px;width:56px;height:56px;border-radius:50%;border:none;font-size:24px;color:#fff;background:#25D366;box-shadow:0 4px 16px rgba(37,211,102,.4);cursor:pointer;z-index:50;transition:all .2s}',
        '.wa-fab:active{transform:scale(.9)}',
        '.wa-fab-menu{position:absolute;bottom:84px;right:16px;z-index:51;display:flex;flex-direction:column;gap:6px;animation:waSlideUp .2s ease}',
        '.wa-fab-item{display:flex;align-items:center;gap:10px;padding:10px 18px;border-radius:22px;border:none;font-size:14px;font-weight:500;cursor:pointer;white-space:nowrap;transition:all .15s;box-shadow:0 2px 12px rgba(0,0,0,.15)}',
        '.dark .wa-fab-item{background:#1f2c34;color:#e9edef}body:not(.dark) .wa-fab-item{background:#fff;color:#1e293b}',
        '.wa-fab-item:active{transform:scale(.96)}',
        '.wa-fab-ic{font-size:18px}',
        '@keyframes waSlideUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}',
        '.wa-coach-v2{gap:6px}',
        '.wa-coach-pulse{animation:waCoachPulse 2.5s ease-in-out infinite}',
        '@keyframes waCoachPulse{0%,100%{box-shadow:0 0 0 0 rgba(37,211,102,.3)}50%{box-shadow:0 0 0 14px rgba(37,211,102,0)}}',
        '.wa-coach-img{width:100%;height:100%;border-radius:50%;object-fit:cover}',
        '.wa-coach-emoji{font-size:40px;line-height:1}',
        '.wa-coach-status{display:flex;align-items:center;gap:6px;font-size:13px;margin-bottom:4px}',
        '.dark .wa-coach-status{color:#8696a0}body:not(.dark) .wa-coach-status{color:#64748b}',
        '.wa-online-dot{width:8px;height:8px;border-radius:50%;background:#25D366;flex-shrink:0}',
        '.wa-coach-typing{display:flex;align-items:center;gap:6px;padding:8px 16px;border-radius:18px;margin-bottom:16px;opacity:0;transform:translateY(8px);transition:all .4s ease}',
        '.dark .wa-coach-typing{background:rgba(255,255,255,.04)}body:not(.dark) .wa-coach-typing{background:#f1f5f9}',
        '.wa-typing-active{opacity:1;transform:translateY(0)}',
        '.wa-coach-typing span{width:7px;height:7px;border-radius:50%;animation:waTypeDot 1.4s ease-in-out infinite}',
        '.dark .wa-coach-typing span{background:#25D366}body:not(.dark) .wa-coach-typing span{background:#16a34a}',
        '.wa-coach-typing span:nth-child(2){animation-delay:.2s}',
        '.wa-coach-typing span:nth-child(3){animation-delay:.4s}',
        '.wa-coach-typing em{font-style:normal;font-size:13px;opacity:.5}',
        '@keyframes waTypeDot{0%,60%,100%{transform:scale(1);opacity:.4}30%{transform:scale(1.4);opacity:1}}'
    ].join('\n');
    document.head.appendChild(s);
}

/* Cleanup FAB when leaving dashboard */
var _wasFab = false;
setInterval(function(){
    var on = location.pathname === '/dashboard';
    if(!on && _wasFab){
        var fab = document.getElementById('wa-fab');
        var menu = document.getElementById('wa-fab-menu');
        if(fab) fab.remove();
        if(menu) menu.remove();
    }
    _wasFab = on;
}, 400);

})();
