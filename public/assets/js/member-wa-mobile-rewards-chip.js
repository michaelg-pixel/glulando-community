/**
 * member-wa-mobile-rewards-chip.js v1.0
 * Kompakter Punkte-Chip oben rechts auf Mobile.
 * - Klick oeffnet Rewards-Seite (triggert bestehenden Trophy-Button)
 * - Desktop: versteckt (dort existiert Trophy in wa-rail-top)
 * - Polling alle 60s fuer aktuellen Punktestand
 * - Versteckt sich wenn Member bereits in Rewards-Ansicht ist
 *
 * Loest Mobile-UX-Luecke: vorher waren Rewards auf Mobile nicht findbar.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var POLL_MS = 60000;
var chip = null;
var lastBalance = null;
var booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function injectCSS(){
    if(document.getElementById('m-rew-chip-css')) return;
    var s = document.createElement('style');
    s.id = 'm-rew-chip-css';
    s.textContent = [
        '#m-rew-chip{position:fixed;top:10px;right:12px;z-index:998;',
        'background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;',
        'padding:6px 12px;border-radius:18px;font-size:13px;font-weight:700;',
        'display:none;align-items:center;gap:5px;cursor:pointer;',
        'box-shadow:0 3px 10px rgba(0,168,132,.35);user-select:none;',
        'transition:transform .15s ease,opacity .2s ease;border:none;',
        'font-family:inherit;line-height:1}',
        '#m-rew-chip:active{transform:scale(.94)}',
        '#m-rew-chip.m-rew-pulse{animation:m-rew-pulse .5s ease}',
        '@keyframes m-rew-pulse{0%{transform:scale(1)}50%{transform:scale(1.15)}100%{transform:scale(1)}}',
        '#m-rew-chip .m-rew-ico{font-size:14px;line-height:1}',
        '@media(max-width:768px){#m-rew-chip{display:flex}}',
        '#m-rew-chip.m-rew-hidden{opacity:0;pointer-events:none}',
    ].join('');
    document.head.appendChild(s);
}

function createChip(){
    if(chip) return;
    chip = document.createElement('button');
    chip.id = 'm-rew-chip';
    chip.type = 'button';
    chip.setAttribute('aria-label', 'Punkte und Belohnungen');
    chip.innerHTML = '<span class="m-rew-ico">\u2B50</span><span id="m-rew-bal">--</span>';
    document.body.appendChild(chip);

    chip.addEventListener('click', function(e){
        e.stopPropagation();
        openRewards();
    });
}

function openRewards(){
    // Triggert bestehenden Trophy-Button im wa-rail-top (member-wa-gamification.js)
    var trophyBtn = document.querySelector('.wa-rb[data-s="rewards"]');
    if(trophyBtn){
        trophyBtn.click();
        return;
    }
    // Fallback: zum Dashboard navigieren, dann erneut versuchen
    if(typeof Router !== 'undefined' && location.pathname !== '/dashboard'){
        Router.navigate('/dashboard');
        setTimeout(function(){
            var btn = document.querySelector('.wa-rb[data-s="rewards"]');
            if(btn) btn.click();
        }, 400);
    }
}

async function updateBalance(){
    if(!isMember()) return;
    try{
        var data = await API.get('/gamification/rewards');
        var balance = (data && typeof data.balance === 'number') ? data.balance : 0;
        if(balance !== lastBalance){
            var prev = lastBalance;
            lastBalance = balance;
            var bal = document.getElementById('m-rew-bal');
            if(bal){
                bal.textContent = balance;
                // Pulse-Animation bei Punkte-Zuwachs (nicht beim ersten Load)
                if(prev !== null && balance > prev && chip){
                    chip.classList.add('m-rew-pulse');
                    setTimeout(function(){ chip.classList.remove('m-rew-pulse'); }, 600);
                }
            }
        }
    } catch(e){
        // silent — kein Toast-Spam wenn API kurz nicht erreichbar
    }
}

// Versteckt Chip wenn Member gerade in Rewards-Ansicht ist (Doppelung vermeiden)
function checkVisibility(){
    if(!chip) return;
    var shell = document.getElementById('wa-shell');
    var inRewards = false;
    if(shell){
        var activeRb = shell.querySelector('.wa-rb.active[data-s="rewards"]');
        var titleEl = document.getElementById('wa-lh-title');
        var titleTxt = titleEl ? (titleEl.textContent || '').trim() : '';
        if(activeRb || titleTxt === 'Rewards') inRewards = true;
    }
    chip.classList.toggle('m-rew-hidden', inRewards);
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    createChip();
    updateBalance();
    setInterval(updateBalance, POLL_MS);
    setInterval(checkVisibility, 800);
}

// Wartet auf State.user (analog member-points-toast.js Pattern)
var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

})();
