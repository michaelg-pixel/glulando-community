/**
 * glulando — Bubble UI Polish v1.0
 * 1. Auto-Collapse Widgets beim Chatten (mehr Platz fuer Chat)
 * 2. Auto-Expand Textarea statt einzeiligem Input
 * 3. "Neue Nachricht" Scroll-Indicator
 * 4. Close-Button Kontrast im Dark Mode
 * 5. Dark-Mode-Zwang entfernt (User-Praeferenz bleibt)
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

// ══════════════════════════════════════════
// 1. AUTO-COLLAPSE WIDGETS beim Chatten
// ══════════════════════════════════════════
var _widgetsCollapsed = false;

function collapseWidgets(){
    if(_widgetsCollapsed) return;
    var wrap = document.getElementById('bw-grid-wrap');
    if(!wrap) return;
    wrap.style.transition = 'all .3s ease';
    wrap.style.maxHeight = '0';
    wrap.style.opacity = '0';
    wrap.style.margin = '0';
    wrap.style.overflow = 'hidden';
    _widgetsCollapsed = true;
}

function expandWidgets(){
    if(!_widgetsCollapsed) return;
    var wrap = document.getElementById('bw-grid-wrap');
    if(!wrap) return;
    wrap.style.maxHeight = '';
    wrap.style.opacity = '';
    wrap.style.margin = '';
    wrap.style.overflow = '';
    _widgetsCollapsed = false;
}

// Collapse wenn erste User-Message erscheint
var _obsWidgets = new MutationObserver(function(muts){
    for(var i=0;i<muts.length;i++){
        for(var j=0;j<muts[i].addedNodes.length;j++){
            var n = muts[i].addedNodes[j];
            if(n.nodeType===1 && n.classList?.contains('ba-msg-user')){
                collapseWidgets();
                return;
            }
        }
    }
});

// Observer starten wenn Messages-Container existiert
function watchMessages(){
    var el = document.getElementById('ba-home-messages');
    if(el){
        _obsWidgets.observe(el, {childList:true});
        // Wenn schon Messages da → sofort collapen
        if(el.querySelector('.ba-msg')) collapseWidgets();
    }
}

// Beim Home-Rendern: Reset + Watch
var _origRH = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _widgetsCollapsed = false;
    _origRH.call(this);
    setTimeout(watchMessages, 100);
};

// ══════════════════════════════════════════
// 2. AUTO-EXPAND TEXTAREA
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
// 3. SCROLL-TO-BOTTOM INDICATOR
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

    // Check nach jeder neuen Nachricht
    new MutationObserver(function(){ setTimeout(checkScroll, 100); })
        .observe(el, {childList:true});
}

var _origRH2 = BubbleAgent.renderHome;
BubbleAgent.renderHome = function(){
    _origRH2.call(this);
    setTimeout(function(){ addScrollIndicator('ba-home-messages'); }, 150);
};

// ══════════════════════════════════════════
// 5. DARK-MODE-ZWANG ENTFERNEN
// ══════════════════════════════════════════
var _origFS = BubbleAgent._setFullscreen;
BubbleAgent._setFullscreen = function(on){
    // Original aufrufen
    _origFS.call(this, on);
    // Aber Dark-Mode-Zwang rueckgaengig machen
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

/* Theme Toggle + Quick Toggle besser sichtbar */
'.ba-theme-toggle,.ba-quick-toggle{min-width:36px;min-height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center}',
'.dark .ba-theme-toggle,.dark .ba-quick-toggle{background:rgba(255,255,255,0.1);border:1px solid rgba(255,255,255,0.15);color:rgba(255,255,255,0.7)}',
'body:not(.dark) .ba-theme-toggle,body:not(.dark) .ba-quick-toggle{background:rgba(0,0,0,0.05);border:1px solid rgba(0,0,0,0.1);color:#475569}',

/* Textarea in Input-Bar */
'.ba-input-bar textarea{scrollbar-width:none}',
'.ba-input-bar textarea::-webkit-scrollbar{display:none}',

/* Mobile: mehr Chat-Platz */
'@media(max-width:640px){',
  '.ba-home-top.ba-top-compact{padding:4px 0 0!important}',
  '.ba-home-top.ba-top-compact .ba-circle-home{width:40px!important;height:40px!important}',
  '.ba-home-top.ba-top-compact .ba-greet{font-size:14px!important;margin:2px 0 0!important}',
  '.ba-home-top.ba-top-compact .ba-sub,.ba-home-top.ba-top-compact .ba-chips{display:none!important}',
  '.ba-scroll-ind{bottom:55px;width:32px;height:32px;font-size:14px}',
'}'
].join('\n');
if(document.getElementById('ba-ui-polish-css')) document.getElementById('ba-ui-polish-css').remove();
document.head.appendChild(css);

console.log('[UIPolish] v1.0 geladen');
})();
