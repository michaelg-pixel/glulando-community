/**
 * glulando — Bubble UI Polish v1.1
 * v1.1: Widgets bleiben IMMER sichtbar (kein Auto-Collapse).
 *        Theme-Toggle nach links neben Sound-Button verschoben.
 * v1.0: Textarea, Scroll-Indicator, Close-Button, Dark-Mode-Fix
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// ══════════════════════════════════════════
// 1. AUTO-EXPAND TEXTAREA
// ══════════════════════════════════════════
function upgradeInput(inputId){
    var input = document.getElementById(inputId);
    if(!input || input.tagName === 'TEXTAREA') return;
    var ta = document.createElement('textarea');
    ta.id = input.id;
    ta.placeholder = input.placeholder;
    ta.autocomplete = 'off';
    ta.className = input.className || '';
    ta.rows = 1;
    ta.style.cssText = 'resize:none;overflow:hidden;min-height:40px;max-height:120px;line-height:1.4;padding:10px 14px;box-sizing:border-box;width:100%;font-size:inherit;font-family:inherit;border:none;background:transparent;color:inherit;outline:none';
    input.parentNode.replaceChild(ta, input);

    ta.addEventListener('input', function(){
        ta.style.height = 'auto';
        ta.style.height = Math.min(ta.scrollHeight, 120) + 'px';
    });
    ta.addEventListener('keydown', function(e){
        if(e.key === 'Enter' && !e.shiftKey){
            e.preventDefault();
            BubbleAgent.send(ta.value);
            ta.style.height = 'auto';
        }
    });
}

var _origBHE = BubbleAgent.bindHomeEvents;
BubbleAgent.bindHomeEvents = function(){
    _origBHE.call(this);
    setTimeout(function(){ upgradeInput('ba-home-input'); }, 50);
};

var _origBFE = BubbleAgent.bindFeatureEvents;
BubbleAgent.bindFeatureEvents = function(){
    _origBFE.call(this);
    setTimeout(function(){ upgradeInput('ba-feat-input'); }, 50);
};

// ══════════════════════════════════════════
// 2. SCROLL-TO-BOTTOM INDICATOR
// ══════════════════════════════════════════
function addScrollIndicator(containerId){
    var el = document.getElementById(containerId);
    if(!el || document.getElementById('ba-scroll-ind-'+containerId)) return;

    var ind = document.createElement('button');
    ind.id = 'ba-scroll-ind-'+containerId;
    ind.className = 'ba-scroll-ind';
    ind.innerHTML = '&#8595;';
    ind.style.display = 'none';
    el.parentElement.style.position = 'relative';
    el.parentElement.appendChild(ind);

    var checkScroll = function(){
        var gap = el.scrollHeight - el.scrollTop - el.clientHeight;
        ind.style.display = gap > 150 ? 'flex' : 'none';
    };

    el.addEventListener('scroll', checkScroll);
    ind.addEventListener('click', function(){
        el.scrollTo({top:el.scrollHeight, behavior:'smooth'});
        ind.style.display = 'none';
    });

    new MutationObserver(function(){ setTimeout(checkScroll, 100); })
        .observe(el, {childList:true});
}

var _origRH2 = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _origRH2.call(this);
    setTimeout(function(){ addScrollIndicator('ba-home-messages'); }, 150);
};

// ══════════════════════════════════════════
// 3. THEME-TOGGLE NACH LINKS VERSCHIEBEN
// (neben Sound-Button, oben links)
// ══════════════════════════════════════════
var _origRH3 = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _origRH3.call(this);
    setTimeout(function(){
        var themeBtn = document.getElementById('ba-theme-toggle');
        var soundBtn = document.getElementById('ba-sound-toggle');
        var topbar = document.querySelector('.ba-topbar-home');
        if(!themeBtn || !topbar) return;

        // Container links oben fuer Sound + Theme
        var leftWrap = document.getElementById('ba-topbar-left');
        if(!leftWrap){
            leftWrap = document.createElement('div');
            leftWrap.id = 'ba-topbar-left';
            leftWrap.className = 'ba-topbar-left';
            topbar.insertBefore(leftWrap, topbar.firstChild);
        }

        // Sound-Button nach links (falls vorhanden)
        if(soundBtn && soundBtn.parentElement !== leftWrap){
            leftWrap.appendChild(soundBtn);
        }
        // Theme-Button daneben
        if(themeBtn.parentElement !== leftWrap){
            leftWrap.appendChild(themeBtn);
        }
    }, 80);
};

// ══════════════════════════════════════════
// 4. DARK-MODE-ZWANG ENTFERNEN
// ══════════════════════════════════════════
var _origFS = BubbleAgent._setFullscreen;
BubbleAgent._setFullscreen = function(on){
    _origFS.call(this, on);
    if(on){
        var userPref = localStorage.getItem('gl_dark');
        if(userPref === '0'){
            document.body.classList.remove('dark');
            document.documentElement.classList.remove('dark');
        }
    }
};

// ══════════════════════════════════════════
// CSS
// ══════════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-ui-polish-css';
css.textContent = [
/* Topbar Left Container */
'.ba-topbar-left{display:flex;gap:6px;align-items:center}',

