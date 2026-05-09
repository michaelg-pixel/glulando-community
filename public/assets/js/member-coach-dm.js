/**
 * member-coach-dm.js v1.0
 * Coach-DM-UI: Floating Action Button + Modal fuer Priority-Nachricht.
 * Sichtbar nur wenn Member einen aktiven coach_dm_voucher hat.
 *
 * Flow:
 *  1. Status pruefen via /coach-dm/status (mit 60s Cache)
 *  2. Wenn has_voucher: FAB-Button rechts unten (mit Krone-Badge)
 *  3. Klick → Modal mit Coach-Avatar + Textarea
 *  4. Submit → /coach-dm/send → Voucher konsumiert + Toast + Navigation zur Inbox
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var hasVoucher = false;
var coach = null;
var lastFetch = 0;
var fab = null;
var booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-cdm-css')) return;
    var s = document.createElement('style');
    s.id = 'm-cdm-css';
    s.textContent = [
        // FAB rechts unten
        '#m-cdm-fab{position:fixed;right:18px;bottom:90px;z-index:996;',
        'background:linear-gradient(135deg,#7C3AED,#EC4899);color:#fff;',
        'border:none;border-radius:50%;width:54px;height:54px;cursor:pointer;',
        'box-shadow:0 6px 18px rgba(124,58,237,.45);display:none;align-items:center;',
        'justify-content:center;transition:transform .2s ease;font-size:24px}',
        '#m-cdm-fab:hover{transform:scale(1.08)}',
        '#m-cdm-fab.m-cdm-show{display:flex;animation:m-cdm-pop .4s ease-out}',
        '@keyframes m-cdm-pop{0%{transform:scale(0);opacity:0}100%{transform:scale(1);opacity:1}}',
        '#m-cdm-fab .m-cdm-badge{position:absolute;top:-4px;right:-4px;',
        'background:#FFD700;color:#5a3a00;border-radius:50%;width:22px;height:22px;',
        'display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;',
        'box-shadow:0 2px 5px rgba(0,0,0,.2)}',
        '@media(max-width:768px){#m-cdm-fab{bottom:130px;right:14px;width:50px;height:50px;font-size:22px}}',
        // Modal
        '.m-cdm-modal{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;',
        'display:flex;align-items:flex-end;justify-content:center;padding:0}',
        '.m-cdm-inner{background:#fff;border-radius:20px 20px 0 0;padding:22px;',
        'max-width:480px;width:100%;max-height:88vh;overflow-y:auto;',
        'box-shadow:0 -8px 30px rgba(0,0,0,.25);animation:m-cdm-slide .3s ease-out}',
        '@keyframes m-cdm-slide{from{transform:translateY(100%)}to{transform:translateY(0)}}',
        '@media(min-width:601px){.m-cdm-modal{align-items:center;padding:20px}',
        '.m-cdm-inner{border-radius:18px}}',
        '.m-cdm-head{display:flex;align-items:center;gap:12px;margin-bottom:14px}',
        '.m-cdm-head img,.m-cdm-head .m-cdm-av-fb{width:48px;height:48px;border-radius:50%;',
        'object-fit:cover;background:linear-gradient(135deg,#7C3AED,#EC4899);',
        'display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:20px}',
        '.m-cdm-head h3{margin:0;font-size:16px;font-weight:700}',
        '.m-cdm-head .m-cdm-sub{font-size:13px;color:#667781;margin-top:2px}',
        '.m-cdm-info{background:linear-gradient(135deg,#FEF3C7,#FDE68A);padding:10px 12px;',
        'border-radius:10px;font-size:13px;color:#78350F;margin-bottom:12px;',
        'display:flex;align-items:start;gap:8px;line-height:1.4}',
        '.m-cdm-info .m-cdm-ico{font-size:16px;flex-shrink:0}',
        '.m-cdm-textarea{width:100%;min-height:130px;padding:12px;border-radius:10px;',
        'border:1px solid #d1d7db;font-size:14px;font-family:inherit;resize:vertical;',
        'box-sizing:border-box;line-height:1.5}',
        '.m-cdm-textarea:focus{outline:none;border-color:#7C3AED}',
        '.m-cdm-counter{font-size:11px;color:#999;text-align:right;margin-top:4px}',
        '.m-cdm-actions{display:flex;gap:8px;margin-top:14px}',
        '.m-cdm-actions button{flex:1;padding:12px;border:none;border-radius:10px;',
        'font-size:14px;font-weight:600;cursor:pointer;font-family:inherit}',
        '.m-cdm-cancel{background:#f0f2f5;color:#3b4a54}',
        '.m-cdm-send{background:linear-gradient(135deg,#7C3AED,#EC4899);color:#fff}',
        '.m-cdm-send:disabled{opacity:.5;cursor:not-allowed}',
    ].join('');
    document.head.appendChild(s);
}

async function refreshStatus(force){
    var now = Date.now();
    if(!force && now - lastFetch < 60000) return;
    lastFetch = now;
    try{
        var data = await API.get('/coach-dm/status');
        hasVoucher = !!(data && data.has_voucher);
        coach = (data && data.coach) || null;
        toggleFab();
    } catch(e){
        hasVoucher = false;
        toggleFab();
    }
}

function toggleFab(){
    if(!fab) return;
    fab.classList.toggle('m-cdm-show', hasVoucher && !!coach);
}

function createFab(){
    if(fab) return;
    fab = document.createElement('button');
    fab.id = 'm-cdm-fab';
    fab.type = 'button';
    fab.title = 'Direkter Draht zum Coach';
    fab.setAttribute('aria-label', 'Direkter Draht zum Coach');
    fab.innerHTML = '\u{1F451}<span class="m-cdm-badge">1</span>';
    document.body.appendChild(fab);
    fab.addEventListener('click', openModal);
}

function avatarHtml(){
    var fallback = (coach && coach.name) ? coach.name.charAt(0).toUpperCase() : 'C';
    if(coach && coach.avatar){
        return '<img src="' + escAttr(coach.avatar) + '" alt="">';
    }
    return '<div class="m-cdm-av-fb">' + escHtml(fallback) + '</div>';
}

function escHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}
function escAttr(s){ return escHtml(s); }

function openModal(){
    if(!hasVoucher || !coach) return;
    var modal = document.createElement('div');
    modal.className = 'm-cdm-modal';
    modal.innerHTML =
        '<div class="m-cdm-inner">' +
        '<div class="m-cdm-head">' +
        avatarHtml() +
        '<div><h3>' + escHtml(coach.name || 'Coach') + '</h3>' +
        '<div class="m-cdm-sub">Direkter Draht freigeschaltet</div></div>' +
        '</div>' +
        '<div class="m-cdm-info"><span class="m-cdm-ico">\u{2B50}</span>' +
        '<span>Deine Nachricht wird mit hoher Prioritaet markiert. Der Coach bekommt eine Push-Benachrichtigung.</span>' +
        '</div>' +
        '<textarea class="m-cdm-textarea" id="m-cdm-text" placeholder="Schreib deine Nachricht…" maxlength="1500"></textarea>' +
        '<div class="m-cdm-counter"><span id="m-cdm-cnt">0</span> / 1500</div>' +
        '<div class="m-cdm-actions">' +
        '<button class="m-cdm-cancel" id="m-cdm-x">Abbrechen</button>' +
        '<button class="m-cdm-send" id="m-cdm-go" disabled>Senden</button>' +
        '</div></div>';
    document.body.appendChild(modal);

    var ta = modal.querySelector('#m-cdm-text');
    var cnt = modal.querySelector('#m-cdm-cnt');
    var go = modal.querySelector('#m-cdm-go');

    ta.addEventListener('input', function(){
        var len = ta.value.length;
        cnt.textContent = len;
        go.disabled = len < 5;
    });
    setTimeout(function(){ ta.focus(); }, 100);

    function close(){ modal.remove(); }
    modal.querySelector('#m-cdm-x').addEventListener('click', close);
    modal.addEventListener('click', function(e){ if(e.target===modal) close(); });

    go.addEventListener('click', async function(){
        var msg = ta.value.trim();
        if(msg.length < 5) return;
        go.disabled = true;
        go.textContent = 'Sende…';
        try{
            var res = await API.post('/coach-dm/send', { message: msg });
            if(res){
                if(typeof Toast !== 'undefined') Toast.success(res.message || 'Nachricht gesendet!');
                close();
                hasVoucher = false;
                toggleFab();
                // Optional: zur DM-Inbox navigieren
                if(res.room_id && typeof Router !== 'undefined'){
                    setTimeout(function(){
                        try { Router.navigate('/dashboard'); } catch(e){}
                    }, 600);
                }
            }
        } catch(e){
            if(typeof Toast !== 'undefined') Toast.error('Fehler beim Senden');
            go.disabled = false;
            go.textContent = 'Senden';
        }
    });
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    createFab();
    refreshStatus(true);

    // Tab-Focus → re-fetch
    document.addEventListener('visibilitychange', function(){
        if(!document.hidden) refreshStatus(false);
    });

    // Hook in API.post fuer redeem → re-fetch nach Einloesung
    if(typeof window.API !== 'undefined' && window.API.post){
        var origPost = window.API.post;
        window.API.post = function(){
            var args = arguments;
            var p = origPost.apply(this, args);
            try{
                var url = String(args[0]||'');
                if(url.indexOf('/gamification/redeem') !== -1){
                    Promise.resolve(p).then(function(){ setTimeout(function(){ refreshStatus(true); }, 500); });
                }
            } catch(e){}
            return p;
        };
    }
}

var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

})();
