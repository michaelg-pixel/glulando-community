/**
 * member-rewards-education.js v1.0
 * Macht Member auf das Reward-System aufmerksam.
 *
 * 3 Mechaniken:
 *  1. Action-Button im Punkte-Toast: "Anzeigen" → oeffnet Rewards
 *  2. Schwellenwert-Banner: einmal pro Tag, wenn Member genug Punkte fuer
 *     guenstigsten Reward hat → "Deine erste Belohnung wartet!"
 *  3. First-Time-Hint: einmalig nach 1. Punkte-Erhalt → "Du hast jetzt Punkte gesammelt!"
 *
 * Sichtbarkeit-Tracking via localStorage (per User).
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var STORAGE_PREFIX = 'm-rew-edu-';
var booted = false;
var lastBalance = null;
var lastCheck = 0;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}
function userKey(suffix){
    var uid = (typeof State!=='undefined' && State.user) ? State.user.id : 'anon';
    return STORAGE_PREFIX + uid + '-' + suffix;
}
function todayStr(){
    var d = new Date();
    return d.getFullYear() + '-' + (d.getMonth()+1) + '-' + d.getDate();
}
function safeGet(k){ try { return localStorage.getItem(k); } catch(e){ return null; } }
function safeSet(k, v){ try { localStorage.setItem(k, v); } catch(e){} }

function injectCSS(){
    if(document.getElementById('m-rew-edu-css')) return;
    var s = document.createElement('style');
    s.id = 'm-rew-edu-css';
    s.textContent = [
        // Schwellenwert-Banner unten zentriert (ueber Mobile-Tabs)
        '.m-rew-banner{position:fixed;left:50%;transform:translateX(-50%);bottom:80px;z-index:997;',
        'background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;padding:12px 20px;',
        'border-radius:14px;font-size:14px;font-weight:600;display:flex;align-items:center;gap:10px;',
        'box-shadow:0 6px 18px rgba(0,168,132,.4);max-width:92vw;cursor:pointer;',
        'animation:m-rew-banner-in .4s ease-out}',
        '@keyframes m-rew-banner-in{from{opacity:0;transform:translate(-50%,20px)}to{opacity:1;transform:translate(-50%,0)}}',
        '.m-rew-banner.m-rew-leave{opacity:0;transform:translate(-50%,20px)!important;transition:all .25s}',
        '.m-rew-banner .m-rew-ico{font-size:20px}',
        '.m-rew-banner .m-rew-x{margin-left:8px;font-size:18px;opacity:.7;cursor:pointer;line-height:1}',
        '.m-rew-banner .m-rew-x:hover{opacity:1}',
        '@media(max-width:600px){.m-rew-banner{bottom:140px;font-size:13px;padding:10px 14px}}',
        // Toast-Action-Button (im bestehenden Punkte-Toast)
        '.mpt-toast .m-rew-action{margin-left:6px;background:rgba(255,255,255,.25);border:none;',
        'color:#fff;padding:4px 10px;border-radius:10px;font-size:11px;font-weight:700;cursor:pointer;',
        'font-family:inherit}',
        '.mpt-toast .m-rew-action:hover{background:rgba(255,255,255,.4)}',
    ].join('');
    document.head.appendChild(s);
}

// ─── Trigger: Rewards-Seite oeffnen ───────────────────────
function openRewards(){
    var trophy = document.querySelector('.wa-rb[data-s="rewards"]');
    if(trophy){ trophy.click(); return; }
    // Mobile-Fallback: Chip klicken
    var chip = document.getElementById('m-rew-chip');
    if(chip){ chip.click(); return; }
    // Letzter Fallback: zur Dashboard navigieren
    if(typeof Router !== 'undefined') Router.navigate('/dashboard');
}

// ─── Schwellenwert-Banner ─────────────────────────────────
function showBanner(text, durationMs){
    if(document.querySelector('.m-rew-banner')) return; // schon da
    var b = document.createElement('div');
    b.className = 'm-rew-banner';
    b.innerHTML = '<span class="m-rew-ico">\u{1F381}</span><span>' + text + '</span><span class="m-rew-x" data-x>\u00D7</span>';
    document.body.appendChild(b);

    var dismiss = function(e){
        if(e) e.stopPropagation();
        b.classList.add('m-rew-leave');
        setTimeout(function(){ if(b.parentNode) b.parentNode.removeChild(b); }, 280);
    };
    b.querySelector('[data-x]').addEventListener('click', dismiss);
    b.addEventListener('click', function(){ openRewards(); dismiss(); });
    setTimeout(dismiss, durationMs || 8000);
}

// ─── Pruefen: Hat Member genug Punkte fuer guenstigsten Reward? ─
async function checkAffordable(){
    var key = userKey('affordable-' + todayStr());
    if(safeGet(key)) return; // heute schon gezeigt
    var now = Date.now();
    if(now - lastCheck < 30000) return;
    lastCheck = now;
    try{
        var data = await API.get('/gamification/rewards');
        var rewards = (data && data.rewards) || [];
        var balance = (data && typeof data.balance === 'number') ? data.balance : 0;
        if(!rewards.length) return;
        // Nur "frische" Rewards (nicht eingeloest, lieferbar)
        var available = rewards.filter(function(r){
            return parseInt(r.already_redeemed||0) === 0
                && (!r.max_redemptions || r.current_redemptions < r.max_redemptions);
        });
        if(!available.length) return;
        var cheapest = available.reduce(function(a, b){
            return (parseInt(a.points_cost) <= parseInt(b.points_cost)) ? a : b;
        });
        if(balance >= parseInt(cheapest.points_cost)){
            safeSet(key, '1');
            showBanner('Du hast genug Punkte fuer eine Belohnung! Tippe hier zum Einloesen.', 9000);
        }
    } catch(e){}
}

// ─── First-Time-Hint nach erstem Punkte-Erhalt ────────────
async function firstTimeHint(currentBalance){
    var key = userKey('first-time');
    if(safeGet(key)) return;
    if(!currentBalance || currentBalance < 1) return;
    safeSet(key, '1');
    setTimeout(function(){
        showBanner('Du hast deine ersten Punkte! Hier kannst du Belohnungen einloesen.', 10000);
    }, 1500);
}

// ─── Action-Button in Punkte-Toast injizieren ─────────────
function patchToast(){
    if(typeof MutationObserver === 'undefined') return;
    var obs = new MutationObserver(function(mutations){
        mutations.forEach(function(m){
            m.addedNodes.forEach(function(n){
                if(!n || n.nodeType !== 1) return;
                if(!n.classList || !n.classList.contains('mpt-toast')) return;
                if(n.querySelector('.m-rew-action')) return;
                // Nur bei Punkte-Toasts (nicht Achievement/Level-Up)
                var icon = n.querySelector('.mpt-ico');
                if(!icon || icon.textContent.indexOf('\u2B50') === -1) return;
                var txt = n.querySelector('.mpt-txt');
                if(!txt) return;
                var btn = document.createElement('button');
                btn.className = 'm-rew-action';
                btn.type = 'button';
                btn.textContent = 'Einloesen \u2192';
                btn.addEventListener('click', function(e){
                    e.stopPropagation();
                    openRewards();
                });
                txt.appendChild(btn);
            });
        });
    });
    obs.observe(document.body, { childList: true, subtree: false });
}

// ─── Polling: Balance pruefen + Trigger ───────────────────
async function pollBalance(){
    if(!isMember()) return;
    try{
        var data = await API.get('/gamification/balance');
        var balance = (data && typeof data.points === 'number') ? data.points : null;
        if(balance === null) return;
        if(lastBalance === null){
            // First load: ggf. First-Time-Hint
            firstTimeHint(balance);
        }
        lastBalance = balance;
        // Schwellenwert nur pruefen wenn Balance > 0
        if(balance > 0) checkAffordable();
    } catch(e){}
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    patchToast();
    setTimeout(pollBalance, 2000);
    setInterval(pollBalance, 90000);
}

var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

})();