/* Scroll Indicator */
'.ba-scroll-ind{position:absolute;bottom:60px;left:50%;transform:translateX(-50%);width:36px;height:36px;border-radius:50%;border:none;cursor:pointer;font-size:18px;display:flex;align-items:center;justify-content:center;z-index:20;transition:all .2s;animation:ba-bounce .6s ease infinite alternate}',
'.dark .ba-scroll-ind{background:rgba(255,255,255,0.15);color:#fff;backdrop-filter:blur(8px)}',
'body:not(.dark) .ba-scroll-ind{background:rgba(0,0,0,0.08);color:#1e293b;box-shadow:0 2px 8px rgba(0,0,0,0.1)}',
'.ba-scroll-ind:hover{transform:translateX(-50%) scale(1.1)}',
'@keyframes ba-bounce{to{transform:translateX(-50%) translateY(-4px)}}',

/* Close Button Dark Mode Fix */
'.ba-panel-close{color:rgba(255,255,255,0.8)!important;font-size:24px!important;background:rgba(255,255,255,0.1)!important;border-radius:50%!important;width:32px!important;height:32px!important;display:flex!important;align-items:center!important;justify-content:center!important;border:1px solid rgba(255,255,255,0.15)!important}',
'.ba-panel-close:hover{background:rgba(255,255,255,0.2)!important}',
'body:not(.dark) .ba-panel-close{color:rgba(0,0,0,0.6)!important;background:rgba(0,0,0,0.05)!important;border-color:rgba(0,0,0,0.1)!important}',

/* Theme Toggle + Sound Toggle + Quick Toggle */
'.ba-theme-toggle,.ba-quick-toggle,#ba-sound-toggle{min-width:36px;min-height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;border:none;font-size:16px;transition:all .15s}',
'.dark .ba-theme-toggle,.dark .ba-quick-toggle,.dark #ba-sound-toggle{background:rgba(255,255,255,0.1);border:1px solid rgba(255,255,255,0.15);color:rgba(255,255,255,0.7)}',
'body:not(.dark) .ba-theme-toggle,body:not(.dark) .ba-quick-toggle,body:not(.dark) #ba-sound-toggle{background:rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.1);color:#475569}',
'.ba-theme-toggle:hover,.ba-quick-toggle:hover,#ba-sound-toggle:hover{transform:scale(1.08)}',

/* Textarea in Input-Bar */
'.ba-input-bar textarea{scrollbar-width:none}',
'.ba-input-bar textarea::-webkit-scrollbar{display:none}',

/* Mobile */
'@media(max-width:640px){',
  '.ba-home-top.ba-top-compact{padding:4px 0 0!important}',
  '.ba-home-top.ba-top-compact .ba-circle-home{width:40px!important;height:40px!important}',
  '.ba-home-top.ba-top-compact .ba-greet{font-size:14px!important;margin:2px 0 0!important}',
  '.ba-home-top.ba-top-compact .ba-sub,.ba-home-top.ba-top-compact .ba-chips{display:none!important}',
  '.ba-scroll-ind{bottom:55px;width:32px;height:32px;font-size:14px}',
  '.ba-theme-toggle,.ba-quick-toggle,#ba-sound-toggle{min-width:32px;min-height:32px;font-size:14px}',
'}'
].join('\n');
if(document.getElementById('ba-ui-polish-css')) document.getElementById('ba-ui-polish-css').remove();
document.head.appendChild(css);

console.log('[UIPolish] v1.1 — Widgets bleiben, Theme links');
})();
